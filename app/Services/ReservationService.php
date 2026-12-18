<?php
/**
 * app/Services/ReservationService.php
 * The single authoritative booking engine — Member 3.
 *
 * Ownership: Member 3. See docs/backend.md §3 and docs/api-contracts.md §3.3.
 *
 * Every booking rule lives here:
 *   - 1h..12h duration, same local day, start in the future, up to 7 days ahead
 *   - room and floor must be active
 *   - the whole booking must fit one operating interval
 *   - closures block the slot
 *   - pending/confirmed reservations and pending modifications block the slot
 *   - half-open overlap checks make adjacent bookings legal
 *   - 2-hour cutoff for cancelling and requesting modifications
 *   - one pending modification per confirmed reservation
 *   - cancellation invalidates a pending modification in the same transaction
 *
 * Repositories only run SQL. This service owns transactions, validation and
 * status transitions. All times submitted by people are Africa/Cairo local
 * time and are stored in UTC.
 */

require_once __DIR__ . '/../Repositories/ReservationRepository.php';
require_once __DIR__ . '/../Repositories/RoomRepository.php';

class ReservationService
{
    private PDO $pdo;
    private ReservationRepository $resRepo;
    private RoomRepository $roomRepo;

    public function __construct(
        PDO $pdo,
        ?ReservationRepository $resRepo = null,
        ?RoomRepository $roomRepo = null
    ) {
        $this->pdo      = $pdo;
        $this->resRepo  = $resRepo  ?? new ReservationRepository($pdo);
        $this->roomRepo = $roomRepo ?? new RoomRepository($pdo);
    }

    /* ==========================================================
     * PUBLIC — STUDENT
     * ========================================================== */

    /**
     * Create a pending reservation request.
     *
     * @param int   $studentId Authenticated student ID from Auth::id().
     * @param array $input     room_id, starts_at, ends_at (local Cairo time).
     * @return array{success:bool,message:string,data:array|null}
     */
    public function createReservation(int $studentId, array $input): array
    {
        $roomId = (int) ($input['room_id'] ?? 0);
        $window = $this->parseAndValidateWindow(
            (string) ($input['starts_at'] ?? ''),
            (string) ($input['ends_at'] ?? '')
        );

        if ($roomId <= 0) {
            return $this->failure('Choose a room before submitting your request.');
        }

        if (!$window['ok']) {
            return $this->failure($window['message']);
        }

        try {
            $this->pdo->beginTransaction();

            // Lock the room first so no other booking can validate it at the
            // same moment. findRoomForUpdate returns the floor status too.
            $room = $this->roomRepo->findRoomForUpdate($roomId);

            if ($room === null) {
                $this->pdo->rollBack();
                return $this->failure('That room no longer exists.');
            }

            $conflict = $this->checkRoomSlotAvailability($roomId, $window);

            if ($conflict !== null) {
                $this->pdo->rollBack();
                return $this->failure($conflict);
            }

            $reservationId = $this->resRepo->createReservation([
                'student_id' => $studentId,
                'room_id'    => $roomId,
                'starts_at'  => $window['start_utc'],
                'ends_at'    => $window['end_utc'],
                'status'     => 'pending',
            ]);

            $this->pdo->commit();

            return [
                'success' => true,
                'message' => 'Reservation request submitted and is pending administrator review.',
                'data'    => ['id' => $reservationId, 'status' => 'pending'],
            ];
        } catch (Throwable $e) {
            $this->rollBackIfNeeded();
            error_log('createReservation failed: ' . $e->getMessage());

            return $this->failure('Your reservation could not be saved. Please try again.');
        }
    }

    /**
     * A student's own reservations, with the latest modification attached.
     *
     * @param array $filters Optional 'status'.
     * @return array<int, array<string, mixed>>
     */
    public function getStudentReservations(int $studentId, array $filters = []): array
    {
        $status = $filters['status'] ?? null;
        $rows   = $this->resRepo->findByStudentId($studentId, $status);

        foreach ($rows as &$row) {
            $latest = $this->resRepo->findLatestModificationForReservation((int) $row['id']);

            $row['modification']              = $latest;
            $row['pending_modification']      = ($latest !== null && $latest['status'] === 'pending')
                ? $latest
                : null;
            $row['has_pending_modification']  = $row['pending_modification'] !== null;
        }
        unset($row);

        return $rows;
    }

