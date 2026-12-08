# Backend Implementation Guide & AI Agent Prompts — InFocus (Lockedin)

> **How to use this document with an AI agent:**
> Give your AI coding agent access to this repository and tell it:
> **"Read `docs/backend.md` and finish Member X backend tasks."** (where `X` is `1`, `2`, `3`, `4`, or `5`).
> Each member section below is a complete, self-contained AI prompt with exact file ownership, exact method signatures, what already exists, and what to build — designed for **zero merge conflicts** and **clean, short, beginner-friendly PHP code**.

---

## 0. Global Rules for ALL AI Agents (Read Before Writing Any Code)

### 0.1 Tech Stack & Simplicity Rules (STRICT)
- **Allowed:** Plain PHP (8.x), PDO, MySQL/MariaDB (`workspace_db`), HTML5, CSS3, vanilla JS.
- **Forbidden:** Laravel, Symfony, Composer packages, React, Node.js, REST/JSON APIs, custom exception hierarchies, interfaces, traits, repositories-of-repositories, or complex OOP patterns.
- **Code Style:** Write **short, clean, easy-to-read beginner PHP**:
  - Use straightforward `if (...) { return ['success' => false, 'message' => '...', 'data' => null]; }` early returns.
  - Keep methods short and readable. Avoid clever one-liners or deep nesting.
  - Put SQL queries in `app/Repositories/*` using PDO prepared statements (`:param`). Never concatenate user input into SQL.
  - Put business rules and transactions in `app/Services/*`.
  - Keep `public/*.php` page files thin: check Auth, check CSRF on POST, call a Service, render the View or redirect.

### 0.2 Shared Return Format (Every Service Write Method)
Every service method that performs an action (create, update, cancel, approve, reject, etc.) MUST return this exact associative array:
```php
[
    'success' => true,          // bool: true or false
    'message' => 'Clear text.', // string: human-readable message for the UI
    'data'    => null,          // array|null: optional payload (e.g. ['id' => 5])
]
```

### 0.3 Shared Database, Timezone & Security Rules
- **Database connection:** Always use `require_once __DIR__ . '/../../config/database.php';` which provides `$pdo` (already set to `ERRMODE_EXCEPTION`, `FETCH_ASSOC`, `SET time_zone = '+00:00'`). Never create a second `new PDO(...)`.
- **Schema:** Use ONLY the 9 tables and exact column/enum names in `database.sql`:
  - Room categories: `'individual_study'`, `'group_study'`, `'lounge'`
  - Floor/room statuses: `'active'`, `'inactive'`
  - Reservation statuses: `'pending'`, `'confirmed'`, `'rejected'`, `'cancelled'`
  - Modification statuses: `'pending'`, `'approved'`, `'rejected'`, `'invalidated'`
- **Timezones:**
  - `reservations.starts_at/ends_at`, `reservation_modifications.proposed_starts_at/proposed_ends_at`, and `room_unavailability.starts_at/ends_at` are stored in **UTC** (`Y-m-d H:i:s`).
  - `room_operating_hours.opens_at/closes_at` are stored as local **`Africa/Cairo`** `TIME` (`HH:MM:SS`), with `day_of_week` `0 = Sunday` … `6 = Saturday`.
  - Use `toUtc()` and `formatLocalTime()` from `app/Core/helpers.php`, or `DateTimeImmutable` with `new DateTimeZone('Africa/Cairo')` / `new DateTimeZone('UTC')`. Never hardcode `+02:00` or `+03:00`.
- **Security:**
  - Never trust a `student_id` or `role` from `$_POST` or `$_GET`. Always use `Auth::id()` and `Auth::user()`.
  - Every POST handler must check `Csrf::validate($_POST['csrf_token'] ?? '')`.
  - Escape HTML output with `esc(...)` or `htmlspecialchars(...)`.

### 0.4 File Ownership Matrix (ZERO MERGE CONFLICTS)
**NEVER edit files outside your assigned member section!**

| Member | Owned Backend Files | Do NOT Touch |
|---|---|---|
| **Shared (Frozen)** | `database.sql`, `config/database.php`, `app/Core/helpers.php` | Nobody edits without team approval |
| **Member 1** | `app/Core/Auth.php`, `app/Core/Csrf.php`, `app/Repositories/UserRepository.php`, `app/Services/AuthService.php`, `public/login.php`, `public/register.php`, `public/logout.php`, `public/profile.php` | Any `Room*`, `Reservation*`, `Report*`, `AdminReview*`, `public/student/*`, `public/admin/*` |
| **Member 2** | `app/Repositories/RoomRepository.php`, `app/Services/RoomService.php`, `public/admin/floors.php`, `public/admin/floor-form.php`, `public/admin/rooms.php`, `public/admin/room-form.php`, `public/admin/facilities.php`, `public/admin/facility-form.php`, `public/admin/operating-hours.php`, `public/admin/operating-hours-editor.php`, `public/admin/closures.php`, `public/admin/closure-form.php` | Any `Auth*`, `Reservation*`, `Report*`, `AdminReview*`, `public/student/*`, Member 5's `public/admin/*` |
| **Member 3** | `app/Repositories/ReservationRepository.php`, `app/Services/ReservationService.php` | Any `Auth*`, `Room*`, `Report*`, `AdminReview*`, `public/student/*`, `public/admin/*` |
| **Member 4** | `public/student/dashboard.php`, `public/student/rooms.php`, `public/student/room-details.php`, `public/student/reservations.php`, `public/student/reservation-details.php`, `public/student/reservation-cancel.php`, `public/student/reservation-modify.php`, delete `app/Modules/Student/_sample-data.php` | Any `app/Services/*`, `app/Repositories/*`, `app/Core/*`, `public/admin/*` |
| **Member 5** | `app/Repositories/ReportRepository.php`, `app/Services/ReportService.php`, `app/Repositories/AdminReviewRepository.php`, `app/Services/AdminReviewService.php`, `public/admin/dashboard.php`, `public/admin/reservations.php`, `public/admin/reservation-details.php`, `public/admin/modifications.php`, `public/admin/modification-details.php`, `public/admin/reports.php` | Any `Auth*`, `Room*`, `Reservation*`, `public/student/*`, Member 2's `public/admin/*` |

