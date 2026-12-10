<?php
/**
 * public/student/room-details.php
 * Room details + booking form — Member 4 backend.
 *
 * Room info comes from RoomService::getRoomDetails(). The booking form is
 * Member 3's shared booking-form-view (fixed room). POST creates the
 * reservation through ReservationService::createReservation() — the
 * authoritative source of booking rules. Never writes SQL directly.
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/Csrf.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Services/RoomService.php';
require_once __DIR__ . '/../../app/Services/ReservationService.php';
require_once __DIR__ . '/../../app/Repositories/RoomRepository.php';
require_once __DIR__ . '/../../app/Repositories/ReservationRepository.php';
require_once __DIR__ . '/../../app/Modules/Reservations/Views/_reservation-helpers.php';

Auth::startSession();
Auth::requireStudent();

$currentUser = Auth::user();
$studentId   = (int) $currentUser['id'];

$basePath = defined('BASE_PATH') ? BASE_PATH : '';
$pageStyles = '<link rel="stylesheet" href="' . esc($basePath) . '/assets/css/student-pages.css">'
            . '<link rel="stylesheet" href="' . esc($basePath) . '/assets/css/reservation-forms.css">';
$pageScripts = '<script src="' . esc($basePath) . '/assets/js/reservation-forms.js" defer></script>';

$roomId = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : 0;

$roomRepo = new RoomRepository($pdo);
$resRepo  = new ReservationRepository($pdo);
$roomService = new RoomService($roomRepo);
$resService  = new ReservationService($resRepo, $roomRepo);

$room = $roomService->getRoomDetails($roomId);

if ($room === null) {
    $pageTitle    = 'Room not found';
    $pageSubtitle = '';
    ob_start(); ?>
    <div class="empty-state" style="padding:var(--space-10) 0;">
        <div class="empty-state__icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
            </svg>
        </div>
        <h2 class="empty-state__title">We couldn't find that room</h2>
        <p class="empty-state__description">The room may have been deactivated, or the link is out of date.</p>
        <a href="<?= esc($basePath) ?>/student/rooms.php" class="btn btn--primary">Browse all rooms</a>
    </div>
    <?php $content = ob_get_clean();
    require __DIR__ . '/../../app/Views/layouts/app-layout.php';
    exit;
}

/* ── Booking-window bounds (matches the real policy) ─────────────── */
try {
    $nowCairo = new \DateTimeImmutable('now', new \DateTimeZone('Africa/Cairo'));
    $minDateTime = $nowCairo->format('Y-m-d\TH:i');
    $maxDateTime = $nowCairo->modify('+7 days')->format('Y-m-d\TH:i');
} catch (\Exception $e) {
    $minDateTime = null;
    $maxDateTime = null;
}

/* ── POST: create the reservation through ReservationService ─────── */
$feedback = null;
$old      = [];
$errors   = [];
$canBook  = true;
$blockedReason = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::validate($_POST['csrf_token'] ?? '')) {
        $feedback = [
            'type'    => 'warning',
            'title'   => 'Session expired',
            'message' => 'Your form session expired. Refresh the page and try again.',
        ];
        $canBook = false;
        $blockedReason = 'Session expired. Refresh the page and try again.';
    } else {
        $old = [
            'room_id'   => (string) ($_POST['room_id'] ?? $roomId),
            'starts_at' => (string) ($_POST['starts_at'] ?? ''),
            'ends_at'   => (string) ($_POST['ends_at'] ?? ''),
        ];
        $result = $resService->createReservation($studentId, [
            'room_id'    => (int) ($_POST['room_id'] ?? $roomId),
            'starts_at'  => (string) ($_POST['starts_at'] ?? ''),
            'ends_at'    => (string) ($_POST['ends_at'] ?? ''),
        ]);
        if ($result['success']) {
            $feedback = [
                'type'    => 'success',
                'title'   => 'Reservation request submitted',
                'message' => $result['message'],
                'details' => ['Your request starts as Pending and will be reviewed by an administrator.'],
            ];
        } else {
            $feedback = [
                'type'    => 'danger',
                'title'   => 'Booking request could not be completed',
                'message' => $result['message'],
            ];
            $errors['general'] = $result['message'];
        }
    }
}

/* ── Render ─────────────────────────────────────────────────────── */
$pageTitle    = $room['name'];
$pageSubtitle = roomCategoryLabel((string) ($room['category'] ?? '')) . ' · ' . ($room['floor_name'] ?? '');

ob_start();
require __DIR__ . '/../../app/Modules/Student/Views/room-details-view.php';

/* ── Booking controls — shared Member 3 component (fixed room) ───── */
$formAction = $basePath . '/student/room-details.php?id=' . $roomId;
$rooms = [];
foreach ($roomRepo->findAllRooms('active') as $r) {
    $rooms[] = [
        'id'         => (int) $r['id'],
        'name'       => (string) $r['name'],
        'floor_name' => (string) ($r['floor_name'] ?? ''),
        'capacity'   => (int) $r['capacity'],
        'category'   => (string) $r['category'],
    ];
}

require __DIR__ . '/../../app/Modules/Reservations/Views/booking-form-view.php';

$content = ob_get_clean();

require __DIR__ . '/../../app/Views/layouts/app-layout.php';
