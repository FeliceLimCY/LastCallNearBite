<?php
require_once __DIR__ . '/../base.php';
requireRole('Vendor');

$vendorId = (int) $_SESSION['userId'];
$lookupCode = strtoupper(trim((string) req('code', '')));
$matchedReservation = null;
$matchedItems = [];

// Fetch store info for header/context
$stmtStore = $pdo->prepare("SELECT storeName, storeAdd, closingTime FROM vendors WHERE vendorId = ?");
$stmtStore->execute([$vendorId]);
$storeInfo = $stmtStore->fetch() ?: ['storeName' => 'Vendor Store', 'storeAdd' => '', 'closingTime' => '22:00:00'];

// Helper to load a reservation + line items belonging strictly to this vendor
$loadReservationByCode = function (string $code) use ($pdo, $vendorId): array {
    $stmt = $pdo->prepare("
        SELECT r.*, u.userName AS consumerName, u.phoneNo AS consumerPhone, u.email AS consumerEmail
        FROM reservations r
        JOIN users u ON r.consumerId = u.userId
        WHERE r.reservationCode = ? AND r.vendorId = ?
        LIMIT 1
    ");
    $stmt->execute([$code, $vendorId]);
    $res = $stmt->fetch();

    if (!$res) {
        return [null, []];
    }

    $stmtItems = $pdo->prepare("
        SELECT ri.qty, ri.unitPrice, i.itemName
        FROM reservation_items ri
        JOIN items i ON ri.itemId = i.itemId
        WHERE ri.reservationId = ?
    ");
    $stmtItems->execute([(int) $res['reservationId']]);
    $lines = $stmtItems->fetchAll();

    return [$res, $lines];
};

if (is_post()) {
    $action = req('action', 'lookup');
    $codeInput = strtoupper(trim((string) req('reservationCode', '')));
    $lookupCode = $codeInput;

    if ($codeInput === '') {
        $_err['code'] = 'Please enter a 6-character pickup reservation code.';
    } elseif (!preg_match('/^[A-Z0-9]{6}$/', $codeInput)) {
        $_err['code'] = 'Pickup codes are 6 alphanumeric characters (e.g., FD82A1).';
    } else {
        [$resRow, $lineRows] = $loadReservationByCode($codeInput);

        if (!$resRow) {
            $_err['code'] = "No reservation found under code \"{$codeInput}\" for your store.";
        } else {
            $matchedReservation = $resRow;
            $matchedItems = $lineRows;

            if ($action === 'complete_pickup') {
                $paymentMethod = trim((string) req('paymentMethod', ''));
                $confirmedHandover = !empty($_POST['confirmHandover']);

                if ($resRow['reservationStatus'] === 'Collected') {
                    $_err['code'] = "Reservation {$codeInput} has already been marked as Collected.";
                } elseif ($resRow['reservationStatus'] !== 'Reserved') {
                    $_err['code'] = "Reservation {$codeInput} is currently {$resRow['reservationStatus']} and cannot be collected.";
                } elseif (strtotime((string) $resRow['pickupCutoff']) < time()) {
                    $_err['code'] = "Pickup cutoff window for {$codeInput} has already passed.";
                } elseif (!in_array($paymentMethod, ['Cash', 'DuitNow QR'], true)) {
                    $_err['code'] = 'Please select how payment was collected (Cash or DuitNow QR).';
                } elseif (!$confirmedHandover) {
                    $_err['code'] = 'Please check the confirmation box to verify payment settlement and item handover.';
                } else {
                    try {
                        $pdo->beginTransaction();

                        $stmtComplete = $pdo->prepare("
                            UPDATE reservations
                            SET reservationStatus = 'Collected',
                                paymentMethod = ?,
                                completedDatetime = NOW()
                            WHERE reservationId = ? AND vendorId = ? AND reservationStatus = 'Reserved'
                        ");
                        $stmtComplete->execute([$paymentMethod, (int) $resRow['reservationId'], $vendorId]);

                        if ($stmtComplete->rowCount() === 0) {
                            throw new RuntimeException('Reservation status changed during verification. Please refresh and try again.');
                        }

                        $pdo->commit();
                        temp('info', "Pickup verified via {$paymentMethod}! Reservation {$codeInput} is now marked as Collected.");
                        redirect('verifyPickup.php?code=' . urlencode($codeInput));
                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        $_err['code'] = $e->getMessage();
                    }
                }
            }
        }
    }
} elseif ($lookupCode !== '') {
    [$matchedReservation, $matchedItems] = $loadReservationByCode($lookupCode);
}

// 1. Active 'Reserved' pickups still within pickupCutoff
$stmtPending = $pdo->prepare("
    SELECT r.reservationId, r.reservationCode, r.reservationStatus, r.reservationDatetime, r.pickupCutoff,
           u.userName AS consumerName,
           COALESCE(SUM(ri.qty), 0) AS totalPortions,
           COALESCE(SUM(ri.qty * ri.unitPrice), 0) AS totalAmount
    FROM reservations r
    JOIN users u ON r.consumerId = u.userId
    LEFT JOIN reservation_items ri ON r.reservationId = ri.reservationId
    WHERE r.vendorId = ?
      AND r.reservationStatus = 'Reserved'
      AND r.pickupCutoff >= NOW()
    GROUP BY r.reservationId
    ORDER BY r.pickupCutoff ASC, r.reservationDatetime DESC
");
$stmtPending->execute([$vendorId]);
$pendingPickups = $stmtPending->fetchAll();

// 2. Expired reservations (explicitly 'Expired' or 'Reserved' past pickupCutoff)
$stmtExpired = $pdo->prepare("
    SELECT r.reservationId, r.reservationCode, r.reservationStatus, r.reservationDatetime, r.pickupCutoff,
           u.userName AS consumerName,
           COALESCE(SUM(ri.qty), 0) AS totalPortions,
           COALESCE(SUM(ri.qty * ri.unitPrice), 0) AS totalAmount
    FROM reservations r
    JOIN users u ON r.consumerId = u.userId
    LEFT JOIN reservation_items ri ON r.reservationId = ri.reservationId
    WHERE r.vendorId = ?
      AND (r.reservationStatus = 'Expired' OR (r.reservationStatus = 'Reserved' AND r.pickupCutoff < NOW()))
    GROUP BY r.reservationId
    ORDER BY r.pickupCutoff DESC, r.reservationId DESC
");
$stmtExpired->execute([$vendorId]);
$expiredReservations = $stmtExpired->fetchAll();

// 3. Pickup History ('Collected' and 'Cancelled')
$stmtHistory = $pdo->prepare("
    SELECT r.reservationId, r.reservationCode, r.reservationStatus, r.reservationDatetime, r.pickupCutoff, r.completedDatetime,
           u.userName AS consumerName,
           COALESCE(SUM(ri.qty), 0) AS totalPortions,
           COALESCE(SUM(ri.qty * ri.unitPrice), 0) AS totalAmount
    FROM reservations r
    JOIN users u ON r.consumerId = u.userId
    LEFT JOIN reservation_items ri ON r.reservationId = ri.reservationId
    WHERE r.vendorId = ?
      AND r.reservationStatus IN ('Collected', 'Cancelled')
    GROUP BY r.reservationId
    ORDER BY COALESCE(r.completedDatetime, r.reservationDatetime) DESC, r.reservationId DESC
    LIMIT 20
");
$stmtHistory->execute([$vendorId]);
$historyReservations = $stmtHistory->fetchAll();

$_title = 'Counter Pickup Verification - LastCall NearBite';
$_css[] = '/LastCallNearBite/Vendor/css/verifyPickup.css';

include __DIR__ . '/Header/header.php';
?>

<div class="verify-wrapper">
    <div class="verify-top-bar">
        <div>
            <h2>Counter Pickup Verification</h2>
            <p class="verify-subtitle"><?= htmlspecialchars($storeInfo['storeName']) ?> &bull; Verify consumer 6-character code, collect payment, and release surplus portions</p>
        </div>
        <a href="dashboard.php" class="btn-back-dash">&larr; Back to Dashboard</a>
    </div>

    <?php if ($info = temp('info')): ?>
        <div class="verify-alert-success"><?= htmlspecialchars($info) ?></div>
    <?php endif; ?>

    <!-- Code Lookup Card -->
    <div class="verify-card">
        <span class="lookup-eyebrow">CUSTOMER RESERVATION CODE</span>
        <form method="post" class="code-lookup-form">
            <div class="code-input-row">
                <input
                    type="text"
                    id="reservationCode"
                    name="reservationCode"
                    class="code-input"
                    maxlength="6"
                    value="<?= htmlspecialchars($lookupCode) ?>"
                    placeholder="FD82A1"
                    autocomplete="off"
                    autofocus
                >
                <button type="submit" name="action" value="lookup" class="btn-lookup">Verify Code</button>
            </div>
            <p class="code-helper-text">Autofocused &bull; Press Enter or click Verify Code to load order</p>
            <?php if (err('code') !== ''): ?>
                <span class="verify-err"><?= htmlspecialchars(err('code')) ?></span>
            <?php endif; ?>
        </form>

        <?php if ($matchedReservation): ?>
            <?php
                $status = (string) $matchedReservation['reservationStatus'];
                $isExpiredWindow = ($status === 'Reserved' && strtotime((string) $matchedReservation['pickupCutoff']) < time());
                $canCollect = ($status === 'Reserved' && !$isExpiredWindow);

                $orderTotal = 0.0;
                $orderPortions = 0;
                foreach ($matchedItems as $line) {
                    $q = (int) $line['qty'];
                    $p = (float) $line['unitPrice'];
                    $orderPortions += $q;
                    $orderTotal += ($q * $p);
                }

                $boxStateClass = 'box-neutral';
                $headerTitle = 'Reservation Record';
                $statusBadgeClass = 'badge-neutral';
                $statusLabel = 'Status: ' . $status;

                if ($canCollect) {
                    $boxStateClass = 'box-valid';
                    $headerTitle = '&#10003; Reservation Found &amp; Valid';
                    $statusBadgeClass = 'badge-reserved';
                    $statusLabel = 'Status: Reserved';
                } elseif ($status === 'Collected') {
                    $boxStateClass = 'box-collected';
                    $headerTitle = '&#10003; Pickup Completed';
                    $statusBadgeClass = 'badge-collected';
                    $statusLabel = 'Status: Collected';
                } elseif ($isExpiredWindow || $status === 'Expired') {
                    $boxStateClass = 'box-expired';
                    $headerTitle = '! Pickup Window Expired';
                    $statusBadgeClass = 'badge-expired';
                    $statusLabel = 'Status: Expired';
                } elseif ($status === 'Cancelled') {
                    $boxStateClass = 'box-expired';
                    $headerTitle = 'Reservation Cancelled';
                    $statusBadgeClass = 'badge-cancelled';
                    $statusLabel = 'Status: Cancelled';
                }

                $selectedPayMethod = (string) req('paymentMethod', 'Cash');
                if (!in_array($selectedPayMethod, ['Cash', 'DuitNow QR'], true)) {
                    $selectedPayMethod = 'Cash';
                }
            ?>
            <div class="matched-box <?= $boxStateClass ?>">
                <div class="matched-banner">
                    <span class="matched-banner-title"><?= $headerTitle ?></span>
                    <span class="status-pill <?= $statusBadgeClass ?>"><?= htmlspecialchars($statusLabel) ?></span>
                </div>

                <div class="matched-details-grid">
                    <div>
                        <p class="matched-customer-line">
                            <strong>Customer:</strong> <?= htmlspecialchars($matchedReservation['consumerName']) ?>
                            <span class="code-inline-tag">(<?= htmlspecialchars($matchedReservation['reservationCode']) ?>)</span>
                        </p>
                        <p class="matched-phone-line">Phone: <?= htmlspecialchars($matchedReservation['consumerPhone'] ?: 'N/A') ?></p>
                    </div>
                    <div class="matched-times-col">
                        <p class="matched-time-line">
                            <strong>Booking Time:</strong> <?= htmlspecialchars(date('H:i', strtotime((string) $matchedReservation['reservationDatetime']))) ?>
                            <?= (date('Y-m-d', strtotime((string) $matchedReservation['reservationDatetime'])) === date('Y-m-d')) ? 'Today' : htmlspecialchars(date('d M Y', strtotime((string) $matchedReservation['reservationDatetime']))) ?>
                        </p>
                        <p class="matched-cutoff-line">
                            <strong>Cutoff:</strong> <?= htmlspecialchars(date('H:i', strtotime((string) $matchedReservation['pickupCutoff']))) ?>
                            <?= (date('Y-m-d', strtotime((string) $matchedReservation['pickupCutoff'])) === date('Y-m-d')) ? 'Today' : htmlspecialchars(date('d M Y', strtotime((string) $matchedReservation['pickupCutoff']))) ?>
                        </p>
                        <?php if (!empty($matchedReservation['completedDatetime'])): ?>
                            <p class="matched-collected-line">
                                <strong>Collected At:</strong> <?= htmlspecialchars(date('d M Y, h:i A', strtotime((string) $matchedReservation['completedDatetime']))) ?>
                            </p>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="queue-table-wrap">
                    <table class="items-breakdown-table">
                        <thead>
                            <tr>
                                <th>Reserved Surplus Item</th>
                                <th>Portion Count</th>
                                <th>Unit Price</th>
                                <th>Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($matchedItems as $line): ?>
                                <tr>
                                    <td><?= htmlspecialchars($line['itemName']) ?></td>
                                    <td><?= (int) $line['qty'] ?> <?= (int) $line['qty'] === 1 ? 'portion' : 'portions' ?></td>
                                    <td><?= htmlspecialchars(formatRM((float) $line['unitPrice'])) ?></td>
                                    <td><?= htmlspecialchars(formatRM((int) $line['qty'] * (float) $line['unitPrice'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($canCollect): ?>
                    <form method="post" class="confirm-pickup-form">
                        <input type="hidden" name="reservationCode" value="<?= htmlspecialchars($matchedReservation['reservationCode']) ?>">

                        <div class="counter-payment-box">
                            <span class="counter-payment-label">Collect Counter Payment:</span>
                            <strong class="counter-payment-amount"><?= htmlspecialchars(formatRM($orderTotal)) ?></strong>
                        </div>

                        <div class="payment-option-box">
                            <span class="payment-option-heading">Select Counter Payment Method:</span>
                            <div class="payment-radio-group">
                                <label class="payment-radio-label">
                                    <input type="radio" name="paymentMethod" value="Cash" <?= $selectedPayMethod === 'Cash' ? 'checked' : '' ?>>
                                    <span>Pay with Cash</span>
                                </label>
                                <label class="payment-radio-label">
                                    <input type="radio" name="paymentMethod" value="DuitNow QR" <?= $selectedPayMethod === 'DuitNow QR' ? 'checked' : '' ?>>
                                    <span>Pay with DuitNow QR</span>
                                </label>
                            </div>
                        </div>

                        <label class="handover-confirm-box">
                            <input type="checkbox" name="confirmHandover" value="1" <?= !empty($_POST['confirmHandover']) ? 'checked' : '' ?>>
                            <span>I confirm that <strong><?= htmlspecialchars(formatRM($orderTotal)) ?></strong> has been settled via <strong>Cash / DuitNow QR</strong> and <strong><?= (int) $orderPortions ?> portion(s)</strong> handed over.</span>
                        </label>

                        <button type="submit" name="action" value="complete_pickup" class="btn-confirm-pickup">Confirm Payment &amp; Complete Sale</button>
                    </form>
                <?php else: ?>
                    <div class="matched-summary-readonly">
                        <span>Total Portions: <strong><?= (int) $orderPortions ?></strong></span>
                        <span>Order Total: <strong><?= htmlspecialchars(formatRM($orderTotal)) ?></strong></span>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Active Pending Pickups Queue -->
    <div class="verify-card">
        <h3>Active Pending Pickups (<?= count($pendingPickups) ?>)</h3>
        <?php if (empty($pendingPickups)): ?>
            <p class="empty-queue-msg">No active reservations awaiting counter pickup right now.</p>
        <?php else: ?>
            <div class="queue-table-wrap">
                <table class="queue-table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Consumer</th>
                            <th>Portions</th>
                            <th>Total</th>
                            <th>Cutoff</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pendingPickups as $pRow): ?>
                            <tr>
                                <td><strong class="code-chip"><?= htmlspecialchars($pRow['reservationCode']) ?></strong></td>
                                <td><?= htmlspecialchars($pRow['consumerName']) ?></td>
                                <td><?= (int) $pRow['totalPortions'] ?></td>
                                <td><?= htmlspecialchars(formatRM((float) $pRow['totalAmount'])) ?></td>
                                <td><?= htmlspecialchars(formatShortTime($pRow['pickupCutoff'])) ?></td>
                                <td>
                                    <a href="verifyPickup.php?code=<?= urlencode($pRow['reservationCode']) ?>" class="btn-select-code">Select</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- Expired Reservations -->
    <div class="verify-card">
        <h3>Expired Reservations (<?= count($expiredReservations) ?>)</h3>
        <?php if (empty($expiredReservations)): ?>
            <p class="empty-queue-msg">No expired pickup reservations for your store.</p>
        <?php else: ?>
            <div class="queue-table-wrap">
                <table class="queue-table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Consumer</th>
                            <th>Portions</th>
                            <th>Total</th>
                            <th>Cutoff</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($expiredReservations as $exRow): ?>
                            <tr>
                                <td><strong class="code-chip"><?= htmlspecialchars($exRow['reservationCode']) ?></strong></td>
                                <td><?= htmlspecialchars($exRow['consumerName']) ?></td>
                                <td><?= (int) $exRow['totalPortions'] ?></td>
                                <td><?= htmlspecialchars(formatRM((float) $exRow['totalAmount'])) ?></td>
                                <td><?= htmlspecialchars(date('d M Y, h:i A', strtotime((string) $exRow['pickupCutoff']))) ?></td>
                                <td><span class="status-pill badge-expired">Expired</span></td>
                                <td>
                                    <a href="verifyPickup.php?code=<?= urlencode($exRow['reservationCode']) ?>" class="btn-select-code">Inspect</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- Pickup History -->
    <div class="verify-card">
        <h3>Pickup History (<?= count($historyReservations) ?>)</h3>
        <?php if (empty($historyReservations)): ?>
            <p class="empty-queue-msg">No completed or cancelled pickup records yet.</p>
        <?php else: ?>
            <div class="queue-table-wrap">
                <table class="queue-table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Consumer</th>
                            <th>Portions</th>
                            <th>Total</th>
                            <th>Completed / Updated</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($historyReservations as $hRow): ?>
                            <?php
                                $hStatus = (string) $hRow['reservationStatus'];
                                $hBadge = ($hStatus === 'Collected') ? 'badge-collected' : 'badge-cancelled';
                                $hTime = !empty($hRow['completedDatetime'])
                                    ? date('d M Y, h:i A', strtotime((string) $hRow['completedDatetime']))
                                    : date('d M Y, h:i A', strtotime((string) $hRow['reservationDatetime']));
                            ?>
                            <tr>
                                <td><strong class="code-chip"><?= htmlspecialchars($hRow['reservationCode']) ?></strong></td>
                                <td><?= htmlspecialchars($hRow['consumerName']) ?></td>
                                <td><?= (int) $hRow['totalPortions'] ?></td>
                                <td><?= htmlspecialchars(formatRM((float) $hRow['totalAmount'])) ?></td>
                                <td><?= htmlspecialchars($hTime) ?></td>
                                <td><span class="status-pill <?= $hBadge ?>"><?= htmlspecialchars($hStatus) ?></span></td>
                                <td>
                                    <a href="verifyPickup.php?code=<?= urlencode($hRow['reservationCode']) ?>" class="btn-select-code">View</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/Footer/footer.php'; ?>