### 0.5 Exact Service Constructors (Must Match Across All Members)
```php
$authService        = new AuthService($pdo);
$roomService        = new RoomService($pdo); // optionally accepts ($pdo, $roomRepo)
$reservationService = new ReservationService($pdo); // MUST work with just ($pdo)
$reportService      = new ReportService(new ReportRepository($pdo));
$reviewService      = new AdminReviewService(new AdminReviewRepository($pdo), $pdo);
```

### 0.6 Recommended Integration Order
1. **Member 1** (already 90% done — quick cleanup)
2. **Member 2** (already has `RoomRepository.php` — add `RoomService.php` & wire admin room pages)
3. **Member 3** (create `ReservationRepository.php` & `ReservationService.php` — core booking engine)
4. **Member 4** (connect all 7 `public/student/*.php` pages to `RoomService` & `ReservationService`, delete `_sample-data.php`)
5. **Member 5** (already 90% done — wire `ReservationService.php` require, fix inactive-room check in `ReportService`, verify end-to-end)

---

## 1. Member 1 Prompt — Authentication & User Management

> **Agent Prompt:**
> You are implementing **Member 1's backend tasks** for the InFocus Study Room Booking System.
> Read Section 0 of `docs/backend.md` first and follow every rule strictly. Keep all code short, clean, and beginner-friendly.

### Current Status in Repo (Already Implemented)
Read these existing files first so you do not rewrite working code:
- `app/Core/Auth.php` — Session start, `setUser()`, `user()`, `isLoggedIn()`, `isAdmin()`, `isStudent()`, `requireLogin()`, `requireAdmin()`, `requireStudent()`, `id()`, `logout()`.
- `app/Core/Csrf.php` — `generate()`, `field()`, `validate()`, `rotate()`.
- `app/Repositories/UserRepository.php` — `findByEmail()`, `findById()`, `create()`, `updateName()`, `updatePassword()`.
- `app/Services/AuthService.php` — `register()`, `login()`, `logout()`.
- `public/login.php`, `public/register.php`, `public/logout.php`, `public/profile.php`.

### Files You May Edit
- `app/Core/Auth.php`
- `app/Services/AuthService.php`
- `app/Repositories/UserRepository.php` (only if needed)
- `public/profile.php`
- `public/login.php` (only if needed)
- `public/register.php` (only if needed)

### Exact Tasks to Finish
1. **Add `Auth::requireRole(string $role): void` in `app/Core/Auth.php`:**
   - Call `self::requireLogin();`
   - If `(self::user()['role'] ?? '') !== $role`, return HTTP 403 and require `app/Views/errors/403.php`, then `exit`.
   - Keep `requireAdmin()` and `requireStudent()` working as-is (they can call `self::requireRole('admin')` / `self::requireRole('student')`).

2. **Move profile update logic from `public/profile.php` into `app/Services/AuthService.php`:**
   Currently, `public/profile.php` directly creates `UserRepository` and runs `password_verify()` / `password_hash()`. Move those into two simple methods in `AuthService`:
   - `public function updateName(int $userId, string $name): array`
     - Trim `$name`. Validate not empty and `mb_strlen($name) <= 120`.
     - Call `$this->userRepo->updateName($userId, $name)`.
     - Update the session user name via `Auth::setUser(...)` (keeping `id`, `email`, `role`).
     - Return `['success' => true, 'message' => 'Your name has been updated.', 'data' => null]` (or `success => false` with a clear message).
   - `public function changePassword(int $userId, string $email, string $currentPassword, string $newPassword, string $confirmPassword): array`
     - Validate all fields present, `strlen($newPassword) >= 8`, `$newPassword === $confirmPassword`.
     - Fetch user via `$this->userRepo->findByEmail($email)` and verify `$currentPassword` with `password_verify()`.
     - Hash with `password_hash($newPassword, PASSWORD_DEFAULT)` and save via `$this->userRepo->updatePassword($userId, $hash)`.
     - Return `['success' => true, 'message' => 'Your password has been changed.', 'data' => null]` (or `success => false` with field/general message).
   - Update `public/profile.php` to call `$authService->updateName(...)` and `$authService->changePassword(...)` instead of using `UserRepository` directly.

3. **Standardize `AuthService` return values (non-breaking):**
   - Keep `'error'` key in `register()` if `public/register.php` uses it, OR update `public/register.php` and `public/login.php` so all `AuthService` methods consistently return `['success' => bool, 'message' => string, 'data' => ?array]`.
   - Double-check that `register()` ALWAYS sets `'role' => 'student'` and ignores any `role` field in `$_POST`.
   - Double-check that `UserRepository::findById()` NEVER selects `password_hash`.

### Verification Checklist
- [ ] Register a new student → creates row in `users` with `role = 'student'` and hashed password, logs them in, redirects to `/student/dashboard.php`.
- [ ] Register with an existing email → rejected with friendly error.
- [ ] Submit `role=admin` in registration POST → still creates a `student`.
- [ ] Login with wrong password → rejected with generic error (never reveals which field is wrong).
- [ ] Login with valid student/admin credentials → regenerates session ID and redirects to the right dashboard.
- [ ] Visit `/admin/dashboard.php` while logged out → redirects to `/login.php`.
- [ ] Visit `/admin/dashboard.php` while logged in as a student → HTTP 403 page.
- [ ] Update name and change password on `/profile.php` → works through `AuthService` and updates the database and session.
- [ ] Logout → clears session and blocks access to protected pages.

---

## 2. Member 2 Prompt — Floor, Room, Facility, Operating Hours & Closures Backend

> **Agent Prompt:**
> You are implementing **Member 2's backend tasks** for the InFocus Study Room Booking System.
> Read Section 0 of `docs/backend.md` first and follow every rule strictly. Keep all code short, clean, and beginner-friendly.

### Current Status in Repo (Already Implemented)
Read these existing files first:
- `app/Repositories/RoomRepository.php` — **ALREADY COMPLETE!** It already has all CRUD queries for floors, rooms, facilities, operating hours, unavailability, plus `findRoomForUpdate()`, `findOperatingIntervalContaining()`, `getUnavailabilityOverlaps()`, and `searchRooms()`. Do NOT break or rename any existing method in `RoomRepository.php` (Member 3 and Member 5 depend on them!).
- `public/admin/floors.php`, `floor-form.php`, `rooms.php`, `room-form.php`, `facilities.php`, `facility-form.php`, `operating-hours.php`, `operating-hours-editor.php`, `closures.php`, `closure-form.php` — Currently call `RoomRepository` directly.
- `app/Modules/Student/Views/room-list-view.php` & `room-details-view.php` — Read these to confirm the exact room array keys Member 4 expects.

