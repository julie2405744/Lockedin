<?php
/**
 * app/Services/RoomService.php
 * Floor, room, facility, operating-hours and closure business rules - Member 2.
 *
 * Every write method returns:
 *   ['success' => bool, 'message' => string, 'data' => ?array]
 *
 * When a form needs field-level feedback, the failure result also carries
 * data['errors'] => ['field' => 'human readable message', ...].
 */

require_once __DIR__ . '/../Core/helpers.php';
require_once __DIR__ . '/../Repositories/RoomRepository.php';

class RoomService
{
    private const ROOM_CATEGORIES = ['individual_study', 'group_study', 'lounge'];
    private const DAY_NAMES = [
        0 => 'Sunday',
        1 => 'Monday',
        2 => 'Tuesday',
        3 => 'Wednesday',
        4 => 'Thursday',
        5 => 'Friday',
        6 => 'Saturday',
    ];

    private PDO $pdo;
    private RoomRepository $repo;

    public function __construct(PDO $pdo, ?RoomRepository $repo = null)
    {
        $this->pdo  = $pdo;
        $this->repo = $repo ?? new RoomRepository($pdo);
    }

    /* ==========================================================
     * SHARED HELPERS
     * ========================================================== */

    private function result(bool $success, string $message, ?array $data = null): array
    {
        return [
            'success' => $success,
            'message' => $message,
            'data'    => $data,
        ];
    }

    private function validationFailure(array $errors): array
    {
        return $this->result(false, 'Please fix the highlighted fields and try again.', ['errors' => $errors]);
    }

    /** 'H:MM' / 'HH:MM(:SS)' -> 'HH:MM:SS', or null when invalid. */
    private function normalizeTime(string $value): ?string
    {
        $value = trim($value);

        if (!preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $value, $m)) {
            return null;
        }

        $hour   = (int) $m[1];
        $minute = (int) $m[2];

        if ($hour > 23 || $minute > 59) {
            return null;
        }

