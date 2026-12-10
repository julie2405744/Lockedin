<?php
/**
 * public/student/reservation-details.php
 * Reservation detail page — Member 4 backend.
 *
 * Calls ReservationService::getReservationDetails($id, Auth::id()) — the
 * service scopes to the owning student, so a foreign or missing reservation
 * renders the same neutral "not available" state (no leakage of other
 * students' bookings). Displays facts, status, and any pending modification
 * via Member 3's modification-comparison-view. Actions (cancel/modify) are
 * policy-aware hints; the service rechecks on submit.
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Services/ReservationService.php';
require_once __DIR__ . '/../../app/Repositories/ReservationRepository.php';
require_once __DIR__ . '/../../app/Repositories/RoomRepository.php';
require_once __DIR__ . '/../../app/Modules/Reservations/Views/_reservation-helpers.php';

Auth::startSession();
Auth::requireStudent();

$currentUser = Auth::user();
$studentId   = (int) $currentUser['id'];

$basePath = defined('BASE_PATH') ? BASE_PATH : '';
$pageStyles = '<link rel="stylesheet" href="' . esc($basePath) . '/assets/css/student-pages.css">'
            . '<link rel="stylesheet" href="' . esc($basePath) . '/assets/css/reservation-forms.css">';

$resRepo  = new ReservationRepository($pdo);
$roomRepo = new RoomRepository($pdo);
$service  = new ReservationService($resRepo, $roomRepo);

$detailsId = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : 0;

$reservation = $service->getReservationDetails($detailsId, $studentId);

if ($reservation === null) {
    $pageTitle    = 'Reservation not found';
    $pageSubtitle = '';
    ob_start(); ?>
    <div class="empty-state" style="padding:var(--space-10) 0;">
        <div class="empty-state__icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V2h6v2M9 10h6M9 14h6M9 18h4"/>
            </svg>
        </div>
        <h2 class="empty-state__title">Reservation not available</h2>
        <p class="empty-state__description">This reservation doesn't exist, doesn't belong to your account, or the link is out of date.</p>
        <a href="<?= esc($basePath) ?>/student/reservations.php" class="btn btn--primary">Go to My Reservations</a>
    </div>
    <?php $content = ob_get_clean();
    require __DIR__ . '/../../app/Views/layouts/app-layout.php';
    exit;
}

/* ── Pending modification for this reservation ───────────────────── */
$modification       = $service->getPendingModificationForReservation($detailsId);
$proposedRoomName   = null;
if (is_array($modification) && !empty($modification['proposed_room_id'])) {
    $proposedRoom = $roomRepo->findRoomById((int) $modification['proposed_room_id']);
    $proposedRoomName = $proposedRoom['name'] ?? null;
}

/* ── Action eligibility (display hints; service rechecks on submit) ── */
try {
    $nowUtc = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
} catch (\Exception $e) {
    $nowUtc = new \DateTimeImmutable('now');
}
$isFuture = ($reservation['starts_at'] ?? '') > $nowUtc->format('Y-m-d H:i:s');
$status   = $reservation['status'] ?? '';

$canCancel  = $isFuture && in_array($status, ['pending', 'confirmed'], true);
$canModify  = $isFuture && $status === 'confirmed' && $modification === null;

$pageTitle    = 'Reservation #' . $detailsId;
$pageSubtitle = 'All times shown in Africa/Cairo local time.';

ob_start();
require __DIR__ . '/../../app/Modules/Student/Views/reservation-details-view.php';
$content = ob_get_clean();

require __DIR__ . '/../../app/Views/layouts/app-layout.php';
