<?php
require_once __DIR__ . '/../base.php';

$pending = $_SESSION['pending_reservation'] ?? null;

// If not logged in, preserve selection and send to login
if (!isLoggedIn()) {
    temp('info', 'Please log in with a Consumer account to confirm your reservation.');
    redirect('login.php');
}

// Block vendors from consumer reservation checkout
redirectVendorToDashboard();

if (empty($pending) || empty($pending['items']) || empty($pending['vendorId'])) {
    temp('info', 'Your reservation selection is empty. Please choose items from a storefront first.');
    redirect('home.php');
}

$consumerId = (int) $_SESSION['userId'];
$vendorId   = (int) $pending['vendorId'];

// Helper to generate a unique 6-character reservationCode
function generateReservationCode(PDO $pdo): string {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $maxIndex = strlen($chars) - 1;

    for ($attempt = 0; $attempt < 15; $attempt++) {
        $code = '';
        for ($i = 0; $i < 6; $i++) {
            $code .= $chars[random_int(0, $maxIndex)];
        }
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM reservations WHERE reservationCode = ?");
        $stmt->execute([$code]);
        if ((int) $stmt->fetchColumn() === 0) {
            return $code;
        }
    }

    return strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
}

// Helper to compute the target pickup cutoff timestamp from a time string and reference timestamp
function computePickupCutoffTimestamp(string $timeStr, int $baseTs): int {
    $timeFormatted = date('H:i:s', strtotime($timeStr));
    $candidateTs = strtotime(date('Y-m-d', $baseTs) . ' ' . $timeFormatted);

    // If the cutoff clock time is earlier than the current clock time, roll over to the next day
    if ($candidateTs < $baseTs && strtotime($timeFormatted) < strtotime(date('H:i:s', $baseTs))) {
        $candidateTs = strtotime('+1 day', $candidateTs);
    }

    return $candidateTs;
}

// Sync posted dropdown quantities into session so changes are never lost
function syncPostedQuantitiesToSession(): void {
    if (!isset($_POST['qtys']) || !is_array($_POST['qtys']) || empty($_SESSION['pending_reservation']['items'])) {
        return;
    }

    foreach ($_SESSION['pending_reservation']['items'] as $id => &$cartItem) {
        if (isset($_POST['qtys'][$id])) {
            $newQty = (int) $_POST['qtys'][$id];
            $maxQty = (int) $cartItem['maxQty'];
            if ($newQty <= 0) {
                unset($_SESSION['pending_reservation']['items'][$id]);
            } else {
                $cartItem['qty'] = min($newQty, $maxQty);
            }
        }
    }
    unset($cartItem);
}

