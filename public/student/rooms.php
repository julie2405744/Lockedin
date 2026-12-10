<?php
/**
 * public/student/rooms.php
 * Find a Study Room — Member 4 backend.
 *
 * Calls RoomService::searchAvailableRooms() for discovery. Results are an
 * indication only ("looks available"): ReservationService revalidates before
 * any booking is created. Never writes to reservation tables.
 *
 * GET filters: date, start_time, end_time, category, min_capacity,
 * facility_ids[] (repeatable).
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Services/RoomService.php';
require_once __DIR__ . '/../../app/Repositories/RoomRepository.php';

Auth::startSession();
Auth::requireStudent();

$currentUser = Auth::user();

$basePath = defined('BASE_PATH') ? BASE_PATH : '';
$pageStyles = '<link rel="stylesheet" href="' . esc($basePath) . '/assets/css/student-pages.css">';

$roomRepo = new RoomRepository($pdo);
$service  = new RoomService($roomRepo);

/* ── Read & sanitise filters ─────────────────────────────────────── */
$filters = [];
if (isset($_GET['category']) && $_GET['category'] !== '') {
    $filters['category'] = (string) $_GET['category'];
}
if (isset($_GET['min_capacity']) && $_GET['min_capacity'] !== '') {
    $filters['min_capacity'] = (int) $_GET['min_capacity'];
}
if (isset($_GET['date']) && $_GET['date'] !== '') {
    $filters['date'] = (string) $_GET['date'];
}
if (isset($_GET['start_time']) && $_GET['start_time'] !== '') {
    $filters['start_time'] = (string) $_GET['start_time'];
}
if (isset($_GET['end_time']) && $_GET['end_time'] !== '') {
    $filters['end_time'] = (string) $_GET['end_time'];
}

$facilityIds = [];
if (isset($_GET['facility_ids']) && is_array($_GET['facility_ids'])) {
    foreach ($_GET['facility_ids'] as $fid) {
        if ($fid !== '' && $fid !== null) {
            $facilityIds[] = (int) $fid;
        }
    }
}
if ($facilityIds !== []) {
    $filters['facility_ids'] = $facilityIds;
}

$hasTimeWindow = $filters['date'] !== '' && $filters['start_time'] !== '' && $filters['end_time'] !== '';

$rooms = $service->searchAvailableRooms($filters);

/* ── Facility labels for the filter checkboxes ───────────────────── */
$allFacilities = $roomRepo->findAllFacilities();
$selectedFacilityIds = array_flip($facilityIds);

$pageTitle    = 'Find a Study Room';
$pageSubtitle = 'Search by date, time, category, capacity, and facilities. Availability shown here is an indication — the server revalidates before any booking is created.';

ob_start();
require __DIR__ . '/../../app/Modules/Student/Views/room-list-view.php';
$content = ob_get_clean();

require __DIR__ . '/../../app/Views/layouts/app-layout.php';
