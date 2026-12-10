<?php
/**
 * app/Services/RoomService.php
 * Floor, room, facility, operating-hours, and availability logic — Member 2.
 *
 * This service wraps RoomRepository (data access) and applies room-related
 * validation rules. It does NOT enforce reservation booking policy — that
 * lives in ReservationService.
 *
 * Logical methods (docs/api-contracts.md § RoomService):
 *   getRoomDetails(int $roomId): ?array
 *   searchAvailableRooms(array $filters): array
 *
 * Every query uses the shared PDO connection via RoomRepository; no SQL is
 * written directly in this service.
 */

class RoomService
{
    private \RoomRepository $roomRepo;

    public function __construct(\RoomRepository $roomRepo)
    {
        $this->roomRepo = $roomRepo;
    }

    /**
     * Full room details for a student room-details page: the room row, its
     * floor, assigned facilities, and weekly operating hours.
     *
     * @return array|null Keys: id, floor_id, name, category, description,
     *                    capacity, status, floor_name, floor_number,
     *                    facilities (array of ['id','name','description']),
     *                    hours (array of operating intervals)
     */
    public function getRoomDetails(int $roomId): ?array
    {
        $room = $this->roomRepo->findRoomById($roomId);
        if ($room === null) {
            return null;
        }

        $floor = $this->roomRepo->findFloorById((int) $room['floor_id']);
        $room['floor_name'] = $floor['name'] ?? null;
        $room['floor_number'] = $floor['floor_number'] ?? null;

        $room['facilities'] = $this->roomRepo->getRoomFacilities($roomId);
        $room['hours'] = $this->roomRepo->getOperatingHours($roomId);

        return $room;
    }

    /**
     * Approximate availability search for room discovery. NOT authorization
     * to book: ReservationService revalidates inside a transaction before any
     * write.
     *
     * Accepted filters (all optional):
     *   category     string  'individual_study' | 'group_study' | 'lounge'
     *   min_capacity int
     *   facility_ids int[]   room must have ALL listed facilities
     *   date         string  'Y-m-d' local date (Cairo)
     *   start_time   string  'HH:MM' local start
     *   end_time     string  'HH:MM' local end
     *
     * @return array Room rows (see RoomRepository::searchRooms).
     */
    public function searchAvailableRooms(array $filters): array
    {
        $normalized = $filters;

        // Convert a date + local time window into the UTC interval and
        // day-of-week/local-time filters the repository expects.
        if (isset($filters['date']) && $filters['date'] !== ''
            && isset($filters['start_time']) && $filters['start_time'] !== ''
            && isset($filters['end_time']) && $filters['end_time'] !== '') {

            $localStart = $filters['date'] . ' ' . $filters['start_time'];
            $localEnd   = $filters['date'] . ' ' . $filters['end_time'];

            try {
                $cairo = new \DateTimeZone('Africa/Cairo');
                $utc   = new \DateTimeZone('UTC');

                $startLocal = new \DateTimeImmutable($localStart, $cairo);
                $endLocal   = new \DateTimeImmutable($localEnd, $cairo);

                $normalized['start_utc'] = $startLocal->setTimezone($utc)->format('Y-m-d H:i:s');
                $normalized['end_utc']   = $endLocal->setTimezone($utc)->format('Y-m-d H:i:s');
                $normalized['day_of_week'] = (int) $startLocal->format('w'); // 0 = Sunday
                $normalized['start_local'] = $startLocal->format('H:i:s');
                $normalized['end_local']   = $endLocal->format('H:i:s');
            } catch (\Exception $e) {
                // Invalid date/time — ignore the window filter; search
                // returns static attribute matches only.
            }
        }

        unset($normalized['date'], $normalized['start_time'], $normalized['end_time']);

        return $this->roomRepo->searchRooms($normalized);
    }
}
