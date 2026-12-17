<?php
/**
 * app/Modules/Student/Views/dashboard-view.php
 * Editorial Bento Student Dashboard — 100% real data, zero backend changes.
 *
 * Expects:
 *   $basePath  (string)
 *   $userName  (string)
 *   $stats     (array) ['upcoming' => int, 'pending' => int, 'availableRooms' => int]
 *   $upcoming  (array) upcoming reservation rows: id, room_name, floor_name,
 *                      starts_at (UTC), ends_at (UTC), status
 */

$basePath = $basePath ?? '';
$userName = $userName ?? '';
$stats    = $stats ?? ['upcoming' => 0, 'pending' => 0, 'availableRooms' => 0];
$upcoming = $upcoming ?? [];

$firstName = trim(explode(' ', trim($userName))[0] ?? '') ?: 'Student';
?>

<!-- ── Obsidian Welcome Command Banner ─────────────────────────── -->
<section class="student-hero" aria-label="Student welcome">
    <div class="student-hero__copy">
        <span class="student-hero__eyebrow">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                <circle cx="12" cy="12" r="9"/><path d="m9 12 2 2 4-4"/>
            </svg>
            Student Study Workspace
        </span>
        <h2 class="student-hero__title">Ready to lock in, <?= esc($firstName) ?>?</h2>
        <p class="student-hero__sub">
            Discover quiet study booths, group collaboration rooms, and lounges across campus — reserve your spot in under a minute.
        </p>
    </div>
    <div class="student-hero__actions">
        <a href="<?= esc($basePath) ?>/student/rooms.php" class="student-hero__cta-primary">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"
                 stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>
            </svg>
            Book a Study Room
        </a>
        <a href="<?= esc($basePath) ?>/student/reservations.php" class="student-hero__cta-secondary">
            My Reservations
        </a>
    </div>
</section>

<!-- ── Bento KPI Strip ─────────────────────────────────────────── -->
<div class="bento-stats">
    <a href="<?= esc($basePath) ?>/student/reservations.php?status=confirmed" class="bento-stat">
        <div class="bento-stat__icon bento-stat__icon--emerald" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><path d="m9 14 2 2 4-4"/>
            </svg>
        </div>
        <div>
            <div class="bento-stat__value"><?= (int) ($stats['upcoming'] ?? 0) ?></div>
            <div class="bento-stat__label">Upcoming Bookings</div>
        </div>
    </a>

    <a href="<?= esc($basePath) ?>/student/reservations.php?status=pending" class="bento-stat">
        <div class="bento-stat__icon bento-stat__icon--amber" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>
            </svg>
        </div>
        <div>
            <div class="bento-stat__value"><?= (int) ($stats['pending'] ?? 0) ?></div>
            <div class="bento-stat__label">Pending Approval</div>
        </div>
    </a>

    <a href="<?= esc($basePath) ?>/student/rooms.php" class="bento-stat">
        <div class="bento-stat__icon bento-stat__icon--indigo" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M3 21h18M5 21V7l7-4 7 4v14M9 9h.01M15 9h.01M9 13h.01M15 13h.01"/>
            </svg>
        </div>
        <div>
            <div class="bento-stat__value"><?= (int) ($stats['availableRooms'] ?? 0) ?></div>
            <div class="bento-stat__label">Active Study Rooms</div>
        </div>
    </a>
</div>

