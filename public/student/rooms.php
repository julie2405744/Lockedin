<?php
/**
 * public/student/rooms.php
 * "Find a Study Room" — room discovery — Member 4.
 *
 * Rooms come from RoomService::searchAvailableRooms() and the facility
 * catalog from RoomService::getAllFacilities(). No sample data, no SQL,
 * and no availability rules live in this file.
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/Csrf.php';
require_once __DIR__ . '/../../app/Core/helpers.php';

Auth::startSession();
Auth::requireStudent();

$currentUser = Auth::user();
$basePath = defined('BASE_PATH') ? BASE_PATH : '';
$pageStyles  = '<link rel="stylesheet" href="' . esc($basePath) . '/assets/css/student-pages.css">';
$pageScripts = '<script src="' . esc($basePath) . '/assets/js/room-filters.js" defer></script>';

require_once __DIR__ . '/../../app/Services/RoomService.php';

$roomService = new RoomService($pdo);

/* ── Read filters (GET) ─────────────────────────────────────────── */
$filters = [
    'date'         => trim((string) ($_GET['date'] ?? '')),
    'start_time'   => trim((string) ($_GET['start_time'] ?? '')),
    'end_time'     => trim((string) ($_GET['end_time'] ?? '')),
    'category'     => (string) ($_GET['category'] ?? ''),
    'min_capacity' => (string) ($_GET['min_capacity'] ?? ''),
    'facilities'   => isset($_GET['facilities']) && is_array($_GET['facilities'])
                        ? array_map('intval', $_GET['facilities'])
                        : [],
];

// Category must be one of the exact agreed values.
if (!in_array($filters['category'], ['individual_study', 'group_study', 'lounge'], true)) {
    $filters['category'] = '';
}

$minCapacity = ctype_digit($filters['min_capacity']) ? (int) $filters['min_capacity'] : 0;

/* ── Real rooms + facility catalog from RoomService ─────────────── */
$rooms      = $roomService->searchAvailableRooms($filters);
$facilities = $roomService->getAllFacilities();
$totalCount = count($roomService->getActiveRooms());

/* ── Active filter chips with remove-one links ──────────────────── */
$chipBase = array_filter([
    'date'         => $filters['date'],
    'start_time'   => $filters['start_time'],
    'end_time'     => $filters['end_time'],
    'category'     => $filters['category'],
    'min_capacity' => $minCapacity > 0 ? (string) $minCapacity : '',
], static fn($v) => $v !== null && $v !== '');

$activeFilters = [];
$buildRemoveUrl = static function (string $withoutKey) use ($chipBase, $basePath): string {
    $query = array_filter([
        'date'         => $chipBase['date'] ?? '',
        'start_time'   => $chipBase['start_time'] ?? '',
        'end_time'     => $chipBase['end_time'] ?? '',
        'category'     => $chipBase['category'] ?? '',
        'min_capacity' => $chipBase['min_capacity'] ?? '',
    ], static fn($v) => $v !== '');
    unset($query[$withoutKey]);
    $qs = http_build_query($query);
    return $basePath . '/student/rooms.php' . ($qs !== '' ? '?' . $qs : '');
};

$removeAllUrl = $buildRemoveUrl('__none__');
if (isset($chipBase['date'])) {
    $label = 'Date: ' . formatLocalTime($chipBase['date'] . ' 00:00:00', 'D, d M Y');
    $activeFilters[] = ['label' => $label, 'removeUrl' => $buildRemoveUrl('date')];
}
if (isset($chipBase['start_time']) || isset($chipBase['end_time'])) {
    $from = isset($chipBase['start_time']) ? $chipBase['start_time'] : '—';
    $to   = isset($chipBase['end_time']) ? $chipBase['end_time'] : '—';
    $label = (isset($chipBase['start_time']) ? 'Time: ' : '') . $from . '–' . $to;
    $activeFilters[] = [
        'label' => $label,
        'removeUrl' => isset($chipBase['start_time']) ? $buildRemoveUrl('start_time') : $buildRemoveUrl('end_time'),
    ];
}
if (isset($chipBase['category'])) {
    $activeFilters[] = [
        'label' => 'Category: ' . roomCategoryLabel($chipBase['category']),
        'removeUrl' => $buildRemoveUrl('category'),
    ];
}
if (isset($chipBase['min_capacity'])) {
    $activeFilters[] = [
        'label' => 'Min capacity: ' . $chipBase['min_capacity'],
        'removeUrl' => $buildRemoveUrl('min_capacity'),
    ];
}
foreach ($filters['facilities'] as $facilityId) {
    $facilityName = '';
    foreach ($facilities as $facility) {
        if ((int) $facility['id'] === $facilityId) {
            $facilityName = (string) $facility['name'];
            break;
        }
    }
    $remove = array_values(array_diff($filters['facilities'], [$facilityId]));
    $query = array_filter([
        'date'         => $chipBase['date'] ?? '',
        'start_time'   => $chipBase['start_time'] ?? '',
        'end_time'     => $chipBase['end_time'] ?? '',
        'category'     => $chipBase['category'] ?? '',
        'min_capacity' => $chipBase['min_capacity'] ?? '',
        'facilities'   => $remove,
    ], static fn($v) => $v !== '' && $v !== []);
    $activeFilters[] = [
        'label' => 'Facility: ' . $facilityName,
        'removeUrl' => $basePath . '/student/rooms.php' . ($query ? '?' . http_build_query($query) : ''),
    ];
}

/* ── Render ─────────────────────────────────────────────────────── */
$resultCount = count($rooms);
$pageTitle    = 'Find a Study Room';
$pageSubtitle = 'Discover rooms based on your preferred time, capacity, category, and facilities.';

ob_start();
require __DIR__ . '/../../app/Modules/Student/Views/room-list-view.php';
$content = ob_get_clean();

require __DIR__ . '/../../app/Views/layouts/app-layout.php';
