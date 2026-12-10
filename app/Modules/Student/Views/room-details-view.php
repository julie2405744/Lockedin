<?php
/**
 * app/Modules/Student/Views/room-details-view.php
 * Member 4 — room details presentation.
 *
 * Renders room info (image placeholder, facts, description, facilities,
 * operating hours). The booking controls are injected by the handler via
 * Member 3's booking-form-view — never duplicated here.
 *
 * Expects:
 *   $basePath (string)
 *   $room     (array)  from RoomService::getRoomDetails: id, name, category,
 *                    floor_name, capacity, description, facilities[], hours[]
 *   $notice   (string|null) availability caveat shown under the image
 */
$basePath = $basePath ?? '';
$room     = $room ?? [];
$notice   = $notice ?? null;

$facilityNames = [];
foreach ($room['facilities'] ?? [] as $facility) {
    $facilityNames[] = is_array($facility) ? (string) ($facility['name'] ?? '') : (string) $facility;
}

$daysOfWeek = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
$hoursByDay = [];
foreach ($room['hours'] ?? [] as $interval) {
    $hoursByDay[(int) $interval['day_of_week']][] = $interval['opens_at'] . ' – ' . $interval['closes_at'];
}
?>
<div class="room-top" style="display:grid;gap:var(--space-6);grid-template-columns:minmax(0, 3fr) minmax(0, 2fr);margin-bottom:var(--space-6);">
    <div>
        <div class="room-details__img" style="aspect-ratio:16/9;border:1px solid var(--color-border);border-radius:var(--radius-lg);overflow:hidden;background:var(--color-neutral-bg);margin-bottom:var(--space-2);">
            <?php if (!empty($room['image_path'])): ?>
                <img src="<?= esc((string) $room['image_path']) ?>" alt="<?= esc((string) $room['name']) ?>" style="width:100%;height:100%;object-fit:cover;display:block;">
            <?php else: ?>
                <div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;color:var(--color-muted);font-size:40px;">
                    <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M3 21h18M5 21V7l7-4 7 4v14M9 9h.01M15 9h.01M9 13h.01M15 13h.01M9 17h.01M15 17h.01"/>
                    </svg>
                </div>
            <?php endif; ?>
        </div>
        <p style="font-size:var(--font-size-xs);color:var(--color-muted);margin-top:var(--space-1);">
            Room photos are added by the faculty. All rooms are reserved as one whole unit.
        </p>
        <?php if ($notice): ?>
            <div class="alert alert--info" role="status" style="margin-top:var(--space-4);">
                <svg class="alert__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                     stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>
                </svg>
                <div class="alert__body"><p><?= esc($notice) ?></p></div>
            </div>
        <?php endif; ?>
    </div>
    <div>
        <span class="badge badge--active"><?= esc(roomCategoryLabel((string) ($room['category'] ?? ''))) ?></span>
        <h1 style="font-size:var(--font-size-2xl);color:var(--color-heading);margin:var(--space-2) 0 0 0;"><?= esc((string) $room['name']) ?></h1>

        <div class="room-facts" style="display:grid;grid-template-columns:repeat(2, minmax(0, 1fr));gap:var(--space-4);margin:var(--space-4) 0;">
            <div class="room-fact">
                <p class="room-fact__label" style="font-size:var(--font-size-xs);color:var(--color-muted);margin:0;">Floor</p>
                <p class="room-fact__value" style="margin:0;font-weight:600;"><?= esc((string) ($room['floor_name'] ?? '')) ?></p>
            </div>
            <div class="room-fact">
                <p class="room-fact__label" style="font-size:var(--font-size-xs);color:var(--color-muted);margin:0;">Capacity</p>
                <p class="room-fact__value" style="margin:0;font-weight:600;"><?= esc((string) $room['capacity']) ?> seats</p>
            </div>
            <div class="room-fact">
                <p class="room-fact__label" style="font-size:var(--font-size-xs);color:var(--color-muted);margin:0;">Status</p>
                <p class="room-fact__value" style="margin:0;font-weight:600;"><?= esc(ucfirst((string) ($room['status'] ?? 'active'))) ?></p>
            </div>
        </div>

        <p style="color:var(--color-text);margin-bottom:var(--space-4);white-space:pre-wrap;"><?= esc((string) ($room['description'] ?? '')) ?></p>

        <?php if ($facilityNames): ?>
            <p class="room-card__facilities-label" style="font-size:var(--font-size-xs);color:var(--color-muted);font-weight:600;margin:0 0 var(--space-2) 0;">Facilities</p>
            <div class="room-card__chips" style="display:flex;flex-wrap:wrap;gap:var(--space-2);margin-bottom:var(--space-4);">
                <?php foreach ($facilityNames as $facilityName): ?>
                    <span class="room-chip" style="background:var(--color-neutral-bg);border:1px solid var(--color-border);border-radius:var(--radius-full);padding:2px var(--space-3);font-size:var(--font-size-xs);color:var(--color-heading);"><?= esc($facilityName) ?></span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="panel" style="margin-bottom:var(--space-6);">
    <div class="panel__header">
        <h2 class="panel__title">Weekly operating hours</h2>
        <p class="form-hint">Shown in Africa/Cairo local time. A booking must fit inside one interval on the day you choose.</p>
    </div>
    <div class="panel__body">
        <?php if (empty($room['hours'])): ?>
            <div class="empty-state" style="padding:var(--space-6) 0; text-align:left;">
                <div class="empty-state__icon" style="width:40px;height:40px;margin:0 0 var(--space-3) 0;">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>
                    </svg>
                </div>
                <h2 class="empty-state__title" style="font-size:var(--font-size-md);margin:0 0 var(--space-2) 0;">No operating hours published yet</h2>
                <p class="empty-state__description" style="margin:0;">This room has not been scheduled. Booking opens once the faculty publishes its operating hours.</p>
            </div>
        <?php else: ?>
            <table class="hours-table" style="width:100%;border-collapse:collapse;font-size:var(--font-size-sm);">
                <thead>
                    <tr><th scope="col" style="text-align:left;padding:var(--space-2) var(--space-4);color:var(--color-muted);font-size:var(--font-size-xs);font-weight:600;text-transform:uppercase;">Day</th><th scope="col" style="text-align:left;padding:var(--space-2) var(--space-4);color:var(--color-muted);font-size:var(--font-size-xs);font-weight:600;text-transform:uppercase;">Open</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($daysOfWeek as $index => $dayName): ?>
                        <tr style="border-bottom:1px solid var(--color-border);">
                            <td style="padding:var(--space-2) var(--space-4);"><?= esc($dayName) ?></td>
                            <?php if (isset($hoursByDay[$index])): ?>
                                <td style="padding:var(--space-2) var(--space-4);"><?= esc(implode(', ', $hoursByDay[$index])) ?></td>
                            <?php else: ?>
                                <td style="padding:var(--space-2) var(--space-4);color:var(--color-muted);">Closed</td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>
