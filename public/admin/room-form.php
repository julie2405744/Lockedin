<?php
/**
 * public/admin/room-form.php
 * Room create / edit form — Member 2 (frontend F2).
 *
 * GET  : show the form (?id=NN edits an existing room; needs >=1 floor).
 * POST : validate input, then create/update the room and sync its
 *        facilities in one transaction (all-or-nothing).
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/Csrf.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Services/RoomService.php';

Auth::startSession();
Auth::requireAdmin();

$roomService = new RoomService($pdo);
$repo        = new RoomRepository($pdo);
$basePath    = defined('BASE_PATH') ? BASE_PATH : '';
$pageStyles = '<link rel="stylesheet" href="' . esc($basePath) . '/assets/css/room-management.css">';

$errors  = [];
$old     = ['floor_id' => '', 'name' => '', 'category' => '', 'description' => '', 'capacity' => ''];
$editing = null;

/* Shared form data (needed in GET and on validation-round-trip). */
$floors     = $repo->findAllFloors();
$facilities = $repo->findAllFacilities();

/* Resolve the target room (edit mode). */
$requestedId = (int) ($_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($_POST['room_id'] ?? 0)
    : ($_GET['id'] ?? 0));

if ($requestedId > 0) {
    $editing = $repo->findRoomById($requestedId);

    if ($editing === null) {
        $_SESSION['rooms_flash'] = ['type' => 'danger', 'message' => 'That room does not exist or was removed.'];
        header('Location: ' . $basePath . '/admin/rooms.php');
        exit;
    }

    $old['floor_id']    = (string) $editing['floor_id'];
    $old['name']        = (string) $editing['name'];
    $old['category']    = (string) $editing['category'];
    $old['description'] = (string) $editing['description'];
    $old['capacity']    = (string) $editing['capacity'];
}

/* Selected facilities — stored ones when editing, posted ones on re-render. */
$selectedFacilityIds = [];

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $editing !== null) {
    foreach ($repo->getRoomFacilities((int) $editing['id']) as $facility) {
        $selectedFacilityIds[] = (int) $facility['id'];
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedIds = $_POST['facilities'] ?? [];
    if (is_array($postedIds)) {
        $selectedFacilityIds = array_map('intval', $postedIds);
    }
}

/* ── POST: validate + save through RoomService ───────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::validate($_POST['csrf_token'] ?? '')) {
        $errors['general'] = 'Your session expired. Please refresh the page and try again.';
    } else {
        $old['floor_id']    = (string) ($_POST['floor_id'] ?? '');
        $old['name']        = trim((string) ($_POST['name'] ?? ''));
        $old['category']    = (string) ($_POST['category'] ?? '');
        $old['description'] = trim((string) ($_POST['description'] ?? ''));
        $old['capacity']    = trim((string) ($_POST['capacity'] ?? ''));

        $result = $editing === null
            ? $roomService->createRoom($_POST, $selectedFacilityIds)
            : $roomService->updateRoom((int) $editing['id'], $_POST, $selectedFacilityIds);

        if ($result['success']) {
            $_SESSION['rooms_flash'] = ['type' => 'success', 'message' => $result['message']];

            header('Location: ' . $basePath . '/admin/rooms.php');
            exit;
        }

        $errors = $result['data']['errors'] ?? ['general' => $result['message']];
    }
}

$pageTitle    = $editing === null ? 'New room' : 'Edit room';
$pageSubtitle = $editing === null
    ? 'Add a bookable room. Pick its floor, one of the three categories, and its facilities.'
    : 'Change details, facilities, or capacity. Status is managed from the rooms list.';

ob_start();
require __DIR__ . '/../../app/Modules/Rooms/Views/room-form-view.php';
$content = ob_get_clean();

require __DIR__ . '/../../app/Views/layouts/app-layout.php';
