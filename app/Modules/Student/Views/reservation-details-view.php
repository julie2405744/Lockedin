<?php
/**
 * app/Modules/Student/Views/reservation-details-view.php
 * Member 4 — one reservation's detail screen (student view).
 *
 * Composes Member 3's modification-comparison-view when a modification is
 * pending. Display only — ownership and cutoffs are enforced by the
 * handler/service.
 *
 * Expects:
 *   $basePath          (string)
 *   $reservation       (array)  from ReservationService::getReservationDetails
 *   $modification      (array|null) pending modification for this reservation
 *   $proposedRoomName  (string|null) name of the proposed room
 *   $canCancel         (bool)
 *   $canModify         (bool)
 */
$basePath          = $basePath ?? '';
$reservation       = $reservation ?? [];
$modification      = $modification ?? null;
$proposedRoomName  = $proposedRoomName ?? null;
$canCancel         = (bool) ($canCancel ?? false);
$canModify         = (bool) ($canModify ?? false);

$detailsId      = (int) ($reservation['id'] ?? 0);

require_once __DIR__ . '/../../../Modules/Reservations/Views/_reservation-helpers.php';

$cancelUrl      = $basePath . '/student/reservation-cancel.php?id=' . $detailsId;
$modifyUrl      = $basePath . '/student/reservation-modify.php?id=' . $detailsId;
$listUrl        = $basePath . '/student/reservations.php';

$isTerminal = in_array($reservation['status'] ?? '', ['rejected', 'cancelled'], true);
?>
<div class="reservation-stack">
    <div class="panel">
        <div class="panel__header">
            <h1 class="panel__title">Reservation #<?= $detailsId ?></h1>
            <span class="badge <?= esc(reservationStatusBadge((string) ($reservation['status'] ?? ''))) ?>">
                <?= esc(reservationStatusLabel((string) ($reservation['status'] ?? ''))) ?>
            </span>
        </div>
        <div class="panel__body">
            <div class="reservation-facts" style="display:grid;grid-template-columns:repeat(3, minmax(0, 1fr));gap:var(--space-4);margin-bottom:var(--space-4);">
                <div>
                    <p class="reservation-fact__label" style="font-size:var(--font-size-xs);color:var(--color-muted);margin:0;">Room</p>
                    <p class="reservation-fact__value" style="margin:0;font-weight:600;"><?= esc((string) ($reservation['room_name'] ?? '—')) ?></p>
                </div>
                <div>
                    <p class="reservation-fact__label" style="font-size:var(--font-size-xs);color:var(--color-muted);margin:0;">Floor</p>
                    <p class="reservation-fact__value" style="margin:0;font-weight:600;"><?= esc((string) ($reservation['floor_name'] ?? '—')) ?></p>
                </div>
                <div>
                    <p class="reservation-fact__label" style="font-size:var(--font-size-xs);color:var(--color-muted);margin:0;">Category</p>
                    <p class="reservation-fact__value" style="margin:0;font-weight:600;"><?= esc(roomCategoryLabel((string) ($reservation['category'] ?? ''))) ?></p>
                </div>
                <div>
                    <p class="reservation-fact__label" style="font-size:var(--font-size-xs);color:var(--color-muted);margin:0;">Date</p>
                    <p class="reservation-fact__value" style="margin:0;font-weight:600;"><?= esc(isset($reservation['starts_at']) ? formatLocalTime((string) $reservation['starts_at'], 'D, d M Y') : '—') ?></p>
                </div>
                <div>
                    <p class="reservation-fact__label" style="font-size:var(--font-size-xs);color:var(--color-muted);margin:0;">Starts</p>
                    <p class="reservation-fact__value" style="margin:0;font-weight:600;"><?= esc(isset($reservation['starts_at']) ? formatLocalTime((string) $reservation['starts_at'], 'H:i') : '—') ?> (Cairo)</p>
                </div>
                <div>
                    <p class="reservation-fact__label" style="font-size:var(--font-size-xs);color:var(--color-muted);margin:0;">Ends</p>
                    <p class="reservation-fact__value" style="margin:0;font-weight:600;"><?= esc(isset($reservation['ends_at']) ? formatLocalTime((string) $reservation['ends_at'], 'H:i') : '—') ?> (Cairo)</p>
                </div>
            </div>

            <?php if (!empty($reservation['cancellation_reason']) && ($reservation['status'] ?? '') === 'cancelled'): ?>
                <div style="margin-bottom:var(--space-4);">
                    <p class="form-hint"><strong>Cancellation reason:</strong> <?= esc((string) $reservation['cancellation_reason']) ?></p>
                </div>
            <?php endif; ?>

            <?php if (!empty($reservation['reason']) && ($reservation['status'] ?? '') === 'rejected'): ?>
                <div style="margin-bottom:var(--space-4);">
                    <p class="form-hint"><strong>Administrator note:</strong> <?= esc((string) $reservation['reason']) ?></p>
                </div>
            <?php endif; ?>

            <div style="display:flex;flex-wrap:wrap;gap:var(--space-2);margin-top:var(--space-4);">
                <?php
                $resActionsSize = '';
                $resDetailsUrl = $canCancel ? null : $listUrl; // no ghost "view details" when cancelling isn't the point
                require __DIR__ . '/../../../../app/Modules/Reservations/Views/reservation-actions-view.php';
                ?>
                <a class="btn btn--secondary" href="<?= esc($listUrl) ?>">Back to all reservations</a>
            </div>
        </div>
    </div>

    <?php if (is_array($modification)): ?>
        <div class="panel">
            <div class="panel__header">
                <h2 class="panel__title">Change request</h2>
            </div>
            <div class="panel__body">
                <?php
                $title = 'Change request #' . (string) ($modification['id'] ?? '');
                $original = [
                    'room_name'  => (string) ($reservation['room_name'] ?? '—'),
                    'starts_at'  => (string) ($reservation['starts_at'] ?? ''),
                    'ends_at'    => (string) ($reservation['ends_at'] ?? ''),
                ];
                $proposed = [
                    'room_name'  => (string) ($proposedRoomName ?? '—'),
                    'starts_at'  => (string) ($modification['proposed_starts_at'] ?? ''),
                    'ends_at'    => (string) ($modification['proposed_ends_at'] ?? ''),
                ];
                require __DIR__ . '/../../../../app/Modules/Reservations/Views/modification-comparison-view.php';
                ?>
                <p class="form-hint" style="margin-top:var(--space-4); font-size:var(--font-size-xs); color:var(--color-muted);">
                    The current reservation stays active until an administrator approves this change.
                </p>
            </div>
        </div>
    <?php elseif (!$isTerminal && $status === 'confirmed' && $canModify): ?>
        <div class="panel">
            <div class="panel__body">
                <p class="form-hint">
                    Submit a change request at least two hours before the start. An administrator
                    reviews every proposed change.
                </p>
            </div>
        </div>
    <?php endif; ?>

    <p class="form-hint" style="margin-top:var(--space-4); font-size:var(--font-size-xs); color:var(--color-muted);">
        Stored times are in UTC and shown in Africa/Cairo local time.
    </p>
</div>

<style>
    .sr-only {
        position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px;
        overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0;
    }
</style>