    /**
     * One reservation for its owner (or any admin). Foreign students get null.
     */
    public function getReservationDetails(int $reservationId, int $actorId, string $actorRole = 'student'): ?array
    {
        $reservation = $this->resRepo->findById($reservationId);

        if ($reservation === null) {
            return null;
        }

        if ($actorRole !== 'admin' && (int) $reservation['student_id'] !== $actorId) {
            return null;
        }

        $modification = $this->resRepo->findLatestModificationForReservation($reservationId);

        if ($modification !== null) {
            // Give the view the original/proposed pairs it renders side by side.
            $modification['original'] = [
                'room_name'  => $reservation['room_name'] ?? '',
                'floor_name' => $reservation['floor_name'] ?? '',
                'starts_at'  => $reservation['starts_at'],
                'ends_at'    => $reservation['ends_at'],
            ];
            $modification['proposed'] = [
                'room_name'  => $modification['proposed_room_name'] ?? '',
                'floor_name' => $modification['proposed_floor_name'] ?? '',
                'starts_at'  => $modification['proposed_starts_at'],
                'ends_at'    => $modification['proposed_ends_at'],
            ];
        }

        $reservation['modification'] = $modification;

        return $reservation;
    }

    /**
     * Cancel an owned reservation at least 2 hours before it starts.
     * A pending modification is invalidated in the same transaction.
     */
    public function cancelReservation(int $reservationId, int $studentId, ?string $reason = null): array
    {
        try {
            $this->pdo->beginTransaction();

            $reservation = $this->resRepo->findByIdForUpdate($reservationId);

            if ($reservation === null) {
                $this->pdo->rollBack();
                return $this->failure('That reservation no longer exists.');
            }

            if ((int) $reservation['student_id'] !== $studentId) {
                $this->pdo->rollBack();
                return $this->failure('That reservation does not belong to your account.');
            }

            if (!in_array($reservation['status'], ['pending', 'confirmed'], true)) {
                $this->pdo->rollBack();
                return $this->failure('Only a pending or confirmed reservation can be cancelled.');
            }

            $nowUtc   = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $startUtc = new DateTimeImmutable((string) $reservation['starts_at'], new DateTimeZone('UTC'));

            if ($nowUtc > $startUtc->modify('-2 hours')) {
                $this->pdo->rollBack();
                return $this->failure('A reservation can only be cancelled at least 2 hours before it starts.');
            }

            // Lock the room while the slot is released.
            $this->roomRepo->findRoomForUpdate((int) $reservation['room_id']);

            $this->resRepo->updateReservationStatus($reservationId, 'cancelled', [
                'cancellation_reason' => $reason,
            ]);

            $pendingModification = $this->resRepo->findPendingModificationForReservation($reservationId);

            if ($pendingModification !== null) {
                $this->resRepo->updateModificationStatus((int) $pendingModification['id'], 'invalidated', [
                    'invalidation_reason' => 'Original reservation was cancelled by student',
                ]);
            }

            $this->pdo->commit();

            return [
                'success' => true,
                'message' => 'Your reservation has been cancelled.',
                'data'    => ['id' => $reservationId, 'status' => 'cancelled'],
            ];
        } catch (Throwable $e) {
            $this->rollBackIfNeeded();
            error_log('cancelReservation failed: ' . $e->getMessage());

            return $this->failure('Your reservation could not be cancelled. Please try again.');
        }
    }