### Files You May Create / Edit
- **CREATE:** `app/Services/RoomService.php`
- **EDIT (only if a tiny helper query is missing):** `app/Repositories/RoomRepository.php`
- **EDIT (refactor to call `RoomService`):**
  - `public/admin/floors.php`
  - `public/admin/floor-form.php`
  - `public/admin/rooms.php`
  - `public/admin/room-form.php`
  - `public/admin/facilities.php`
  - `public/admin/facility-form.php`
  - `public/admin/operating-hours-editor.php`
  - `public/admin/closures.php`
  - `public/admin/closure-form.php`

### Exact Tasks to Finish

#### Task 1: Create `app/Services/RoomService.php`
Constructor MUST work with `new RoomService($pdo)`:
```php
class RoomService
{
    private PDO $pdo;
    private RoomRepository $repo;

    public function __construct(PDO $pdo, ?RoomRepository $repo = null)
    {
        $this->pdo  = $pdo;
        $this->repo = $repo ?? new RoomRepository($pdo);
    }
}
```

Implement these clean, short methods (all write methods return `['success' => bool, 'message' => string, 'data' => ?array]`):

1. **Floors:**
   - `createFloor(array $input): array` — Validate `floor_number` (integer 1–999, unique via `findFloorByNumber`), `name` (non-empty, ≤ 100 chars), `description` (optional, ≤ 1000 chars). Call `$this->repo->createFloor(...)`.
   - `updateFloor(int $floorId, array $input): array` — Validate floor exists, `floor_number` not used by another floor, `name`, `description`. Call `$this->repo->updateFloor(...)`.
   - `setFloorStatus(int $floorId, string $status): array` — Validate `$status` is `'active'` or `'inactive'`. Inside a transaction, check floor exists, lock all rooms on that floor in ascending room ID order (`findRoomForUpdate`), then call `$this->repo->setFloorStatus($floorId, $status)` and commit. Never delete floors or reservations.

2. **Rooms & Facilities:**
   - `createRoom(array $input, array $facilityIds = []): array` — Validate `floor_id` exists, `name` (non-empty, ≤ 120 chars), `category` is one of `['individual_study', 'group_study', 'lounge']`, `capacity` is positive integer (`>= 1`), `description` (optional). Inside a transaction: create room, assign each valid facility ID via `assignRoomFacility()`, commit. Catch duplicate `(floor_id, name)` PDOException (`23000`) and return a friendly message.
   - `updateRoom(int $roomId, array $input, ?array $facilityIds = null): array` — Validate same fields. Inside a transaction: `findRoomForUpdate($roomId)`, update room, and if `$facilityIds !== null`, call `removeAllRoomFacilities($roomId)` + `assignRoomFacility()` for each, commit.
   - `setRoomStatus(int $roomId, string $status): array` — Validate `$status` is `'active'` or `'inactive'`. Inside a transaction: `findRoomForUpdate($roomId)`, call `setRoomStatus($roomId, $status)`, commit. Never delete reservations.
   - `setRoomFacilities(int $roomId, array $facilityIds): array` — Inside a transaction: verify room exists, remove all room facilities, assign new ones, commit.
   - `createFacility(array $input): array`, `updateFacility(int $facilityId, array $input): array`, `deleteFacility(int $facilityId): array` — Validate unique `name` (≤ 100 chars); `deleteFacility` refuses if any room still uses it (`findRoomCountsByFacility()`).

3. **Operating Hours:**
   - `replaceOperatingHours(int $roomId, array $intervalsByDay): array`
     - `$intervalsByDay` is `[day_of_week (0..6) => [ ['opens' => 'HH:MM', 'closes' => 'HH:MM'], ... ]]`.
     - Validate every interval: valid 24-hour time, `opens < closes` (no overnight intervals!), and no overlapping intervals on the same day (adjacent intervals like `08:00–12:00` and `12:00–16:00` ARE allowed: sort by `opens` and check `$sorted[$i]['opens'] < $sorted[$i - 1]['closes']`).
     - Inside a transaction: lock room with `findRoomForUpdate($roomId)`, call `deleteOperatingHours($roomId)`, insert every interval with `createOperatingInterval(...)`, commit. Never delete existing reservations.

4. **Unavailability / Closures:**
   - `createUnavailability(int $roomId, array $input, int $adminId): array` — Validate room exists, `starts_local` and `ends_local` are valid datetimes with `starts_local < ends_local`, `reason` is non-empty (≤ 255 chars). Convert local `Africa/Cairo` strings to UTC using `toUtc()`. Inside a transaction: `findRoomForUpdate($roomId)`, call `createUnavailability(...)` with `created_by => $adminId`, commit. Never delete existing reservations.
   - `updateUnavailability(int $id, array $input, int $adminId): array` — Same validation + UTC conversion + lock room in transaction + `updateUnavailability(...)`.
   - `removeUnavailability(int $id, int $adminId): array` — Inside a transaction: find closure, lock room with `findRoomForUpdate(...)`, delete closure, commit.

