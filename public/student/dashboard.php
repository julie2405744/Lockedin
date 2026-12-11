<?php
/**
 * public/student/dashboard.php
 * Student dashboard — Member 4.
 *
 * Every reservation row comes from ReservationService; no sample data,
 * no SQL, and no booking rules live in this file.
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/Csrf.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Modules/Reservations/Views/_reservation-helpers.php';
require_once __DIR__ . '/../../app/Services/ReservationService.php';

Auth::startSession();
Auth::requireStudent();

$currentUser   = Auth::user();
$basePath      = defined('BASE_PATH') ? BASE_PATH : '';
$pageStyles    = '<link rel="stylesheet" href="' . esc($basePath) . '/assets/css/student-pages.css">';

try {
    $nowUtc = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
} catch (Exception $e) {
    $nowUtc = date('Y-m-d H:i:s');
}

$reservationService = new ReservationService($pdo);
$allReservations    = $reservationService->getStudentReservations(Auth::id());

/* ── Segment the real reservations ────────────────────────────── */
$upcoming             = [];
$pendingCount         = 0;
$pastCount            = 0;
$hasPendingModification = false;

foreach ($allReservations as $reservation) {
    $isUpcoming = ($reservation['starts_at'] ?? '') > $nowUtc
        && in_array($reservation['status'] ?? '', ['pending', 'confirmed'], true);

    if ($isUpcoming) {
        $upcoming[] = $reservation;
        if (($reservation['status'] ?? '') === 'pending') {
            $pendingCount++;
        }
    } else {
        $pastCount++;
    }

    if (!empty($reservation['pending_modification'])) {
        $hasPendingModification = true;
    }
}

// Order upcoming by chronological closest first.
usort($upcoming, static fn(array $a, array $b): int => strcmp((string) $a['starts_at'], (string) $b['starts_at']));

$stats = [
    'upcoming' => count($upcoming),
    'pending'  => $pendingCount,
    'past'     => $pastCount,
];

/* ── Render ─────────────────────────────────────────────────────── */
$pageTitle    = 'Dashboard';
$pageSubtitle = 'Welcome back, ' . $currentUser['name'] . '. Here is where your study space planning stands.';

ob_start();
require __DIR__ . '/../../app/Modules/Student/Views/dashboard-view.php';
$content = ob_get_clean();

require __DIR__ . '/../../app/Views/layouts/app-layout.php';
