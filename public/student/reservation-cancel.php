<?php
/**
 * public/student/reservation-cancel.php
 * Cancellation confirmation — Member 4 backend.
 *
 * Wraps Member 3's cancellation-confirmation-view. POST submits to
 * ReservationService::cancelReservation() — the authoritative source of
 * cancellation rules (2-hour cutoff, terminal statuses, atomic modification
 * invalidation). Never writes SQL directly.
 */
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/Csrf.php';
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

try {
    $nowUtc = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
} catch (\Exception $e) {
    $nowUtc = new \DateTimeImmutable('now');
}

$isFuture = ($reservation['starts_at'] ?? '') > $nowUtc->format('Y-m-d H:i:s');
$status   = $reservation['status'] ?? '';

$canCancel     = $isFuture && in_array($status, ['pending', 'confirmed'], true);
$blockedReason = !$canCancel
    ? 'This reservation can no longer be cancelled. Cancellation is only allowed at least two hours before the start, and rejected or cancelled bookings are final.'
    : null;

/* ── POST → cancel through ReservationService ────────────────────── */
$feedback = null;
$old      = ['reason' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['reason'] = (string) ($_POST['reason'] ?? '');

    if (!Csrf::validate($_POST['csrf_token'] ?? '')) {
        $feedback = [
            'type'    => 'warning',
            'title'   => 'Session expired',
            'message' => 'Your form session expired. Refresh the page and try again.',
        ];
    } else {
        $result = $service->cancelReservation($detailsId, $studentId, $old['reason'] ?: null);
        if ($result['success']) {
            $feedback = [
                'type'    => 'success',
                'title'   => 'Reservation cancelled',
                'message' => $result['message'],
            ];
        } else {
            $feedback = [
                'type'    => 'danger',
                'title'   => 'Cancellation could not be completed',
                'message' => $result['message'],
            ];
        }
    }
}

$pageTitle    = 'Cancel reservation #' . $detailsId;
$pageSubtitle = 'Cancelling is permanent — the room and time slot are released for other students.';

ob_start();
require __DIR__ . '/../../app/Modules/Reservations/Views/cancellation-confirmation-view.php';
$content = ob_get_clean();

require __DIR__ . '/../../app/Views/layouts/app-layout.php';