5. **Student Discovery Methods (CRITICAL for Member 4!):**
   - `getRoomDetails(int $roomId): ?array`
     - Fetch room via `findRoomById($roomId)` and its floor via `findFloorById($room['floor_id'])`.
     - If either is missing OR either has `status !== 'active'`, return `null`.
     - Fetch facilities via `getRoomFacilities($roomId)` and extract just the names: `array_column($facilities, 'name')` (so `$room['facilities']` is `string[]`, matching `room-details-view.php`!).
     - Fetch hours via `getOperatingHours($roomId)` and format `opens_at`/`closes_at` as `'HH:MM'` (`substr(..., 0, 5)`).
     - Return:
       ```php
       [
           'id'          => (int) $room['id'],
           'floor_id'    => (int) $room['floor_id'],
           'name'        => (string) $room['name'],
           'category'    => (string) $room['category'],
           'description' => (string) ($room['description'] ?? ''),
           'capacity'    => (int) $room['capacity'],
           'status'      => (string) $room['status'],
           'floor_name'  => (string) $floor['name'],
           'floor_number'=> (int) $floor['floor_number'],
           'facilities'  => $facilityNames, // e.g. ['Wi-Fi', 'Whiteboard']
           'hours'       => $hours,         // [['day_of_week' => 0, 'opens_at' => '08:00', 'closes_at' => '20:00'], ...]
           'image_path'  => null,
       ]
       ```
   - `searchAvailableRooms(array $filters): array`
     - Accepts student GET filter keys: `date` (`YYYY-MM-DD`), `start_time` (`HH:MM`), `end_time` (`HH:MM`), `category`, `min_capacity`, `facilities` (array of facility IDs).
     - Build the `$repoFilters` array for `$this->repo->searchRooms($repoFilters)`:
       - Only pass `category` if it is one of `['individual_study', 'group_study', 'lounge']`.
       - Only pass `min_capacity` if `> 0`.
       - Only pass `facility_ids` if non-empty array of positive ints.
       - If `date`, `start_time`, `end_time` are all valid and `start_time < end_time`:
         - Compute `day_of_week` (`(int) $dateObj->format('w')`) in `Africa/Cairo`.
         - Set `start_local => $startTime . ':00'`, `end_local => $endTime . ':00'`.
         - Set `start_utc => toUtc($date . ' ' . $startTime . ':00')`, `end_utc => toUtc($date . ' ' . $endTime . ':00')`.
     - Call `$rows = $this->repo->searchRooms($repoFilters)`.
     - For each room in `$rows`, attach:
       - `'facilities' => array_column($this->repo->getRoomFacilities((int) $row['id']), 'name')`
       - `'image_path' => null`
       - `'availability_summary' => $hasValidTimeWindow ? 'Available for your selected time' : null`
     - Return `$rows`.
   - `getAllFacilities(): array` — returns `$this->repo->findAllFacilities()`.
   - `getActiveRooms(): array` — returns all active rooms on active floors (`$this->repo->searchRooms([])`) for dropdowns like Member 4's modification form.

#### Task 2: Wire Member 2's `public/admin/*` Pages to `RoomService`
Update `floors.php`, `floor-form.php`, `rooms.php`, `room-form.php`, `facilities.php`, `facility-form.php`, `operating-hours-editor.php`, `closures.php`, and `closure-form.php` so all POST write actions call `$roomService->...()` instead of putting validation/transactions directly in the page file. Keep the existing flash message & redirect UX intact.

### Verification Checklist
- [ ] Admin can create, edit, deactivate, and reactivate a floor (floor deactivation preserves rooms & reservations).
- [ ] Admin can create, edit, deactivate, and reactivate a room with all 3 categories (`individual_study`, `group_study`, `lounge`) and assign/remove facilities.
- [ ] Invalid category or capacity `<= 0` is rejected.
- [ ] Operating hours editor saves multiple intervals per day, allows adjacent intervals (`08:00–12:00`, `12:00–16:00`), and rejects `opens >= closes` or overlapping intervals.
- [ ] Admin can create, edit, and remove closures (stored in UTC, displayed in `Africa/Cairo`, `created_by` set to admin ID).
- [ ] `RoomService::searchAvailableRooms()` excludes inactive rooms/floors, rooms closed during the window, rooms outside operating hours, and rooms with overlapping pending/confirmed reservations or pending modifications.
- [ ] `RoomService::getRoomDetails($id)` returns `null` for inactive rooms or rooms on inactive floors.

---

## 3. Member 3 Prompt — Reservation & Booking Engine (Core Engine)

> **Agent Prompt:**
> You are implementing **Member 3's backend tasks** for the InFocus Study Room Booking System.
> Read Section 0 of `docs/backend.md` first and follow every rule strictly.
> **This is the single authoritative booking engine for the whole app.** Keep the code **clean, short, easy to understand, and bug-free** — avoid over-engineering, and put the shared slot-validation rules in one small private helper method so there is no copy-pasted logic.

### Current Status in Repo
- `app/Modules/Reservations/Views/*` — Already built! Read `booking-form-view.php`, `modification-form-view.php`, and `cancellation-confirmation-view.php` to verify exact form field names.
- `app/Repositories/RoomRepository.php` — Already built by Member 2! You will use:
  - `findRoomForUpdate(int $roomId): ?array` (locks room + floor and returns `'status'` and `'floor_status'`)
  - `findOperatingIntervalContaining(int $roomId, int $dayOfWeek, string $startLocal, string $endLocal): ?array`
  - `getUnavailabilityOverlaps(int $roomId, string $startUtc, string $endUtc): array`
- `app/Services/AdminReviewService.php` — Already built by Member 5! It calls `new ReservationService($this->pdo)` and invokes:
  - `approveReservation(int $reservationId, int $adminId)`
  - `rejectReservation(int $reservationId, int $adminId, ?string $reason = null)`
  - `approveModification(int $modificationId, int $adminId)`
  - `rejectModification(int $modificationId, int $adminId, ?string $reason = null)`

### Files You May Create
- **CREATE:** `app/Repositories/ReservationRepository.php`
- **CREATE:** `app/Services/ReservationService.php`

*(Do NOT edit `RoomRepository.php`, `AdminReviewService.php`, or any `public/*` files.)*

### Exact Tasks to Finish

#### Task 1: Create `app/Repositories/ReservationRepository.php`
PDO prepared statements ONLY. Never start/commit/rollBack transactions inside the repository.
Methods to implement:
1. `findById(int $reservationId): ?array` — `SELECT` reservation joined with `rooms`, `floors`, `users` returning `id`, `student_id`, `room_id`, `starts_at`, `ends_at`, `status`, `reviewed_by`, `reviewed_at`, `cancellation_reason`, `created_at`, `updated_at`, `room_name`, `category`, `capacity`, `floor_name`, `floor_number`, `student_name`, `student_email`.
2. `findByIdForUpdate(int $reservationId): ?array` — `SELECT * FROM reservations WHERE id = :id LIMIT 1 FOR UPDATE`.
3. `findByStudentId(int $studentId, ?string $status = null): array` — `SELECT` reservations for `:student_id` (optional `AND res.status = :status`), joined with `rooms` & `floors` (`room_name`, `category`, `capacity`, `floor_name`, `floor_number`), ordered by `res.starts_at DESC, res.id DESC`.
4. `findBlockingOverlaps(int $roomId, string $startUtc, string $endUtc, array $statuses = ['pending', 'confirmed'], ?int $excludeReservationId = null): array`
   - Half-open overlap rule: `room_id = :room_id AND status IN (...) AND starts_at < :end_utc AND ends_at > :start_utc` (plus `AND id <> :exclude_id` if provided).
