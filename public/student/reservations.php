<?php
/**
 * public/student/reservations.php
 * "My Reservations" history — Member 4.
 *
 * Rows come from ReservationService::getStudentReservations() and are
 * scoped to the session student. No sample data, no SQL, and no
 * reservation rules live in this file.
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/Csrf.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Modules/Reservations/Views/_reservation-helpers.php';
require_once __DIR__ . '/../../app/Services/ReservationService.php';

Auth::startSession();
Auth::requireStudent();

$currentUser = Auth::user();
$basePath = defined('BASE_PATH') ? BASE_PATH : '';
$pageStyles = '<link rel="stylesheet" href="' . esc($basePath) . '/assets/css/student-pages.css">';

try {
    $nowUtc = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
} catch (Exception $e) {
    $nowUtc = date('Y-m-d H:i:s');
}

$reservationService = new ReservationService($pdo);

/* ── Status filter + counts (GET `status`, agreed values only) ──── */
$statuses     = ['pending', 'confirmed', 'rejected', 'cancelled'];
$statusFilter = isset($_GET['status']) && in_array($_GET['status'], $statuses, true)
    ? (string) $_GET['status']
    : '';

/* ── Real reservations, scoped to the session student ───────────── */
$all = $reservationService->getStudentReservations(Auth::id());

$statusCounts = [];
foreach ($all as $row) {
    $statusCounts[$row['status']] = ($statusCounts[$row['status']] ?? 0) + 1;
}

$reservations = [];
foreach ($all as $row) {
    if ($statusFilter !== '' && $row['status'] !== $statusFilter) {
        continue;
    }
    $reservations[] = $row;
}

// Newest starts first for a history-style ordering.
usort($reservations, static fn(array $a, array $b): int => strcmp((string) $b['starts_at'], (string) $a['starts_at']));

/* ── Which actions are potentially applicable per row? ──────────
   Display hints only; the real enforcer is ReservationService on POST:
     cancel  → pending/confirmed and starts at least 2 hours ahead
     modify  → confirmed only, starts at least 2 hours ahead, and no
               existing pending modification                */
foreach ($reservations as &$row) {
    $isFuture = ($row['starts_at'] ?? '') > $nowUtc;
    $rowActions = ['canCancel' => false, 'canModify' => false];
    if ($isFuture && in_array($row['status'] ?? '', ['pending', 'confirmed'], true)) {
        $rowActions['canCancel'] = true;
    }
    if ($isFuture && ($row['status'] ?? '') === 'confirmed'
        && empty($row['pending_modification'])) {
        $rowActions['canModify'] = true;
    }
    $row['_actions'] = $rowActions;
}
unset($row);

$actions = [];
foreach ($reservations as $row) {
    $actions[(int) $row['id']] = $row['_actions'];
}

/* ── Render ─────────────────────────────────────────────────────── */
$allCount = count($all);
$pageTitle    = 'My Reservations';
$pageSubtitle = 'Every request you have made, with its actual status. Cancel and change actions appear only where the policy allows them.';

ob_start();
require __DIR__ . '/../../app/Modules/Student/Views/reservations-view.php';
$content = ob_get_clean();

require __DIR__ . '/../../app/Views/layouts/app-layout.php';
