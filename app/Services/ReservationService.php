<?php
/**
 * app/Services/ReservationService.php
 * Central reservation and modification engine — Member 3.
 *
 * This is the authoritative source of booking rules. Every module that
 * creates, reviews, changes, or cancels a reservation must use this service.
 * Controllers and views must not write to reservation tables or duplicate
 * overlap/cutoff/status-transition logic.
 *
 * All methods return a consistent result structure:
 *   ['success' => bool, 'message' => string, 'data' => mixed|null]
 *
 * Expected failure 'success' => false with an error category implied by
 * message; callers map these to user-facing messages. Validation/conflict
 * failures never leave partial database changes (transactions are rolled
 * back).
 *
 * Logical methods (docs/api-contracts.md § ReservationService):
 *   createReservation(int $studentId, array $input): array
 *   getStudentReservations(int $studentId, array $filters = []): array
 *   getReservationDetails(int $reservationId, int $actorId): ?array
 *   approveReservation(int $reservationId, int $adminId): array
 *   rejectReservation(int $reservationId, int $adminId, ?string $reason): array
 *   cancelReservation(int $reservationId, int $studentId, ?string $reason): array
 *   requestModification(int $reservationId, int $studentId, array $input): array
 *   approveModification(int $modificationId, int $adminId): array
 *   rejectModification(int $modificationId, int $adminId, ?string $reason): array
 *   getPendingReservations(array $filters = []): array
 *   getPendingModifications(array $filters = []): array
 *
 * Time handling:
 *   - Form input (datetime-local) is Africa/Cairo local time.
 *   - Convert to UTC via toUtc() before persistence.
 *   - Cutoff / advance-window checks use server UTC time as authority.
 */

class ReservationService
{
    private \ReservationRepository $resRepo;
    private \RoomRepository $roomRepo;

    public function __construct(\ReservationRepository $resRepo, \RoomRepository $roomRepo)
    {
        $this->resRepo = $resRepo;
        $this->roomRepo = $roomRepo;
    }

    /* ==========================================================
     * CREATE
     * ========================================================== */

