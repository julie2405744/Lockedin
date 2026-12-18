<?php
/**
 * public/admin/operating-hours-editor.php
 * Operating hours editor for ONE room — Member 2 (frontend F4).
 *
 * GET  (?room_id=NN): show the weekly editor, stored intervals loaded.
 * POST: validate the submitted intervals (time format, opens < closes,
 *       no overlaps inside a day, adjacent intervals allowed), then
 *       replace the room's whole schedule in ONE transaction.
 *       Invalid submissions re-render with values and day errors kept.
 *
 * Conventions (database.sql): day_of_week 0 = Sunday .. 6 = Saturday;
 * TIME values are local Africa/Cairo time; no overnight intervals.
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
$pageScripts = '<script src="' . esc($basePath) . '/assets/js/room-management.js" defer></script>';

$dayNames = [0 => 'Sunday', 1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday'];

/* Resolve the room. */
$roomId = (int) ($_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($_POST['room_id'] ?? 0)
    : ($_GET['room_id'] ?? 0));

if ($roomId <= 0) {
    $_SESSION['rooms_flash'] = ['type' => 'danger', 'message' => 'Choose a room first, then edit its schedule.'];
    header('Location: ' . $basePath . '/admin/operating-hours.php');
    exit;
}

$room = $repo->findRoomById($roomId);
if ($room === null) {
    $_SESSION['rooms_flash'] = ['type' => 'danger', 'message' => 'That room does not exist or was removed.'];
    header('Location: ' . $basePath . '/admin/operating-hours.php');
    exit;
}

/* findRoomById() does not join floors — fetch floor info for the header. */
$floorInfo            = $repo->findFloorById((int) $room['floor_id']);
$room['floor_name']   = $floorInfo !== null ? (string) $floorInfo['name'] : '';
$room['floor_number'] = $floorInfo !== null ? (int) $floorInfo['floor_number'] : 0;

/**
 * $rowsByDay[day] = [ ['opens' => 'HH:MM', 'closes' => 'HH:MM'], ... ]
 * Gets rebuilt from storage (GET) or from the submission (POST errors).
 */
$rowsByDay  = [];
$dayErrors  = [];
$errors     = [];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    foreach ($repo->getOperatingHours($roomId) as $interval) {
        $rowsByDay[(int) $interval['day_of_week']][] = [
            'opens'  => substr($interval['opens_at'], 0, 5),
            'closes' => substr($interval['closes_at'], 0, 5),
        ];
    }
}

/* ── POST: validate and save through RoomService ─────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::validate($_POST['csrf_token'] ?? '')) {
        $errors['general'] = 'Your session expired. Please refresh the page and try again.';
    } else {
        $posted         = $_POST['intervals'] ?? [];
        $intervalsByDay = [];

        /* Shape the submitted rows for the service and for re-rendering. */
        if (!is_array($posted) || $posted === []) {
            /* No days submitted — the whole schedule becomes empty. */
            $rowsByDay = [];
        } else {
            foreach ($posted as $day => $dayData) {
                if (!is_array($dayData)) {
                    $errors['general'] = 'A submitted schedule is not a valid weekday — reload the page and try again.';
                    continue;
                }

                $opensArr  = is_array($dayData['opens_at'] ?? null) ? $dayData['opens_at'] : [];
                $closesArr = is_array($dayData['closes_at'] ?? null) ? $dayData['closes_at'] : [];
                $count     = max(count($opensArr), count($closesArr));

                $rows = [];
                for ($i = 0; $i < $count; $i++) {
                    $rows[] = [
                        'opens'  => trim((string) ($opensArr[$i] ?? '')),
                        'closes' => trim((string) ($closesArr[$i] ?? '')),
                    ];
                }

                $rowsByDay[$day]      = $rows;
                $intervalsByDay[$day] = $rows;
            }
        }

        if (!isset($errors['general'])) {
            $result = $roomService->replaceOperatingHours($roomId, $intervalsByDay);

            if ($result['success']) {
                $count = (int) ($result['data']['count'] ?? 0);

                $_SESSION['rooms_flash'] = [
                    'type'    => $count > 0 ? 'success' : 'warning',
                    'message' => $result['message'],
                ];

                header('Location: ' . $basePath . '/admin/operating-hours-editor.php?room_id=' . $roomId);
                exit;
            }

            $errors    = $result['data']['errors'] ?? [];
            $dayErrors = $errors['days'] ?? [];
            unset($errors['days']);

            if ($dayErrors !== [] && !isset($errors['general'])) {
                $errors['general'] = 'The schedule was not saved. Please fix the highlighted days and try again.';
            }
        }
    }
}

$pageTitle    = 'Operating hours';
$pageSubtitle = 'Set the weekly bookable schedule for "' . $room['name'] . '".';
$pageActions  = '<a href="' . esc($basePath) . '/admin/operating-hours.php" class="btn btn--secondary">Back to overview</a>';

/* Session flash (set by the save-redirect or by earlier pages). */
$flash = $_SESSION['rooms_flash'] ?? null;
unset($_SESSION['rooms_flash']);

ob_start();
require __DIR__ . '/../../app/Modules/Rooms/Views/operating-hours-editor-view.php';
$content = ob_get_clean();

require __DIR__ . '/../../app/Views/layouts/app-layout.php';
