<?php
/**
 * app/Modules/Student/Views/room-list-view.php
 * Creative Architectural Room Cards + Studio Search Bar + Quick-Preview Modal.
 * Pure presentation — all filtering & availability come from RoomService.
 */

$basePath      = $basePath ?? '';
$rooms         = $rooms ?? [];
$facilities    = $facilities ?? [];
$filters       = $filters ?? [];
$activeFilters = $activeFilters ?? [];
$resultCount   = (int) ($resultCount ?? 0);
$totalCount    = (int) ($totalCount ?? 0);
?>
<form id="room-filter-form" method="get" action="<?= esc($basePath) ?>/student/rooms.php"
      aria-label="Search and filter study rooms">
    <div class="filter-panel">
        <div class="filter-panel__header">
            <span class="filter-panel__heading">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                     stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/>
                </svg>
                Find Your Ideal Study Space
            </span>
        </div>

        <div class="filter-panel__toggle-row">
            <span style="font-weight:700;color:var(--color-heading);font-size:var(--font-size-sm);">Search &amp; Filters</span>
            <button id="filter-toggle" type="button" class="btn btn--secondary btn--sm"
                    aria-expanded="true" aria-controls="filter-panel-body">
                Show / hide filters
            </button>
        </div>

        <div id="filter-panel-body" class="filter-panel__body" data-collapsed="false">
            <div class="filter-panel__grid">
                <div class="filter-panel__field">
                    <label class="form-label" for="filter-date">Date</label>
                    <input type="date" id="filter-date" name="date" class="form-control"
                           value="<?= esc((string) ($filters['date'] ?? '')) ?>">
                </div>

                <div class="filter-panel__field">
                    <label class="form-label" for="filter-start">Start time</label>
                    <input type="time" id="filter-start" name="start_time" class="form-control"
                           value="<?= esc((string) ($filters['start_time'] ?? '')) ?>">
                </div>

                <div class="filter-panel__field">
                    <label class="form-label" for="filter-end">End time</label>
                    <input type="time" id="filter-end" name="end_time" class="form-control"
                           value="<?= esc((string) ($filters['end_time'] ?? '')) ?>">
                </div>

                <div class="filter-panel__field">
                    <label class="form-label" for="filter-capacity">Minimum capacity</label>
                    <input type="number" id="filter-capacity" name="min_capacity" class="form-control"
                           min="1" value="<?= esc((string) ($filters['min_capacity'] ?? '')) ?>"
                           placeholder="Any">
                </div>

                <div class="filter-panel__field filter-panel__field--wide">
                    <label class="form-label" for="filter-category">Room category</label>
                    <select id="filter-category" name="category" class="form-control">
                        <option value="">All categories</option>
                        <option value="individual_study" <?= ($filters['category'] ?? '') === 'individual_study' ? 'selected' : '' ?>>Individual Study</option>
                        <option value="group_study"<?= ($filters['category'] ?? '') === 'group_study' ? ' selected' : '' ?>>Group Study</option>
                        <option value="lounge"<?= ($filters['category'] ?? '') === 'lounge' ? ' selected' : '' ?>>Lounge</option>
                    </select>
                </div>

                <fieldset class="filter-panel__field filter-panel__field--wide">
                    <legend class="form-label">Facilities</legend>
                    <div class="filter-panel__check-row">
                        <?php foreach ($facilities as $facility): ?>
                            <label class="filter-panel__check">
                                <input type="checkbox" name="facilities[]"
                                       value="<?= (int) $facility['id'] ?>"
                                       <?= in_array((int) $facility['id'], array_map('intval', $filters['facilities'] ?? []), true) ? 'checked' : '' ?>>
                                <?= esc($facility['name']) ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
            </div>

            <div class="filter-panel__actions">
                <button type="button" id="filter-reset" class="btn btn--ghost">Reset</button>
                <button type="submit" class="btn btn--primary" data-submit-state="Searching…">Search Rooms</button>
            </div>
        </div>
    </div>
</form>

<!-- Active filters + result count -->
<div class="results-info" role="status">
    <span class="results-info__count">
        <?= (int) $resultCount ?> of <?= (int) $totalCount ?> study <?= $resultCount === 1 ? 'room' : 'rooms' ?>
    </span>
    <?php if ($activeFilters): ?>
        <div class="results-info__chips">
            <?php foreach ($activeFilters as $chip): ?>
                <span class="filter-chip">
                    <?= esc($chip['label']) ?>
                    <a href="<?= esc($chip['removeUrl']) ?>" aria-label="Remove filter: <?= esc($chip['label']) ?>">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="2.2" stroke-linecap="round" aria-hidden="true">
                            <line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>
                        </svg>
                    </a>
                </span>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Availability notice -->
