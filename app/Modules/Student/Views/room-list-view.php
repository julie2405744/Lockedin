<?php
/**
 * app/Modules/Student/Views/room-list-view.php
 * Member 4 — Find a Room presentation.
 *
 * Expects:
 *   $basePath       (string)
 *   $rooms          (array)  from RoomService::searchAvailableRooms
 *   $filters        (array)  category, min_capacity, date, start_time,
 *                           end_time, facility_ids
 *   $hasTimeWindow  (bool)
 *   $allFacilities  (array)  facility rows ['id','name','description']
 *   $selectedFacilityIds (array) flipped facility_id => true
 */
$basePath             = $basePath ?? '';
$rooms                = $rooms ?? [];
$filters              = $filters ?? [];
$hasTimeWindow        = (bool) ($hasTimeWindow ?? false);
$allFacilities        = $allFacilities ?? [];
$selectedFacilityIds  = $selectedFacilityIds ?? [];

$resultCount = count($rooms);

$category = (string) ($filters['category'] ?? '');
$minCapacity = $filters['min_capacity'] ?? '';
$date = (string) ($filters['date'] ?? '');
$startTime = (string) ($filters['start_time'] ?? '');
$endTime = (string) ($filters['end_time'] ?? '');

$categoryOptions = [
    'individual_study' => 'Individual Study',
    'group_study'      => 'Group Study',
    'lounge'           => 'Lounge',
];

/* ── Build remove-filter URLs ───────────────────────────────────── */
$buildQuery = static function (array $extra = []) use ($filters): array {
    $merged = array_merge($filters, $extra);
    return array_filter($merged, static function ($v) {
        if (is_array($v)) { return $v !== []; }
        return $v !== '' && $v !== null;
    });
};
$chipRemove = static function (string $key) use ($buildQuery): string {
    $unset = $buildQuery();
    unset($unset[$key]);
    return http_build_query($unset);
};

/* ── Active filter chips ────────────────────────────────────────── */
$activeChips = [];
if ($category !== '') {
    $activeChips[] = ['label' => 'Category: ' . (string) ($categoryOptions[$category] ?? $category), 'remove' => $chipRemove('category')];
}
if ($minCapacity !== '' && $minCapacity !== null) {
    $activeChips[] = ['label' => 'Capacity: ' . (int) $minCapacity . '+ seats', 'remove' => $chipRemove('min_capacity')];
}
if ($hasTimeWindow) {
    $unset = $buildQuery();
    unset($unset['date'], $unset['start_time'], $unset['end_time']);
    $activeChips[] = ['label' => "$date $startTime – $endTime", 'remove' => http_build_query($unset)];
}
foreach ($filters['facility_ids'] ?? [] as $fid) {
    $facility = null;
    foreach ($allFacilities as $f) {
        if ((int) $f['id'] === (int) $fid) { $facility = $f; break; }
    }
    $activeChips[] = ['label' => 'Facility: ' . (string) ($facility['name'] ?? $fid), 'remove' => $chipRemove('facility_ids')];
}
?>
<div class="page-header__actions" style="margin-top:var(--space-4);">
    <a class="btn btn--ghost" href="<?= esc($basePath) ?>/student/rooms.php">Clear filters</a>
</div>

<?php if ($activeChips): ?>
    <div class="filter-chips" style="display:flex;flex-wrap:wrap;gap:var(--space-2);margin-bottom:var(--space-4);">
        <span class="form-hint">Active filters:</span>
        <?php foreach ($activeChips as $chip): ?>
            <a href="<?= esc($basePath) ?>/student/rooms.php?<?= esc($chip['remove']) ?>"
               class="chip chip--removable" style="display:inline-flex;align-items:center;gap:var(--space-1);background:var(--color-neutral-bg);border:1px solid var(--color-border);border-radius:var(--radius-full);padding:2px var(--space-3);font-size:var(--font-size-xs);color:var(--color-heading);text-decoration:none;">
                <?= esc($chip['label']) ?>
                <span style="margin-left:var(--space-1);">✕</span>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<form id="room-filter-form" class="filter-bar" method="GET" action="<?= esc($basePath) ?>/student/rooms.php">
    <div class="filter-bar__inner">
        <div class="filter-bar__field">
            <label class="form-label" for="filter-date">Date</label>
            <input type="date" id="filter-date" name="date" class="form-control" value="<?= esc($date) ?>">
        </div>
        <div class="filter-bar__field">
            <label class="form-label" for="filter-start">Start</label>
            <input type="time" id="filter-start" name="start_time" class="form-control" value="<?= esc($startTime) ?>">
        </div>
        <div class="filter-bar__field">
            <label class="form-label" for="filter-end">End</label>
            <input type="time" id="filter-end" name="end_time" class="form-control" value="<?= esc($endTime) ?>">
        </div>
        <div class="filter-bar__field">
            <label class="form-label" for="filter-category">Category</label>
            <select id="filter-category" name="category" class="form-control">
                <option value="">Any category</option>
                <?php foreach ($categoryOptions as $value => $label): ?>
                    <option value="<?= esc($value) ?>" <?= $category === $value ? 'selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filter-bar__field">
            <label class="form-label" for="filter-capacity">Min capacity</label>
            <input type="number" id="filter-capacity" name="min_capacity" class="form-control" min="1" value="<?= esc((string) $minCapacity) ?>">
        </div>
        <div class="filter-bar__field" style="min-width:200px;">
            <label class="form-label">Facilities</label>
            <div class="filter-facilities" style="display:flex;flex-wrap:wrap;gap:var(--space-2);padding-top:var(--space-2);">
                <?php foreach ($allFacilities as $facility): ?>
                    <label style="display:flex;align-items:center;gap:var(--space-1);font-size:var(--font-size-xs);cursor:pointer;background:<?= isset($selectedFacilityIds[(int) $facility['id']]) ? 'var(--color-primary-soft)' : 'transparent' ?>;border:1px solid <?= isset($selectedFacilityIds[(int) $facility['id']]) ? 'var(--color-primary)' : 'var(--color-border)' ?>;border-radius:var(--radius-full);padding:2px var(--space-3);">
                        <input type="checkbox" name="facility_ids[]" value="<?= (int) $facility['id'] ?>" <?= isset($selectedFacilityIds[(int) $facility['id']]) ? 'checked' : '' ?> style="margin:0;width:14px;height:14px;">
                        <?= esc((string) $facility['name']) ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="filter-bar__actions">
            <button type="submit" class="btn btn--primary">Search</button>
            <a href="<?= esc($basePath) ?>/student/rooms.php" class="btn btn--ghost">Reset</a>
        </div>
    </div>
