<?php
/**
 * app/Modules/Student/Views/reservations-view.php
 * Modern Reservation Ticket Cards + Status Filter Tabs + Quick-View Modal.
 * Pure presentation — all statuses, cutoffs, and permissions come from ReservationService.
 */

$basePath     = $basePath ?? '';
$reservations = $reservations ?? [];
$allCount     = (int) ($allCount ?? 0);
$statusFilter = (string) ($statusFilter ?? '');
$statusCounts = $statusCounts ?? [];
$actions      = $actions ?? [];

$statuses = ['pending', 'confirmed', 'rejected', 'cancelled'];
$tabs = ['' => 'All'];
foreach ($statuses as $status) {
    $tabs[$status] = reservationStatusLabel($status);
}

$tabsUrl = static function (string $status) use ($basePath): string {
    return $basePath . '/student/reservations.php'
        . ($status !== '' ? '?status=' . $status : '');
};
?>
<div class="res-tabs" role="navigation" aria-label="Filter reservations by status">
    <?php foreach ($tabs as $status => $label): ?>
        <a href="<?= esc($tabsUrl($status)) ?>"
           class="res-tabs__tab<?= $statusFilter === $status ? ' res-tabs__tab--active' : '' ?>"
           <?= $statusFilter === $status ? 'aria-current="page"' : '' ?>>
            <?= esc($label) ?>
            <span class="res-tabs__count"><?= (int) ($status === '' ? $allCount : ($statusCounts[$status] ?? 0)) ?></span>
        </a>
    <?php endforeach; ?>
</div>

<?php if ($reservations): ?>
    <div class="ticket-list">
        <?php foreach ($reservations as $reservation): ?>
            <?php
            $resId              = (int) $reservation['id'];
            $reservationActions = $actions[$resId] ?? [];
            $detailsUrl         = $basePath . '/student/reservation-details.php?id=' . $resId;
            $canCancel          = (bool) ($reservationActions['canCancel'] ?? false);
            $canModify          = (bool) ($reservationActions['canModify'] ?? false);
            $cancelUrl          = $canCancel ? $basePath . '/student/reservation-cancel.php?id=' . $resId : null;
            $modifyUrl          = $canModify ? $basePath . '/student/reservation-modify.php?id=' . $resId : null;

            $monthLabel  = formatLocalTime((string) $reservation['starts_at'], 'M');
            $dayLabel    = formatLocalTime((string) $reservation['starts_at'], 'd');
            $dowLabel    = formatLocalTime((string) $reservation['starts_at'], 'D');
            $fullDate    = formatLocalTime((string) $reservation['starts_at'], 'D, d M Y');
            $timeRange   = formatLocalTime((string) $reservation['starts_at'], 'H:i') . ' – ' . formatLocalTime((string) $reservation['ends_at'], 'H:i');
            $statusBadge = reservationStatusBadge((string) $reservation['status']);
            $statusLabel = reservationStatusLabel((string) $reservation['status']);
            $rejectReason = (!empty($reservation['reason']) && ($reservation['status'] ?? '') === 'rejected')
                ? (string) $reservation['reason']
                : '';
            ?>
            <article class="ticket-card">
                <div class="ticket-card__date" aria-hidden="true">
                    <span class="ticket-card__month"><?= esc($monthLabel) ?></span>
                    <span class="ticket-card__day"><?= esc($dayLabel) ?></span>
                    <span class="ticket-card__dow"><?= esc($dowLabel) ?></span>
                </div>

                <div class="ticket-card__main">
                    <div class="ticket-card__top">
                        <a href="<?= esc($detailsUrl) ?>" class="ticket-card__room">
                            <?= esc((string) $reservation['room_name']) ?>
                        </a>
                        <span class="badge <?= esc($statusBadge) ?>"><?= esc($statusLabel) ?></span>
                    </div>

                    <div class="ticket-card__meta">
                        <span class="ticket-card__time-pill"><?= esc($timeRange) ?></span>
                        <span class="ticket-card__meta-item"><?= esc($fullDate) ?></span>
                        <span class="ticket-card__meta-item"><?= esc((string) $reservation['floor_name']) ?></span>
                    </div>

                    <?php if ($rejectReason !== ''): ?>
                        <p class="ticket-card__reason" role="note">
                            <strong>Administrator note:</strong> <?= esc($rejectReason) ?>
                        </p>
                    <?php endif; ?>
                </div>

                <div class="ticket-card__actions">
                    <button type="button"
                            class="btn btn--secondary btn--sm"
                            data-res-preview
                            data-res-id="<?= $resId ?>"
                            data-res-room="<?= esc((string) $reservation['room_name']) ?>"
                            data-res-floor="<?= esc((string) $reservation['floor_name']) ?>"
                            data-res-date="<?= esc($fullDate) ?>"
                            data-res-time="<?= esc($timeRange) ?>"
                            data-res-status-label="<?= esc($statusLabel) ?>"
                            data-res-status-badge="<?= esc($statusBadge) ?>"
                            data-res-reason="<?= esc($rejectReason) ?>"
                            data-res-details-url="<?= esc($detailsUrl) ?>"
                            data-res-modify-url="<?= esc((string) ($modifyUrl ?? '')) ?>"
                            data-res-cancel-url="<?= esc((string) ($cancelUrl ?? '')) ?>">
                        Quick View
                    </button>
                    <?php
                    $size = 'sm';
                    require __DIR__ . '/../../../../app/Modules/Reservations/Views/reservation-actions-view.php';
                    ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <div class="empty-state">
        <div class="empty-state__icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V2h6v2M9 10h6M9 14h6M9 18h4"/>
            </svg>
        </div>
        <?php if ($statusFilter !== ''): ?>
            <h2 class="empty-state__title">No <?= esc(strtolower(reservationStatusLabel($statusFilter))) ?> reservations</h2>
            <p class="empty-state__description">Nothing with this status right now. Try the All tab to see your complete history.</p>
            <a href="<?= esc($tabsUrl('')) ?>" class="btn btn--primary">Show all reservations</a>
        <?php else: ?>
            <h2 class="empty-state__title">No reservations yet</h2>
            <p class="empty-state__description">
                You haven't requested a room yet. Browse available study spaces and submit your first booking in seconds.
            </p>
            <a href="<?= esc($basePath) ?>/student/rooms.php" class="btn btn--primary">Browse Study Rooms &rarr;</a>
        <?php endif; ?>
    </div>
<?php endif; ?>