    /**
     * Request a change to a confirmed reservation. The original stays untouched.
     */
    public function requestModification(int $reservationId, int $studentId, array $input): array
    {
        $proposedRoomId = (int) ($input['proposed_room_id'] ?? 0);
        $window = $this->parseAndValidateWindow(
            (string) ($input['proposed_starts_at'] ?? ''),
            (string) ($input['proposed_ends_at'] ?? '')
        );

        if (!$window['ok']) {
            return $this->failure($window['message']);
        }

        try {
            $this->pdo->beginTransaction();

            // Locking the reservation row also serialises the one-pending rule.
            $reservation = $this->resRepo->findByIdForUpdate($reservationId);

            if ($reservation === null) {
                $this->pdo->rollBack();
                return $this->failure('That reservation no longer exists.');
            }

            if ((int) $reservation['student_id'] !== $studentId) {
                $this->pdo->rollBack();
                return $this->failure('That reservation does not belong to your account.');
            }

            if ($reservation['status'] !== 'confirmed') {
                $this->pdo->rollBack();
                return $this->failure('Only a confirmed reservation can be changed.');
            }

            $nowUtc   = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $startUtc = new DateTimeImmutable((string) $reservation['starts_at'], new DateTimeZone('UTC'));

            if ($nowUtc > $startUtc->modify('-2 hours')) {
                $this->pdo->rollBack();
                return $this->failure('A change can only be requested at least 2 hours before the reservation starts.');
            }

            if ($this->resRepo->findPendingModificationForReservation($reservationId) !== null) {
                $this->pdo->rollBack();
                return $this->failure('A change request is already waiting for review.');
            }

            if ($proposedRoomId <= 0) {
                $proposedRoomId = (int) $reservation['room_id'];
            }

            // Lock both rooms in ascending ID order to avoid deadlocks.
            $this->lockRoomsInOrder([(int) $reservation['room_id'], $proposedRoomId]);

            // Exclude the original reservation: a proposal may overlap its own
            // current interval, because this reservation will move to it.
            $conflict = $this->checkRoomSlotAvailability(
                $proposedRoomId,
                $window,
                $reservationId,
                null
            );

            if ($conflict !== null) {
                $this->pdo->rollBack();
                return $this->failure('The proposed change is not available: ' . $conflict);
            }

            $modificationId = $this->resRepo->createModification([
                'reservation_id'     => $reservationId,
                'proposed_room_id'   => $proposedRoomId,
                'proposed_starts_at' => $window['start_utc'],
                'proposed_ends_at'   => $window['end_utc'],
                'status'             => 'pending',
            ]);

            $this->pdo->commit();

            return [
                'success' => true,
                'message' => 'Change request submitted and is pending administrator review.',
                'data'    => ['id' => $modificationId, 'status' => 'pending'],
            ];
        } catch (Throwable $e) {
            $this->rollBackIfNeeded();
            error_log('requestModification failed: ' . $e->getMessage());

            return $this->failure('Your change request could not be saved. Please try again.');
        }
    }

    /* ==========================================================
     * PUBLIC — ADMIN
     * ========================================================== */

    /**
     * Approve a pending reservation after revalidating the slot.
     */
    public function approveReservation(int $reservationId, int $adminId): array
    {
        try {
            $this->pdo->beginTransaction();

            $reservation = $this->resRepo->findByIdForUpdate($reservationId);

            if ($reservation === null) {
                $this->pdo->rollBack();
                return $this->failure('That reservation no longer exists.');
            }

            if ($reservation['status'] !== 'pending') {
                $this->pdo->rollBack();
                return $this->failure('Only a pending reservation can be approved.');
            }

            $nowUtc   = new DateTimeImmutable('now', new DateTimeZone('UTC'));
            $startUtc = new DateTimeImmutable((string) $reservation['starts_at'], new DateTimeZone('UTC'));

            if ($startUtc < $nowUtc) {
                $this->pdo->rollBack();
                return $this->failure('That reservation starts in the past and can no longer be approved.');
            }

            $window = $this->windowFromUtc(
                (string) $reservation['starts_at'],
                (string) $reservation['ends_at']
            );

            if (!$window['ok']) {
                $this->pdo->rollBack();
                return $this->failure('That reservation has an invalid time range.');
            }

            $this->roomRepo->findRoomForUpdate((int) $reservation['room_id']);

            $conflict = $this->checkRoomSlotAvailability(
                (int) $reservation['room_id'],
                $window,
                $reservationId,
                null
            );

            if ($conflict !== null) {
                $this->pdo->rollBack();
                return $this->failure('This reservation can no longer be approved: ' . $conflict);
            }

            $this->resRepo->updateReservationStatus($reservationId, 'confirmed', [
                'reviewed_by' => $adminId,
                'reviewed_at' => gmdate('Y-m-d H:i:s'),
            ]);

            $this->pdo->commit();

            return [
                'success' => true,
                'message' => 'Reservation approved and confirmed.',
                'data'    => ['id' => $reservationId, 'status' => 'confirmed'],
            ];
        } catch (Throwable $e) {
            $this->rollBackIfNeeded();
            error_log('approveReservation failed: ' . $e->getMessage());

            return $this->failure('The reservation could not be approved. Nothing was changed.');
        }
    }

