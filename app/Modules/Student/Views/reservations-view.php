<?php
/**
 * app/Modules/Student/Views/reservations-view.php
 * Member 4 — "My Reservations" presentation.
 *
 * Desktop: table. Mobile (≤575px): stacked cards (CSS swap in
 * student-pages.css). Member 3's reservation-actions-view renders the
 * per-row actions.
 *
 * Expects:
 *   $basePath       (string)
 *   $reservations   (array)  from ReservationService::getStudentReservations
 *   $allCount       (int)
 *   $statusFilter   (string) '' | pending | confirmed | rejected | cancelled
 *   $statusCounts   (array)  map status => count for tabs
 *   $actions        (array)  map reservation_id => ['canCancel','canModify']
 */
$basePath     = $basePath ?? '';
$reservations = $reservations ?? [];
$allCount     = (int) ($allCount ?? 0);
$statusFilter = (string) ($statusFilter ?? '');
$statusCounts = $statusCounts ?? [];
$actions      = $actions ?? [];

require_once __DIR__ . '/../../../Modules/Reservations/Views/_reservation-helpers.php';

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
<div class="res-tabs" role="navigation" aria-label="Filter reservations by status" style="display:flex;flex-wrap:wrap;gap:var(--space-2);margin-bottom:var(--space-6);">
    <?php foreach ($tabs as $status => $label): ?>
        <a href="<?= esc($tabsUrl($status)) ?>"
           class="res-tabs__tab<?= $statusFilter === $status ? ' res-tabs__tab--active' : '' ?>"
           <?= $statusFilter === $status ? 'aria-current="page"' : '' ?>
           style="padding:var(--space-2) var(--space-4);border:1px solid var(--color-border);border-radius:var(--radius-md);background:<?= $statusFilter === $status ? 'var(--color-primary)' : 'var(--color-surface)' ?>;color:<?= $statusFilter === $status ? '#ffffff' : 'var(--color-heading)' ?>;text-decoration:none;font-size:var(--font-size-sm);font-weight:500;">
            <?= esc($label) ?>
            <span style="opacity:<?= $statusFilter === $status ? '0.9' : '0.7' ?>;"><?= (int) ($status === '' ? $allCount : ($statusCounts[$status] ?? 0)) ?></span>
        </a>
    <?php endforeach; ?>
</div>