5. `findPendingModificationOverlaps(int $roomId, string $startUtc, string $endUtc, ?int $excludeModificationId = null, ?int $excludeReservationId = null): array`
   - Half-open overlap rule on `reservation_modifications`: `proposed_room_id = :room_id AND status = 'pending' AND proposed_starts_at < :end_utc AND proposed_ends_at > :start_utc` (excluding `id <> :exclude_mod_id` and/or `reservation_id <> :exclude_res_id` when provided).
6. `createReservation(array $data): int` — Insert `student_id, room_id, starts_at, ends_at, status` (`'pending'`), return `(int) $this->pdo->lastInsertId()`.
7. `updateReservationStatus(int $reservationId, string $status, array $extra = []): bool` — Update `status`, and optionally `reviewed_by`, `reviewed_at`, `cancellation_reason`.
8. `updateReservationSchedule(int $reservationId, int $roomId, string $startUtc, string $endUtc): bool` — Update `room_id, starts_at, ends_at` on `reservations`.
9. `createModification(array $data): int` — Insert `reservation_id, proposed_room_id, proposed_starts_at, proposed_ends_at, status` (`'pending'`), return `(int) $this->pdo->lastInsertId()`.
10. `findModificationById(int $modificationId): ?array` — `SELECT` modification joined with original reservation, original room/floor, and proposed room/floor.
11. `findModificationByIdForUpdate(int $modificationId): ?array` — `SELECT * FROM reservation_modifications WHERE id = :id LIMIT 1 FOR UPDATE`.
12. `findPendingModificationForReservation(int $reservationId): ?array` — `SELECT * FROM reservation_modifications WHERE reservation_id = :reservation_id AND status = 'pending' LIMIT 1`.
13. `findLatestModificationForReservation(int $reservationId): ?array` — Same as above but joined with proposed room & floor (`proposed_room_name`, `proposed_floor_name`, `proposed_category`) ordered by `(status = 'pending') DESC, requested_at DESC, id DESC LIMIT 1`.
14. `updateModificationStatus(int $modificationId, string $status, array $extra = []): bool` — Update `status`, and optionally `reviewed_by`, `reviewed_at`, `rejection_reason`, `invalidation_reason`.
15. `findPendingReservations(array $filters = []): array` & `findPendingModifications(array $filters = []): array`.

#### Task 2: Create `app/Services/ReservationService.php`
**Constructor MUST work with just `new ReservationService($pdo)`** (because `AdminReviewService` calls `new ReservationService($this->pdo)`):
```php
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
}
```

**Keep a small private helper `parseAndValidateWindow(string $startInput, string $endInput): array`:**
- Parse local `Africa/Cairo` datetimes (accept both `'Y-m-d\TH:i'` from HTML `datetime-local` and `'Y-m-d H:i:s'`).
- Check `start < end`.
- Check same local date (`$startLocal->format('Y-m-d') === $endLocal->format('Y-m-d')`, since overnight intervals are not supported).
- Check duration: at least **1 hour** (3600 seconds) and at most **12 hours** (43200 seconds).
- Check start is **not in the past** (`$startUtc >= $nowUtc`).
- Check start is **up to 7 days ahead, inclusive** (`$startUtc <= $nowUtc->modify('+7 days')`).
- Return `['ok' => true, 'start_utc' => 'Y-m-d H:i:s', 'end_utc' => 'Y-m-d H:i:s', 'day_of_week' => int, 'start_time' => 'HH:MM:SS', 'end_time' => 'HH:MM:SS']` (or `['ok' => false, 'message' => '...']`).

**Keep a small private helper `checkRoomSlotAvailability(int $roomId, array $window, ?int $excludeReservationId = null, ?int $excludeModificationId = null): ?string`:**
*(Called INSIDE a transaction AFTER locking the room row with `findRoomForUpdate($roomId)`)*:
1. Check room exists, `$room['status'] === 'active'`, and `$room['floor_status'] === 'active'`.
2. Check `$this->roomRepo->findOperatingIntervalContaining($roomId, $window['day_of_week'], $window['start_time'], $window['end_time']) !== null`.
3. Check `$this->roomRepo->getUnavailabilityOverlaps($roomId, $window['start_utc'], $window['end_utc']) === []`.
4. Check `$this->resRepo->findBlockingOverlaps($roomId, $window['start_utc'], $window['end_utc'], ['pending', 'confirmed'], $excludeReservationId) === []`.
5. Check `$this->resRepo->findPendingModificationOverlaps($roomId, $window['start_utc'], $window['end_utc'], $excludeModificationId, $excludeReservationId) === []`.
- Return `null` if available, or a clear human-readable error string if blocked!

**Keep a small private helper `lockRoomsInOrder(array $roomIds): array`:**
- Deduplicate, sort ascending (`sort($ids, SORT_NUMERIC)`), call `$this->roomRepo->findRoomForUpdate($id)` for each, and return a map `[$id => $roomRow]`. (Prevents deadlocks when a modification moves between two rooms!)

**Public Methods to Implement:**
1. `createReservation(int $studentId, array $input): array`
   - Read `room_id = (int) ($input['room_id'] ?? 0)`, `starts_at`, `ends_at`.
   - Validate window with `parseAndValidateWindow()`.
   - Start transaction → lock room (`findRoomForUpdate`) → `checkRoomSlotAvailability()` → if error, roll back & return failure → insert with `status = 'pending'` → commit → return `['success' => true, 'message' => 'Reservation request submitted and is pending administrator review.', 'data' => ['id' => $newId, 'status' => 'pending']]`.

2. `getStudentReservations(int $studentId, array $filters = []): array`
   - Fetch `$this->resRepo->findByStudentId($studentId, $filters['status'] ?? null)`.
   - Attach `'pending_modification'` (or `'has_pending_modification' => bool`) for each row so Member 4's UI knows whether a modification is already pending.