    /**
     * Reject a pending reservation and store the admin's reason.
     */
    public function rejectReservation(int $reservationId, int $adminId, ?string $reason = null): array
    {
        try {
            $this->pdo->beginTransaction();

            $reservation = $this->resRepo->findByIdForUpdate($reservationId);

            if ($reservation === null) {
                $this->pdo->rollBack();
                return $this->failure('That reservation no longer exists.');
            }

            if ($reservation['status'] !== 'pending') {
                $this->pdo->rollBack();
                return $this->failure('Only a pending reservation can be rejected.');
            }

            $this->roomRepo->findRoomForUpdate((int) $reservation['room_id']);

            $this->resRepo->updateReservationStatus($reservationId, 'rejected', [
                'reviewed_by'         => $adminId,
                'reviewed_at'         => gmdate('Y-m-d H:i:s'),
                'cancellation_reason' => $reason,
            ]);

            $this->pdo->commit();

            return [
                'success' => true,
                'message' => 'Reservation rejected.',
                'data'    => ['id' => $reservationId, 'status' => 'rejected'],
            ];
        } catch (Throwable $e) {
            $this->rollBackIfNeeded();
            error_log('rejectReservation failed: ' . $e->getMessage());

            return $this->failure('The reservation could not be rejected. Nothing was changed.');
        }
    }

    /**
     * Approve a pending modification. If the slot is no longer free, mark the
     * request invalidated and leave the original reservation unchanged.
     */
    public function approveModification(int $modificationId, int $adminId): array
    {
        try {
            $this->pdo->beginTransaction();

            $modification = $this->resRepo->findModificationByIdForUpdate($modificationId);

            if ($modification === null) {
                $this->pdo->rollBack();
                return $this->failure('That change request no longer exists.');
            }

            if ($modification['status'] !== 'pending') {
                $this->pdo->rollBack();
                return $this->failure('Only a pending change request can be approved.');
            }

            $reservation = $this->resRepo->findByIdForUpdate((int) $modification['reservation_id']);

            if ($reservation === null) {
                $this->pdo->rollBack();
                return $this->failure('The original reservation no longer exists.');
            }

            if ($reservation['status'] !== 'confirmed') {
                $this->pdo->rollBack();
                return $this->failure('The original reservation is no longer confirmed, so the change cannot be approved.');
            }

            $this->lockRoomsInOrder([
                (int) $reservation['room_id'],
                (int) $modification['proposed_room_id'],
            ]);

            $window = $this->windowFromUtc(
                (string) $modification['proposed_starts_at'],
                (string) $modification['proposed_ends_at']
            );

            $conflict = null;

            if (!$window['ok']) {
                $conflict = 'The proposed time range is invalid.';
            } else {
                $nowUtc = new DateTimeImmutable('now', new DateTimeZone('UTC'));

                if ($window['start_utc'] < $nowUtc->format('Y-m-d H:i:s')) {
                    $conflict = 'The proposed start time is already in the past.';
                } else {
                    $conflict = $this->checkRoomSlotAvailability(
                        (int) $modification['proposed_room_id'],
                        $window,
                        (int) $reservation['id'],
                        $modificationId
                    );
                }
            }

            if ($conflict !== null) {
                // Terminal state for the request, original booking untouched.
                $this->resRepo->updateModificationStatus($modificationId, 'invalidated', [
                    'reviewed_by'         => $adminId,
                    'reviewed_at'         => gmdate('Y-m-d H:i:s'),
                    'invalidation_reason' => $conflict,
                ]);

                $this->pdo->commit();

                return [
                    'success' => false,
                    'message' => 'Modification could not be approved and was marked as no longer available: ' . $conflict,
                    'data'    => ['id' => $modificationId, 'status' => 'invalidated'],
                ];
            }

            $this->resRepo->updateReservationSchedule(
                (int) $reservation['id'],
                (int) $modification['proposed_room_id'],
                (string) $modification['proposed_starts_at'],
                (string) $modification['proposed_ends_at']
            );

            $this->resRepo->updateModificationStatus($modificationId, 'approved', [
                'reviewed_by' => $adminId,
                'reviewed_at' => gmdate('Y-m-d H:i:s'),
            ]);

            $this->pdo->commit();

            return [
                'success' => true,
                'message' => 'Modification approved and reservation updated.',
                'data'    => ['id' => $modificationId, 'status' => 'approved'],
            ];
        } catch (Throwable $e) {
            $this->rollBackIfNeeded();
            error_log('approveModification failed: ' . $e->getMessage());

            return $this->failure('The change request could not be approved. Nothing was changed.');
        }
    }