<?php if ($reservations): ?>
    <!-- Desktop table -->
    <div class="table-container res-desktop">
        <table class="table">
            <thead>
                <tr>
                    <th scope="col">Room</th>
                    <th scope="col">Floor</th>
                    <th scope="col">Date</th>
                    <th scope="col">Time</th>
                    <th scope="col">Status</th>
                    <th scope="col"><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($reservations as $reservation): ?>
                    <?php
                    $rowActions = $actions[(int) $reservation['id']] ?? [];
                    $detailsUrl = $basePath . '/student/reservation-details.php?id=' . (int) $reservation['id'];
                    $canCancel  = (bool) ($rowActions['canCancel'] ?? false);
                    $canModify  = (bool) ($rowActions['canModify'] ?? false);
                    $cancelUrl  = $canCancel ? $basePath . '/student/reservation-cancel.php?id=' . (int) $reservation['id'] : null;
                    $modifyUrl  = $canModify ? $basePath . '/student/reservation-modify.php?id=' . (int) $reservation['id'] : null;
                    ?>
                    <tr>
                        <td>
                            <a href="<?= esc($detailsUrl) ?>" style="color:var(--color-primary);font-weight:600;text-decoration:none;"><?= esc((string) $reservation['room_name']) ?></a>
                            <p style="font-size:var(--font-size-xs);color:var(--color-muted);margin:0;"><?= esc((string) $reservation['floor_name']) ?></p>
                        </td>
                        <td><?= esc(formatLocalTime((string) $reservation['starts_at'], 'D, d M Y')) ?></td>
                        <td><?= esc(formatLocalTime((string) $reservation['starts_at'], 'H:i')) ?> – <?= esc(formatLocalTime((string) $reservation['ends_at'], 'H:i')) ?></td>
                        <td><span class="badge <?= esc(reservationStatusBadge((string) $reservation['status'])) ?>"><?= esc(reservationStatusLabel((string) $reservation['status'])) ?></span></td>
                        <td>
                            <?php require __DIR__ . '/../../../../app/Modules/Reservations/Views/reservation-actions-view.php'; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Mobile stacked cards -->
    <div class="res-mobile">
        <?php foreach ($reservations as $reservation): ?>
            <?php
            $rowActions = $actions[(int) $reservation['id']] ?? [];
            $canCancel  = (bool) ($rowActions['canCancel'] ?? false);
            $canModify  = (bool) ($rowActions['canModify'] ?? false);
            $detailsUrl = $basePath . '/student/reservation-details.php?id=' . (int) $reservation['id'];
            $cancelUrl  = $canCancel ? $basePath . '/student/reservation-cancel.php?id=' . (int) $reservation['id'] : null;
            $modifyUrl  = $canModify ? $basePath . '/student/reservation-modify.php?id=' . (int) $reservation['id'] : null;
            ?>
            <article class="res-card" style="background:var(--color-surface);border:1px solid var(--color-border);border-radius:var(--radius-lg);padding:var(--space-4);box-shadow:var(--shadow-xs);margin-bottom:var(--space-3);">
                <div class="res-card__top" style="display:flex;align-items:flex-start;justify-content:space-between;gap:var(--space-2);margin-bottom:var(--space-2);">
                    <a class="res-card__room" href="<?= esc($detailsUrl) ?>" style="font-size:var(--font-size-md);font-weight:600;color:var(--color-primary);text-decoration:none;"><?= esc((string) $reservation['room_name']) ?></a>
                    <span class="badge <?= esc(reservationStatusBadge((string) $reservation['status'])) ?>"><?= esc(reservationStatusLabel((string) $reservation['status'])) ?></span>
                </div>
                <div class="res-card__meta" style="display:flex;flex-wrap:wrap;gap:var(--space-3);font-size:var(--font-size-xs);color:var(--color-muted);margin-bottom:var(--space-3);">
                    <span>
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="vertical-align:-1px;"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/></svg>
                        <?= esc(formatLocalTime((string) $reservation['starts_at'], 'D, d M Y')) ?>
                    </span>
                    <span>
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="vertical-align:-1px;"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                        <?= esc(formatLocalTime((string) $reservation['starts_at'], 'H:i')) ?> – <?= esc(formatLocalTime((string) $reservation['ends_at'], 'H:i')) ?>
                    </span>
                    <span><?= esc((string) $reservation['floor_name']) ?></span>
                </div>
                <div class="res-card__actions">
                    <?php require __DIR__ . '/../../../../app/Modules/Reservations/Views/reservation-actions-view.php'; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <div class="empty-state" style="padding:var(--space-8) 0;">
        <div class="empty-state__icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>
            </svg>
        </div>
        <?php if ($statusFilter !== ''): ?>
            <h2 class="empty-state__title">No <?= esc(strtolower(reservationStatusLabel($statusFilter))) ?> reservations</h2>
            <p class="empty-state__description">Nothing with this status right now. Try the All tab to see your complete history.</p>
            <a href="<?= esc($tabsUrl('')) ?>" class="btn btn--primary">Show all reservations</a>
        <?php else: ?>
            <h2 class="empty-state__title">No reservations yet</h2>
            <p class="empty-state__description">You haven't requested a room yet. Find a study space and submit your first booking — requests are reviewed by an administrator before they are confirmed.</p>
            <a href="<?= esc($basePath) ?>/student/rooms.php" class="btn btn--primary">Find a room</a>
        <?php endif; ?>
    </div>
<?php endif; ?>

<style>
    .sr-only {
        position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px;
        overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0;
    }
    .res-desktop { display: block; }
    .res-mobile { display: none; }
    @media (max-width: 575px) {
        .res-desktop { display: none; }
        .res-mobile { display: block; }
    }
</style>