    /**
     * Create a new reservation with status 'pending'.
     *
     * @param int $studentId Authenticated student (from session, never input).
     * @param array $input   Keys: room_id, starts_at, ends_at (local 'Y-m-d H:i')
     * @return array ['success', 'message', 'data' => ['id' => int] on success]
     */
    public function createReservation(int $studentId, array $input): array
    {
        $roomId = (int) ($input['room_id'] ?? 0);
        $startsLocal = (string) ($input['starts_at'] ?? '');
        $endsLocal   = (string) ($input['ends_at'] ?? '');

        // ---- Basic format validation ----
        if ($roomId <= 0) {
            return ['success' => false, 'message' => 'Please select a room.', 'data' => null];
        }
        if ($startsLocal === '' || $endsLocal === '') {
            return ['success' => false, 'message' => 'Please select a start and end time.', 'data' => null];
        }

        try {
            $cairo = new \DateTimeZone('Africa/Cairo');
            $utc   = new \DateTimeZone('UTC');

            $startLocalDt = new \DateTimeImmutable($startsLocal, $cairo);
            $endLocalDt   = new \DateTimeImmutable($endsLocal, $cairo);
        } catch (\Exception $e) {
            return ['success' => false, 'message' => 'Invalid date or time.', 'data' => null];
        }

        if ($endLocalDt <= $startLocalDt) {
            return ['success' => false, 'message' => 'End time must be after start time.', 'data' => null];
        }

        $intervalSeconds = $endLocalDt->getTimestamp() - $startLocalDt->getTimestamp();
        $intervalHours = $intervalSeconds / 3600.0;
        if ($intervalHours < 1.0) {
            return ['success' => false, 'message' => 'Reservation must be at least 1 hour long.', 'data' => null];
        }
        if ($intervalHours > 12.0) {
            return ['success' => false, 'message' => 'Reservation cannot exceed 12 hours.', 'data' => null];
        }

        $nowUtc = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        // No past start (compare local start against now in Cairo).
        $nowCairo = $nowUtc->setTimezone($cairo);
        if ($startLocalDt <= $nowCairo) {
            return ['success' => false, 'message' => 'Start time cannot be in the past.', 'data' => null];
        }

        // Up to 7 days ahead, inclusive.
        $maxStart = $nowCairo->modify('+7 days');
        if ($startLocalDt > $maxStart) {
            return ['success' => false, 'message' => 'Reservations can be made up to 7 days ahead.', 'data' => null];
        }

        $startUtc = $startLocalDt->setTimezone($utc)->format('Y-m-d H:i:s');
        $endUtc   = $endLocalDt->setTimezone($utc)->format('Y-m-d H:i:s');

        // ---- Transaction: lock room, revalidate, insert ----
        $this->resRepo->getPdo()->beginTransaction();
        try {
            $room = $this->roomRepo->findRoomForUpdate($roomId);
            if ($room === null) {
                throw new \Exception('Room not found.');
            }
            if (($room['status'] ?? '') !== 'active') {
                throw new \Exception('This room is not available for booking.');
            }
            if (($room['floor_status'] ?? '') !== 'active') {
                throw new \Exception('This room\'s floor is not active.');
            }

            // Operating-hours containment (local times, single interval).
            $dayOfWeek = (int) $startLocalDt->format('w'); // 0 = Sunday
            $startLocalTime = $startLocalDt->format('H:i:s');
            $endLocalTime   = $endLocalDt->format('H:i:s');
            $interval = $this->roomRepo->findOperatingIntervalContaining(
                $roomId, $dayOfWeek, $startLocalTime, $endLocalTime
            );
            if ($interval === null) {
                throw new \Exception('The requested time is outside the room\'s operating hours.');
            }

            // Closures (UTC window, half-open overlap).
            $closures = $this->roomRepo->getUnavailabilityOverlaps($roomId, $startUtc, $endUtc);
            if ($closures !== []) {
                throw new \Exception('The room is unavailable during part of the requested time.');
            }

            // Blocking reservations: pending or confirmed (exclude none for a new booking).
            $blocking = $this->resRepo->findBlockingOverlaps(
                $roomId, $startUtc, $endUtc, ['pending', 'confirmed']
            );
            if ($blocking !== []) {
                throw new \Exception('The room is already booked (or a request is pending) for that time.');
            }

            // Pending modification proposals block their proposed interval.
            $modBlocks = $this->resRepo->findPendingModificationOverlaps(
                $roomId, $startUtc, $endUtc
            );
            if ($modBlocks !== []) {
                throw new \Exception('The room is blocked by a pending change request for that time.');
            }

            $reservationId = $this->resRepo->createReservation([
                'student_id' => $studentId,
                'room_id'    => $roomId,
                'starts_at'  => $startUtc,
                'ends_at'    => $endUtc,
                'status'     => 'pending',
            ]);

            $this->resRepo->getPdo()->commit();

            return [
                'success' => true,
                'message' => 'Reservation request submitted. An administrator will review it.',
                'data'    => ['id' => $reservationId],
            ];
        } catch (\Exception $e) {
            $this->resRepo->getPdo()->rollBack();
            return ['success' => false, 'message' => $e->getMessage(), 'data' => null];
        }
    }

    /* ==========================================================
     * READ
     * ========================================================== */

    /**
     * All reservations for one student, newest first.
     *
     * @param array $filters Optional: ['status' => '...']
     * @return array Reservation rows.
     */
    public function getStudentReservations(int $studentId, array $filters = []): array
    {
        return $this->resRepo->findStudentReservations($studentId, $filters);
    }

    /**
     * Details for one reservation. Only the owner may view it; returns null
     * for a missing or foreign reservation (caller treats both the same to
     * avoid leaking existence of other students' bookings).
     *
     * @return array|null Row with room/floor/student names, or null.
     */
    public function getReservationDetails(int $reservationId, int $actorId): ?array
    {
        $reservation = $this->resRepo->findById($reservationId);
        if ($reservation === null) {
            return null;
        }
        if ((int) ($reservation['student_id'] ?? 0) !== $actorId) {
            return null;
        }
        return $reservation;
    }

    /* ==========================================================
     * CANCEL
     * ========================================================== */