    /**
     * Reject a pending modification; the original reservation stays unchanged.
     */
    public function rejectModification(int $modificationId, int $adminId, ?string $reason = null): array
    {
        try {
            $this->pdo->beginTransaction();

            $modification = $this->resRepo->findModificationByIdForUpdate($modificationId);

            if ($modification === null) {
                $this->pdo->rollBack();
                return $this->failure('That change request no longer exists.');
            }

            if ($modification['status'] !== 'pending') {
                $this->pdo->rollBack();
                return $this->failure('Only a pending change request can be rejected.');
            }

            $reservation = $this->resRepo->findByIdForUpdate((int) $modification['reservation_id']);

            if ($reservation === null) {
                $this->pdo->rollBack();
                return $this->failure('The original reservation no longer exists.');
            }

            $this->lockRoomsInOrder([
                (int) $reservation['room_id'],
                (int) $modification['proposed_room_id'],
            ]);

            $this->resRepo->updateModificationStatus($modificationId, 'rejected', [
                'reviewed_by'      => $adminId,
                'reviewed_at'      => gmdate('Y-m-d H:i:s'),
                'rejection_reason' => $reason,
            ]);

            $this->pdo->commit();

            return [
                'success' => true,
                'message' => 'Change request rejected. The original reservation is unchanged.',
                'data'    => ['id' => $modificationId, 'status' => 'rejected'],
            ];
        } catch (Throwable $e) {
            $this->rollBackIfNeeded();
            error_log('rejectModification failed: ' . $e->getMessage());

            return $this->failure('The change request could not be rejected. Nothing was changed.');
        }
    }

    /**
     * Reservation queue rows (oldest first).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getPendingReservations(array $filters = []): array
    {
        return $this->resRepo->findPendingReservations($filters);
    }

    /**
     * Modification queue rows (oldest first).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getPendingModifications(array $filters = []): array
    {
        return $this->resRepo->findPendingModifications($filters);
    }

    /* ==========================================================
     * PRIVATE HELPERS
     * ========================================================== */

    /**
     * Validate a local Africa/Cairo booking window and convert it to UTC.
     *
     * @return array{ok:bool,message?:string,start_utc?:string,end_utc?:string,day_of_week?:int,start_time?:string,end_time?:string}
     */
    private function parseAndValidateWindow(string $startInput, string $endInput): array
    {
        $startInput = trim($startInput);
        $endInput   = trim($endInput);

        if ($startInput === '' || $endInput === '') {
            return ['ok' => false, 'message' => 'Choose both a start time and an end time.'];
        }

        $pattern = '/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?$/';

        if (!preg_match($pattern, $startInput) || !preg_match($pattern, $endInput)) {
            return ['ok' => false, 'message' => 'Enter a valid start and end date and time.'];
        }

        try {
            $cairo = new DateTimeZone('Africa/Cairo');
            $utc   = new DateTimeZone('UTC');

            $startLocal = new DateTimeImmutable(str_replace('T', ' ', $startInput), $cairo);
            $endLocal   = new DateTimeImmutable(str_replace('T', ' ', $endInput), $cairo);
        } catch (Exception $e) {
            return ['ok' => false, 'message' => 'Enter a valid start and end date and time.'];
        }

        if ($startLocal >= $endLocal) {
            return ['ok' => false, 'message' => 'The end time must be after the start time.'];
        }

        if ($startLocal->format('Y-m-d') !== $endLocal->format('Y-m-d')) {
            return ['ok' => false, 'message' => 'A reservation must start and end on the same day.'];
        }

        $durationSeconds = $endLocal->getTimestamp() - $startLocal->getTimestamp();

        if ($durationSeconds < 3600) {
            return ['ok' => false, 'message' => 'A reservation must be at least 1 hour long.'];
        }

        if ($durationSeconds > 43200) {
            return ['ok' => false, 'message' => 'A reservation cannot be longer than 12 hours.'];
        }

        $startUtc = $startLocal->setTimezone($utc);
        $nowUtc   = new DateTimeImmutable('now', $utc);

        if ($startUtc < $nowUtc) {
            return ['ok' => false, 'message' => 'The start time cannot be in the past.'];
        }

        if ($startUtc > $nowUtc->modify('+7 days')) {
            return ['ok' => false, 'message' => 'A reservation can only be made up to 7 days ahead.'];
        }

        return [
            'ok'          => true,
            'start_utc'   => $startUtc->format('Y-m-d H:i:s'),
            'end_utc'     => $endLocal->setTimezone($utc)->format('Y-m-d H:i:s'),
            'day_of_week' => (int) $startLocal->format('w'),
            'start_time'  => $startLocal->format('H:i:s'),
            'end_time'    => $endLocal->format('H:i:s'),
        ];
    }

