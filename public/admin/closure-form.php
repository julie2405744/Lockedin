<?php
/**
 * public/admin/closure-form.php
 * Closure create / edit form — Member 2 (frontend F5).
 *
 * GET  : show the form (?id=NN edits an existing closure).
 * POST : validate input, convert local Africa/Cairo datetimes to
 *        UTC with the shared toUtc() helper, then create or update
 *        via RoomRepository. The database's starts_at < ends_at
 *        CHECK constraint is the final safety net.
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

$currentUser = Auth::user();
$errors      = [];
$old         = ['room_id' => '', 'starts_local' => '', 'ends_local' => '', 'reason' => ''];
$editing     = null;
$closureId   = 0;

/* Every room can receive a closure; inactive rooms are labeled. */
$rooms = $repo->findAllRooms();

/* ── Resolve the target closure (edit mode) ──────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $closureId = (int) ($_POST['closure_id'] ?? 0);
} else {
    $closureId = (int) ($_GET['id'] ?? 0);
}

if ($closureId > 0) {
    $editing = $repo->findUnavailabilityById($closureId);

    if ($editing === null) {
        $_SESSION['rooms_flash'] = ['type' => 'danger', 'message' => 'That closure does not exist or was removed.'];
        header('Location: ' . $basePath . '/admin/closures.php');
        exit;
    }

    /* Stored UTC -> local Cairo for the datetime-local inputs. */
    $tryLocal = new DateTimeImmutable($editing['starts_at'], new DateTimeZone('UTC'));
    $old['room_id']      = (string) $editing['room_id'];
    $old['starts_local'] = $tryLocal->setTimezone(new DateTimeZone('Africa/Cairo'))->format('Y-m-d\TH:i');
    $old['ends_local']   = (new DateTimeImmutable($editing['ends_at'], new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone('Africa/Cairo'))->format('Y-m-d\TH:i');
    $old['reason']       = (string) $editing['reason'];
}

/* ── POST: validate + save through RoomService ───────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::validate($_POST['csrf_token'] ?? '')) {
        $errors['general'] = 'Your session expired. Please refresh the page and try again.';
    } else {
        $old['room_id']      = (string) ($_POST['room_id'] ?? '');
        $old['starts_local'] = trim((string) ($_POST['starts_local'] ?? ''));
        $old['ends_local']   = trim((string) ($_POST['ends_local'] ?? ''));
        $old['reason']       = trim((string) ($_POST['reason'] ?? ''));

        $result = $editing === null
            ? $roomService->createUnavailability((int) $old['room_id'], $_POST, (int) $currentUser['id'])
            : $roomService->updateUnavailability($closureId, $_POST, (int) $currentUser['id']);

        if ($result['success']) {
            $_SESSION['rooms_flash'] = ['type' => 'success', 'message' => $result['message']];

            header('Location: ' . $basePath . '/admin/closures.php');
            exit;
        }

        $errors = $result['data']['errors'] ?? ['general' => $result['message']];
    }
}

$pageTitle    = $editing === null ? 'New closure' : 'Edit closure';
$pageSubtitle = $editing === null
    ? 'Block bookings for one room during a maintenance window or building closure.'
    : 'Change the period or reason. Surrounding history is preserved.';
$pageActions  = '<a href="' . esc($basePath) . '/admin/closures.php" class="btn btn--secondary">Back to closures</a>';

ob_start();
require __DIR__ . '/../../app/Modules/Rooms/Views/closure-form-view.php';
$content = ob_get_clean();

require __DIR__ . '/../../app/Views/layouts/app-layout.php';