// Handle cart quantity updates, item removal, returning to storefront, or final reservation confirmation
if (is_post()) {
    $action = req('action', 'confirm');

    if ($action === 'remove') {
        syncPostedQuantitiesToSession();
        $removeId = (int) req('itemId', 0);
        unset($_SESSION['pending_reservation']['items'][$removeId]);

        if (empty($_SESSION['pending_reservation']['items'])) {
            unset($_SESSION['pending_reservation']);
            temp('info', 'All items were removed from your reservation.');
            redirect('storefront.php?vendorId=' . $vendorId);
        }
        redirect('reviewReservation.php');
    }

    if ($action === 'update_qty') {
        syncPostedQuantitiesToSession();

        if (empty($_SESSION['pending_reservation']['items'])) {
            unset($_SESSION['pending_reservation']);
            temp('info', 'No portions remaining in your reservation.');
            redirect('storefront.php?vendorId=' . $vendorId);
        }
        redirect('reviewReservation.php');
    }

    if ($action === 'add_more') {
        syncPostedQuantitiesToSession();
        redirect('storefront.php?vendorId=' . $vendorId);
    }

    if ($action === 'confirm') {
        syncPostedQuantitiesToSession();
        $itemsToReserve = $_SESSION['pending_reservation']['items'] ?? [];

        if (empty($itemsToReserve)) {
            $_err['checkout'] = 'No items selected for reservation.';
        } else {
            try {
                $pdo->beginTransaction();

                // Fetch vendor closing time for fallback pickup cutoff
                $stmtV = $pdo->prepare("SELECT storeName, storeAdd, closingTime FROM vendors WHERE vendorId = ?");
                $stmtV->execute([$vendorId]);
                $vendorRow = $stmtV->fetch();

                if (!$vendorRow) {
                    throw new RuntimeException('Selected vendor store is no longer available.');
                }

                $latestCutoffTime = !empty($vendorRow['closingTime']) ? $vendorRow['closingTime'] : '22:00:00';
                $verifiedLines = [];

                foreach ($itemsToReserve as $id => $entry) {
                    $itemId = (int) $id;
                    $reqQty = (int) ($entry['qty'] ?? 0);

                    if ($reqQty <= 0) {
                        continue;
                    }

                    // Lock item row to prevent concurrent over-reservation
                    $stmtItem = $pdo->prepare("
                        SELECT itemId, itemName, availableQty, discPrice, pickupEndTime, itemStatus
                        FROM items
                        WHERE itemId = ? AND vendorId = ?
                        FOR UPDATE
                    ");
                    $stmtItem->execute([$itemId, $vendorId]);
                    $dbItem = $stmtItem->fetch();

                    if (!$dbItem || $dbItem['itemStatus'] !== 'Active' || (int) $dbItem['availableQty'] < $reqQty) {
                        $avail = $dbItem ? (int) $dbItem['availableQty'] : 0;
                        $name  = $dbItem ? $dbItem['itemName'] : ($entry['itemName'] ?? 'Item');
                        throw new RuntimeException("Insufficient stock for \"{$name}\" (only {$avail} portion(s) left).");
                    }

                    if (!empty($dbItem['pickupEndTime'])) {
                        $latestCutoffTime = $dbItem['pickupEndTime'];
                    }

                    $verifiedLines[] = [
                        'itemId'    => $itemId,
                        'itemName'  => $dbItem['itemName'],
                        'qty'       => $reqQty,
                        'unitPrice' => (float) $dbItem['discPrice'],
                        'newQty'    => (int) $dbItem['availableQty'] - $reqQty,
                    ];
                }

                if (empty($verifiedLines)) {
                    throw new RuntimeException('Please select at least 1 valid portion to reserve.');
                }

                $nowTs = time();
                $reservationDatetimeStr = date('Y-m-d H:i:s', $nowTs);
                $cutoffTs = computePickupCutoffTimestamp((string) $latestCutoffTime, $nowTs);
                $pickupCutoffDatetime = date('Y-m-d H:i:s', $cutoffTs);
                $reservationCode = generateReservationCode($pdo);

                $stmtRes = $pdo->prepare("
                    INSERT INTO reservations (
                        reservationCode,
                        reservationStatus,
                        reservationDatetime,
                        pickupCutoff,
                        completedDatetime,
                        consumerId,
                        vendorId
                    ) VALUES (?, 'Reserved', ?, ?, NULL, ?, ?)
                ");
                $stmtRes->execute([
                    $reservationCode,
                    $reservationDatetimeStr,
                    $pickupCutoffDatetime,
                    $consumerId,
                    $vendorId,
                ]);

                $reservationId = (int) $pdo->lastInsertId();

                $stmtLine = $pdo->prepare("
                    INSERT INTO reservation_items (reservationId, itemId, qty, unitPrice)
                    VALUES (?, ?, ?, ?)
                ");

                $stmtStock = $pdo->prepare("
                    UPDATE items
                    SET availableQty = ?,
                        itemStatus = CASE WHEN ? <= 0 THEN 'Sold Out' ELSE itemStatus END
                    WHERE itemId = ?
                ");

                foreach ($verifiedLines as $line) {
                    $stmtLine->execute([
                        $reservationId,
                        $line['itemId'],
                        $line['qty'],
                        $line['unitPrice'],
                    ]);

                    $stmtStock->execute([
                        $line['newQty'],
                        $line['newQty'],
                        $line['itemId'],
                    ]);
                }

                $pdo->commit();
                unset($_SESSION['pending_reservation']);

                temp('info', 'Reservation confirmed! Show pickup code ' . $reservationCode . ' at ' . $vendorRow['storeName'] . '.');
                redirect('reservations.php?code=' . urlencode($reservationCode));

            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $_err['checkout'] = $e->getMessage();
            }
        }
    }
}

$pending = $_SESSION['pending_reservation'] ?? $pending;
$cartItems = $pending['items'] ?? [];

$subtotal = 0.00;
$totalPortions = 0;
foreach ($cartItems as $ci) {
    $qty = (int) $ci['qty'];
    $price = (float) $ci['discPrice'];
    $totalPortions += $qty;
    $subtotal += ($qty * $price);
}

// Compute preview pickup cutoff time from selected items' pickupEndTime or vendor closingTime
$cutoffTimeRaw = null;
try {
    $stmtCutoffV = $pdo->prepare("SELECT closingTime FROM vendors WHERE vendorId = ?");
    $stmtCutoffV->execute([$vendorId]);
    $cutoffTimeRaw = $stmtCutoffV->fetchColumn() ?: null;

    $selectedItemIds = array_filter(array_map('intval', array_keys($cartItems)));
    if (!empty($selectedItemIds)) {
        $placeholders = implode(',', array_fill(0, count($selectedItemIds), '?'));
        $stmtCutoffI = $pdo->prepare("
            SELECT MAX(pickupEndTime)
            FROM items
            WHERE vendorId = ? AND itemId IN ({$placeholders}) AND pickupEndTime IS NOT NULL
        ");
        $stmtCutoffI->execute(array_merge([$vendorId], $selectedItemIds));
        $itemCutoff = $stmtCutoffI->fetchColumn();
        if (!empty($itemCutoff)) {
            $cutoffTimeRaw = $itemCutoff;
        }
    }
} catch (Throwable $e) {
    $cutoffTimeRaw = null;
}

$nowPreviewTs = time();
$effectiveCutoffTime = !empty($cutoffTimeRaw) ? (string) $cutoffTimeRaw : '22:00:00';
$previewCutoffTs = computePickupCutoffTimestamp($effectiveCutoffTime, $nowPreviewTs);
$previewCutoffLabel = date('h:i A', $previewCutoffTs);
$previewCutoffDayPrefix = (date('Y-m-d', $previewCutoffTs) === date('Y-m-d', $nowPreviewTs))
    ? 'Today, '
    : date('d M, ', $previewCutoffTs);

$_title = 'Review Reservation - LastCall NearBite';
$_css[] = '/LastCallNearBite/Main/css/reviewReservation.css';

include __DIR__ . '/../Header/header.php';
?>

<div class="reserve-wrapper">
    <div class="reserve-card">
        <form method="post" id="review-reservation-form">
            <div class="reserve-top-row">
                <div>
                    <h2>Review Your Surplus Reservation</h2>
                    <p class="reserve-store">
                        Store: <strong><?= htmlspecialchars($pending['storeName']) ?></strong>
                        <?php if (!empty($pending['storeAdd'])): ?>
                            - <span><?= htmlspecialchars($pending['storeAdd']) ?></span>
                        <?php endif; ?>
                    </p>
                </div>
            </div>

            <?php if (err('checkout') !== ''): ?>
                <div class="reserve-alert-error"><?= htmlspecialchars(err('checkout')) ?></div>
            <?php endif; ?>

            <div class="reserve-table-wrap">
                <table class="reserve-table">
                    <thead>
                        <tr>
                            <th>Surplus Item</th>
                            <th>Unit Price</th>
                            <th>Portions</th>
                            <th>Line Total</th>
                            <th>Remove</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($cartItems as $id => $ci): ?>
                            <?php
                                $qty = (int) $ci['qty'];
                                $maxQty = (int) $ci['maxQty'];
                                $price = (float) $ci['discPrice'];
                                $lineTotal = $qty * $price;
                                $photoUrl = vendorPhotoUrl($ci['itemPhoto'] ?? '');
                            ?>
                            <tr class="reserve-row" data-unit-price="<?= htmlspecialchars((string) $price) ?>">
                                <td class="item-cell">
                                    <?php if ($photoUrl): ?>
                                        <img src="<?= htmlspecialchars($photoUrl) ?>" alt="<?= htmlspecialchars($ci['itemName']) ?>" class="reserve-thumb">
                                    <?php endif; ?>
                                    <span><?= htmlspecialchars($ci['itemName']) ?></span>
                                </td>
                                <td><?= htmlspecialchars(formatRM($price)) ?></td>
                                <td>
                                    <select name="qtys[<?= (int) $id ?>]" class="qty-select" onchange="recalculateReviewTotals()">
                                        <?php for ($q = 1; $q <= $maxQty; $q++): ?>
                                            <option value="<?= $q ?>" <?= ($q === $qty) ? 'selected' : '' ?>><?= $q ?></option>
                                        <?php endfor; ?>
                                    </select>
                                </td>
                                <td class="line-total"><?= htmlspecialchars(formatRM($lineTotal)) ?></td>
                                <td>
                                    <button type="submit" name="action" value="remove" onclick="this.form.elements['itemId'].value='<?= (int) $id ?>'" class="btn-remove">Remove</button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <input type="hidden" name="itemId" value="0">

            <div class="reserve-summary-box">
                <div class="summary-row">
                    <span>Total Reserved Portions</span>
                    <strong id="total-portions-display"><?= (int) $totalPortions ?> <?= $totalPortions === 1 ? 'portion' : 'portions' ?></strong>
                </div>
                <div class="summary-row total-row">
                    <span>Total Payable at Pickup</span>
                    <strong id="total-payable-display"><?= htmlspecialchars(formatRM($subtotal)) ?></strong>
                </div>

                <div class="settlement-callout">
                    <p class="settlement-title">Physical In-Store Settlement</p>
                    <p class="settlement-desc">
                        No online payment required. Pay <strong id="settlement-amount-display"><?= htmlspecialchars(formatRM($subtotal)) ?></strong> directly at the store counter via <strong>Cash</strong> or <strong>DuitNow QR</strong> upon collecting your order.
                    </p>
                    <p class="settlement-cutoff">
                        Collection Cutoff: <strong><?= htmlspecialchars($previewCutoffDayPrefix . $previewCutoffLabel) ?></strong> (Auto-expires after window)
                    </p>
                </div>

                <div class="reserve-footer-actions">
                    <button type="submit" name="action" value="add_more" class="btn-back-reserve">Back</button>
                    <button type="submit" name="action" value="confirm" class="btn-confirm-reserve">Confirm Reservation</button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
    function recalculateReviewTotals() {
        let totalPortions = 0;
        let grandTotal = 0;

        document.querySelectorAll('.reserve-row').forEach(function(row) {
            const unitPrice = parseFloat(row.getAttribute('data-unit-price')) || 0;
            const selectEl = row.querySelector('.qty-select');
            const qty = parseInt(selectEl.value, 10) || 0;
            const lineTotal = unitPrice * qty;

            row.querySelector('.line-total').innerText = 'RM ' + lineTotal.toFixed(2);
            totalPortions += qty;
            grandTotal += lineTotal;
        });

        const formattedTotal = 'RM ' + grandTotal.toFixed(2);

        document.getElementById('total-portions-display').innerText =
            totalPortions + (totalPortions === 1 ? ' portion' : ' portions');
        document.getElementById('total-payable-display').innerText = formattedTotal;

        const settlementEl = document.getElementById('settlement-amount-display');
        if (settlementEl) {
            settlementEl.innerText = formattedTotal;
        }
    }
</script>

<?php include __DIR__ . '/../Footer/footer.php'; ?>