    /**
     * Rebuild a validation window from stored UTC values (approval flows).
     *
     * @return array{ok:bool,message?:string,start_utc?:string,end_utc?:string,day_of_week?:int,start_time?:string,end_time?:string}
     */
    private function windowFromUtc(string $startUtc, string $endUtc): array
    {
        try {
            $cairo = new DateTimeZone('Africa/Cairo');
            $utc   = new DateTimeZone('UTC');

            $start = (new DateTimeImmutable($startUtc, $utc))->setTimezone($cairo);
            $end   = (new DateTimeImmutable($endUtc, $utc))->setTimezone($cairo);
        } catch (Exception $e) {
            return ['ok' => false, 'message' => 'The stored time range is invalid.'];
        }

        if ($start >= $end) {
            return ['ok' => false, 'message' => 'The stored time range is invalid.'];
        }

        return [
            'ok'          => true,
            'start_utc'   => $startUtc,
            'end_utc'     => $endUtc,
            'day_of_week' => (int) $start->format('w'),
            'start_time'  => $start->format('H:i:s'),
            'end_time'    => $end->format('H:i:s'),
        ];
    }

    /**
     * Check one room slot. MUST be called inside a transaction, after the room
     * row has been locked. Returns null when free, or a readable reason.
     */
    private function checkRoomSlotAvailability(
        int $roomId,
        array $window,
        ?int $excludeReservationId = null,
        ?int $excludeModificationId = null
    ): ?string {
        $room = $this->roomRepo->findRoomForUpdate($roomId);

        if ($room === null) {
            return 'That room no longer exists.';
        }

        if ($room['status'] !== 'active') {
            return 'That room is not available for booking.';
        }

        if ($room['floor_status'] !== 'active') {
            return 'That room is on a floor that is not available for booking.';
        }

        $operatingInterval = $this->roomRepo->findOperatingIntervalContaining(
            $roomId,
            (int) $window['day_of_week'],
            (string) $window['start_time'],
            (string) $window['end_time']
        );

        if ($operatingInterval === null) {
            return 'The requested time is outside that room\'s operating hours.';
        }

        $closures = $this->roomRepo->getUnavailabilityOverlaps(
            $roomId,
            (string) $window['start_utc'],
            (string) $window['end_utc']
        );

        if ($closures !== []) {
            return 'That room is closed during the requested time.';
        }

        $reservations = $this->resRepo->findBlockingOverlaps(
            $roomId,
            (string) $window['start_utc'],
            (string) $window['end_utc'],
            ['pending', 'confirmed'],
            $excludeReservationId
        );

        if ($reservations !== []) {
            return 'That time overlaps another reservation for this room.';
        }

        $modifications = $this->resRepo->findPendingModificationOverlaps(
            $roomId,
            (string) $window['start_utc'],
            (string) $window['end_utc'],
            $excludeModificationId,
            $excludeReservationId
        );

        if ($modifications !== []) {
            return 'That time overlaps a pending change request for this room.';
        }

        return null;
    }

    /**
     * Lock several rooms in ascending ID order to prevent deadlocks.
     *
     * @param int[] $roomIds
     * @return array<int, array<string, mixed>|null> Keyed by room ID.
     */
    private function lockRoomsInOrder(array $roomIds): array
    {
        $ids = [];

        foreach ($roomIds as $roomId) {
            $roomId = (int) $roomId;

            if ($roomId > 0) {
                $ids[$roomId] = $roomId;
            }
        }

        $ids = array_values($ids);
        sort($ids, SORT_NUMERIC);

        $rooms = [];

        foreach ($ids as $roomId) {
            $rooms[$roomId] = $this->roomRepo->findRoomForUpdate($roomId);
        }

        return $rooms;
    }

    /**
     * Standard failure result.
     */
    private function failure(string $message): array
    {
        return [
            'success' => false,
            'message' => $message,
            'data'    => null,
        ];
    }

    /**
     * Roll back only when a transaction is still open.
     */
    private function rollBackIfNeeded(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }
}
