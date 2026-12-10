<?php
/**
 * app/Repositories/ReservationRepository.php
 * Database access for reservations and reservation_modifications — Member 1 (assisting Member 3).
 *
 * Rules:
 * - All queries use PDO prepared statements.
 * - Never start, commit, or roll back transactions here; ReservationService owns transactions.
 * - All reservation and modification DATETIME values are stored in UTC ('Y-m-d H:i:s').
 * - Overlap checks use the half-open rule (existing.start < requested.end AND existing.end > requested.start),
 *   so adjacent bookings (e.g. 10:00–12:00 and 12:00–14:00) do not collide.
 */

class ReservationRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /* ==========================================================
     * RESERVATIONS — READS
     * ========================================================== */

    /**
     * Find one reservation with its room, floor, and student details.
     */
    public function findById(int $reservationId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT res.id,
                    res.student_id,
                    res.room_id,
                    res.starts_at,
                    res.ends_at,
                    res.status,
                    res.reviewed_by,
                    res.reviewed_at,
                    res.cancellation_reason,
                    res.created_at,
                    res.updated_at,
                    r.name         AS room_name,
                    r.category,
                    r.capacity,
                    f.name         AS floor_name,
                    f.floor_number,
                    u.name         AS student_name,
                    u.email        AS student_email
               FROM reservations res
               JOIN rooms  r ON r.id = res.room_id
               JOIN floors f ON f.id = r.floor_id
               JOIN users  u ON u.id = res.student_id
              WHERE res.id = :id
              LIMIT 1'
        );
        $stmt->execute([':id' => $reservationId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * Lock and fetch one reservation row inside an active transaction.
     */
    public function findByIdForUpdate(int $reservationId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id,
                    student_id,
                    room_id,
                    starts_at,
                    ends_at,
                    status,
                    reviewed_by,
                    reviewed_at,
                    cancellation_reason,
                    created_at,
                    updated_at
               FROM reservations
              WHERE id = :id
              LIMIT 1
              FOR UPDATE'
        );
        $stmt->execute([':id' => $reservationId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * List a student's own reservations, optionally filtered by status.
     */
    public function findByStudentId(int $studentId, ?string $status = null): array
    {
        $sql = 'SELECT res.id,
                       res.student_id,
                       res.room_id,
                       res.starts_at,
                       res.ends_at,
                       res.status,
                       res.reviewed_by,
                       res.reviewed_at,
                       res.cancellation_reason,
                       res.created_at,
                       res.updated_at,
                       r.name         AS room_name,
                       r.category,
                       r.capacity,
                       f.name         AS floor_name,
                       f.floor_number
                  FROM reservations res
                  JOIN rooms  r ON r.id = res.room_id
                  JOIN floors f ON f.id = r.floor_id
                 WHERE res.student_id = :student_id';

        $params = [':student_id' => $studentId];

        if ($status !== null && $status !== '') {
            $sql .= ' AND res.status = :status';
            $params[':status'] = $status;
        }

        $sql .= ' ORDER BY res.starts_at DESC, res.id DESC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Find reservations in the same room that overlap [startUtc, endUtc).
     */
    public function findBlockingOverlaps(
        int $roomId,
        string $startUtc,
        string $endUtc,
        array $statuses = ['pending', 'confirmed'],
        ?int $excludeReservationId = null
    ): array {
        if ($statuses === []) {
            return [];
        }

        $placeholders = [];
        $params = [
            ':room_id'   => $roomId,
            ':start_utc' => $startUtc,
            ':end_utc'   => $endUtc,
        ];

        foreach (array_values($statuses) as $index => $status) {
            $key = ':status_' . $index;
            $placeholders[] = $key;
            $params[$key] = (string) $status;
        }

        $sql = 'SELECT id, student_id, room_id, starts_at, ends_at, status
                  FROM reservations
                 WHERE room_id   = :room_id
                   AND status   IN (' . implode(', ', $placeholders) . ')
                   AND starts_at < :end_utc
                   AND ends_at   > :start_utc';

        if ($excludeReservationId !== null) {
            $sql .= ' AND id <> :exclude_id';
            $params[':exclude_id'] = $excludeReservationId;
        }

        $sql .= ' ORDER BY starts_at ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Find pending modification proposals in the same room that overlap [startUtc, endUtc).
     */
    public function findPendingModificationOverlaps(
        int $roomId,
        string $startUtc,
        string $endUtc,
        ?int $excludeModificationId = null,
        ?int $excludeReservationId = null
    ): array {
        $sql = 'SELECT id, reservation_id, proposed_room_id, proposed_starts_at, proposed_ends_at, status
                  FROM reservation_modifications
                 WHERE proposed_room_id   = :room_id
                   AND status             = :status
                   AND proposed_starts_at < :end_utc
                   AND proposed_ends_at   > :start_utc';

        $params = [
            ':room_id'   => $roomId,
            ':status'    => 'pending',
            ':start_utc' => $startUtc,
            ':end_utc'   => $endUtc,
        ];

        if ($excludeModificationId !== null) {
            $sql .= ' AND id <> :exclude_mod_id';
            $params[':exclude_mod_id'] = $excludeModificationId;
        }

        if ($excludeReservationId !== null) {
            $sql .= ' AND reservation_id <> :exclude_res_id';
            $params[':exclude_res_id'] = $excludeReservationId;
        }

        $sql .= ' ORDER BY proposed_starts_at ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /* ==========================================================
     * RESERVATIONS — WRITES
     * ========================================================== */

    /**
     * Insert a new reservation row and return its ID.
     */
    public function createReservation(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO reservations (student_id, room_id, starts_at, ends_at, status)
             VALUES (:student_id, :room_id, :starts_at, :ends_at, :status)'
        );
        $stmt->execute([
            ':student_id' => (int) $data['student_id'],
            ':room_id'    => (int) $data['room_id'],
            ':starts_at'  => (string) $data['starts_at'],
            ':ends_at'    => (string) $data['ends_at'],
            ':status'     => (string) ($data['status'] ?? 'pending'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Update a reservation's status and optional review/cancellation columns.
     */
    public function updateReservationStatus(int $reservationId, string $status, array $extra = []): bool
    {
        $set = ['status = :status'];
        $params = [
            ':status' => $status,
            ':id'     => $reservationId,
        ];

        if (array_key_exists('reviewed_by', $extra)) {
            $set[] = 'reviewed_by = :reviewed_by';
            $params[':reviewed_by'] = $extra['reviewed_by'];
        }
        if (array_key_exists('reviewed_at', $extra)) {
            $set[] = 'reviewed_at = :reviewed_at';
            $params[':reviewed_at'] = $extra['reviewed_at'];
        }
        if (array_key_exists('cancellation_reason', $extra)) {
            $set[] = 'cancellation_reason = :cancellation_reason';
            $params[':cancellation_reason'] = $extra['cancellation_reason'];
        }

        $sql = 'UPDATE reservations SET ' . implode(', ', $set) . ' WHERE id = :id';
        $stmt = $this->pdo->prepare($sql);

        return $stmt->execute($params);
    }

    /**
     * Update a reservation's room and time window (used when approving a modification).
     */
    public function updateReservationSchedule(
        int $reservationId,
        int $roomId,
        string $startUtc,
        string $endUtc
    ): bool {
        $stmt = $this->pdo->prepare(
            'UPDATE reservations
                SET room_id   = :room_id,
                    starts_at = :starts_at,
                    ends_at   = :ends_at
              WHERE id = :id'
        );

        return $stmt->execute([
            ':room_id'   => $roomId,
            ':starts_at' => $startUtc,
            ':ends_at'   => $endUtc,
            ':id'        => $reservationId,
        ]);
    }

    /* ==========================================================
     * RESERVATION MODIFICATIONS — READS & WRITES
     * ========================================================== */

    /**
     * Insert a new modification proposal and return its ID.
     */
    public function createModification(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO reservation_modifications
                 (reservation_id, proposed_room_id, proposed_starts_at, proposed_ends_at, status)
             VALUES
                 (:reservation_id, :proposed_room_id, :proposed_starts_at, :proposed_ends_at, :status)'
        );
        $stmt->execute([
            ':reservation_id'     => (int) $data['reservation_id'],
            ':proposed_room_id'   => (int) $data['proposed_room_id'],
            ':proposed_starts_at' => (string) $data['proposed_starts_at'],
            ':proposed_ends_at'   => (string) $data['proposed_ends_at'],
            ':status'             => (string) ($data['status'] ?? 'pending'),
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Find one modification with its original reservation, student, and both rooms/floors.
     */
    public function findModificationById(int $modificationId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT m.id,
                    m.reservation_id,
                    m.proposed_room_id,
                    m.proposed_starts_at,
                    m.proposed_ends_at,
                    m.status,
                    m.requested_at,
                    m.reviewed_by,
                    m.reviewed_at,
                    m.invalidation_reason,
                    m.rejection_reason,
                    res.student_id,
                    res.room_id              AS original_room_id,
                    res.starts_at            AS original_starts_at,
                    res.ends_at              AS original_ends_at,
                    res.status               AS reservation_status,
                    u.name                   AS student_name,
                    u.email                  AS student_email,
                    orig.name                AS original_room_name,
                    orig.category            AS original_category,
                    orig_f.name              AS original_floor_name,
                    orig_f.floor_number      AS original_floor_number,
                    prop.name                AS proposed_room_name,
                    prop.category            AS proposed_category,
                    prop_f.name              AS proposed_floor_name,
                    prop_f.floor_number      AS proposed_floor_number
               FROM reservation_modifications m
               JOIN reservations res   ON res.id    = m.reservation_id
               JOIN users        u     ON u.id      = res.student_id
               JOIN rooms        orig  ON orig.id   = res.room_id
               JOIN floors       orig_f ON orig_f.id = orig.floor_id
               JOIN rooms        prop  ON prop.id   = m.proposed_room_id
               JOIN floors       prop_f ON prop_f.id = prop.floor_id
              WHERE m.id = :id
              LIMIT 1'
        );
        $stmt->execute([':id' => $modificationId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * Lock and fetch one modification row inside an active transaction.
     */
    public function findModificationByIdForUpdate(int $modificationId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id,
                    reservation_id,
                    proposed_room_id,
                    proposed_starts_at,
                    proposed_ends_at,
                    status,
                    requested_at,
                    reviewed_by,
                    reviewed_at,
                    invalidation_reason,
                    rejection_reason
               FROM reservation_modifications
              WHERE id = :id
              LIMIT 1
              FOR UPDATE'
        );
        $stmt->execute([':id' => $modificationId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * Return the active pending modification for a reservation, if one exists.
     */
    public function findPendingModificationForReservation(int $reservationId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id,
                    reservation_id,
                    proposed_room_id,
                    proposed_starts_at,
                    proposed_ends_at,
                    status,
                    requested_at,
                    reviewed_by,
                    reviewed_at,
                    invalidation_reason,
                    rejection_reason
               FROM reservation_modifications
              WHERE reservation_id = :reservation_id
                AND status         = :status
              LIMIT 1'
        );
        $stmt->execute([
            ':reservation_id' => $reservationId,
            ':status'         => 'pending',
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * Return the most recent modification for a reservation (prioritizing pending),
     * joined with the proposed room and floor details.
     */
    public function findLatestModificationForReservation(int $reservationId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT m.id,
                    m.reservation_id,
                    m.proposed_room_id,
                    m.proposed_starts_at,
                    m.proposed_ends_at,
                    m.status,
                    m.requested_at,
                    m.reviewed_by,
                    m.reviewed_at,
                    m.invalidation_reason,
                    m.rejection_reason,
                    prop.name           AS proposed_room_name,
                    prop.category       AS proposed_category,
                    prop_f.name         AS proposed_floor_name,
                    prop_f.floor_number AS proposed_floor_number
               FROM reservation_modifications m
               JOIN rooms  prop   ON prop.id   = m.proposed_room_id
               JOIN floors prop_f ON prop_f.id = prop.floor_id
              WHERE m.reservation_id = :reservation_id
              ORDER BY (m.status = \'pending\') DESC, m.requested_at DESC, m.id DESC
              LIMIT 1'
        );
        $stmt->execute([':reservation_id' => $reservationId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * Update a modification's status and optional review/reason columns.
     */
    public function updateModificationStatus(int $modificationId, string $status, array $extra = []): bool
    {
        $set = ['status = :status'];
        $params = [
            ':status' => $status,
            ':id'     => $modificationId,
        ];

        if (array_key_exists('reviewed_by', $extra)) {
            $set[] = 'reviewed_by = :reviewed_by';
            $params[':reviewed_by'] = $extra['reviewed_by'];
        }
        if (array_key_exists('reviewed_at', $extra)) {
            $set[] = 'reviewed_at = :reviewed_at';
            $params[':reviewed_at'] = $extra['reviewed_at'];
        }
        if (array_key_exists('rejection_reason', $extra)) {
            $set[] = 'rejection_reason = :rejection_reason';
            $params[':rejection_reason'] = $extra['rejection_reason'];
        }
        if (array_key_exists('invalidation_reason', $extra)) {
            $set[] = 'invalidation_reason = :invalidation_reason';
            $params[':invalidation_reason'] = $extra['invalidation_reason'];
        }

        $sql = 'UPDATE reservation_modifications SET ' . implode(', ', $set) . ' WHERE id = :id';
        $stmt = $this->pdo->prepare($sql);

        return $stmt->execute($params);
    }

    /* ==========================================================
     * QUEUE QUERIES (PENDING RESERVATIONS & MODIFICATIONS)
     * ========================================================== */

    /**
     * List reservations for review (defaults to status = 'pending').
     * Optional filters: status, room_id, limit.
     */
    public function findPendingReservations(array $filters = []): array
    {
        $status = trim((string) ($filters['status'] ?? 'pending'));
        if ($status === '') {
            $status = 'pending';
        }

        $sql = 'SELECT res.id,
                       res.student_id,
                       res.room_id,
                       res.starts_at,
                       res.ends_at,
                       res.status,
                       res.reviewed_by,
                       res.reviewed_at,
                       res.cancellation_reason,
                       res.created_at,
                       u.name         AS student_name,
                       u.email        AS student_email,
                       r.name         AS room_name,
                       r.category,
                       r.capacity,
                       f.name         AS floor_name,
                       f.floor_number
                  FROM reservations res
                  JOIN users  u ON u.id = res.student_id
                  JOIN rooms  r ON r.id = res.room_id
                  JOIN floors f ON f.id = r.floor_id
                 WHERE res.status = :status';

        $params = [':status' => $status];

        if (!empty($filters['room_id'])) {
            $sql .= ' AND res.room_id = :room_id';
            $params[':room_id'] = (int) $filters['room_id'];
        }

        $sql .= ' ORDER BY res.starts_at ASC, res.id ASC';

        if (!empty($filters['limit'])) {
            $sql .= ' LIMIT ' . (int) $filters['limit'];
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * List modification proposals for review (defaults to status = 'pending').
     * Optional filters: status, limit.
     */
    public function findPendingModifications(array $filters = []): array
    {
        $status = trim((string) ($filters['status'] ?? 'pending'));
        if ($status === '') {
            $status = 'pending';
        }

        $sql = 'SELECT m.id,
                       m.reservation_id,
                       m.proposed_room_id,
                       m.proposed_starts_at,
                       m.proposed_ends_at,
                       m.status,
                       m.requested_at,
                       m.reviewed_by,
                       m.reviewed_at,
                       m.rejection_reason,
                       m.invalidation_reason,
                       res.student_id,
                       res.starts_at       AS original_starts_at,
                       res.ends_at         AS original_ends_at,
                       res.status          AS reservation_status,
                       u.name              AS student_name,
                       u.email             AS student_email,
                       orig.name           AS original_room_name,
                       orig.category       AS original_category,
                       orig_f.name         AS original_floor_name,
                       orig_f.floor_number AS original_floor_number,
                       prop.name           AS proposed_room_name,
                       prop.category       AS proposed_category,
                       prop_f.name         AS proposed_floor_name,
                       prop_f.floor_number AS proposed_floor_number
                  FROM reservation_modifications m
                  JOIN reservations res    ON res.id    = m.reservation_id
                  JOIN users        u      ON u.id      = res.student_id
                  JOIN rooms        orig   ON orig.id   = res.room_id
                  JOIN floors       orig_f ON orig_f.id = orig.floor_id
                  JOIN rooms        prop   ON prop.id   = m.proposed_room_id
                  JOIN floors       prop_f ON prop_f.id = prop.floor_id
                 WHERE m.status = :status
                 ORDER BY m.requested_at ASC, m.id ASC';

        $params = [':status' => $status];

        if (!empty($filters['limit'])) {
            $sql .= ' LIMIT ' . (int) $filters['limit'];
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
