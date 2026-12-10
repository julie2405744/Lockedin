<?php
/**
 * public/student/reservation-modify.php
 * Modification-request form — Member 4 backend.
 *
 * Wraps Member 3's modification-form-view. POST submits to
 * ReservationService::requestModification() — the authoritative source of
 * modification rules (2-hour cutoff, confirmed-only, one pending at a time,
 * conflict checks). Safe values are repopulated after a rejected submit.
 * Never writes SQL directly.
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
$pageScripts = '<script src="' . esc($basePath) . '/assets/js/reservation-forms.js" defer></script>';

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
    $nowCairo = $nowUtc->setTimezone(new \DateTimeZone('Africa/Cairo'));
    $minDateTime = $nowCairo->format('Y-m-d\TH:i');
    $maxDateTime = $nowCairo->modify('+7 days')->format('Y-m-d\TH:i');
} catch (\Exception $e) {
    $minDateTime = null;
    $maxDateTime = null;
}

$isFuture = ($reservation['starts_at'] ?? '') > $nowUtc->format('Y-m-d H:i:s');
$status   = $reservation['status'] ?? '';

$canRequestModification = $status === 'confirmed' && $isFuture;

$modification   = $service->getPendingModificationForReservation($detailsId);
$hasPending     = $modification !== null;
$pendingModUrl  = $hasPending
    ? $basePath . '/student/reservation-details.php?id=' . $detailsId
    : null;

/* ── Blocked state: not modifiable ───────────────────────────────── */
if (!$canRequestModification || $hasPending) {
    $pageTitle    = 'Request a change';
    $pageSubtitle = '';
    ob_start(); ?>
    <div class="empty-state" style="padding:var(--space-10) 0;">
        <div class="empty-state__icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>
            </svg>
        </div>
        <?php if ($hasPending): ?>
            <h2 class="empty-state__title">A change request is already open</h2>
            <p class="empty-state__description">Only one pending change per reservation is allowed. Wait for an administrator to review your current request before submitting another one.</p>
            <a class="btn btn--primary" href="<?= esc($pendingModUrl) ?>">View the pending request</a>
        <?php elseif (!$canRequestModification): ?>
            <h2 class="empty-state__title">This reservation cannot be modified</h2>
            <p class="empty-state__description">Only confirmed reservations starting later can be changed, and the request must be submitted at least two hours before the start.</p>
        <?php endif; ?>
        <a class="btn btn--secondary" href="<?= esc($basePath) ?>/student/reservation-details.php?id=<?= $detailsId ?>">Back to the reservation</a>
    </div>
    <?php $content = ob_get_clean();
    require __DIR__ . '/../../app/Views/layouts/app-layout.php';
    exit;
}

/* ── Room options for the "propose a different room" picklist ────── */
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

/* ── POST → request modification through ReservationService ──────── */
$feedback = null;
$old      = [];
$errors   = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old = [
        'proposed_room_id'   => (string) ($_POST['proposed_room_id'] ?? ''),
        'proposed_starts_at' => (string) ($_POST['proposed_starts_at'] ?? ''),
        'proposed_ends_at'   => (string) ($_POST['proposed_ends_at'] ?? ''),
        'reason'             => (string) ($_POST['reason'] ?? ''),
    ];

    if (!Csrf::validate($_POST['csrf_token'] ?? '')) {
        $feedback = [
            'type'    => 'warning',
            'title'   => 'Session expired',
            'message' => 'Your form session expired. Refresh the page and try again.',
        ];
    } else {
        $result = $service->requestModification($studentId, array_merge([
            'reservation_id' => $detailsId,
        ], $_POST));
        if ($result['success']) {
            $feedback = [
                'type'    => 'success',
                'title'   => 'Change request submitted',
                'message' => $result['message'],
            ];
        } else {
            $feedback = [
                'type'    => 'danger',
                'title'   => 'Change request could not be submitted',
                'message' => $result['message'],
            ];
            $errors['general'] = $result['message'];
        }
    }
}

$pageTitle    = 'Request a change — ' . $reservation['room_name'];
$pageSubtitle = 'Proposed changes are reviewed by an administrator. The reservation stays as it is until the change is approved.';

ob_start();
require __DIR__ . '/../../app/Modules/Reservations/Views/modification-form-view.php';
$content = ob_get_clean();

require __DIR__ . '/../../app/Views/layouts/app-layout.php';
