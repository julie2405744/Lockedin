<?php
/**
 * public/student/dashboard.php
 * Student dashboard — Member 4 backend.
 *
 * Calls ReservationService for the student's own reservations (scoped to
 * the authenticated user — never trusts IDs from URLs/forms). Displays
 * stats, next steps, and upcoming reservations with service-returned
 * statuses. No SQL against reservation tables lives here.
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

$reservations = $service->getStudentReservations($studentId);

try {
    $nowUtc = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
} catch (\Exception $e) {
    $nowUtc = new \DateTimeImmutable('now');
}

$upcoming = [];
$pastCount = 0;
$pendingCount = 0;

foreach ($reservations as $reservation) {
    $startsAt = $reservation['starts_at'] ?? '';
    $status   = $reservation['status'] ?? '';
    $isUpcoming = $startsAt !== '' && $startsAt > $nowUtc->format('Y-m-d H:i:s')
        && in_array($status, ['pending', 'confirmed'], true);

    if ($isUpcoming) {
        $upcoming[] = $reservation;
        if ($status === 'pending') {
            $pendingCount++;
        }
    } else {
        $pastCount++;
    }
}

usort($upcoming, static fn(array $a, array $b): int =>
    strcmp((string) $a['starts_at'], (string) $b['starts_at']));

$stats = [
    'upcoming' => count($upcoming),
    'pending'  => $pendingCount,
    'past'     => $pastCount,
];

$hasPendingModification = false;
$pendingModificationReservationId = null;
foreach ($upcoming as $reservation) {
    if (($reservation['status'] ?? '') === 'confirmed') {
        $mod = $service->getPendingModificationForReservation((int) $reservation['id']);
        if ($mod !== null) {
            $hasPendingModification = true;
            $pendingModificationReservationId = (int) $reservation['id'];
            break;
        }
    }
}

$pageTitle    = 'Dashboard';
$pageSubtitle = 'Welcome back, ' . esc($currentUser['name']) . '. Here is where your study space planning stands.';

ob_start();
require __DIR__ . '/../../app/Modules/Student/Views/dashboard-view.php';
$content = ob_get_clean();

require __DIR__ . '/../../app/Views/layouts/app-layout.php';
