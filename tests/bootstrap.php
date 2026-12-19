<?php
/**
 * tests/bootstrap.php
 * Shared database setup, fixture helpers, and assertion utilities
 * for the InFocus / LockedIn SDD unit test suite (UT-01 through UT-25).
 *
 * Uses a separate test database (default: workspace_db_test) so your
 * development database (workspace_db) is never modified.
 */

declare(strict_types=1);

// Allow clean session_start() / session_regenerate_id() under PHP CLI
ini_set('session.use_cookies', '0');
ini_set('session.use_only_cookies', '0');
ini_set('session.cache_limiter', '');

require_once __DIR__ . '/../app/Core/Auth.php';
require_once __DIR__ . '/../app/Core/Csrf.php';
require_once __DIR__ . '/../app/Repositories/UserRepository.php';
require_once __DIR__ . '/../app/Repositories/RoomRepository.php';
require_once __DIR__ . '/../app/Repositories/ReservationRepository.php';
require_once __DIR__ . '/../app/Repositories/ReportRepository.php';
require_once __DIR__ . '/../app/Services/AuthService.php';
require_once __DIR__ . '/../app/Services/ReservationService.php';
require_once __DIR__ . '/../app/Services/ReportService.php';

class TestAssertionError extends RuntimeException {}

class TestHarness
{
    private PDO $pdo;
    private string $dbName;

    public function __construct()
    {
        $host = getenv('DB_HOST') ?: '127.0.0.1';
        $port = getenv('DB_PORT') ?: '3306';
        $user = getenv('DB_USER') ?: 'root';
        $pass = getenv('DB_PASS');
        if ($pass === false) {
            $pass = '';
        }
        $this->dbName = getenv('TEST_DB_NAME') ?: 'workspace_db_test';

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        // Connect without a database first to create the test DB if needed
        $serverPdo = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $pass, $options);
        $serverPdo->exec(
            "CREATE DATABASE IF NOT EXISTS `{$this->dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
        );

        $this->pdo = new PDO(
            "mysql:host={$host};port={$port};dbname={$this->dbName};charset=utf8mb4",
            $user,
            $pass,
            $options
        );
        $this->pdo->exec("SET time_zone = '+00:00'");

        $this->ensureSchema();
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    public function dbName(): string
    {
        return $this->dbName;
    }

    /**
     * Load the table definitions from database.sql into the test database.
     */
    private function ensureSchema(): void
    {
        $schemaFile = __DIR__ . '/../database.sql';
        if (!is_file($schemaFile)) {
            throw new RuntimeException("Schema file not found at {$schemaFile}");
        }

        $sql = (string) file_get_contents($schemaFile);

        // Extract only CREATE TABLE statements so we don't run USE workspace_db or seed inserts
        preg_match_all('/CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\s+.*?;(?=\s*(?:--|$|\r|\n))/is', $sql, $matches);

        foreach ($matches[0] as $ddl) {
            $this->pdo->exec($ddl);
        }
    }

