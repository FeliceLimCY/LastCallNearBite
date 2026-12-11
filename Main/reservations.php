<?php
require_once __DIR__ . '/../base.php';

if (!isLoggedIn()) {
    temp('info', 'Please log in with a Consumer account first to view your reservations.');
    redirect('login.php');
}

// Ensure user is logged in as Consumer
requireRole('Consumer');

$consumerId    = (int) $_SESSION['userId'];
$highlightCode = strtoupper(trim((string) ($_GET['code'] ?? '')));
$statusFilter  = $_GET['status'] ?? 'all';

// 1. Auto-expire overdue 'Reserved' pickups for this consumer and restore inventory stock
try {
    $stmtOverdue = $pdo->prepare("
        SELECT reservationId
        FROM reservations
        WHERE consumerId = ?
          AND reservationStatus = 'Reserved'
          AND pickupCutoff < NOW()
    ");
    $stmtOverdue->execute([$consumerId]);
    $overdueIds = $stmtOverdue->fetchAll(PDO::FETCH_COLUMN);

    if (!empty($overdueIds)) {
        $pdo->beginTransaction();

        $stmtGetItems = $pdo->prepare("SELECT itemId, qty FROM reservation_items WHERE reservationId = ?");
        $stmtRestore  = $pdo->prepare("
            UPDATE items
            SET availableQty = availableQty + ?,
                itemStatus = CASE WHEN itemStatus = 'Sold Out' THEN 'Active' ELSE itemStatus END
            WHERE itemId = ?
        ");
        $stmtMarkExp  = $pdo->prepare("
            UPDATE reservations
            SET reservationStatus = 'Expired'
            WHERE reservationId = ? AND reservationStatus = 'Reserved'
        ");

        foreach ($overdueIds as $ovId) {
            $stmtMarkExp->execute([(int) $ovId]);
            if ($stmtMarkExp->rowCount() > 0) {
                $stmtGetItems->execute([(int) $ovId]);
                foreach ($stmtGetItems->fetchAll() as $line) {
                    $stmtRestore->execute([(int) $line['qty'], (int) $line['itemId']]);
                }
            }
        }

        $pdo->commit();
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}

// 2. Handle Consumer Cancellation before pickupCutoff
if (is_post() && req('action') === 'cancel') {
    $cancelId = (int) req('reservationId', 0);

    if ($cancelId > 0) {
        try {
            $pdo->beginTransaction();

            $stmtLock = $pdo->prepare("
                SELECT reservationId, reservationCode, reservationStatus, pickupCutoff
                FROM reservations
                WHERE reservationId = ? AND consumerId = ?
                FOR UPDATE
            ");
            $stmtLock->execute([$cancelId, $consumerId]);
            $resRow = $stmtLock->fetch();

            if (!$resRow) {
                throw new RuntimeException('Reservation not found.');
            }
            if ($resRow['reservationStatus'] !== 'Reserved') {
                throw new RuntimeException('Only active reservations can be cancelled.');
            }
            if (strtotime($resRow['pickupCutoff']) <= time()) {
                throw new RuntimeException('Pickup cutoff has passed; this reservation can no longer be cancelled.');
            }

            $stmtLines = $pdo->prepare("SELECT itemId, qty FROM reservation_items WHERE reservationId = ?");
            $stmtLines->execute([$cancelId]);
            $lines = $stmtLines->fetchAll();

            $stmtRestoreStock = $pdo->prepare("
                UPDATE items
                SET availableQty = availableQty + ?,
                    itemStatus = CASE WHEN itemStatus = 'Sold Out' THEN 'Active' ELSE itemStatus END
                WHERE itemId = ?
            ");

            foreach ($lines as $line) {
                $stmtRestoreStock->execute([(int) $line['qty'], (int) $line['itemId']]);
            }

            $stmtCancel = $pdo->prepare("
                UPDATE reservations
                SET reservationStatus = 'Cancelled'
                WHERE reservationId = ?
            ");
            $stmtCancel->execute([$cancelId]);

            $pdo->commit();
            temp('info', 'Reservation ' . $resRow['reservationCode'] . ' has been cancelled and portions returned to store inventory.');
            redirect('reservations.php');

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $_err['cancel'] = $e->getMessage();
        }
    }
}

// 3. Fetch Consumer Reservations + Store Details
$reservations = [];
$itemsByReservation = [];
$queryError = null;

try {
    $sql = "
        SELECT r.*, v.storeName, v.storeAdd, v.halalStatus, u.phoneNo AS vendorPhone
        FROM reservations r
        JOIN vendors v ON r.vendorId = v.vendorId
        JOIN users u ON v.vendorId = u.userId
        WHERE r.consumerId = :cid
    ";
    $params = ['cid' => $consumerId];

    if ($statusFilter === 'active') {
        $sql .= " AND r.reservationStatus = 'Reserved'";
    } elseif ($statusFilter === 'collected') {
        $sql .= " AND r.reservationStatus IN ('Collected', 'Completed')";
    } elseif ($statusFilter === 'closed') {
        $sql .= " AND r.reservationStatus IN ('Cancelled', 'Expired')";
    }

    $sql .= " ORDER BY (r.reservationStatus = 'Reserved') DESC, r.reservationDatetime DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $reservations = $stmt->fetchAll();

    if (!empty($reservations)) {
        $resIds = array_map(fn($r) => (int) $r['reservationId'], $reservations);
        $placeholders = implode(',', array_fill(0, count($resIds), '?'));

        $stmtItems = $pdo->prepare("
            SELECT ri.reservationId, ri.itemId, ri.qty, ri.unitPrice, i.itemName, i.itemPhoto
            FROM reservation_items ri
            JOIN items i ON ri.itemId = i.itemId
            WHERE ri.reservationId IN ($placeholders)
        ");
        $stmtItems->execute($resIds);

        foreach ($stmtItems->fetchAll() as $row) {
            $itemsByReservation[(int) $row['reservationId']][] = $row;
        }
    }
} catch (PDOException $e) {
    $queryError = $e->getMessage();
}

$_title = 'My Reservations - LastCall NearBite';
$_css[] = '/LastCallNearBite/Main/css/reservations.css';

include __DIR__ . '/../Header/header.php';
?>

<div class="reservations-wrapper">
    <div class="reservations-header">
        <div>
            <h2>My Surplus Reservations</h2>
            <p class="subtitle">Present your 6-character pickup code at the store counter before cutoff.</p>
        </div>
        <a href="home.php" class="btn-browse">&larr; Browse More Surplus</a>
    </div>

    <?php if ($info = temp('info')): ?>
        <div class="alert-success"><?= htmlspecialchars($info) ?></div>
    <?php endif; ?>

    <?php if (err('cancel') !== ''): ?>
        <div class="alert-error"><?= htmlspecialchars(err('cancel')) ?></div>
    <?php endif; ?>

    <?php if ($queryError !== null): ?>
        <div class="alert-error">Database Error: <?= htmlspecialchars($queryError) ?></div>
    <?php endif; ?>

    <!-- Status Filter Tabs -->
    <div class="filter-tabs">
        <a href="reservations.php?status=all" class="tab-link <?= $statusFilter === 'all' ? 'active' : '' ?>">All Reservations</a>
        <a href="reservations.php?status=active" class="tab-link <?= $statusFilter === 'active' ? 'active' : '' ?>">Active Pickup</a>
        <a href="reservations.php?status=collected" class="tab-link <?= $statusFilter === 'collected' ? 'active' : '' ?>">Collected</a>
        <a href="reservations.php?status=closed" class="tab-link <?= $statusFilter === 'closed' ? 'active' : '' ?>">Cancelled / Expired</a>
    </div>

    <?php if (empty($reservations)): ?>
        <div class="empty-reservations">
            <p>No reservations found under this filter.</p>
            <a href="home.php" class="btn-primary">Discover Nearby Surplus Food</a>
        </div>
    <?php else: ?>
        <div class="reservations-list">
            <?php foreach ($reservations as $res): ?>
                <?php
                    $resId       = (int) $res['reservationId'];
                    $code        = (string) $res['reservationCode'];
                    $status      = (string) $res['reservationStatus'];
                    $statusLower = strtolower($status);
                    $isNewCode   = ($highlightCode !== '' && strtoupper($code) === $highlightCode);
                    $lines       = $itemsByReservation[$resId] ?? [];

                    $isCollected = in_array($statusLower, ['collected', 'completed'], true);
                    $cutoffTs    = strtotime((string) $res['pickupCutoff']);
                    $nowTs       = time();
                    $isActiveCountdown = ($status === 'Reserved' && $cutoffTs !== false && $cutoffTs > $nowTs);

                    $initialDiffSec = $isActiveCountdown ? max(0, $cutoffTs - $nowTs) : 0;
                    $initHours   = floor($initialDiffSec / 3600);
                    $initMins    = floor(($initialDiffSec % 3600) / 60);
                    $initSecs    = $initialDiffSec % 60;
                    $initialHms  = sprintf('%02d:%02d:%02d', $initHours, $initMins, $initSecs);
                    $cutoffClock = ($cutoffTs !== false) ? date('H:i', $cutoffTs) : '--:--';

                    $totalPayable = 0.00;
                    $totalQty     = 0;
                    foreach ($lines as $ln) {
                        $totalQty     += (int) $ln['qty'];
                        $totalPayable += ((int) $ln['qty']) * ((float) $ln['unitPrice']);
                    }

                    $exactPaymentMethod = trim((string) ($res['paymentMethod'] ?? ''));

                    $badgeClass = 'status-reserved';
                    if ($isCollected) {
                        $badgeClass = 'status-collected';
                    } elseif ($statusLower === 'cancelled') {
                        $badgeClass = 'status-cancelled';
                    } elseif ($statusLower === 'expired') {
                        $badgeClass = 'status-expired';
                    }
                ?>

                <article class="reservation-card <?= $isNewCode ? 'highlight-card' : '' ?>">
                    <div class="res-card-top">
                        <div class="store-block">
                            <div class="store-title-row">
                                <h3><?= htmlspecialchars($res['storeName']) ?></h3>
                                <span class="status-pill <?= $badgeClass ?>"><?= htmlspecialchars($status) ?></span>
                            </div>
                            <p class="store-address"><?= htmlspecialchars($res['storeAdd']) ?></p>
                            <p class="res-meta">
                                Booked: <?= date('d M Y, H:i', strtotime($res['reservationDatetime'])) ?>
                                - Pickup Cutoff: <strong><?= date('d M Y, H:i', strtotime($res['pickupCutoff'])) ?></strong>
                                <?php if (!empty($res['completedDatetime'])): ?>
                                    - Collected: <?= date('d M Y, H:i', strtotime($res['completedDatetime'])) ?>
                                <?php endif; ?>
                            </p>
                        </div>

                        <div class="pickup-code-box">
                            <span class="code-label">PICKUP CODE</span>
                            <span class="code-value"><?= htmlspecialchars($code) ?></span>
                        </div>
                    </div>

                    <?php if ($isActiveCountdown): ?>
                        <div class="countdown-banner">
                            <span class="countdown-label">Time Remaining Before Expiration:</span>
                            <span class="countdown-clock" data-cutoff-ts="<?= (int) $cutoffTs ?>"><?= htmlspecialchars($initialHms) ?></span>
                            <span class="countdown-sub">Window closes at <?= htmlspecialchars($cutoffClock) ?> sharp (Auto-restocks on lapse)</span>
                        </div>
                    <?php endif; ?>

                    <div class="res-items-list">
                        <?php foreach ($lines as $ln): ?>
                            <?php
                                $photoUrl  = vendorPhotoUrl($ln['itemPhoto'] ?? '');
                                $lineTotal = ((int) $ln['qty']) * ((float) $ln['unitPrice']);
                            ?>
                            <div class="res-item-row">
                                <div class="res-item-info">
                                    <?php if ($photoUrl): ?>
                                        <img src="<?= htmlspecialchars($photoUrl) ?>" alt="<?= htmlspecialchars($ln['itemName']) ?>" class="res-item-thumb">
                                    <?php endif; ?>
                                    <div>
                                        <span class="res-item-name"><?= htmlspecialchars($ln['itemName']) ?></span>
                                        <span class="res-item-qty"><?= (int) $ln['qty'] ?> &times; <?= htmlspecialchars(formatRM($ln['unitPrice'])) ?></span>
                                    </div>
                                </div>
                                <span class="res-item-subtotal"><?= htmlspecialchars(formatRM($lineTotal)) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($isCollected): ?>
                        <div class="res-payment-strip">
                            <span>
                                Payment Method:
                                <strong><?= htmlspecialchars($exactPaymentMethod !== '' ? $exactPaymentMethod : 'Not recorded') ?></strong>
                            </span>
                        </div>
                    <?php endif; ?>

                    <div class="res-card-footer">
                        <div class="res-total">
                            <span><?= (int) $totalQty ?> <?= $totalQty === 1 ? 'portion' : 'portions' ?></span>
                            - Total Payable at Counter: <strong><?= htmlspecialchars(formatRM($totalPayable)) ?></strong>
                        </div>

                        <div class="res-actions">
                            <a href="storefront.php?vendorId=<?= (int) $res['vendorId'] ?>" class="btn-outline">View Store</a>

                            <?php if ($status === 'Reserved' && strtotime($res['pickupCutoff']) > time()): ?>
                                <form method="post" onsubmit="return confirm('Cancel reservation <?= htmlspecialchars($code) ?>? Reserved portions will be released back to the store.');">
                                    <input type="hidden" name="action" value="cancel">
                                    <input type="hidden" name="reservationId" value="<?= $resId ?>">
                                    <button type="submit" class="btn-cancel">Cancel Reservation</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<script>
    (function () {
        const clocks = document.querySelectorAll('.countdown-clock');
        if (!clocks.length) {
            return;
        }

        function pad2(num) {
            return String(num).padStart(2, '0');
        }

        function tickCountdowns() {
            const nowSec = Math.floor(Date.now() / 1000);
            let anyExpired = false;

            clocks.forEach(function (el) {
                const cutoffSec = parseInt(el.getAttribute('data-cutoff-ts'), 10) || 0;
                const remaining = cutoffSec - nowSec;

                if (remaining <= 0) {
                    el.innerText = '00:00:00';
                    anyExpired = true;
                    return;
                }

                const hours = Math.floor(remaining / 3600);
                const mins  = Math.floor((remaining % 3600) / 60);
                const secs  = remaining % 60;
                el.innerText = pad2(hours) + ':' + pad2(mins) + ':' + pad2(secs);
            });

            if (anyExpired) {
                window.location.reload();
            }
        }

        tickCountdowns();
        setInterval(tickCountdowns, 1000);
    })();
</script>

<?php include __DIR__ . '/../Footer/footer.php'; ?>