        return sprintf('%02d:%02d:00', $hour, $minute);
    }

    /** Local datetime (HTML or SQL style) -> 'Y-m-d H:i:s', or null. */
    private function normalizeLocalDateTime(string $value): ?string
    {
        $value = str_replace('T', ' ', trim($value));

        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2}) (\d{2}):(\d{2})(?::(\d{2}))?$/', $value, $m)) {
            return null;
        }

        $year   = (int) $m[1];
        $month  = (int) $m[2];
        $day    = (int) $m[3];
        $hour   = (int) $m[4];
        $minute = (int) $m[5];
        $second = isset($m[6]) && $m[6] !== '' ? (int) $m[6] : 0;

        if (!checkdate($month, $day, $year) || $hour > 23 || $minute > 59 || $second > 59) {
            return null;
        }

        return sprintf('%04d-%02d-%02d %02d:%02d:%02d', $year, $month, $day, $hour, $minute, $second);
    }

    /** Keep only positive integer facility ids, de-duplicated. */
    private function normalizeFacilityIds(array $facilityIds): array
    {
        $clean = [];

        foreach ($facilityIds as $facilityId) {
            $facilityId = (int) $facilityId;
            if ($facilityId > 0) {
                $clean[$facilityId] = true;
            }
        }

        return array_keys($clean);
    }

    /** True when every id belongs to an existing facility. */
    private function facilityIdsAreValid(array $facilityIds): bool
    {
        $known = [];

        foreach ($this->repo->findAllFacilities() as $facility) {
            $known[(int) $facility['id']] = true;
        }

        foreach ($facilityIds as $facilityId) {
            if (!isset($known[(int) $facilityId])) {
                return false;
            }
        }

        return true;
    }

    /** Lock several room rows in ascending id order (deadlock-safe). */
    private function lockRooms(array $roomIds): bool
    {
        $roomIds = array_unique(array_map('intval', $roomIds));
        sort($roomIds, SORT_NUMERIC);

        foreach ($roomIds as $roomId) {
            if ($this->repo->findRoomForUpdate($roomId) === null) {
                return false;
            }
        }

        return true;
    }

    private function countLabel(int $count, string $singular, string $plural): string
    {
        return $count . ' ' . ($count === 1 ? $singular : $plural);
    }

    /* ==========================================================
     * FLOORS
     * ========================================================== */

    /** @return array [errors, clean input] */
    private function validateFloorInput(array $input, ?int $ignoreFloorId = null): array
    {
        $errors      = [];
        $numberRaw   = trim((string) ($input['floor_number'] ?? ''));
        $name        = trim((string) ($input['name'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));

        if ($numberRaw === '') {
            $errors['floor_number'] = 'Floor number is required.';
        } elseif (!ctype_digit($numberRaw) || (int) $numberRaw < 1 || (int) $numberRaw > 999) {
            $errors['floor_number'] = 'Enter a whole number between 1 and 999.';
        } else {
            $existing = $this->repo->findFloorByNumber((int) $numberRaw);
            $isOther  = $existing !== null && ($ignoreFloorId === null || (int) $existing['id'] !== $ignoreFloorId);

            if ($isOther) {
                $errors['floor_number'] = 'Floor number ' . (int) $numberRaw
                    . ' is already in use by "' . $existing['name'] . '".';
            }
        }

        if ($name === '') {
            $errors['name'] = 'Floor name is required.';
        } elseif (mb_strlen($name) > 100) {
            $errors['name'] = 'Floor name must be 100 characters or fewer.';
        }

        if (mb_strlen($description) > 1000) {
            $errors['description'] = 'Description must be 1000 characters or fewer.';
        }

        $clean = [
            'floor_number' => (int) $numberRaw,
            'name'         => $name,
            'description'  => $description !== '' ? $description : null,
        ];

        return [$errors, $clean];
    }

    public function createFloor(array $input): array
    {
        [$errors, $clean] = $this->validateFloorInput($input);

        if ($errors !== []) {
            return $this->validationFailure($errors);
        }

        try {
            $floorId = $this->repo->createFloor([
                'floor_number' => $clean['floor_number'],
                'name'         => $clean['name'],
                'description'  => $clean['description'],
                'status'       => 'active',
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                return $this->result(false, 'Floor number ' . $clean['floor_number'] . ' is already in use.', [
                    'errors' => ['floor_number' => 'This floor number is already in use.'],
                ]);
            }

            error_log('Floor create failed: ' . $e->getMessage());
            return $this->result(false, 'The floor could not be saved. Please try again.');
        }

        return $this->result(
            true,
            'Floor "' . $clean['name'] . '" created and active.',
            ['id' => $floorId, 'status' => 'active']
        );
    }

    public function updateFloor(int $floorId, array $input): array
    {
        $floor = $this->repo->findFloorById($floorId);

        if ($floor === null) {
            return $this->result(false, 'That floor does not exist or was removed.');
        }

        [$errors, $clean] = $this->validateFloorInput($input, $floorId);

        if ($errors !== []) {
            return $this->validationFailure($errors);
        }

        try {
            $this->repo->updateFloor($floorId, [
                'floor_number' => $clean['floor_number'],
                'name'         => $clean['name'],
                'description'  => $clean['description'],
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                return $this->result(false, 'Floor number ' . $clean['floor_number'] . ' is already in use.', [
                    'errors' => ['floor_number' => 'This floor number is already in use.'],
                ]);
            }

            error_log('Floor update failed: ' . $e->getMessage());
            return $this->result(false, 'The floor could not be saved. Please try again.');
        }

        return $this->result(true, 'Floor "' . $clean['name'] . '" updated.', ['id' => $floorId]);
    }

    public function setFloorStatus(int $floorId, string $status): array
    {
        if (!in_array($status, ['active', 'inactive'], true)) {
            return $this->result(false, 'Unknown floor status.');
        }

        $floor = $this->repo->findFloorById($floorId);

        if ($floor === null) {
            return $this->result(false, 'Floor not found - it may already have been changed by another admin.');
        }

        try {
            $this->pdo->beginTransaction();

            /* Lock every room on the floor before flipping the floor status. */
            $rooms = $this->repo->findAllRooms(null, $floorId);
            $roomIds = array_map(static fn ($room) => (int) $room['id'], $rooms);
            $this->lockRooms($roomIds);

            $this->repo->setFloorStatus($floorId, $status);
            $this->pdo->commit();
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            error_log('Floor status change failed: ' . $e->getMessage());
            return $this->result(false, 'The floor status could not be changed. Please try again.');
        }

        $message = $status === 'inactive'
            ? 'Floor "' . $floor['name'] . '" deactivated. Rooms and reservation history are preserved.'
            : 'Floor "' . $floor['name'] . '" activated.';

        return $this->result(true, $message, ['id' => $floorId, 'status' => $status]);
    }

    /* ==========================================================
     * ROOMS
     * ========================================================== */

    /** @return array [errors, clean input] */
    private function validateRoomInput(array $input): array
    {
        $errors      = [];
        $floorId     = (int) ($input['floor_id'] ?? 0);
        $name        = trim((string) ($input['name'] ?? ''));
        $category    = trim((string) ($input['category'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $capacityRaw = trim((string) ($input['capacity'] ?? ''));

        if ($floorId > 0 && $this->repo->findFloorById($floorId) === null) {
            $errors['floor_id'] = 'Choose a valid floor.';
        } elseif ($floorId <= 0) {
            $errors['floor_id'] = 'Choose a valid floor.';
        }

        if ($name === '') {
            $errors['name'] = 'Room name is required.';
        } elseif (mb_strlen($name) > 120) {
            $errors['name'] = 'Room name must be 120 characters or fewer.';
        }

        if (!in_array($category, self::ROOM_CATEGORIES, true)) {
            $errors['category'] = 'Choose one of the available room categories.';
        }

        if ($capacityRaw === '') {
            $errors['capacity'] = 'Capacity is required.';
        } elseif (!ctype_digit($capacityRaw) || (int) $capacityRaw < 1) {
            $errors['capacity'] = 'Capacity must be a whole number of 1 or more.';
        }

        if (mb_strlen($description) > 2000) {
            $errors['description'] = 'Description must be 2000 characters or fewer.';
        }

        $clean = [
            'floor_id'    => $floorId,
            'name'        => $name,
            'category'    => $category,
            'description' => $description !== '' ? $description : null,
            'capacity'    => (int) $capacityRaw,
        ];

        return [$errors, $clean];
    }

    public function createRoom(array $input, array $facilityIds = []): array
    {
        [$errors, $clean] = $this->validateRoomInput($input);

        $facilityIds = $this->normalizeFacilityIds($facilityIds);

        if ($errors === [] && !$this->facilityIdsAreValid($facilityIds)) {
            $errors['facilities'] = 'An unknown facility was selected. Refresh the page and try again.';
        }

        if ($errors !== []) {
            return $this->validationFailure($errors);
        }

        try {
            $this->pdo->beginTransaction();

            $roomId = $this->repo->createRoom($clean);

            foreach ($facilityIds as $facilityId) {
                $this->repo->assignRoomFacility($roomId, $facilityId);
            }

            $this->pdo->commit();
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            if ($e->getCode() === '23000') {
                return $this->result(false, 'A room with this name already exists on the selected floor.', [
                    'errors' => ['name' => 'A room with this name already exists on the selected floor.'],
                ]);
            }

            error_log('Room create failed: ' . $e->getMessage());
            return $this->result(false, 'The room could not be saved. Please try again.');
        }

        $message = 'Room "' . $clean['name'] . '" created and active with '
            . $this->countLabel(count($facilityIds), 'facility', 'facilities') . '.';

        return $this->result(true, $message, ['id' => $roomId, 'status' => 'active']);
    }

    public function updateRoom(int $roomId, array $input, ?array $facilityIds = null): array
    {
        $room = $this->repo->findRoomById($roomId);

        if ($room === null) {
            return $this->result(false, 'That room does not exist or was removed.');
        }

        [$errors, $clean] = $this->validateRoomInput($input);

        if ($facilityIds !== null) {
            $facilityIds = $this->normalizeFacilityIds($facilityIds);

            if ($errors === [] && !$this->facilityIdsAreValid($facilityIds)) {
                $errors['facilities'] = 'An unknown facility was selected. Refresh the page and try again.';
            }
        }

        if ($errors !== []) {
            return $this->validationFailure($errors);
        }

        try {
            $this->pdo->beginTransaction();

            if ($this->repo->findRoomForUpdate($roomId) === null) {
                $this->pdo->rollBack();
                return $this->result(false, 'That room does not exist or was removed.');
            }

            $this->repo->updateRoom($roomId, $clean);

            if ($facilityIds !== null) {
                $this->repo->removeAllRoomFacilities($roomId);

                foreach ($facilityIds as $facilityId) {
                    $this->repo->assignRoomFacility($roomId, $facilityId);
                }
            }

            $this->pdo->commit();
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            if ($e->getCode() === '23000') {
                return $this->result(false, 'A room with this name already exists on the selected floor.', [
                    'errors' => ['name' => 'A room with this name already exists on the selected floor.'],
                ]);
            }

            error_log('Room update failed: ' . $e->getMessage());
            return $this->result(false, 'The room could not be saved. Please try again.');
        }

        $message = 'Room "' . $clean['name'] . '" updated';

        if ($facilityIds !== null) {
            $message .= ' with ' . $this->countLabel(count($facilityIds), 'facility', 'facilities');
        }

        return $this->result(true, $message . '.', ['id' => $roomId]);
    }

    public function setRoomStatus(int $roomId, string $status): array
    {
        if (!in_array($status, ['active', 'inactive'], true)) {
            return $this->result(false, 'Unknown room status.');
        }

        $room = $this->repo->findRoomById($roomId);

        if ($room === null) {
            return $this->result(false, 'Room not found - it may already have been changed by another admin.');
        }

        try {
            $this->pdo->beginTransaction();

            if ($this->repo->findRoomForUpdate($roomId) === null) {
                $this->pdo->rollBack();
                return $this->result(false, 'Room not found - it may already have been changed by another admin.');
            }

            $this->repo->setRoomStatus($roomId, $status);
            $this->pdo->commit();
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            error_log('Room status change failed: ' . $e->getMessage());
            return $this->result(false, 'The room status could not be changed. Please try again.');
        }

        $message = $status === 'inactive'
            ? 'Room "' . $room['name'] . '" deactivated. It is hidden from the student search, and all reservation history is preserved.'
            : 'Room "' . $room['name'] . '" activated.';

        return $this->result(true, $message, ['id' => $roomId, 'status' => $status]);
    }

    public function setRoomFacilities(int $roomId, array $facilityIds): array
    {
        $room = $this->repo->findRoomById($roomId);

        if ($room === null) {
            return $this->result(false, 'That room does not exist or was removed.');
        }

        $facilityIds = $this->normalizeFacilityIds($facilityIds);

        if (!$this->facilityIdsAreValid($facilityIds)) {
            return $this->result(false, 'An unknown facility was selected. Refresh the page and try again.');
        }

        try {
            $this->pdo->beginTransaction();

            if ($this->repo->findRoomForUpdate($roomId) === null) {
                $this->pdo->rollBack();
                return $this->result(false, 'That room does not exist or was removed.');
            }

            $this->repo->removeAllRoomFacilities($roomId);

            foreach ($facilityIds as $facilityId) {
                $this->repo->assignRoomFacility($roomId, $facilityId);
            }

            $this->pdo->commit();
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            error_log('Room facilities update failed: ' . $e->getMessage());
            return $this->result(false, 'The facilities could not be saved. Please try again.');
        }

        return $this->result(
            true,
            'Facilities updated for "' . $room['name'] . '" (' . $this->countLabel(count($facilityIds), 'facility', 'facilities') . ').',
            ['id' => $roomId]
        );
    }

    /* ==========================================================
     * FACILITIES
     * ========================================================== */

    /** @return array [errors, clean input] */
    private function validateFacilityInput(array $input, ?int $ignoreFacilityId = null): array
    {
        $errors      = [];
        $name        = trim((string) ($input['name'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));

        if ($name === '') {
            $errors['name'] = 'Facility name is required.';
        } elseif (mb_strlen($name) > 100) {
            $errors['name'] = 'Facility name must be 100 characters or fewer.';
        } else {
            $existing = $this->repo->findFacilityByName($name);
            $isOther  = $existing !== null
                && ($ignoreFacilityId === null || (int) $existing['id'] !== $ignoreFacilityId);

            if ($isOther) {
                $errors['name'] = 'A facility called "' . $name . '" already exists.';
            }
        }

        if (mb_strlen($description) > 255) {
            $errors['description'] = 'Description must be 255 characters or fewer.';
        }

        $clean = [
            'name'        => $name,
            'description' => $description !== '' ? $description : null,
        ];

        return [$errors, $clean];
    }

    public function createFacility(array $input): array
    {
        [$errors, $clean] = $this->validateFacilityInput($input);

        if ($errors !== []) {
            return $this->validationFailure($errors);
        }

        try {
            $facilityId = $this->repo->createFacility($clean);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                return $this->result(false, 'A facility with this name already exists.', [
                    'errors' => ['name' => 'A facility with this name already exists.'],
                ]);
            }

            error_log('Facility create failed: ' . $e->getMessage());
            return $this->result(false, 'The facility could not be saved. Please try again.');
        }

        return $this->result(
            true,
            'Facility "' . $clean['name'] . '" created. It is now selectable on the room form.',
            ['id' => $facilityId]
        );
    }

    public function updateFacility(int $facilityId, array $input): array
    {
        $facility = $this->repo->findFacilityById($facilityId);

        if ($facility === null) {
            return $this->result(false, 'That facility does not exist or was removed.');
        }

        [$errors, $clean] = $this->validateFacilityInput($input, $facilityId);

        if ($errors !== []) {
            return $this->validationFailure($errors);
        }

        try {
            $this->repo->updateFacility($facilityId, $clean);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                return $this->result(false, 'A facility with this name already exists.', [
                    'errors' => ['name' => 'A facility with this name already exists.'],
                ]);
            }

            error_log('Facility update failed: ' . $e->getMessage());
            return $this->result(false, 'The facility could not be saved. Please try again.');
        }

        return $this->result(true, 'Facility "' . $clean['name'] . '" updated.', ['id' => $facilityId]);
    }

    public function deleteFacility(int $facilityId): array
    {
        $facility = $this->repo->findFacilityById($facilityId);

        if ($facility === null) {
            return $this->result(false, 'Facility not found - it may already have been removed by another admin.');
        }

        $roomsUsing = $this->repo->findRoomCountsByFacility()[$facilityId] ?? 0;

        if ($roomsUsing > 0) {
            return $this->result(
                false,
                'Facility "' . $facility['name'] . '" is still attached to '
                . $this->countLabel($roomsUsing, 'room', 'rooms') . '. Remove it from those rooms first.'
            );
        }

        try {
            $this->repo->deleteFacility($facilityId);
        } catch (PDOException $e) {
            error_log('Facility delete failed: ' . $e->getMessage());
            return $this->result(
                false,
                'Facility "' . $facility['name'] . '" could not be removed - it is in use by a room.'
            );
        }

        return $this->result(true, 'Facility "' . $facility['name'] . '" removed.', ['id' => $facilityId]);
    }

    /* ==========================================================
     * OPERATING HOURS (local Africa/Cairo TIME, day 0 = Sunday)
     * ========================================================== */

    /**
     * Replace a room's whole weekly schedule in one transaction.
     *
     * @param array $intervalsByDay [day => [['opens' => 'HH:MM', 'closes' => 'HH:MM'], ...]]
     */
    public function replaceOperatingHours(int $roomId, array $intervalsByDay): array
    {
        $room = $this->repo->findRoomById($roomId);

        if ($room === null) {
            return $this->result(false, 'That room does not exist or was removed.');
        }

        $errors  = [];
        $clean   = [];

        foreach ($intervalsByDay as $day => $rows) {
            $day = (int) $day;

            if (!isset(self::DAY_NAMES[$day])) {
                $errors['general'] = 'A submitted schedule is not a valid weekday - reload the page and try again.';
                continue;
            }

            if (!is_array($rows)) {
                continue;
            }

            $dayRows = [];

            foreach ($rows as $row) {
                if (!is_array($row)) {
                    $errors['days'][$day] = 'A row is missing its start or end time - check all rows on this day.';
                    continue;
                }

                $opens  = $this->normalizeTime((string) ($row['opens'] ?? ''));
                $closes = $this->normalizeTime((string) ($row['closes'] ?? ''));

                if ($opens === null || $closes === null) {
                    $errors['days'][$day] = 'One of the times on this day is not a valid 24-hour time (e.g. 08:30).';
                    continue;
                }

                if ($opens >= $closes) {
                    $errors['days'][$day] = 'Every interval\'s end time must be after its start time on '
                        . self::DAY_NAMES[$day] . '.';
                    continue;
                }

                $dayRows[] = ['opens' => $opens, 'closes' => $closes];
            }

            /* Overlap check inside the day (touching edges are allowed). */
            if (!isset($errors['days'][$day]) && count($dayRows) > 1) {
                usort($dayRows, static fn ($a, $b) => strcmp($a['opens'], $b['opens']));

                for ($i = 1; $i < count($dayRows); $i++) {
                    if ($dayRows[$i]['opens'] < $dayRows[$i - 1]['closes']) {
                        $errors['days'][$day] = 'Intervals overlap on ' . self::DAY_NAMES[$day] . ': '
                            . substr($dayRows[$i - 1]['opens'], 0, 5) . '-' . substr($dayRows[$i - 1]['closes'], 0, 5)
                            . ' and ' . substr($dayRows[$i]['opens'], 0, 5) . '-' . substr($dayRows[$i]['closes'], 0, 5) . '.';
                        break;
                    }
                }
            }

            if (!isset($errors['days'][$day])) {
                $clean[$day] = $dayRows;
            }
        }

        if ($errors !== []) {
            return $this->result(
                false,
                'The schedule was not saved. Please fix the highlighted days and try again.',
                ['errors' => $errors]
            );
        }

        try {
            $this->pdo->beginTransaction();

            if ($this->repo->findRoomForUpdate($roomId) === null) {
                $this->pdo->rollBack();
                return $this->result(false, 'That room does not exist or was removed.');
            }

            $this->repo->deleteOperatingHours($roomId);

            $count = 0;

            foreach ($clean as $day => $rows) {
                foreach ($rows as $row) {
                    $this->repo->createOperatingInterval([
                        'room_id'     => $roomId,
                        'day_of_week' => (int) $day,
                        'opens_at'    => $row['opens'],
                        'closes_at'   => $row['closes'],
                    ]);
                    $count++;
                }
            }

            $this->pdo->commit();
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            error_log('Operating hours save failed: ' . $e->getMessage());
            return $this->result(false, 'The schedule could not be saved. Nothing was changed - please try again.');
        }

        $message = $count > 0
            ? 'Schedule for "' . $room['name'] . '" saved - ' . $this->countLabel($count, 'weekly interval', 'weekly intervals') . ' established.'
            : 'Schedule for "' . $room['name'] . '" saved, but it is now empty - students cannot book this room until intervals are added.';

        return $this->result(true, $message, ['id' => $roomId, 'count' => $count]);
    }

    /* ==========================================================
     * CLOSURES / UNAVAILABILITY (stored UTC, entered Cairo local)
     * ========================================================== */

    /** @return array [errors, starts_utc, ends_utc, reason] */
    private function validateUnavailabilityInput(array $input): array
    {
        $errors      = [];
        $startsLocal = $this->normalizeLocalDateTime((string) ($input['starts_local'] ?? ''));
        $endsLocal   = $this->normalizeLocalDateTime((string) ($input['ends_local'] ?? ''));
        $reason      = trim((string) ($input['reason'] ?? ''));

        if ($startsLocal === null) {
            $errors['starts_local'] = 'Enter a valid start date and time.';
        }

        if ($endsLocal === null) {
            $errors['ends_local'] = 'Enter a valid end date and time.';
        }

        if ($startsLocal !== null && $endsLocal !== null && $startsLocal >= $endsLocal) {
            $errors['ends_local'] = 'The end must come after the start.';
        }

        if ($reason === '') {
            $errors['reason'] = 'A reason is required (students see it).';
        } elseif (mb_strlen($reason) > 255) {
            $errors['reason'] = 'The reason must be 255 characters or fewer.';
        }

        $clean = [
            'starts_utc' => $startsLocal !== null ? toUtc($startsLocal) : null,
            'ends_utc'   => $endsLocal !== null ? toUtc($endsLocal) : null,
            'reason'     => $reason,
        ];

        return [$errors, $clean];
    }

    public function createUnavailability(int $roomId, array $input, int $adminId): array
    {
        $room = $this->repo->findRoomById($roomId);

        if ($room === null) {
            return $this->validationFailure(['room_id' => 'Choose a valid room.']);
        }

        [$errors, $clean] = $this->validateUnavailabilityInput($input);

        if ($errors !== []) {
            return $this->validationFailure($errors);
        }

        try {
            $this->pdo->beginTransaction();

            if ($this->repo->findRoomForUpdate($roomId) === null) {
                $this->pdo->rollBack();
                return $this->validationFailure(['room_id' => 'Choose a valid room.']);
            }

            $closureId = $this->repo->createUnavailability([
                'room_id'    => $roomId,
                'starts_at'  => $clean['starts_utc'],
                'ends_at'    => $clean['ends_utc'],
                'reason'     => $clean['reason'],
                'created_by' => $adminId,
            ]);

            $this->pdo->commit();
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            error_log('Closure create failed: ' . $e->getMessage());
            return $this->result(false, 'The closure could not be saved. Please try again.');
        }

        return $this->result(
            true,
            'Closure added for "' . $room['name'] . '". Students are blocked from booking during that period.',
            ['id' => $closureId]
        );
    }

    public function updateUnavailability(int $unavailabilityId, array $input, int $adminId): array
    {
        $closure = $this->repo->findUnavailabilityById($unavailabilityId);

        if ($closure === null) {
            return $this->result(false, 'That closure does not exist or was removed.');
        }

        $room = $this->repo->findRoomById((int) $closure['room_id']);

        if ($room === null) {
            return $this->result(false, 'The room for this closure no longer exists.');
        }

        $roomId = (int) ($input['room_id'] ?? $closure['room_id']);
        $target = $this->repo->findRoomById($roomId);

        if ($target === null) {
            return $this->validationFailure(['room_id' => 'Choose a valid room.']);
        }

        [$errors, $clean] = $this->validateUnavailabilityInput($input);

        if ($errors !== []) {
            return $this->validationFailure($errors);
        }

        try {
            $this->pdo->beginTransaction();

            /* Lock the old and (possibly new) room in ascending id order. */
            if (!$this->lockRooms([(int) $closure['room_id'], $roomId])) {
                $this->pdo->rollBack();
                return $this->result(false, 'The closure could not be saved because a room no longer exists.');
            }

            $this->repo->updateUnavailability($unavailabilityId, [
                'room_id'   => $roomId,
                'starts_at' => $clean['starts_utc'],
                'ends_at'   => $clean['ends_utc'],
                'reason'    => $clean['reason'],
            ], $adminId);

            $this->pdo->commit();
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            error_log('Closure update failed: ' . $e->getMessage());
            return $this->result(false, 'The closure could not be saved. Please try again.');
        }

        return $this->result(
            true,
            'Closure updated for "' . $target['name'] . '".',
            ['id' => $unavailabilityId]
        );
    }

    public function removeUnavailability(int $unavailabilityId, int $adminId): array
    {
        $closure = $this->repo->findUnavailabilityById($unavailabilityId);

        if ($closure === null) {
            return $this->result(false, 'Closure not found - it may already have been removed by another admin.');
        }

        try {
            $this->pdo->beginTransaction();

            if ($this->repo->findRoomForUpdate((int) $closure['room_id']) === null) {
                $this->pdo->rollBack();
                return $this->result(false, 'The room for this closure no longer exists.');
            }

            $this->repo->deleteUnavailability($unavailabilityId);
            $this->pdo->commit();
        } catch (PDOException $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            error_log('Closure delete failed: ' . $e->getMessage());
            return $this->result(false, 'The closure could not be removed. Please try again.');
        }

        return $this->result(
            true,
            'Closure "' . $closure['reason'] . '" removed. Students can book the room during that period again.',
            ['id' => $unavailabilityId]
        );
    }

    /* ==========================================================
     * STUDENT DISCOVERY (used by Member 4)
     * ========================================================== */

    /** Full room details for the student page; null when hidden/inactive. */
    public function getRoomDetails(int $roomId): ?array
    {
        $room = $this->repo->findRoomById($roomId);

        if ($room === null || $room['status'] !== 'active') {
            return null;
        }

        $floor = $this->repo->findFloorById((int) $room['floor_id']);

        if ($floor === null || $floor['status'] !== 'active') {
            return null;
        }

        $facilityNames = array_column($this->repo->getRoomFacilities($roomId), 'name');

        $hours = [];
        foreach ($this->repo->getOperatingHours($roomId) as $interval) {
            $hours[] = [
                'day_of_week' => (int) $interval['day_of_week'],
                'opens_at'    => substr((string) $interval['opens_at'], 0, 5),
                'closes_at'   => substr((string) $interval['closes_at'], 0, 5),
            ];
        }

        return [
            'id'           => (int) $room['id'],
            'floor_id'     => (int) $room['floor_id'],
            'name'         => (string) $room['name'],
            'category'     => (string) $room['category'],
            'description'  => (string) ($room['description'] ?? ''),
            'capacity'     => (int) $room['capacity'],
            'status'       => (string) $room['status'],
            'floor_name'   => (string) $floor['name'],
            'floor_number' => (int) $floor['floor_number'],
            'facilities'   => $facilityNames,
            'hours'        => $hours,
            'image_path'   => null,
        ];
    }

    /** 'HH:MM' / 'HH:MM:SS' -> 'HH:MM', or null when invalid. */
    private function normalizeFilterTime(string $value): ?string
    {
        $value = trim($value);

        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?$/', $value, $m)) {
            return null;
        }

        return $m[1] . ':' . $m[2];
    }

    /** True when the string is a real calendar date in Y-m-d form. */
    private function isValidDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }

    /**
     * Student room search. Availability here is approximate; the booking
     * engine revalidates inside a transaction before any write.
     */
    public function searchAvailableRooms(array $filters): array
    {
        $repoFilters = [];

        $category = trim((string) ($filters['category'] ?? ''));
        if (in_array($category, self::ROOM_CATEGORIES, true)) {
            $repoFilters['category'] = $category;
        }

        $minCapacity = (int) ($filters['min_capacity'] ?? 0);
        if ($minCapacity > 0) {
            $repoFilters['min_capacity'] = $minCapacity;
        }

        $facilityIds = [];
        if (isset($filters['facilities']) && is_array($filters['facilities'])) {
            foreach ($filters['facilities'] as $facilityId) {
                $facilityId = (int) $facilityId;
                if ($facilityId > 0) {
                    $facilityIds[$facilityId] = true;
                }
            }
        }
        if ($facilityIds !== []) {
            $repoFilters['facility_ids'] = array_keys($facilityIds);
        }

        $date      = trim((string) ($filters['date'] ?? ''));
        $startTime = $this->normalizeFilterTime((string) ($filters['start_time'] ?? ''));
        $endTime   = $this->normalizeFilterTime((string) ($filters['end_time'] ?? ''));

        $hasValidTimeWindow = $date !== ''
            && $this->isValidDate($date)
            && $startTime !== null
            && $endTime !== null
            && $startTime < $endTime;

        if ($hasValidTimeWindow) {
            $dateObject = new DateTimeImmutable($date, new DateTimeZone('Africa/Cairo'));

            $repoFilters['day_of_week'] = (int) $dateObject->format('w');
            $repoFilters['start_local'] = $startTime . ':00';
            $repoFilters['end_local']   = $endTime . ':00';
            $repoFilters['start_utc']   = toUtc($date . ' ' . $startTime . ':00');
            $repoFilters['end_utc']     = toUtc($date . ' ' . $endTime . ':00');
        }

        $rooms = $this->repo->searchRooms($repoFilters);

        foreach ($rooms as $index => $room) {
            $rooms[$index]['facilities'] = array_column(
                $this->repo->getRoomFacilities((int) $room['id']),
                'name'
            );
            $rooms[$index]['image_path']           = null;
            $rooms[$index]['availability_summary'] = $hasValidTimeWindow
                ? 'Available for your selected time'
                : null;
        }

        return $rooms;
    }

    /** Every facility, for student filter dropdowns. */
    public function getAllFacilities(): array
    {
        return $this->repo->findAllFacilities();
    }

    /** Active rooms on active floors, for student dropdowns. */
    public function getActiveRooms(): array
    {
        return $this->repo->searchRooms([]);
    }
}
