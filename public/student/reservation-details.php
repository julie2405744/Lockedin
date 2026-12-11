<?php
/**
 * public/student/reservation-details.php
 * One reservation's detail page — Member 4.
 *
 * The row comes from ReservationService::getReservationDetails(), which
 * refuses rows owned by another student (returns null). Not found,
 * foreign, or deleted records render the same neutral state.
 */

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../app/Core/Auth.php';
require_once __DIR__ . '/../../app/Core/Csrf.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Modules/Reservations/Views/_reservation-helpers.php';
require_once __DIR__ . '/../../app/Modules/Reservations/Views/reservation-feedback-view.php';
require_once __DIR__ . '/../../app/Services/ReservationService.php';

Auth::startSession();
Auth::requireStudent();

$currentUser = Auth::user();
$basePath = defined('BASE_PATH') ? BASE_PATH : '';
$pageStyles = '<link rel="stylesheet" href="' . esc($basePath) . '/assets/css/student-pages.css">'
            . '<link rel="stylesheet" href="' . esc($basePath) . '/assets/css/reservation-forms.css">';

$reservationService = new ReservationService($pdo);

$detailsId = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : 0;

$reservation = $reservationService->getReservationDetails($detailsId, Auth::id(), 'student');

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
        <p class="empty-state__description">
            This reservation doesn't exist, doesn't belong to your account, or the link is out of date.
        </p>
        <a href="<?= esc($basePath) ?>/student/reservations.php" class="btn btn--primary">Go to My Reservations</a>
    </div>
    <?php $content = ob_get_clean();
    require __DIR__ . '/../../app/Views/layouts/app-layout.php';
    exit;
}

try {
    $nowUtc = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
} catch (Exception $e) {
    $nowUtc = date('Y-m-d H:i:s');
}

$isFuture = ($reservation['starts_at'] ?? '') > $nowUtc;
$modification = $reservation['modification'] ?? null;
$hasPendingModification = is_array($modification) && ($modification['status'] ?? '') === 'pending';

$actions = [
    'canCancel' => $isFuture && in_array($reservation['status'] ?? '', ['pending', 'confirmed'], true),
    'canModify' => $isFuture && ($reservation['status'] ?? '') === 'confirmed' && !$hasPendingModification,
];

/* ── Flash confirmation from booking / cancel / modify redirects ── */
$feedback = null;
$flash = $_SESSION['student_flash'] ?? null;
unset($_SESSION['student_flash']);
if (is_array($flash)) {
    $feedback = $flash;
}

$pageTitle    = 'Reservation #' . $detailsId;
$pageSubtitle = 'All times shown in Africa/Cairo local time.';

ob_start();
if ($feedback) {
    require __DIR__ . '/../../app/Modules/Reservations/Views/reservation-feedback-view.php';
}
require __DIR__ . '/../../app/Modules/Student/Views/reservation-details-view.php';
$content = ob_get_clean();

require __DIR__ . '/../../app/Views/layouts/app-layout.php';