    /**
     * Wipe all rows in the test database before each test case.
     */
    public function resetDatabase(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }

        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $tables = [
            'reservation_modifications',
            'reservations',
            'room_unavailability',
            'room_operating_hours',
            'room_facilities',
            'rooms',
            'facilities',
            'floors',
            'users',
        ];
        foreach ($tables as $table) {
            $this->pdo->exec("TRUNCATE TABLE `{$table}`");
        }
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    /**
     * Reset PHP session state cleanly between tests.
     */
    public function resetSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION = [];
            session_destroy();
        }
        $_SESSION = [];
    }

    /**
     * Seed the standard SDD test fixture:
     * 1 active floor, 3 active rooms, operating hours 09:00-17:00 on all days
     * (room 3 has no operating hours by default for UT-25), plus 1 admin and 2 students.
     *
     * @return array<string, int>
     */
    public function seedBaseFixtures(): array
    {
        $adminId = $this->createUser('Test Admin', 'admin@test.local', 'Admin@1234', 'admin');
        $student1Id = $this->createUser('Student One', 'student1@test.local', 'Student@1234', 'student');
        $student2Id = $this->createUser('Student Two', 'student2@test.local', 'Student@1234', 'student');

        $floorId = $this->createFloor(1, 'Floor 1');
        $room1Id = $this->createRoom($floorId, 'Room 101', 'individual_study', 2);
        $room2Id = $this->createRoom($floorId, 'Room 102', 'group_study', 6);
        $room3Id = $this->createRoom($floorId, 'Room 103 (Closed Schedule)', 'lounge', 8);

        // Operating hours 09:00 - 17:00 (Africa/Cairo) for Room 1 and Room 2 on all 7 days
        for ($day = 0; $day <= 6; $day++) {
            $this->addOperatingHours($room1Id, $day, '09:00:00', '17:00:00');
            $this->addOperatingHours($room2Id, $day, '09:00:00', '17:00:00');
        }

        return [
            'admin_id'    => $adminId,
            'student1_id' => $student1Id,
            'student2_id' => $student2Id,
            'floor_id'    => $floorId,
            'room1_id'    => $room1Id,
            'room2_id'    => $room2Id,
            'room3_id'    => $room3Id,
        ];
    }

    public function createUser(string $name, string $email, string $password, string $role = 'student'): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO users (name, email, password_hash, role) VALUES (:name, :email, :hash, :role)'
        );
        $stmt->execute([
            ':name'  => $name,
            ':email' => $email,
            ':hash'  => password_hash($password, PASSWORD_DEFAULT),
            ':role'  => $role,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function createFloor(int $number, string $name, string $status = 'active'): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO floors (floor_number, name, status) VALUES (:num, :name, :status)'
        );
        $stmt->execute([':num' => $number, ':name' => $name, ':status' => $status]);
        return (int) $this->pdo->lastInsertId();
    }

    public function createRoom(
        int $floorId,
        string $name,
        string $category = 'individual_study',
        int $capacity = 2,
        string $status = 'active'
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO rooms (floor_id, name, category, capacity, status)
             VALUES (:floor_id, :name, :category, :capacity, :status)'
        );
        $stmt->execute([
            ':floor_id' => $floorId,
            ':name'     => $name,
            ':category' => $category,
            ':capacity' => $capacity,
            ':status'   => $status,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function addOperatingHours(int $roomId, int $dayOfWeek, string $opensAt, string $closesAt): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO room_operating_hours (room_id, day_of_week, opens_at, closes_at)
             VALUES (:room_id, :day, :opens, :closes)'
        );
        $stmt->execute([
            ':room_id' => $roomId,
            ':day'     => $dayOfWeek,
            ':opens'   => $opensAt,
            ':closes'  => $closesAt,
        ]);
    }

    public function addClosure(int $roomId, string $startsAtUtc, string $endsAtUtc, string $reason, int $adminId): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO room_unavailability (room_id, starts_at, ends_at, reason, created_by)
             VALUES (:room_id, :starts_at, :ends_at, :reason, :created_by)'
        );
        $stmt->execute([
            ':room_id'    => $roomId,
            ':starts_at'  => $startsAtUtc,
            ':ends_at'    => $endsAtUtc,
            ':reason'     => $reason,
            ':created_by' => $adminId,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function insertReservationRaw(
        int $studentId,
        int $roomId,
        string $startsAtUtc,
        string $endsAtUtc,
        string $status = 'confirmed',
        ?int $reviewedBy = null
    ): int {
        $stmt = $this->pdo->prepare(
            'INSERT INTO reservations (student_id, room_id, starts_at, ends_at, status, reviewed_by, reviewed_at)
             VALUES (:student_id, :room_id, :starts_at, :ends_at, :status, :reviewed_by, :reviewed_at)'
        );
        $stmt->execute([
            ':student_id'  => $studentId,
            ':room_id'     => $roomId,
            ':starts_at'   => $startsAtUtc,
            ':ends_at'     => $endsAtUtc,
            ':status'      => $status,
            ':reviewed_by' => $reviewedBy,
            ':reviewed_at' => $reviewedBy !== null ? gmdate('Y-m-d H:i:s') : null,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Convert an Africa/Cairo local datetime string (Y-m-d H:i:s) to UTC (Y-m-d H:i:s).
     */
    public static function cairoToUtc(string $cairoDateTime): string
    {
        $dt = new DateTimeImmutable($cairoDateTime, new DateTimeZone('Africa/Cairo'));
        return $dt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /**
     * Return a future date string (Y-m-d) in Africa/Cairo timezone.
     */
    public static function futureCairoDate(int $daysAhead = 1): string
    {
        $dt = new DateTimeImmutable('now', new DateTimeZone('Africa/Cairo'));
        return $dt->modify("+{$daysAhead} days")->format('Y-m-d');
    }
}

/* ── Assertion Helpers ─────────────────────────────────────────── */

function assertTrue(bool $condition, string $message = 'Expected true'): void
{
    if (!$condition) {
        throw new TestAssertionError($message);
    }
}

function assertFalse(bool $condition, string $message = 'Expected false'): void
{
    if ($condition) {
        throw new TestAssertionError($message);
    }
}

function assertEquals(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        $prefix = $message !== '' ? $message . ': ' : '';
        throw new TestAssertionError(
            $prefix . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)
        );
    }
}

function assertNull(mixed $actual, string $message = ''): void
{
    if ($actual !== null) {
        $prefix = $message !== '' ? $message . ': ' : '';
        throw new TestAssertionError($prefix . 'expected null, got ' . var_export($actual, true));
    }
}

function assertStringStartsWith(string $prefix, string $actual, string $message = ''): void
{
    if (!str_starts_with($actual, $prefix)) {
        $msg = $message !== '' ? $message . ': ' : '';
        throw new TestAssertionError($msg . "expected string starting with '{$prefix}', got '{$actual}'");
    }
}