    /**
     * Cancel a pending or confirmed reservation owned by the student.
     * Must occur at least 2 hours before the original start. Invalidates any
     * pending modification atomically.
     *
     * @return array ['success', 'message']
     */
    public function cancelReservation(int $reservationId, int $studentId, ?string $reason = null): array
    {
        $this->resRepo->getPdo()->beginTransaction();
        try {
            $reservation = $this->resRepo->findByIdForUpdate($reservationId);
            if ($reservation === null) {
                throw new \Exception('Reservation not found.');
            }
            if ((int) ($reservation['student_id'] ?? 0) !== $studentId) {
                throw new \Exception('You can only cancel your own reservations.');
            }
            $status = $reservation['status'] ?? '';
            if (!in_array($status, ['pending', 'confirmed'], true)) {
                throw new \Exception('This reservation cannot be cancelled.');
            }

            $startsUtc = new \DateTimeImmutable($reservation['starts_at'], new \DateTimeZone('UTC'));
            $nowUtc    = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            $cutoff    = $startsUtc->modify('-2 hours');
            if ($nowUtc > $cutoff) {
                throw new \Exception('Cancellation is only allowed at least 2 hours before the start.');
            }

            // Invalidate any pending modification atomically.
            $modification = $this->resRepo->findModificationByIdForUpdate(0); // placeholder, replaced below
            // Find pending modification for this reservation (need a query; add repo method usage):
            $pendingMod = $this->findPendingModificationForReservation($reservationId);
            if ($pendingMod !== null) {
                $this->resRepo->updateModificationStatus(
                    (int) $pendingMod['id'], 'invalidated',
                    ['reviewed_by' => $studentId, 'reviewed_at' => $nowUtc->format('Y-m-d H:i:s'),
                     'invalidation_reason' => 'Reservation cancelled.']
                );
            }

            $this->resRepo->updateReservationStatus(
                $reservationId, 'cancelled',
                ['reviewed_by' => $studentId,
                 'reviewed_at' => $nowUtc->format('Y-m-d H:i:s'),
                 'cancellation_reason' => $reason]
            );

            $this->resRepo->getPdo()->commit();
            return ['success' => true, 'message' => 'Reservation cancelled. The room is released for other students.'];
        } catch (\Exception $e) {
            $this->resRepo->getPdo()->rollBack();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Find the pending modification (if any) for a reservation.
     */
    public function getPendingModificationForReservation(int $reservationId): ?array
    {
        return $this->findPendingModificationForReservation($reservationId);
    }

    /**
     * Find the pending modification (if any) for a reservation.
     * ReservationRepository has no dedicated method, so query inline.
     */
    private function findPendingModificationForReservation(int $reservationId): ?array
    {
        $stmt = $this->resRepo->getPdo()->prepare(
            'SELECT id, reservation_id, proposed_room_id, proposed_starts_at,
                    proposed_ends_at, status, requested_at, reviewed_by,
                    reviewed_at, invalidation_reason, rejection_reason
             FROM   reservation_modifications
             WHERE  reservation_id = :reservation_id
               AND  status = :status
             LIMIT  1'
        );
        $stmt->execute([':reservation_id' => $reservationId, ':status' => 'pending']);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row !== false ? $row : null;
    }

    /* ==========================================================
     * MODIFICATION REQUEST
     * ========================================================== */

    /**
     * Request a change to a confirmed reservation.
     *
     * @param int $studentId Authenticated student (from session).
     * @param array $input   Keys: proposed_room_id, proposed_starts_at,
     *                       proposed_ends_at (local 'Y-m-d H:i'), reason?
     * @return array ['success', 'message']
     */
    public function requestModification(int $studentId, array $input): array
    {
        $reservationId = (int) ($input['reservation_id'] ?? 0);
        $proposedRoomId = (int) ($input['proposed_room_id'] ?? 0);
        $proposedStartLocal = (string) ($input['proposed_starts_at'] ?? '');
        $proposedEndLocal   = (string) ($input['proposed_ends_at'] ?? '');
        $reason = (string) ($input['reason'] ?? '');

        if ($reservationId <= 0) {
            return ['success' => false, 'message' => 'Invalid reservation.', 'data' => null];
        }
        if ($proposedRoomId <= 0) {
            return ['success' => false, 'message' => 'Please select a room.', 'data' => null];
        }
        if ($proposedStartLocal === '' || $proposedEndLocal === '') {
            return ['success' => false, 'message' => 'Please select a start and end time.', 'data' => null];
        }

        try {
            $cairo = new \DateTimeZone('Africa/Cairo');
            $utc   = new \DateTimeZone('UTC');

            $propStartLocalDt = new \DateTimeImmutable($proposedStartLocal, $cairo);
            $propEndLocalDt   = new \DateTimeImmutable($proposedEndLocal, $cairo);
        } catch (\Exception $e) {
            return ['success' => false, 'message' => 'Invalid date or time.', 'data' => null];
        }

        if ($propEndLocalDt <= $propStartLocalDt) {
            return ['success' => false, 'message' => 'End time must be after start time.', 'data' => null];
        }

        $intervalSeconds = $propEndLocalDt->getTimestamp() - $propStartLocalDt->getTimestamp();
        $intervalHours = $intervalSeconds / 3600.0;
        if ($intervalHours < 1.0 || $intervalHours > 12.0) {
            return ['success' => false, 'message' => 'Proposed duration must be between 1 and 12 hours.', 'data' => null];
        }

        $nowUtc = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $nowCairo = $nowUtc->setTimezone($cairo);

        // Request at least 2 hours before the ORIGINAL start.
        $this->resRepo->getPdo()->beginTransaction();
        try {
            $reservation = $this->resRepo->findByIdForUpdate($reservationId);
            if ($reservation === null) {
                throw new \Exception('Reservation not found.');
            }
            if ((int) ($reservation['student_id'] ?? 0) !== $studentId) {
                throw new \Exception('You can only modify your own reservations.');
            }
            if (($reservation['status'] ?? '') !== 'confirmed') {
                throw new \Exception('Only confirmed reservations can be modified.');
            }

            $originalStart = new \DateTimeImmutable($reservation['starts_at'], new \DateTimeZone('UTC'));
            $cutoff = $originalStart->modify('-2 hours');
            if ($nowUtc > $cutoff) {
                throw new \Exception('Change requests must be submitted at least 2 hours before the start.');
            }

            // Only one pending modification per reservation.
            $existingMod = $this->findPendingModificationForReservation($reservationId);
            if ($existingMod !== null) {
                throw new \Exception('A change request is already open for this reservation.');
            }

            $propStartUtc = $propStartLocalDt->setTimezone($utc)->format('Y-m-d H:i:s');
            $propEndUtc   = $propEndLocalDt->setTimezone($utc)->format('Y-m-d H:i:s');

            // Proposed room must be active with active floor.
            $room = $this->roomRepo->findRoomForUpdate($proposedRoomId);
            if ($room === null) {
                throw new \Exception('Proposed room not found.');
            }
            if (($room['status'] ?? '') !== 'active') {
                throw new \Exception('The proposed room is not available.');
            }
            if (($room['floor_status'] ?? '') !== 'active') {
                throw new \Exception('The proposed room\'s floor is not active.');
            }

            // Proposed interval must fit inside one operating interval (local).
            $dayOfWeek = (int) $propStartLocalDt->format('w');
            $interval = $this->roomRepo->findOperatingIntervalContaining(
                $proposedRoomId, $dayOfWeek,
                $propStartLocalDt->format('H:i:s'),
                $propEndLocalDt->format('H:i:s')
            );
            if ($interval === null) {
                throw new \Exception('The proposed time is outside the room\'s operating hours.');
            }

            // Closures on proposed interval.
            $closures = $this->roomRepo->getUnavailabilityOverlaps($proposedRoomId, $propStartUtc, $propEndUtc);
            if ($closures !== []) {
                throw new \Exception('The proposed room is unavailable during part of that time.');
            }

            // Conflicts with pending/confirmed reservations on proposed room,
            // EXCLUDING this reservation's own original interval (a proposal
            // may overlap its own original).
            $blocking = $this->resRepo->findBlockingOverlaps(
                $proposedRoomId, $propStartUtc, $propEndUtc, ['pending', 'confirmed'], $reservationId
            );
            if ($blocking !== []) {
                throw new \Exception('The proposed time conflicts with an existing booking.');
            }

            // Pending modification proposals from OTHER reservations block the
            // proposed interval (exclude none — this reservation has none pending yet).
            $modBlocks = $this->resRepo->findPendingModificationOverlaps(
                $proposedRoomId, $propStartUtc, $propEndUtc
            );
            if ($modBlocks !== []) {
                throw new \Exception('The proposed time is blocked by a pending change request.');
            }

            $this->resRepo->createModification([
                'reservation_id'   => $reservationId,
                'proposed_room_id' => $proposedRoomId,
                'proposed_starts_at' => $propStartUtc,
                'proposed_ends_at'   => $propEndUtc,
                'status'           => 'pending',
            ]);

            $this->resRepo->getPdo()->commit();

            return [
                'success' => true,
                'message' => 'Change request submitted. An administrator will review it.',
                'data'    => null,
            ];
        } catch (\Exception $e) {
            $this->resRepo->getPdo()->rollBack();
            return ['success' => false, 'message' => $e->getMessage(), 'data' => null];
        }
    }

    /* ==========================================================
     * ADMIN REVIEW (Member 5 entry points; kept minimal)
     * ========================================================== */

    public function approveReservation(int $reservationId, int $adminId): array
    {
        $this->resRepo->getPdo()->beginTransaction();
        try {
            $reservation = $this->resRepo->findByIdForUpdate($reservationId);
            if ($reservation === null) {
                throw new \Exception('Reservation not found.');
            }
            if (($reservation['status'] ?? '') !== 'pending') {
                throw new \Exception('Only pending reservations can be approved.');
            }

            // Revalidate availability inside the transaction.
            $startUtc = $reservation['starts_at'];
            $endUtc   = $reservation['ends_at'];
            $roomId   = (int) $reservation['room_id'];

            $room = $this->roomRepo->findRoomForUpdate($roomId);
            if ($room === null || ($room['status'] ?? '') !== 'active') {
                throw new \Exception('Room is no longer available.');
            }
            if (($room['floor_status'] ?? '') !== 'active') {
                throw new \Exception('Room floor is no longer active.');
            }

            $blocking = $this->resRepo->findBlockingOverlaps($roomId, $startUtc, $endUtc, ['pending', 'confirmed'], $reservationId);
            if ($blocking !== []) {
                throw new \Exception('The room is now booked for that time; cannot confirm.');
            }

            $this->resRepo->updateReservationStatus(
                $reservationId, 'confirmed',
                ['reviewed_by' => $adminId, 'reviewed_at' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s')]
            );
            $this->resRepo->getPdo()->commit();
            return ['success' => true, 'message' => 'Reservation confirmed.'];
        } catch (\Exception $e) {
            $this->resRepo->getPdo()->rollBack();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function rejectReservation(int $reservationId, int $adminId, ?string $reason = null): array
    {
        $this->resRepo->getPdo()->beginTransaction();
        try {
            $reservation = $this->resRepo->findByIdForUpdate($reservationId);
            if ($reservation === null) {
                throw new \Exception('Reservation not found.');
            }
            if (($reservation['status'] ?? '') !== 'pending') {
                throw new \Exception('Only pending reservations can be rejected.');
            }

            $this->resRepo->updateReservationStatus(
                $reservationId, 'rejected',
                ['reviewed_by' => $adminId,
                 'reviewed_at' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s'),
                 'cancellation_reason' => $reason]
            );
            $this->resRepo->getPdo()->commit();
            return ['success' => true, 'message' => 'Reservation rejected.'];
        } catch (\Exception $e) {
            $this->resRepo->getPdo()->rollBack();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function approveModification(int $modificationId, int $adminId): array
    {
        $this->resRepo->getPdo()->beginTransaction();
        try {
            $modification = $this->resRepo->findModificationByIdForUpdate($modificationId);
            if ($modification === null) {
                throw new \Exception('Modification request not found.');
            }
            if (($modification['status'] ?? '') !== 'pending') {
                throw new \Exception('Only pending modifications can be approved.');
            }

            $reservationId = (int) $modification['reservation_id'];
            $reservation = $this->resRepo->findByIdForUpdate($reservationId);
            if ($reservation === null) {
                throw new \Exception('Reservation not found.');
            }

            // Revalidate proposed interval against current state.
            $propStartUtc = $modification['proposed_starts_at'];
            $propEndUtc   = $modification['proposed_ends_at'];
            $roomId       = (int) $modification['proposed_room_id'];

            $room = $this->roomRepo->findRoomForUpdate($roomId);
            if ($room === null || ($room['status'] ?? '') !== 'active') {
                throw new \Exception('Proposed room is no longer available.');
            }
            if (($room['floor_status'] ?? '') !== 'active') {
                throw new \Exception('Proposed room floor is no longer active.');
            }

            // Convert proposed UTC to local for operating-hours check.
            $propStartLocal = new \DateTimeImmutable($propStartUtc, new \DateTimeZone('UTC'));
            $propStartLocal->setTimezone(new \DateTimeZone('Africa/Cairo'));
            $propEndLocal = new \DateTimeImmutable($propEndUtc, new \DateTimeZone('UTC'));
            $propEndLocal->setTimezone(new \DateTimeZone('Africa/Cairo'));

            $dayOfWeek = (int) $propStartLocal->format('w');
            $interval = $this->roomRepo->findOperatingIntervalContaining(
                $roomId, $dayOfWeek,
                $propStartLocal->format('H:i:s'),
                $propEndLocal->format('H:i:s')
            );
            if ($interval === null) {
                throw new \Exception('Proposed time is outside operating hours; request invalidated.');
            }

            $closures = $this->roomRepo->getUnavailabilityOverlaps($roomId, $propStartUtc, $propEndUtc);
            if ($closures !== []) {
                throw new \Exception('Proposed room is unavailable; request invalidated.');
            }

            // Conflict with other pending/confirmed reservations, excluding
            // this reservation's own original interval.
            $blocking = $this->resRepo->findBlockingOverlaps(
                $roomId, $propStartUtc, $propEndUtc, ['pending', 'confirmed'], $reservationId
            );
            if ($blocking !== []) {
                // Not valid — invalidate the proposal, preserve original.
                $this->resRepo->updateModificationStatus(
                    $modificationId, 'invalidated',
                    ['reviewed_by' => $adminId,
                     'reviewed_at' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s'),
                     'invalidation_reason' => 'No longer valid: room unavailable for the proposed time.']
                );
                $this->resRepo->getPdo()->commit();
                return ['success' => false, 'message' => 'Change request could not be approved and was invalidated.'];
            }

            // Apply: update original reservation schedule, approve modification.
            $this->resRepo->updateReservationSchedule(
                $reservationId, $roomId, $propStartUtc, $propEndUtc
            );
            $this->resRepo->updateModificationStatus(
                $modificationId, 'approved',
                ['reviewed_by' => $adminId,
                 'reviewed_at' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s')]
            );
            $this->resRepo->getPdo()->commit();
            return ['success' => true, 'message' => 'Change request approved. Reservation updated.'];
        } catch (\Exception $e) {
            $this->resRepo->getPdo()->rollBack();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function rejectModification(int $modificationId, int $adminId, ?string $reason = null): array
    {
        $this->resRepo->getPdo()->beginTransaction();
        try {
            $modification = $this->resRepo->findModificationByIdForUpdate($modificationId);
            if ($modification === null) {
                throw new \Exception('Modification request not found.');
            }
            if (($modification['status'] ?? '') !== 'pending') {
                throw new \Exception('Only pending modifications can be rejected.');
            }

            $this->resRepo->updateModificationStatus(
                $modificationId, 'rejected',
                ['reviewed_by' => $adminId,
                 'reviewed_at' => (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s'),
                 'rejection_reason' => $reason]
            );
            $this->resRepo->getPdo()->commit();
            return ['success' => true, 'message' => 'Change request rejected.'];
        } catch (\Exception $e) {
            $this->resRepo->getPdo()->rollBack();
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    public function getPendingReservations(array $filters = []): array
    {
        return $this->resRepo->findPendingReservations($filters);
    }

    public function getPendingModifications(array $filters = []): array
    {
        return $this->resRepo->findPendingModifications($filters);
    }

    /* ==========================================================
     * INTERNAL
     * ========================================================== */

    /**
     * Expose the shared PDO connection for transaction control. Kept on the
     * repository so ReservationService coordinates the single connection.
     */
    private function getPdo(): \PDO
    {
        return $this->resRepo->getPdo();
    }
}