<div class="alert alert--info" role="status">
    <svg class="alert__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
         stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>
    </svg>
    <div class="alert__body">
        <p>Availability is verified live by the server when you submit a booking request. Click <strong>Quick View</strong> to inspect specs or <strong>Reserve</strong> to pick your slot.</p>
    </div>
</div>

<!-- Creative Room Cards Grid -->
<?php if ($rooms): ?>
    <div class="room-grid">
        <?php foreach ($rooms as $room): ?>
            <?php
            $detailUrl     = $basePath . '/student/room-details.php?id=' . (int) $room['id'];
            $categoryKey   = in_array($room['category'] ?? '', ['individual_study', 'group_study', 'lounge'], true)
                ? (string) $room['category']
                : 'individual_study';
            $categoryLabel = roomCategoryLabel((string) ($room['category'] ?? ''));
            $facilityNames = array_map('strval', $room['facilities'] ?? []);
            $visibleChips  = array_slice($facilityNames, 0, 3);
            $extraCount    = count($facilityNames) - count($visibleChips);
            $availability  = $room['availability_summary'] ?? null;
            $isFree        = $availability !== null && stripos((string) $availability, 'available') !== false;
            ?>
            <article class="room-card">
                <div class="room-card__visual room-card__visual--<?= esc($categoryKey) ?>">
                    <?php if (!empty($room['image_path'])): ?>
                        <img src="<?= esc((string) $room['image_path']) ?>" alt="">
                    <?php endif; ?>
                    <div class="room-card__visual-top">
                        <span class="room-card__cat-pill"><?= esc($categoryLabel) ?></span>
                        <span class="room-card__cap-pill">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/>
                            </svg>
                            <?= esc((string) $room['capacity']) ?> seats
                        </span>
                    </div>
                    <div class="room-card__visual-bottom">
                        <span class="room-card__floor-tag"><?= esc((string) $room['floor_name']) ?></span>
                    </div>
                </div>

                <div class="room-card__body">
                    <a href="<?= esc($detailUrl) ?>" class="room-card__title">
                        <h3><?= esc((string) $room['name']) ?></h3>
                    </a>

                    <?php if ($availability !== null): ?>
                        <p class="room-card__availability <?= $isFree ? 'room-card__availability--free' : 'room-card__availability--busy' ?>">
                            <?php if ($isFree): ?>
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                    <path d="M20 6 9 17l-5-5"/>
                                </svg>
                            <?php else: ?>
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                                    <circle cx="12" cy="12" r="10"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/>
                                </svg>
                            <?php endif; ?>
                            <?= esc((string) $availability) ?>
                        </p>
                    <?php endif; ?>

                    <?php if ($visibleChips): ?>
                        <div class="room-card__chips">
                            <?php foreach ($visibleChips as $facilityName): ?>
                                <span class="room-chip"><?= esc($facilityName) ?></span>
                            <?php endforeach; ?>
                            <?php if ($extraCount > 0): ?>
                                <span class="room-chip room-chip--more">+<?= (int) $extraCount ?> more</span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="room-card__footer">
                    <button type="button"
                            class="btn btn--secondary btn--sm"
                            data-room-preview
                            data-room-name="<?= esc((string) $room['name']) ?>"
                            data-room-category="<?= esc($categoryLabel) ?>"
                            data-room-floor="<?= esc((string) $room['floor_name']) ?>"
                            data-room-capacity="<?= esc((string) $room['capacity']) ?>"
                            data-room-availability="<?= esc((string) ($availability ?? '')) ?>"
                            data-room-free="<?= $isFree ? '1' : '0' ?>"
                            data-room-facilities="<?= esc(implode('|', $facilityNames)) ?>"
                            data-room-url="<?= esc($detailUrl) ?>">
                        Quick View
                    </button>
                    <a href="<?= esc($detailUrl) ?>" class="btn btn--primary btn--sm btn--block">
                        Reserve &rarr;
                    </a>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <div class="empty-state">
        <div class="empty-state__icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
            </svg>
        </div>
        <h2 class="empty-state__title">No rooms match your search</h2>
        <p class="empty-state__description">
            Try removing some filters, lowering the minimum capacity, or searching a different date and time.
        </p>
        <a href="<?= esc($basePath) ?>/student/rooms.php" class="btn btn--primary">Clear all filters</a>
    </div>
<?php endif; ?>
