<?php
/**
 * public/student/reservations.php
 * My Reservations — Member 4 backend.
 *
 * Calls ReservationService::getStudentReservations(Auth::id()) — scoped to
 * the signed-in student. Never trusts IDs from URLs/forms. Supports an
 * optional ?status= filter. Renders a desktop table; on mobile the same
 * rows render as stacked cards (CSS-driven swap in student-pages.css).
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Services/ReservationService.php';
require_once __DIR__ . '/../../app/Repositories/ReservationRepository.php';
require_once __DIR__ . '/../../app/Repositories/RoomRepository.php';

Auth::startSession();
Auth::requireStudent();

$currentUser = Auth::user();
$studentId   = (int) $currentUser['id'];

$basePath = defined('BASE_PATH') ? BASE_PATH : '';
$pageStyles = '<link rel="stylesheet" href="' . esc($basePath) . '/assets/css/student-pages.css">';

$resRepo  = new ReservationRepository($pdo);
$roomRepo = new RoomRepository($pdo);
$service  = new ReservationService($resRepo, $roomRepo);

$statuses     = ['pending', 'confirmed', 'rejected', 'cancelled'];
$statusFilter = isset($_GET['status']) && in_array($_GET['status'], $statuses, true)
    ? (string) $_GET['status']
    : '';

$reservations = $service->getStudentReservations($studentId, ['status' => $statusFilter]);

$allReservations = $service->getStudentReservations($studentId);
$allCount = count($allReservations);
$statusCounts = [];
foreach ($allReservations as $reservation) {
    $statusCounts[$reservation['status']] = ($statusCounts[$reservation['status']] ?? 0) + 1;
}

/* ── Per-row action eligibility (display hints only; server rechecks) ── */
try {
    $nowUtc = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
} catch (\Exception $e) {
    $nowUtc = new \DateTimeImmutable('now');
}

$actions = [];
foreach ($reservations as $reservation) {
    $rowActions = ['canCancel' => false, 'canModify' => false];
    $isFuture = ($reservation['starts_at'] ?? '') > $nowUtc->format('Y-m-d H:i:s');
    $status   = $reservation['status'] ?? '';
    if ($isFuture && in_array($status, ['pending', 'confirmed'], true)) {
        $rowActions['canCancel'] = true;
    }
    if ($isFuture && $status === 'confirmed') {
        $rowActions['canModify'] = $service->getPendingModificationForReservation((int) $reservation['id']) === null;
    }
    $actions[(int) $reservation['id']] = $rowActions;
}

$pageTitle    = 'My Reservations';
$pageSubtitle = 'Every request you have made, with its actual status. Cancel and change actions appear only where the policy allows them.';

ob_start();
require __DIR__ . '/../../app/Modules/Student/Views/reservations-view.php';
$content = ob_get_clean();

require __DIR__ . '/../../app/Views/layouts/app-layout.php';
