<?php
/**
 * app/Repositories/ReservationRepository.php
 * PDO queries for reservations and modification requests.
 *
 * Ownership: Member 1 (assisting Member 3). See docs/backend.md §1.
 *
 * This class only reads and writes rows with prepared statements. It never
 * starts, commits or rolls back a transaction: ReservationService (Member 3)
 * owns the transaction and the booking rules.
 *
 * Reservation and modification timestamps are UTC 'Y-m-d H:i:s' strings.
 * Overlap checks use the half-open rule:
 *
 *     existing.starts_at < requested_end
 * AND existing.ends_at   > requested_start
 *
 * so adjacent bookings (10:00-12:00 and 12:00-14:00) do not collide.
 */

class ReservationRepository
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /* ==========================================================
     * RESERVATIONS
     * ========================================================== */

    /**
     * One reservation with its student, room and floor.
     *
     * @return array<string, mixed>|null
     */
    public function findById(int $reservationId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT res.id, res.student_id, res.room_id, res.starts_at, res.ends_at,
                    res.status, res.reviewed_by, res.reviewed_at,
                    res.cancellation_reason, res.created_at, res.updated_at,
                    r.name  AS room_name,
                    r.category,
                    r.capacity,
                    f.name  AS floor_name,
                    f.floor_number,
                    u.name  AS student_name,
                    u.email AS student_email
             FROM   reservations res
             JOIN   users  u ON u.id = res.student_id
             JOIN   rooms  r ON r.id = res.room_id
             JOIN   floors f ON f.id = r.floor_id
             WHERE  res.id = :id
             LIMIT  1'
        );
        $stmt->execute([':id' => $reservationId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * The same reservation locked for the rest of the transaction.
     *
     * @return array<string, mixed>|null
     */
    public function findByIdForUpdate(int $reservationId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, student_id, room_id, starts_at, ends_at, status,
                    reviewed_by, reviewed_at, cancellation_reason,
                    created_at, updated_at
             FROM   reservations
             WHERE  id = :id
             LIMIT  1
             FOR    UPDATE'
        );
        $stmt->execute([':id' => $reservationId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * A student's reservations, newest start first.
     *
     * @param string|null $status Optional 'pending' | 'confirmed' | 'rejected' | 'cancelled'.
     * @return array<int, array<string, mixed>>
     */
    public function findByStudentId(int $studentId, ?string $status = null): array
    {
        $sql = 'SELECT res.id, res.student_id, res.room_id, res.starts_at, res.ends_at,
                       res.status, res.reviewed_by, res.reviewed_at,
                       res.cancellation_reason, res.created_at, res.updated_at,
                       r.name  AS room_name,
                       r.category,
                       r.capacity,
                       f.name  AS floor_name,
                       f.floor_number
                FROM   reservations res
                JOIN   rooms  r ON r.id = res.room_id
                JOIN   floors f ON f.id = r.floor_id
                WHERE  res.student_id = :student_id';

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
     * Reservations that block a room during the requested UTC window.
     *
     * @param string[] $statuses               Blocking statuses (pending, confirmed).
     * @param int|null $excludeReservationId   Ignore this reservation (e.g. when revalidating).
     * @return array<int, array<string, mixed>>
     */
    public function findBlockingOverlaps(
        int $roomId,
        string $startUtc,
        string $endUtc,
        array $statuses = ['pending', 'confirmed'],
        ?int $excludeReservationId = null
    ): array {
        $statuses = array_values(array_intersect($statuses, ['pending', 'confirmed']));

        if ($statuses === []) {
            return [];
        }

        $placeholders = [];
        $params = [
            ':room_id'   => $roomId,
            ':start_utc' => $startUtc,
            ':end_utc'   => $endUtc,
        ];

        foreach ($statuses as $index => $status) {
            $key = ':status_' . $index;
            $placeholders[] = $key;
            $params[$key] = $status;
        }

        $sql = 'SELECT id, student_id, room_id, starts_at, ends_at, status
                FROM   reservations
                WHERE  room_id   = :room_id
                AND    status    IN (' . implode(', ', $placeholders) . ')
                AND    starts_at < :end_utc
                AND    ends_at   > :start_utc';

        if ($excludeReservationId !== null) {
            $sql .= ' AND id <> :exclude_id';
            $params[':exclude_id'] = $excludeReservationId;
        }

        $sql .= ' ORDER BY starts_at ASC, id ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Pending modification proposals that block a room during the window.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findPendingModificationOverlaps(
        int $roomId,
        string $startUtc,
        string $endUtc,
        ?int $excludeModificationId = null,
        ?int $excludeReservationId = null
    ): array {
        $sql = 'SELECT id, reservation_id, proposed_room_id,
                       proposed_starts_at, proposed_ends_at, status
                FROM   reservation_modifications
                WHERE  proposed_room_id   = :room_id
                AND    status             = :status
                AND    proposed_starts_at < :end_utc
                AND    proposed_ends_at   > :start_utc';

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

        $sql .= ' ORDER BY proposed_starts_at ASC, id ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Insert a reservation and return its new ID.
     *
     * @param array $data Keys: student_id, room_id, starts_at, ends_at, optional status.
     */
    public function createReservation(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO reservations (student_id, room_id, starts_at, ends_at, status)
             VALUES (:student_id, :room_id, :starts_at, :ends_at, :status)'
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
     * Change a reservation status, optionally recording review/cancel details.
     *
     * @param array $extra Allowed keys: reviewed_by, reviewed_at, cancellation_reason.
     */
    public function updateReservationStatus(int $reservationId, string $status, array $extra = []): bool
    {
        $sets = ['status = :status'];
        $params = [
            ':status' => $status,
            ':id'     => $reservationId,
        ];

        $allowed = ['reviewed_by', 'reviewed_at', 'cancellation_reason'];

        foreach ($allowed as $column) {
            if (array_key_exists($column, $extra)) {
                $sets[] = $column . ' = :' . $column;
                $params[':' . $column] = $extra[$column];
            }
        }

        $sql = 'UPDATE reservations SET ' . implode(', ', $sets) . ' WHERE id = :id';

        $stmt = $this->pdo->prepare($sql);

        return $stmt->execute($params);
    }

    /**
     * Apply an approved modification's room and time to the reservation.
     */
    public function updateReservationSchedule(
        int $reservationId,
        int $roomId,
        string $startUtc,
        string $endUtc
    ): bool {
        $stmt = $this->pdo->prepare(
            'UPDATE reservations
             SET    room_id   = :room_id,
                    starts_at = :starts_at,
                    ends_at   = :ends_at
             WHERE  id        = :id'
        );

        return $stmt->execute([
            ':room_id'   => $roomId,
            ':starts_at' => $startUtc,
            ':ends_at'   => $endUtc,
            ':id'        => $reservationId,
        ]);
    }

    /* ==========================================================
     * MODIFICATIONS
     * ========================================================== */

    /**
     * Insert a modification request and return its new ID.
     *
     * @param array $data Keys: reservation_id, proposed_room_id,
     *                    proposed_starts_at, proposed_ends_at, optional status.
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
            ':reservation_id'     => $data['reservation_id'],
            ':proposed_room_id'   => $data['proposed_room_id'],
            ':proposed_starts_at' => $data['proposed_starts_at'],
            ':proposed_ends_at'   => $data['proposed_ends_at'],
            ':status'             => $data['status'] ?? 'pending',
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * One modification with the original reservation and the proposal.
     *
     * @return array<string, mixed>|null
     */
    public function findModificationById(int $modificationId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT m.id, m.reservation_id, m.proposed_room_id,
                    m.proposed_starts_at, m.proposed_ends_at, m.status,
                    m.requested_at, m.reviewed_by, m.reviewed_at,
                    m.invalidation_reason, m.rejection_reason,
                    res.student_id,
                    res.starts_at AS original_starts_at,
                    res.ends_at   AS original_ends_at,
                    res.status    AS reservation_status,
                    u.name        AS student_name,
                    u.email       AS student_email,
                    orig.name     AS original_room_name,
                    orig.category AS original_category,
                    orig.capacity AS original_capacity,
                    orig_floor.name         AS original_floor_name,
                    orig_floor.floor_number AS original_floor_number,
                    prop.name     AS proposed_room_name,
                    prop.category AS proposed_category,
                    prop.capacity AS proposed_capacity,
                    prop_floor.name         AS proposed_floor_name,
                    prop_floor.floor_number AS proposed_floor_number
             FROM   reservation_modifications m
             JOIN   reservations res       ON res.id = m.reservation_id
             JOIN   users u                ON u.id  = res.student_id
             JOIN   rooms orig             ON orig.id = res.room_id
             JOIN   floors orig_floor      ON orig_floor.id = orig.floor_id
             JOIN   rooms prop             ON prop.id = m.proposed_room_id
             JOIN   floors prop_floor      ON prop_floor.id = prop.floor_id
             WHERE  m.id = :id
             LIMIT  1'
        );
        $stmt->execute([':id' => $modificationId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * The modification row locked for the rest of the transaction.
     *
     * @return array<string, mixed>|null
     */
    public function findModificationByIdForUpdate(int $modificationId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, reservation_id, proposed_room_id,
                    proposed_starts_at, proposed_ends_at, status,
                    requested_at, reviewed_by, reviewed_at,
                    invalidation_reason, rejection_reason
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
     * The open modification for a reservation, if there is one.
     *
     * @return array<string, mixed>|null
     */
    public function findPendingModificationForReservation(int $reservationId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT *
             FROM   reservation_modifications
             WHERE  reservation_id = :reservation_id
             AND    status         = :status
             LIMIT  1'
        );
        $stmt->execute([
            ':reservation_id' => $reservationId,
            ':status'         => 'pending',
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * The most recent modification for a reservation. A pending request wins
     * over older decisions so the UI always shows the open request.
     *
     * @return array<string, mixed>|null
     */
    public function findLatestModificationForReservation(int $reservationId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT m.id, m.reservation_id, m.proposed_room_id,
                    m.proposed_starts_at, m.proposed_ends_at, m.status,
                    m.requested_at, m.reviewed_by, m.reviewed_at,
                    m.invalidation_reason, m.rejection_reason,
                    prop.name     AS proposed_room_name,
                    prop.category AS proposed_category,
                    prop.capacity AS proposed_capacity,
                    prop_floor.name         AS proposed_floor_name,
                    prop_floor.floor_number AS proposed_floor_number
             FROM   reservation_modifications m
             JOIN   rooms prop        ON prop.id = m.proposed_room_id
             JOIN   floors prop_floor ON prop_floor.id = prop.floor_id
             WHERE  m.reservation_id = :reservation_id
             ORDER  BY (m.status = \'pending\') DESC, m.requested_at DESC, m.id DESC
             LIMIT  1'
        );
        $stmt->execute([':reservation_id' => $reservationId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * Change a modification status, optionally recording review details.
     *
     * @param array $extra Allowed keys: reviewed_by, reviewed_at,
     *                     rejection_reason, invalidation_reason.
     */
    public function updateModificationStatus(int $modificationId, string $status, array $extra = []): bool
    {
        $sets = ['status = :status'];
        $params = [
            ':status' => $status,
            ':id'     => $modificationId,
        ];

        $allowed = ['reviewed_by', 'reviewed_at', 'rejection_reason', 'invalidation_reason'];

        foreach ($allowed as $column) {
            if (array_key_exists($column, $extra)) {
                $sets[] = $column . ' = :' . $column;
                $params[':' . $column] = $extra[$column];
            }
        }

        $sql = 'UPDATE reservation_modifications SET ' . implode(', ', $sets) . ' WHERE id = :id';

        $stmt = $this->pdo->prepare($sql);

        return $stmt->execute($params);
    }

    /* ==========================================================
     * ADMIN QUEUES
     * ========================================================== */

    /**
     * Read-only reservation queue, oldest request first.
     *
     * @param array $filters Optional status (default pending), room_id, limit.
     * @return array<int, array<string, mixed>>
     */
    public function findPendingReservations(array $filters = []): array
    {
        $status = trim((string) ($filters['status'] ?? 'pending'));

        if ($status === '') {
            $status = 'pending';
        }

        $sql = 'SELECT res.id, res.student_id, res.room_id, res.starts_at, res.ends_at,
                       res.status, res.reviewed_by, res.reviewed_at,
                       res.cancellation_reason, res.created_at,
                       u.name  AS student_name,
                       u.email AS student_email,
                       r.name  AS room_name,
                       r.category,
                       r.capacity,
                       f.name  AS floor_name,
                       f.floor_number
                FROM   reservations res
                JOIN   users  u ON u.id = res.student_id
                JOIN   rooms  r ON r.id = res.room_id
                JOIN   floors f ON f.id = r.floor_id
                WHERE  res.status = :status';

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
     * Read-only modification queue, oldest request first.
     *
     * @param array $filters Optional status (default pending), room_id, limit.
     * @return array<int, array<string, mixed>>
     */
    public function findPendingModifications(array $filters = []): array
    {
        $status = trim((string) ($filters['status'] ?? 'pending'));

        if ($status === '') {
            $status = 'pending';
        }

        $sql = 'SELECT m.id, m.reservation_id, m.proposed_room_id,
                       m.proposed_starts_at, m.proposed_ends_at, m.status,
                       m.requested_at, m.reviewed_at, m.reviewed_by,
                       m.rejection_reason, m.invalidation_reason,
                       res.student_id,
                       res.starts_at AS original_starts_at,
                       res.ends_at   AS original_ends_at,
                       res.status    AS reservation_status,
                       u.name        AS student_name,
                       u.email       AS student_email,
                       orig.name     AS original_room_name,
                       orig.category AS original_category,
                       orig_floor.name         AS original_floor_name,
                       orig_floor.floor_number AS original_floor_number,
                       prop.name     AS proposed_room_name,
                       prop.category AS proposed_category,
                       prop_floor.name         AS proposed_floor_name,
                       prop_floor.floor_number AS proposed_floor_number
                FROM   reservation_modifications m
                JOIN   reservations res  ON res.id = m.reservation_id
                JOIN   users u           ON u.id  = res.student_id
                JOIN   rooms orig        ON orig.id = res.room_id
                JOIN   floors orig_floor ON orig_floor.id = orig.floor_id
                JOIN   rooms prop        ON prop.id = m.proposed_room_id
                JOIN   floors prop_floor ON prop_floor.id = prop.floor_id
                WHERE  m.status = :status';

        $params = [':status' => $status];

        if (!empty($filters['room_id'])) {
            $sql .= ' AND m.proposed_room_id = :room_id';
            $params[':room_id'] = (int) $filters['room_id'];
        }

        $sql .= ' ORDER BY m.requested_at ASC, m.id ASC';

        if (!empty($filters['limit'])) {
            $sql .= ' LIMIT ' . (int) $filters['limit'];
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