3. `getReservationDetails(int $reservationId, int $actorId, string $actorRole = 'student'): ?array`
   - Fetch `$res = $this->resRepo->findById($reservationId)`.
   - If `$res === null`, return `null`.
   - If `$actorRole !== 'admin'` and `(int) $res['student_id'] !== $actorId`, return `null` (students can never view another student's reservation!).
   - Attach `'modification' => $this->resRepo->findLatestModificationForReservation($reservationId)`.
   - Return `$res`.

4. `approveReservation(int $reservationId, int $adminId): array`
   - Start transaction:
   - Read reservation `findByIdForUpdate($reservationId)` (if missing or `status !== 'pending'`, roll back & return failure).
   - Lock room `findRoomForUpdate($res['room_id'])`.
   - Revalidate slot availability (recompute Cairo `day_of_week`/`start_time`/`end_time` from stored UTC `starts_at`/`ends_at`, check room/floor active, operating hours, closures, blocking overlaps excluding `$reservationId`, pending modification overlaps). Also ensure `starts_at` is not in the past.
   - If invalid, roll back & return failure with clear reason.
   - Update status to `'confirmed'` with `reviewed_by => $adminId`, `reviewed_at => gmdate('Y-m-d H:i:s')`.
   - Commit & return success.

5. `rejectReservation(int $reservationId, int $adminId, ?string $reason = null): array`
   - Start transaction → `findByIdForUpdate($reservationId)` → must be `'pending'` → lock room → update status to `'rejected'` with `reviewed_by`, `reviewed_at`, optional `cancellation_reason => $reason` → commit & return success.

6. `cancelReservation(int $reservationId, int $studentId, ?string $reason = null): array`
   - Start transaction:
   - `findByIdForUpdate($reservationId)`.
   - Verify owner: `(int) $res['student_id'] === $studentId`.
   - Verify status is `'pending'` or `'confirmed'` (`'rejected'` and `'cancelled'` are terminal).
   - Verify **2-hour cutoff**: `new DateTimeImmutable('now', new DateTimeZone('UTC')) <= (new DateTimeImmutable($res['starts_at'], new DateTimeZone('UTC')))->modify('-2 hours')`.
   - Lock room `findRoomForUpdate($res['room_id'])`.
   - Update reservation status to `'cancelled'` with `cancellation_reason => $reason`.
   - Check `findPendingModificationForReservation($reservationId)`: if one exists, mark it `'invalidated'` with `invalidation_reason => 'Original reservation was cancelled by student'` in the **same transaction**.
   - Commit & return success.

7. `requestModification(int $reservationId, int $studentId, array $input): array`
   - Read `proposed_room_id` (if empty/0, default to the original reservation's `room_id`), `proposed_starts_at`, `proposed_ends_at`.
   - Validate proposed window with `parseAndValidateWindow()`.
   - Start transaction:
   - `findByIdForUpdate($reservationId)`.
   - Verify owner (`student_id === $studentId`), status is `'confirmed'`, and **2-hour cutoff** before original `starts_at`.
   - Verify NO existing pending modification (`findPendingModificationForReservation($reservationId) === null`).
   - Lock `[$res['room_id'], $proposedRoomId]` in **ascending order** via `lockRoomsInOrder()`.
   - Validate proposed slot via `checkRoomSlotAvailability($proposedRoomId, $window, $reservationId, null)` (note: excludes `$reservationId` so a proposal may overlap its own original interval!).
   - Insert `reservation_modifications` with `status = 'pending'`. Original reservation stays untouched!
   - Commit & return success.

8. `approveModification(int $modificationId, int $adminId): array`
   - Start transaction:
   - Read modification `findModificationByIdForUpdate($modificationId)` (must exist & be `'pending'`).
   - Read reservation `findByIdForUpdate($mod['reservation_id'])`.
   - Lock `[$res['room_id'], $mod['proposed_room_id']]` in **ascending order** via `lockRoomsInOrder()`.
   - Re-check reservation is still `'confirmed'` and `proposed_starts_at` is still in the future.
   - Revalidate proposed slot via `checkRoomSlotAvailability($mod['proposed_room_id'], $window, $res['id'], $mod['id'])`.
   - **If VALID:**
     - Call `$this->resRepo->updateReservationSchedule($res['id'], $mod['proposed_room_id'], $mod['proposed_starts_at'], $mod['proposed_ends_at'])`.
     - Call `$this->resRepo->updateModificationStatus($mod['id'], 'approved', ['reviewed_by' => $adminId, 'reviewed_at' => gmdate('Y-m-d H:i:s')])`.
     - Commit & return `['success' => true, 'message' => 'Modification approved and reservation updated.', 'data' => ['id' => $mod['id'], 'status' => 'approved']]`.
   - **If NO LONGER VALID:**
     - Call `$this->resRepo->updateModificationStatus($mod['id'], 'invalidated', ['reviewed_by' => $adminId, 'reviewed_at' => gmdate('Y-m-d H:i:s'), 'invalidation_reason' => $conflictReason])`.
     - Leave original reservation **completely unchanged**.
     - Commit & return `['success' => false, 'message' => 'Modification could not be approved and was marked as no longer available: ' . $conflictReason, 'data' => ['id' => $mod['id'], 'status' => 'invalidated']]`.

9. `rejectModification(int $modificationId, int $adminId, ?string $reason = null): array`
   - Start transaction → `findModificationByIdForUpdate($modificationId)` (must be `'pending'`) → lock rooms → mark `'rejected'` with `reviewed_by`, `reviewed_at`, `rejection_reason => $reason` → leave original reservation untouched → commit & return success.

10. `getPendingReservations(array $filters = []): array` & `getPendingModifications(array $filters = []): array` — simple pass-throughs to `$this->resRepo`.

### Verification Checklist
- [ ] Valid 1h–12h booking within 7 days inside operating hours succeeds with status `pending`.
- [ ] Booking `< 1h`, `> 12h`, in the past, `> 7 days` ahead, outside operating hours, on inactive room/floor, or overlapping a closure is rejected.
- [ ] Overlapping `pending` or `confirmed` reservation is rejected; adjacent booking (e.g. `10:00–12:00` and `12:00–14:00`) is accepted.
- [ ] Overlapping `pending` modification proposal blocks new bookings.
- [ ] Student cannot cancel/modify another student's reservation or within 2 hours of original start.
- [ ] Cancelling a reservation with a pending modification invalidates that modification atomically.
- [ ] Only one pending modification per confirmed reservation is allowed; proposal can overlap its own original slot.
- [ ] Approving a valid modification updates both `reservations` and `reservation_modifications` atomically; approving a stale/conflicting modification marks it `invalidated` with `invalidation_reason` and preserves the original reservation.

---

## 4. Member 4 Prompt — Student Experience Backend Integration

> **Agent Prompt:**
> You are implementing **Member 4's backend integration tasks** for the InFocus Study Room Booking System.
> Read Section 0 of `docs/backend.md` first and follow every rule strictly. Keep all code short, clean, and beginner-friendly.
> **Dependency note:** Requires `app/Services/RoomService.php` (Member 2) and `app/Services/ReservationService.php` (Member 3) to exist.

### Current Status in Repo
All 5 views in `app/Modules/Student/Views/` and all 7 page files in `public/student/` are already built, **but they currently read from `app/Modules/Student/_sample-data.php` and show "Frontend build only" notices on POST.**

### Files You May Edit / Delete
- **EDIT:**
  - `public/student/dashboard.php`
  - `public/student/rooms.php`
  - `public/student/room-details.php`
  - `public/student/reservations.php`
  - `public/student/reservation-details.php`
  - `public/student/reservation-cancel.php`
  - `public/student/reservation-modify.php`
- **DELETE (after wiring all 7 pages):**
  - `app/Modules/Student/_sample-data.php`

*(Do NOT write SQL in `public/student/*`. Do NOT duplicate booking rules. Call ONLY `RoomService` and `ReservationService`.)*

### Exact Tasks to Finish
1. **`public/student/dashboard.php`:**
   - Require `ReservationService.php`. Instantiate `$reservationService = new ReservationService($pdo);`.
   - Replace `$sample['reservations']` with `$allReservations = $reservationService->getStudentReservations(Auth::id());`.
   - Compute `$upcoming`, `$pendingCount`, `$pastCount`, and `$hasPendingModification` (true if any reservation has a pending modification) from real DB data.
   - Remove the `_sample-data.php` require.

2. **`public/student/rooms.php`:**
   - Require `RoomService.php`. Instantiate `$roomService = new RoomService($pdo);`.
   - Replace `$sample['rooms']` with `$rooms = $roomService->searchAvailableRooms($filters);`.
   - Replace the sample facility catalog with `$facilities = $roomService->getAllFacilities();`.
   - Keep the existing GET filter reading and active-filter chip builder (just look up facility names from `$facilities` instead of `$facilityCatalog`).
   - Remove the sample-only helper and `_sample-data.php` require.

3. **`public/student/room-details.php`:**
   - Require `RoomService.php` and `ReservationService.php`.
   - GET: Fetch `$room = $roomService->getRoomDetails($roomId);` (shows the existing "Room not found" empty state if `null`).
   - POST: Validate CSRF. Call `$result = $reservationService->createReservation(Auth::id(), $_POST);`.
     - If `$result['success']` is true: set `$_SESSION['student_flash']` with a success message and redirect to `BASE_PATH . '/student/reservation-details.php?id=' . (int) $result['data']['id']`.
     - If false: set `$feedback = ['type' => 'danger', 'title' => 'Could not create reservation', 'message' => $result['message']]` and keep `$old` values (`starts_at`, `ends_at`) so the student doesn't lose their input.

4. **`public/student/reservations.php`:**
   - Require `ReservationService.php`.
   - Fetch `$all = $reservationService->getStudentReservations(Auth::id());` (for status tab counts) and filter by `$statusFilter` (or call `getStudentReservations(Auth::id(), ['status' => $statusFilter])`).
   - Keep `$actions[$id]` (`canCancel` / `canModify`) for showing/hiding buttons (remember: 2-hour cutoff + `confirmed` status + no pending modification; server still enforces on POST).
   - Remove `_sample-data.php`.

5. **`public/student/reservation-details.php`:**
   - Require `ReservationService.php`.
   - Fetch `$reservation = $reservationService->getReservationDetails($detailsId, Auth::id(), 'student');`.
   - If `null`, render the existing neutral "Reservation not available" state (hides whether the ID belongs to another student).
   - Extract `$modification = $reservation['modification'] ?? null;`.
   - Read and display optional `$_SESSION['student_flash']` (then `unset` it) so redirects from booking/cancel/modify show clear confirmation feedback.
   - Remove `_sample-data.php`.

6. **`public/student/reservation-cancel.php`:**
   - Require `ReservationService.php`.
   - Fetch `$reservation = $reservationService->getReservationDetails($detailsId, Auth::id(), 'student');`.
   - POST: Validate CSRF, then call `$result = $reservationService->cancelReservation($detailsId, Auth::id(), trim((string) ($_POST['reason'] ?? '')) ?: null);`.
     - If `$result['success']`: set `$_SESSION['student_flash']` and redirect to `BASE_PATH . '/student/reservation-details.php?id=' . $detailsId`.
     - If false: show `$result['message']` in `$feedback` (`type => 'danger'`).
   - Remove `_sample-data.php`.

7. **`public/student/reservation-modify.php`:**
   - Require `RoomService.php` and `ReservationService.php`.
   - Fetch `$reservation = $reservationService->getReservationDetails($detailsId, Auth::id(), 'student');`.
   - Fetch `$rooms = $roomService->getActiveRooms();` for the room dropdown.
   - Extract `$modification = $reservation['modification'] ?? null;` and `$hasPending = is_array($modification) && ($modification['status'] ?? '') === 'pending';`.
   - POST: Validate CSRF, then call `$result = $reservationService->requestModification($detailsId, Auth::id(), $_POST);`.
     - If `$result['success']`: set `$_SESSION['student_flash']` and redirect to `BASE_PATH . '/student/reservation-details.php?id=' . $detailsId`.
     - If false: show `$result['message']` in `$feedback` (`type => 'danger'`) and keep `$old` form values.
   - Remove `_sample-data.php`.

8. **Delete `app/Modules/Student/_sample-data.php`** once all 7 pages are wired and tested.

### Verification Checklist
- [ ] Student dashboard shows real upcoming/pending/past counts from the database.
- [ ] Find a Study Room filters by date/time, category, capacity, and facilities using real DB rooms.
- [ ] Submitting a valid booking on `room-details.php` creates a `pending` reservation in MySQL and redirects to `reservation-details.php`.
- [ ] Submitting a conflicting or invalid booking displays the exact reason returned by `ReservationService` without losing form values.
- [ ] Visiting `reservation-details.php?id=<another_student_id>` shows "Reservation not available".
- [ ] Cancelling and requesting modifications update the database through `ReservationService` and display errors when past the 2-hour cutoff.
- [ ] `_sample-data.php` is deleted and no student page references it.

---

## 5. Member 5 Prompt — Admin Dashboard, Review Queues & Reports Integration

> **Agent Prompt:**
> You are implementing **Member 5's remaining backend integration & bugfix tasks** for the InFocus Study Room Booking System.
> Read Section 0 of `docs/backend.md` first and follow every rule strictly. Keep all code short, clean, and beginner-friendly.
> **Dependency note:** Full review actions require `app/Services/ReservationService.php` (Member 3) to exist.

### Current Status in Repo (Already 90% Implemented!)
Read these existing files first:
- `app/Repositories/ReportRepository.php` — Complete.
- `app/Services/ReportService.php` — Nearly complete (one small bug to fix below).
- `app/Repositories/AdminReviewRepository.php` — Complete.
- `app/Services/AdminReviewService.php` — Complete! Already delegates `approveReservation`, `rejectReservation`, `approveModification`, `rejectModification` to `ReservationService`.
- `public/admin/dashboard.php`, `reservations.php`, `reservation-details.php`, `modifications.php`, `modification-details.php`, `reports.php` — Complete, except `ReservationService.php` is not yet `require_once`'d!

### Files You May Edit
- `app/Services/AdminReviewService.php`
- `app/Services/ReportService.php`
- `public/admin/reservation-details.php`
- `public/admin/modification-details.php`

*(Do NOT implement reservation rules in `AdminReviewService.php` — always delegate to `ReservationService`. Do NOT touch Member 2's room CRUD files.)*

### Exact Tasks to Finish
1. **Connect `ReservationService.php` in `app/Services/AdminReviewService.php` (and/or the two detail pages):**
   - Right now, `AdminReviewService::makeReservationService()` checks `class_exists('ReservationService')`, which returns `false` unless `app/Services/ReservationService.php` has been loaded!
   - At the top of `AdminReviewService.php` (or inside `makeReservationService()`), safely load it if it exists:
     ```php
     $reservationServicePath = __DIR__ . '/ReservationService.php';
     if (!class_exists('ReservationService') && is_file($reservationServicePath)) {
         require_once $reservationServicePath;
     }
     ```
   - Also check `public/admin/reservation-details.php` and `public/admin/modification-details.php`: when an approval of a modification returns `success => false` because the modification was **invalidated** (`$result['data']['status'] === 'invalidated'`), make sure the flash banner title is clear (e.g. `'Modification no longer available'`) and displays `$result['message']`!

2. **Fix inactive room/floor handling in `app/Services/ReportService.php`:**
   - In `ReportService::getRoomUtilizationReport()`, check `$room['status']` and `$room['floor_status']` (both are already selected by `ReportRepository::findRoomsWithFloors()`!).
   - If `$room['status'] !== 'active' || $room['floor_status'] !== 'active'`, set `$openIntervals = []` so `scheduled_hours = 0.0`, `closure_hours = 0.0`, `net_available_hours = 0.0`, and `utilization_display = 'N/A'` (per `api-contracts.md` §3.4: exclude inactive rooms/floors from available operating hours and return `N/A` when net available hours are zero).

3. **Verify all report edge cases in `ReportService.php`:**
   - Confirm rejected and cancelled reservations are NEVER counted in `confirmed_hours`.
   - Confirm pending reservations are shown separately as `pending_hours` and NEVER added to `confirmed_hours`.
   - Confirm overlapping closures are merged before subtracting from operating hours (already done via `mergeIntervals()` + `overlapHours()`).
   - Confirm zero net available hours returns `utilization => null` and `utilization_display => 'N/A'` (no division by zero).

### Verification Checklist
- [ ] Admin dashboard displays real counts from `ReportService` and top 5 pending reservations & modifications.
- [ ] Admin approving a pending reservation changes its status to `confirmed` in MySQL and records `reviewed_by` & `reviewed_at`.
- [ ] Admin rejecting a pending reservation changes its status to `rejected` and stores the reason.
- [ ] Admin approving a valid pending modification updates the original reservation's room/time and marks the modification `approved` atomically.
- [ ] Admin approving a stale/conflicting modification marks it `invalidated` with `invalidation_reason`, keeps the original reservation intact, and shows the reason to the admin.
- [ ] Admin rejecting a pending modification marks it `rejected` with `rejection_reason` and keeps the original reservation intact.
- [ ] Reports filter by `from`, `to`, and `room_id`, exclude rejected/cancelled from utilization, handle inactive rooms as `N/A`, and never divide by zero.
- [ ] Student attempting to visit any `/admin/*.php` URL receives HTTP 403.

---

## 6. Final End-to-End Integration Test (All 5 Members Together)

Once all 5 members finish and merge their branches into `test`, verify this complete flow:
1. **Member 1:** Student registers on `/register.php` and logs in; Admin logs in on `/login.php`.
2. **Member 2:** Admin creates a floor, a room, facilities, weekly operating hours, and a closure.
3. **Member 4 + 3:** Student searches rooms on `/student/rooms.php`, opens `/student/room-details.php`, and submits a valid booking → created as `pending`.
4. **Member 3:** Second student (or same student) tries to book an overlapping slot → rejected cleanly.
5. **Member 5 + 3:** Admin opens `/admin/reservations.php` → approves the booking → status becomes `confirmed`.
6. **Member 4 + 3:** Student opens `/student/reservations.php` → sees `Confirmed` → submits a modification request on `/student/reservation-modify.php`.
7. **Member 5 + 3:** Admin reviews the modification on `/admin/modification-details.php` → approves it → original reservation updates atomically.
8. **Member 4 + 3:** Student cancels a reservation on `/student/reservation-cancel.php` (≥ 2h before start) → status becomes `cancelled` and slot is released.
9. **Member 5:** Admin checks `/admin/reports.php` → confirmed hours and utilization % reflect the real bookings, and rooms with zero available hours show `N/A`.