</form>

<?php if ($hasTimeWindow): ?>
    <div class="alert alert--info" role="status" style="margin-top:var(--space-4);">
        <svg class="alert__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
             stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>
        </svg>
        <div class="alert__body">
            <p><?= esc('These rooms look available for your selected time. Availability is revalidated by the server when you submit a booking — a room may no longer be free by then.') ?></p>
        </div>
    </div>
<?php endif; ?>

<div class="room-grid" style="display:grid;gap:var(--space-6);grid-template-columns:repeat(3, minmax(0, 1fr));margin-top:var(--space-4);">
    <?php if ($resultCount): ?>
        <p class="form-hint" style="grid-column:1/-1; margin-bottom:var(--space-2);"><?= $resultCount ?> room<?= $resultCount !== 1 ? 's' : '' ?> match<?= $resultCount !== 1 ? '' : 'es' ?> your search.</p>
        <?php foreach ($rooms as $room): ?>
            <?php
            $facilityNames = [];
            foreach ($room['facilities'] ?? [] as $facility) {
                $facilityNames[] = is_array($facility) ? (string) ($facility['name'] ?? '') : (string) $facility;
            }
            $more = count($facilityNames) > 3;
            $shown = array_slice($facilityNames, 0, 3);
            ?>
            <div class="card">
                <div class="card__img-wrap">
                    <?php if (!empty($room['image_path'])): ?>
                        <img src="<?= esc((string) $room['image_path']) ?>" alt="<?= esc((string) $room['name']) ?>">
                    <?php else: ?>
                        <div class="card__img-placeholder" aria-hidden="true">
                            <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M3 21h18M5 21V7l7-4 7 4v14M9 9h.01M15 9h.01M9 13h.01M15 13h.01M9 17h.01M15 17h.01"/>
                            </svg>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="card__body">
                    <span class="badge badge--active" style="font-size:var(--font-size-xs);"><?= esc(roomCategoryLabel((string) ($room['category'] ?? ''))) ?></span>
                    <h2 class="card__title" style="font-size:var(--font-size-md);margin:var(--space-2) 0 var(--space-1) 0;">
                        <a href="<?= esc($basePath) ?>/student/room-details.php?id=<?= (int) $room['id'] ?>" style="color:inherit;text-decoration:none;"><?= esc((string) $room['name']) ?></a>
                    </h2>
                    <div class="card__meta">
                        <span class="card__meta-item">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="vertical-align:-1px;"><path d="M3 21h18M5 21V7l7-4 7 4v14M9 9h.01M15 9h.01M9 13h.01M15 13h.01M9 17h.01M15 17h.01"/></svg>
                            <?= esc((string) ($room['floor_name'] ?? '')) ?>
                        </span>
                        <span class="card__meta-item">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="vertical-align:-1px;"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                            <?= esc((string) $room['capacity']) ?> seats
                        </span>
                    </div>
                    <?php if ($shown): ?>
                        <p class="form-hint" style="margin:var(--space-2) 0 0 0; line-height:1.5;">
                            <?php foreach ($shown as $i => $fname): ?><?= esc($fname) ?><?= $i < count($shown) - 1 ? ', ' : '' ?><?php endforeach; ?><?= $more ? ' +' . (count($facilityNames) - 3) . ' more' : '' ?>
                        </p>
                    <?php endif; ?>
                </div>
                <div class="card__footer">
                    <a href="<?= esc($basePath) ?>/student/room-details.php?id=<?= (int) $room['id'] ?>" class="btn btn--primary btn--sm" style="flex:1;">View details</a>
                </div>
            </div>
        <?php endforeach; ?>
    <?php else: ?>
        <div class="empty-state" style="grid-column:1/-1; padding:var(--space-10) 0;">
            <div class="empty-state__icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                </svg>
            </div>
            <h2 class="empty-state__title">No rooms match your search</h2>
            <p class="empty-state__description">
                Try adjusting the date, time, capacity, or facilities. Availability is revalidated by the server when you book.
            </p>
            <a href="<?= esc($basePath) ?>/student/rooms.php" class="btn btn--primary">Clear filters</a>
        </div>
    <?php endif; ?>
</div>

<?php if ($resultCount && $hasTimeWindow): ?>
    <p class="form-hint" style="margin-top:var(--space-4); text-align:center;">
        Times shown in Africa/Cairo local time. A booking must fit inside one operating interval on the day you choose.
    </p>
<?php endif; ?>

<style>
    .room-grid { display: grid; gap: var(--space-6); grid-template-columns: repeat(3, minmax(0, 1fr)); }
    @media (max-width: 991px) { .room-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (max-width: 575px) { .room-grid { grid-template-columns: 1fr; } }
</style>
