<?php
/**
 * public/admin/facility-form.php
 * Facility create / edit form — Member 2 (frontend F3).
 *
 * GET  : show the form (?id=NN edits an existing facility).
 * POST : validate input, then create or update via RoomRepository.
 *        The unique facility name constraint is the final safety net;
 *        it is pre-checked here for a friendly error message.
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
$old     = ['name' => '', 'description' => ''];
$editing = null;

/* Resolve the target facility (edit mode). */
$requestedId = (int) ($_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($_POST['facility_id'] ?? 0)
    : ($_GET['id'] ?? 0));

if ($requestedId > 0) {
    $editing = $repo->findFacilityById($requestedId);

    if ($editing === null) {
        $_SESSION['rooms_flash'] = ['type' => 'danger', 'message' => 'That facility does not exist or was removed.'];
        header('Location: ' . $basePath . '/admin/facilities.php');
        exit;
    }

    $old['name']        = (string) $editing['name'];
    $old['description'] = (string) $editing['description'];
}

/* ── POST: validate + save through RoomService ───────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::validate($_POST['csrf_token'] ?? '')) {
        $errors['general'] = 'Your session expired. Please refresh the page and try again.';
    } else {
        $old['name']        = trim((string) ($_POST['name'] ?? ''));
        $old['description'] = trim((string) ($_POST['description'] ?? ''));

        $result = $editing === null
            ? $roomService->createFacility($_POST)
            : $roomService->updateFacility((int) $editing['id'], $_POST);

        if ($result['success']) {
            $_SESSION['rooms_flash'] = ['type' => 'success', 'message' => $result['message']];

            header('Location: ' . $basePath . '/admin/facilities.php');
            exit;
        }

        $errors = $result['data']['errors'] ?? ['general' => $result['message']];
    }
}

$pageTitle    = $editing === null ? 'New facility' : 'Edit facility';
$pageSubtitle = $editing === null
    ? 'Add an amenity students can filter by, e.g. Wi-Fi, whiteboard, projector.'
    : 'Change the details of "' . $editing['name'] . '".';
$pageActions  = '<a href="' . esc($basePath) . '/admin/facilities.php" class="btn btn--secondary">Back to facilities</a>';

ob_start();
require __DIR__ . '/../../app/Modules/Rooms/Views/facility-form-view.php';
$content = ob_get_clean();

require __DIR__ . '/../../app/Views/layouts/app-layout.php';