<!-- ── 2-Column Bento Main Workspace ───────────────────────────── -->
<div class="dashboard-bento">

    <!-- Left: Upcoming Reservation Ticket Cards -->
    <section class="panel" aria-label="Upcoming reservations">
        <div class="panel__header">
            <h2 class="panel__title">Your Upcoming Schedule</h2>
            <a href="<?= esc($basePath) ?>/student/reservations.php" class="btn btn--ghost btn--sm">View all &rarr;</a>
        </div>
        <div class="panel__body">
            <?php if ($upcoming): ?>
                <div class="ticket-list">
                    <?php foreach ($upcoming as $item): ?>
                        <?php
                        $resId       = (int) $item['id'];
                        $detailsUrl  = $basePath . '/student/reservation-details.php?id=' . $resId;
                        $monthLabel  = formatLocalTime((string) $item['starts_at'], 'M');
                        $dayLabel    = formatLocalTime((string) $item['starts_at'], 'd');
                        $dowLabel    = formatLocalTime((string) $item['starts_at'], 'D');
                        $fullDate    = formatLocalTime((string) $item['starts_at'], 'D, d M Y');
                        $timeRange   = formatLocalTime((string) $item['starts_at'], 'H:i') . ' – ' . formatLocalTime((string) $item['ends_at'], 'H:i');
                        $statusBadge = reservationStatusBadge((string) $item['status']);
                        $statusLabel = reservationStatusLabel((string) $item['status']);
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
                                        <?= esc((string) $item['room_name']) ?>
                                    </a>
                                    <span class="badge <?= esc($statusBadge) ?>"><?= esc($statusLabel) ?></span>
                                </div>
                                <div class="ticket-card__meta">
                                    <span class="ticket-card__time-pill"><?= esc($timeRange) ?></span>
                                    <span class="ticket-card__meta-item"><?= esc((string) $item['floor_name']) ?></span>
                                </div>
                            </div>

                            <div class="ticket-card__actions">
                                <button type="button"
                                        class="btn btn--secondary btn--sm"
                                        data-res-preview
                                        data-res-id="<?= $resId ?>"
                                        data-res-room="<?= esc((string) $item['room_name']) ?>"
                                        data-res-floor="<?= esc((string) $item['floor_name']) ?>"
                                        data-res-date="<?= esc($fullDate) ?>"
                                        data-res-time="<?= esc($timeRange) ?>"
                                        data-res-status-label="<?= esc($statusLabel) ?>"
                                        data-res-status-badge="<?= esc($statusBadge) ?>"
                                        data-res-details-url="<?= esc($detailsUrl) ?>">
                                    Quick View
                                </button>
                                <a href="<?= esc($detailsUrl) ?>" class="btn btn--primary btn--sm">Details</a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <div class="empty-state__icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>
                        </svg>
                    </div>
                    <h3 class="empty-state__title">No upcoming bookings yet</h3>
                    <p class="empty-state__description">
                        Ready for your next study session? Browse available rooms and submit a request in seconds.
                    </p>
                    <a href="<?= esc($basePath) ?>/student/rooms.php" class="btn btn--primary">Browse Study Rooms &rarr;</a>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Right: Quick Space Finder + 3-Step Guide -->
    <div class="dashboard-bento__side">
        <section class="panel" aria-label="Quick room categories">
            <div class="panel__header">
                <h2 class="panel__title">Jump Straight to a Space</h2>
            </div>
            <div class="panel__body">
                <div class="shortcut-list">
                    <a href="<?= esc($basePath) ?>/student/rooms.php?category=individual_study" class="shortcut-tile">
                        <div class="shortcut-tile__left">
                            <span class="shortcut-tile__dot shortcut-tile__dot--solo" aria-hidden="true">S</span>
                            <div>
                                <div class="shortcut-tile__title">Individual Study</div>
                                <div class="shortcut-tile__sub">Quiet focus rooms for solo work</div>
                            </div>
                        </div>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                    <a href="<?= esc($basePath) ?>/student/rooms.php?category=group_study" class="shortcut-tile">
                        <div class="shortcut-tile__left">
                            <span class="shortcut-tile__dot shortcut-tile__dot--group" aria-hidden="true">G</span>
                            <div>
                                <div class="shortcut-tile__title">Group Collaboration</div>
                                <div class="shortcut-tile__sub">Team spaces with screens &amp; boards</div>
                            </div>
                        </div>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                    <a href="<?= esc($basePath) ?>/student/rooms.php?category=lounge" class="shortcut-tile">
                        <div class="shortcut-tile__left">
                            <span class="shortcut-tile__dot shortcut-tile__dot--lounge" aria-hidden="true">L</span>
                            <div>
                                <div class="shortcut-tile__title">Study Lounge</div>
                                <div class="shortcut-tile__sub">Relaxed spaces for reading &amp; prep</div>
                            </div>
                        </div>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                </div>
            </div>
        </section>

        <section class="panel" aria-label="How booking works">
            <div class="panel__header">
                <h2 class="panel__title">How Booking Works</h2>
            </div>
            <div class="panel__body">
                <div class="journey-list">
                    <div class="journey-item">
                        <span class="journey-item__num">1</span>
                        <div>
                            <div class="journey-item__title">Pick a room &amp; time</div>
                            <p class="journey-item__desc">Filter by date, time, capacity, and facilities.</p>
                        </div>
                    </div>
                    <div class="journey-item">
                        <span class="journey-item__num">2</span>
                        <div>
                            <div class="journey-item__title">Submit your request</div>
                            <p class="journey-item__desc">New requests start as Pending until reviewed.</p>
                        </div>
                    </div>
                    <div class="journey-item">
                        <span class="journey-item__num">3</span>
                        <div>
                            <div class="journey-item__title">Track, modify, or cancel</div>
                            <p class="journey-item__desc">Manage everything anytime from My Reservations.</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>

</div>
