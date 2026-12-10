<?php
/**
 * app/Repositories/ReservationRepository.php
 * Database access for reservations and reservation modifications — Member 3.
 *
 * All queries use PDO prepared statements; no value is ever interpolated
 * into SQL text. Business rules (validation, overlap logic, status
 * transitions) live in ReservationService — this class only reads and writes
 * rows and never makes independent booking-policy decisions.
 *
 * === Agreed shared contract (docs/api-contracts.md § ReservationRepository) ===
 *   findById(int $reservationId): ?array
 *   findByIdForUpdate(int $reservationId): ?array
 *   findBlockingOverlaps(int $roomId, string $startUtc, string $endUtc,
 *       array $statuses, ?int $excludeReservationId = null): array
 *   findPendingModificationOverlaps(int $roomId, string $startUtc, string $endUtc,
 *       ?int $excludeModificationId = null): array
 *   createReservation(array $data): int
 *   updateReservationStatus(int $reservationId, string $status,
 *       array $reviewData = []): bool
 *   updateReservationSchedule(int $reservationId, int $roomId,
 *       string $startUtc, string $endUtc): bool
 *   createModification(array $data): int
 *   findModificationById(int $modificationId): ?array
 *   findModificationByIdForUpdate(int $modificationId): ?array
 *   updateModificationStatus(int $modificationId, string $status,
 *       array $reviewData = []): bool
 *
 * === Extensions agreed for Member 4 / Member 5 ===
 *   findStudentReservations(int $studentId, array $filters = []): array
 *   findPendingReservations(array $filters = []): array
 *   findPendingModifications(array $filters = []): array
 *
 * Transaction notice:
 *   - findByIdForUpdate() / findModificationByIdForUpdate() issue
 *     SELECT ... FOR UPDATE and MUST be called inside an already-started
 *     PDO transaction on this same connection.
 *   - This class never begins, commits, or rolls back transactions.
 */

class ReservationRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Expose the shared PDO connection so ReservationService can coordinate
     * transactions on the single connection used by both repositories.
     */
    public function getPdo(): PDO
    {
        return $this->pdo;
    }

    /* ==========================================================
     * RESERVATIONS — read
     * ========================================================== */

    /**
     * @return array|null The reservation row with room/student names, or null.
     */
    public function findById(int $reservationId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.id, r.student_id, r.room_id, r.starts_at, r.ends_at, r.status,
                    r.reviewed_by, r.reviewed_at, r.cancellation_reason, r.created_at,
                    u.name AS student_name, u.email AS student_email,
                    rm.name AS room_name, f.name AS floor_name, f.floor_number
             FROM   reservations r
             JOIN   users u ON u.id = r.student_id
             JOIN   rooms rm ON rm.id = r.room_id
             JOIN   floors f ON f.id = rm.floor_id
             WHERE  r.id = :id
             LIMIT  1'
        );
        $stmt->execute([':id' => $reservationId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row !== false ? $row : null;
    }

    /**
     * Reservation row locked with SELECT ... FOR UPDATE for the remainder of
     * the enclosing transaction. Must be called inside a transaction.
     *
     * @return array|null
     */
    public function findByIdForUpdate(int $reservationId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT r.id, r.student_id, r.room_id, r.starts_at, r.ends_at, r.status,
                    r.reviewed_by, r.reviewed_at, r.cancellation_reason
             FROM   reservations r
             WHERE  r.id = :id
             LIMIT  1
             FOR    UPDATE'
        );
        $stmt->execute([':id' => $reservationId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row !== false ? $row : null;
    }

    /**
     * Existing reservations (with given statuses) that half-overlap the
     * requested UTC interval on a room.
     *
     * Overlap rule (half-open): existing.starts_at < :end AND existing.ends_at > :start.
     *
     * @param int[]       $statuses        e.g. ['pending', 'confirmed']
     * @param int|null    $excludeReservationId reservation to ignore (own proposal)
     * @return array
     */
    public function findBlockingOverlaps(
        int $roomId,
        string $startUtc,
        string $endUtc,
        array $statuses,
        ?int $excludeReservationId = null
    ): array {
        $placeholders = [];
        $params = [
            ':room_id'   => $roomId,
            ':start_utc' => $startUtc,
            ':end_utc'   => $endUtc,
        ];
        foreach ($statuses as $i => $status) {
            $key   = ":status_{$i}";
            $placeholders[] = $key;
            $params[$key] = $status;
        }
        $placeholdersSql = implode(',', $placeholders);

        $sql = 'SELECT id, room_id, student_id, starts_at, ends_at, status
                FROM   reservations
                WHERE  room_id = :room_id
                  AND  status IN (' . $placeholdersSql . ')
                  AND  starts_at < :end_utc
                  AND  ends_at   > :start_utc';

        if ($excludeReservationId !== null) {
            $sql .= ' AND id <> :exclude_id';
            $params[':exclude_id'] = $excludeReservationId;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Pending modification proposals that half-overlap the requested UTC
     * interval on a room (proposed interval).
     *
     * @param int|null $excludeModificationId proposal to ignore (its own review)
     * @return array
     */
    public function findPendingModificationOverlaps(
        int $roomId,
        string $startUtc,
        string $endUtc,
        ?int $excludeModificationId = null
    ): array {
        $params = [
            ':room_id'    => $roomId,
            ':start_utc'  => $startUtc,
            ':end_utc'    => $endUtc,
            ':mod_status' => 'pending',
        ];

        $sql = 'SELECT id, reservation_id, proposed_room_id, proposed_starts_at,
                       proposed_ends_at, status
                FROM   reservation_modifications
                WHERE  proposed_room_id = :room_id
                  AND  status = :mod_status
                  AND  proposed_starts_at < :end_utc
                  AND  proposed_ends_at   > :start_utc';

        if ($excludeModificationId !== null) {
            $sql .= ' AND id <> :exclude_id';
            $params[':exclude_id'] = $excludeModificationId;
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * All reservations for one student, newest first, optionally filtered by
     * status.
     *
     * @param array $filters Optional: ['status' => 'pending'|'confirmed'|...]
     * @return array
     */
    public function findStudentReservations(int $studentId, array $filters = []): array
    {
        $sql = 'SELECT r.id, r.room_id, r.starts_at, r.ends_at, r.status,
                       r.cancellation_reason, r.created_at,
                       rm.name AS room_name, f.name AS floor_name, f.floor_number,
                       rm.category
                FROM   reservations r
                JOIN   rooms rm ON rm.id = r.room_id
                JOIN   floors f ON f.id = rm.floor_id
                WHERE  r.student_id = :student_id';
        $params = [':student_id' => $studentId];

        if (isset($filters['status']) && $filters['status'] !== '') {
            $sql .= ' AND r.status = :status';
            $params[':status'] = $filters['status'];
        }

        $sql .= ' ORDER BY r.starts_at DESC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * All pending reservations across the system (admin queue).
     *
     * @return array
     */
    public function findPendingReservations(array $filters = []): array
    {
        $sql = 'SELECT r.id, r.student_id, r.room_id, r.starts_at, r.ends_at,
                       r.status, r.created_at,
                       u.name AS student_name, u.email AS student_email,
                       rm.name AS room_name, f.name AS floor_name
                FROM   reservations r
                JOIN   users u ON u.id = r.student_id
                JOIN   rooms rm ON rm.id = r.room_id
                JOIN   floors f ON f.id = rm.floor_id
                WHERE  r.status = :status
                ORDER  BY r.starts_at ASC';
        $params = [':status' => 'pending'];

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /* ==========================================================
     * RESERVATIONS — write
     * ========================================================== */

    /**
     * @param array $data Keys: student_id, room_id, starts_at, ends_at (UTC)
     * @return int The new reservation ID.
     */
    public function createReservation(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO reservations
                    (student_id, room_id, starts_at, ends_at, status, created_at, updated_at)
             VALUES (:student_id, :room_id, :starts_at, :ends_at, :status, NOW(), NOW())'
        );
        $stmt->execute([
            ':student_id' => $data['student_id'],
            ':room_id'    => $data['room_id'],
            ':starts_at'  => $data['starts_at'],
            ':ends_at'    => $data['ends_at'],
            ':status'     => $data['status'] ?? 'pending',
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Change a reservation's status. Optionally records review metadata
     * (reviewed_by, reviewed_at, cancellation_reason).
     *
     * @param array $reviewData Optional keys: reviewed_by, reviewed_at,
     *                          cancellation_reason
     * @return bool
     */
    public function updateReservationStatus(
        int $reservationId,
        string $status,
        array $reviewData = []
    ): bool {
        $set = ['status = :status'];
        $params = [':reservation_id' => $reservationId, ':status' => $status];

        if (!empty($reviewData['reviewed_by'])) {
            $set[] = 'reviewed_by = :reviewed_by';
            $params[':reviewed_by'] = $reviewData['reviewed_by'];
        }
        if (!empty($reviewData['reviewed_at'])) {
            $set[] = 'reviewed_at = :reviewed_at';
            $params[':reviewed_at'] = $reviewData['reviewed_at'];
        }
        if (isset($reviewData['cancellation_reason'])) {
            $set[] = 'cancellation_reason = :cancellation_reason';
            $params[':cancellation_reason'] = $reviewData['cancellation_reason'];
        }

        $stmt = $this->pdo->prepare(
            'UPDATE reservations SET ' . implode(', ', $set) . ' WHERE id = :reservation_id'
        );
        return $stmt->execute($params);
    }

    /**
     * Update a confirmed reservation's room and schedule (used when a
     * modification is approved).
     *
     * @return bool
     */
    public function updateReservationSchedule(
        int $reservationId,
        int $roomId,
        string $startUtc,
        string $endUtc
    ): bool {
        $stmt = $this->pdo->prepare(
            'UPDATE reservations
             SET    room_id = :room_id,
                    starts_at = :starts_at,
                    ends_at = :ends_at,
                    updated_at = NOW()
             WHERE  id = :reservation_id'
        );
        return $stmt->execute([
            ':reservation_id' => $reservationId,
            ':room_id'        => $roomId,
            ':starts_at'      => $startUtc,
            ':ends_at'        => $endUtc,
        ]);
    }

    /* ==========================================================
     * RESERVATION MODIFICATIONS — read
     * ========================================================== */

    /**
     * @return array|null The modification row, or null.
     */
    public function findModificationById(int $modificationId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, reservation_id, proposed_room_id, proposed_starts_at,
                    proposed_ends_at, status, requested_at, reviewed_by,
                    reviewed_at, invalidation_reason, rejection_reason
             FROM   reservation_modifications
             WHERE  id = :id
             LIMIT  1'
        );
        $stmt->execute([':id' => $modificationId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row !== false ? $row : null;
    }

    /**
     * Modification row locked with SELECT ... FOR UPDATE. Must be called
     * inside a transaction.
     *
     * @return array|null
     */
    public function findModificationByIdForUpdate(int $modificationId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, reservation_id, proposed_room_id, proposed_starts_at,
                    proposed_ends_at, status
             FROM   reservation_modifications
             WHERE  id = :id
             LIMIT  1
             FOR    UPDATE'
        );
        $stmt->execute([':id' => $modificationId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row !== false ? $row : null;
    }

    /**
     * All pending modification proposals across the system (admin queue).
     *
     * @return array
     */
    public function findPendingModifications(array $filters = []): array
    {
        $sql = 'SELECT m.id, m.reservation_id, m.proposed_room_id,
                       m.proposed_starts_at, m.proposed_ends_at, m.status,
                       m.requested_at, m.rejection_reason, m.invalidation_reason,
                       r.starts_at AS original_starts_at, r.ends_at AS original_ends_at,
                       rm.name AS room_name, f.name AS floor_name,
                       u.name AS student_name
                FROM   reservation_modifications m
                JOIN   reservations r ON r.id = m.reservation_id
                JOIN   rooms rm ON rm.id = r.room_id
                JOIN   floors f ON f.id = rm.floor_id
                JOIN   users u ON u.id = r.student_id
                WHERE  m.status = :status
                ORDER  BY m.requested_at ASC';
        $params = [':status' => 'pending'];

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /* ==========================================================
     * RESERVATION MODIFICATIONS — write
     * ========================================================== */

    /**
     * @param array $data Keys: reservation_id, proposed_room_id,
     *                    proposed_starts_at, proposed_ends_at (UTC),
     *                    status, reason?
     * @return int The new modification ID.
     */
    public function createModification(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO reservation_modifications
                    (reservation_id, proposed_room_id, proposed_starts_at,
                     proposed_ends_at, status, requested_at)
             VALUES (:reservation_id, :proposed_room_id, :proposed_starts_at,
                     :proposed_ends_at, :status, NOW())'
        );
        $stmt->execute([
            ':reservation_id'   => $data['reservation_id'],
            ':proposed_room_id' => $data['proposed_room_id'],
            ':proposed_starts_at' => $data['proposed_starts_at'],
            ':proposed_ends_at'   => $data['proposed_ends_at'],
            ':status'           => $data['status'] ?? 'pending',
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Change a modification's status. Optionally records review metadata and
     * a rejection/invalidation reason.
     *
     * @param array $reviewData Optional keys: reviewed_by, reviewed_at,
     *                          rejection_reason, invalidation_reason
     * @return bool
     */
    public function updateModificationStatus(
        int $modificationId,
        string $status,
        array $reviewData = []
    ): bool {
        $set = ['status = :status'];
        $params = [':modification_id' => $modificationId, ':status' => $status];

        if (!empty($reviewData['reviewed_by'])) {
            $set[] = 'reviewed_by = :reviewed_by';
            $params[':reviewed_by'] = $reviewData['reviewed_by'];
        }
        if (!empty($reviewData['reviewed_at'])) {
            $set[] = 'reviewed_at = :reviewed_at';
            $params[':reviewed_at'] = $reviewData['reviewed_at'];
        }
        if (isset($reviewData['rejection_reason'])) {
            $set[] = 'rejection_reason = :rejection_reason';
            $params[':rejection_reason'] = $reviewData['rejection_reason'];
        }
        if (isset($reviewData['invalidation_reason'])) {
            $set[] = 'invalidation_reason = :invalidation_reason';
            $params[':invalidation_reason'] = $reviewData['invalidation_reason'];
        }

        $stmt = $this->pdo->prepare(
            'UPDATE reservation_modifications SET ' . implode(', ', $set) .
            ' WHERE id = :modification_id'
        );
        return $stmt->execute($params);
    }
}
