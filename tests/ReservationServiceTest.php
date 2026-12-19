<?php
/**
 * tests/ReservationServiceTest.php
 * SDD Section 6.1 Unit Test Cases: UT-08 through UT-24
 * Covers ReservationService booking, cancellation, modification, and admin review rules.
 */

declare(strict_types=1);

/**
 * @return array<string, array{label:string, fn:callable}>
 */
function getReservationServiceTests(): array
{
    return [
        'UT-08' => [
            'label' => 'ReservationService::createReservation — Duration under 1 hour',
            'fn'    => static function (TestHarness $h): void {
                $fx = $h->seedBaseFixtures();
                $day = TestHarness::futureCairoDate(1);
                $service = new ReservationService($h->pdo());

                $res = $service->createReservation($fx['student1_id'], [
                    'room_id'   => $fx['room1_id'],
                    'starts_at' => "{$day} 10:00",
                    'ends_at'   => "{$day} 10:30",
                ]);

                assertFalse($res['success']);
                assertEquals('A reservation must be at least 1 hour long.', $res['message']);
            },
        ],

        'UT-09' => [
            'label' => 'ReservationService::createReservation — Duration over 12 hours',
            'fn'    => static function (TestHarness $h): void {
                $fx = $h->seedBaseFixtures();
                $day = TestHarness::futureCairoDate(1);
                $service = new ReservationService($h->pdo());

                $res = $service->createReservation($fx['student1_id'], [
                    'room_id'   => $fx['room1_id'],
                    'starts_at' => "{$day} 08:00",
                    'ends_at'   => "{$day} 21:00",
                ]);

                assertFalse($res['success']);
                assertEquals('A reservation cannot be longer than 12 hours.', $res['message']);
            },
        ],

        'UT-10' => [
            'label' => 'ReservationService::createReservation — Start and end on different days',
            'fn'    => static function (TestHarness $h): void {
                $fx = $h->seedBaseFixtures();
                $day1 = TestHarness::futureCairoDate(1);
                $day2 = TestHarness::futureCairoDate(2);
                $service = new ReservationService($h->pdo());

                $res = $service->createReservation($fx['student1_id'], [
                    'room_id'   => $fx['room1_id'],
                    'starts_at' => "{$day1} 22:00",
                    'ends_at'   => "{$day2} 02:00",
                ]);

                assertFalse($res['success']);
                assertEquals('A reservation must start and end on the same day.', $res['message']);
            },
        ],

        'UT-11' => [
            'label' => 'ReservationService::createReservation — Start in the past',
            'fn'    => static function (TestHarness $h): void {
                $fx = $h->seedBaseFixtures();
                $yesterday = (new DateTimeImmutable('now', new DateTimeZone('Africa/Cairo')))
                    ->modify('-1 day')
                    ->format('Y-m-d');
                $service = new ReservationService($h->pdo());

                $res = $service->createReservation($fx['student1_id'], [
                    'room_id'   => $fx['room1_id'],
                    'starts_at' => "{$yesterday} 10:00",
                    'ends_at'   => "{$yesterday} 11:00",
                ]);

                assertFalse($res['success']);
                assertEquals('The start time cannot be in the past.', $res['message']);
            },
        ],

        'UT-12' => [
            'label' => 'ReservationService::createReservation — Start more than 7 days ahead',
            'fn'    => static function (TestHarness $h): void {
                $fx = $h->seedBaseFixtures();
                $day8 = TestHarness::futureCairoDate(8);
                $service = new ReservationService($h->pdo());

                $res = $service->createReservation($fx['student1_id'], [
                    'room_id'   => $fx['room1_id'],
                    'starts_at' => "{$day8} 10:00",
                    'ends_at'   => "{$day8} 11:00",
                ]);

                assertFalse($res['success']);
                assertEquals('A reservation can only be made up to 7 days ahead.', $res['message']);
            },
        ],

        'UT-13' => [
            'label' => 'ReservationService::createReservation — Outside operating hours',
            'fn'    => static function (TestHarness $h): void {
                $fx = $h->seedBaseFixtures();
                $day = TestHarness::futureCairoDate(1);
                $service = new ReservationService($h->pdo());

                // Room 1 is open 09:00-17:00; requesting 16:00-18:00 exceeds closing time
                $res = $service->createReservation($fx['student1_id'], [
                    'room_id'   => $fx['room1_id'],
                    'starts_at' => "{$day} 16:00",
                    'ends_at'   => "{$day} 18:00",
                ]);

                assertFalse($res['success']);
                assertEquals("The requested time is outside that room's operating hours.", $res['message']);
            },
        ],

        'UT-14' => [
            'label' => 'ReservationService::createReservation — Overlaps a confirmed reservation',
            'fn'    => static function (TestHarness $h): void {
                $fx = $h->seedBaseFixtures();
                $day = TestHarness::futureCairoDate(1);

                $h->insertReservationRaw(
                    $fx['student2_id'],
                    $fx['room1_id'],
                    TestHarness::cairoToUtc("{$day} 10:00:00"),
                    TestHarness::cairoToUtc("{$day} 12:00:00"),
                    'confirmed',
                    $fx['admin_id']
                );

                $service = new ReservationService($h->pdo());
                $res = $service->createReservation($fx['student1_id'], [
                    'room_id'   => $fx['room1_id'],
                    'starts_at' => "{$day} 11:00",
                    'ends_at'   => "{$day} 13:00",
                ]);

                assertFalse($res['success']);
                assertEquals('That time overlaps another reservation for this room.', $res['message']);
            },
        ],

        'UT-15' => [
            'label' => 'ReservationService::createReservation — Adjacent booking (half-open intervals)',
            'fn'    => static function (TestHarness $h): void {
                $fx = $h->seedBaseFixtures();
                $day = TestHarness::futureCairoDate(1);

                $h->insertReservationRaw(
                    $fx['student2_id'],
                    $fx['room1_id'],
                    TestHarness::cairoToUtc("{$day} 10:00:00"),
                    TestHarness::cairoToUtc("{$day} 12:00:00"),
                    'confirmed',
                    $fx['admin_id']
                );

                $service = new ReservationService($h->pdo());
                $res = $service->createReservation($fx['student1_id'], [
                    'room_id'   => $fx['room1_id'],
                    'starts_at' => "{$day} 12:00",
                    'ends_at'   => "{$day} 14:00",
                ]);

                assertTrue($res['success'], 'Adjacent booking starting at prior end time must succeed');
                assertEquals('pending', $res['data']['status'] ?? null);
            },
        ],

        'UT-16' => [
            'label' => 'ReservationService::createReservation — Room closed (unavailability)',
            'fn'    => static function (TestHarness $h): void {
                $fx = $h->seedBaseFixtures();
                $day = TestHarness::futureCairoDate(1);

                $h->addClosure(
                    $fx['room1_id'],
                    TestHarness::cairoToUtc("{$day} 11:00:00"),
                    TestHarness::cairoToUtc("{$day} 13:00:00"),
                    'Scheduled maintenance',
                    $fx['admin_id']
                );

                $service = new ReservationService($h->pdo());
                $res = $service->createReservation($fx['student1_id'], [
                    'room_id'   => $fx['room1_id'],
                    'starts_at' => "{$day} 10:00",
                    'ends_at'   => "{$day} 12:00",
                ]);

                assertFalse($res['success']);
                assertEquals('That room is closed during the requested time.', $res['message']);
            },
        ],

        'UT-17' => [
            'label' => 'ReservationService::createReservation — Valid request',
            'fn'    => static function (TestHarness $h): void {
                $fx = $h->seedBaseFixtures();
                $day = TestHarness::futureCairoDate(1);
                $service = new ReservationService($h->pdo());

                $res = $service->createReservation($fx['student1_id'], [
                    'room_id'   => $fx['room1_id'],
                    'starts_at' => "{$day} 10:00",
                    'ends_at'   => "{$day} 12:00",
                ]);

                assertTrue($res['success'], 'Valid booking must succeed');
                assertEquals('Reservation request submitted and is pending administrator review.', $res['message']);

                $stmt = $h->pdo()->prepare('SELECT status, starts_at, ends_at FROM reservations WHERE id = ?');
                $stmt->execute([$res['data']['id']]);
                $row = $stmt->fetch();

                assertEquals('pending', $row['status']);
                assertEquals(TestHarness::cairoToUtc("{$day} 10:00:00"), $row['starts_at']);
                assertEquals(TestHarness::cairoToUtc("{$day} 12:00:00"), $row['ends_at']);
            },
        ],

        'UT-18' => [
            'label' => 'ReservationService::cancelReservation — Cancel less than 2 hours before start',
            'fn'    => static function (TestHarness $h): void {
                $fx = $h->seedBaseFixtures();
                $startUtc = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('+1 hour');
                $endUtc   = $startUtc->modify('+2 hours');

                $resId = $h->insertReservationRaw(
                    $fx['student1_id'],
                    $fx['room1_id'],
                    $startUtc->format('Y-m-d H:i:s'),
                    $endUtc->format('Y-m-d H:i:s'),
                    'confirmed',
                    $fx['admin_id']
                );

                $service = new ReservationService($h->pdo());
                $res = $service->cancelReservation($resId, $fx['student1_id'], 'Late change');

                assertFalse($res['success']);
                assertEquals('A reservation can only be cancelled at least 2 hours before it starts.', $res['message']);

                $stmt = $h->pdo()->prepare('SELECT status FROM reservations WHERE id = ?');
                $stmt->execute([$resId]);
                assertEquals('confirmed', $stmt->fetchColumn());
            },
        ],

        'UT-19' => [
            'label' => 'ReservationService::cancelReservation — Reservation of another student',
            'fn'    => static function (TestHarness $h): void {
                $fx = $h->seedBaseFixtures();
                $day = TestHarness::futureCairoDate(2);

                $resId = $h->insertReservationRaw(
                    $fx['student1_id'],
                    $fx['room1_id'],
                    TestHarness::cairoToUtc("{$day} 10:00:00"),
                    TestHarness::cairoToUtc("{$day} 12:00:00"),
                    'confirmed',
                    $fx['admin_id']
                );

                $service = new ReservationService($h->pdo());
                $res = $service->cancelReservation($resId, $fx['student2_id']);

                assertFalse($res['success']);
                assertEquals('That reservation does not belong to your account.', $res['message']);
            },
        ],

        'UT-20' => [
            'label' => 'ReservationService::cancelReservation — Cancel with a pending change request',
            'fn'    => static function (TestHarness $h): void {
                $fx = $h->seedBaseFixtures();
                $day = TestHarness::futureCairoDate(2);

                $resId = $h->insertReservationRaw(
                    $fx['student1_id'],
                    $fx['room1_id'],
                    TestHarness::cairoToUtc("{$day} 10:00:00"),
                    TestHarness::cairoToUtc("{$day} 12:00:00"),
                    'confirmed',
                    $fx['admin_id']
                );

                $service = new ReservationService($h->pdo());
                $modRes = $service->requestModification($resId, $fx['student1_id'], [
                    'proposed_room_id'   => $fx['room2_id'],
                    'proposed_starts_at' => "{$day} 13:00",
                    'proposed_ends_at'   => "{$day} 15:00",
                ]);
                assertTrue($modRes['success'], 'Setup modification request must succeed');
                $modId = (int) $modRes['data']['id'];

                $cancelRes = $service->cancelReservation($resId, $fx['student1_id'], 'No longer needed');
                assertTrue($cancelRes['success']);
                assertEquals('Your reservation has been cancelled.', $cancelRes['message']);

                $stmt = $h->pdo()->prepare('SELECT status FROM reservations WHERE id = ?');
                $stmt->execute([$resId]);
                assertEquals('cancelled', $stmt->fetchColumn());

                $mStmt = $h->pdo()->prepare('SELECT status FROM reservation_modifications WHERE id = ?');
                $mStmt->execute([$modId]);
                assertEquals('invalidated', $mStmt->fetchColumn());
            },
        ],

        'UT-21' => [
            'label' => 'ReservationService::requestModification — Reservation not confirmed',
            'fn'    => static function (TestHarness $h): void {
                $fx = $h->seedBaseFixtures();
                $day = TestHarness::futureCairoDate(2);

                $resId = $h->insertReservationRaw(
                    $fx['student1_id'],
                    $fx['room1_id'],
                    TestHarness::cairoToUtc("{$day} 10:00:00"),
                    TestHarness::cairoToUtc("{$day} 12:00:00"),
                    'pending'
                );

                $service = new ReservationService($h->pdo());
                $res = $service->requestModification($resId, $fx['student1_id'], [
                    'proposed_room_id'   => $fx['room2_id'],
                    'proposed_starts_at' => "{$day} 13:00",
                    'proposed_ends_at'   => "{$day} 15:00",
                ]);

                assertFalse($res['success']);
                assertEquals('Only a confirmed reservation can be changed.', $res['message']);
            },
        ],

        'UT-22' => [
            'label' => 'ReservationService::requestModification — Second change request while one is pending',
            'fn'    => static function (TestHarness $h): void {
                $fx = $h->seedBaseFixtures();
                $day = TestHarness::futureCairoDate(2);

                $resId = $h->insertReservationRaw(
                    $fx['student1_id'],
                    $fx['room1_id'],
                    TestHarness::cairoToUtc("{$day} 10:00:00"),
                    TestHarness::cairoToUtc("{$day} 12:00:00"),
                    'confirmed',
                    $fx['admin_id']
                );

                $service = new ReservationService($h->pdo());
                $first = $service->requestModification($resId, $fx['student1_id'], [
                    'proposed_room_id'   => $fx['room2_id'],
                    'proposed_starts_at' => "{$day} 13:00",
                    'proposed_ends_at'   => "{$day} 15:00",
                ]);
                assertTrue($first['success'], 'First change request must succeed');

                $second = $service->requestModification($resId, $fx['student1_id'], [
                    'proposed_room_id'   => $fx['room2_id'],
                    'proposed_starts_at' => "{$day} 15:00",
                    'proposed_ends_at'   => "{$day} 16:00",
                ]);

                assertFalse($second['success']);
                assertEquals('A change request is already waiting for review.', $second['message']);
            },
        ],

        'UT-23' => [
            'label' => 'ReservationService::approveReservation — Slot no longer allowed (closure added)',
            'fn'    => static function (TestHarness $h): void {
                $fx = $h->seedBaseFixtures();
                $day = TestHarness::futureCairoDate(2);
                $service = new ReservationService($h->pdo());

                $create = $service->createReservation($fx['student1_id'], [
                    'room_id'   => $fx['room1_id'],
                    'starts_at' => "{$day} 10:00",
                    'ends_at'   => "{$day} 12:00",
                ]);
                assertTrue($create['success']);
                $resId = (int) $create['data']['id'];

                // Admin adds a closure overlapping the pending reservation
                $h->addClosure(
                    $fx['room1_id'],
                    TestHarness::cairoToUtc("{$day} 10:30:00"),
                    TestHarness::cairoToUtc("{$day} 11:30:00"),
                    'Emergency repair',
                    $fx['admin_id']
                );

                $approve = $service->approveReservation($resId, $fx['admin_id']);

                assertFalse($approve['success']);
                assertStringStartsWith('This reservation can no longer be approved:', $approve['message']);

                $stmt = $h->pdo()->prepare('SELECT status FROM reservations WHERE id = ?');
                $stmt->execute([$resId]);
                assertEquals('pending', $stmt->fetchColumn(), 'Status must remain pending after rollback');
            },
        ],

        'UT-24' => [
            'label' => 'ReservationService::approveModification — Proposed slot not available',
            'fn'    => static function (TestHarness $h): void {
                $fx = $h->seedBaseFixtures();
                $day = TestHarness::futureCairoDate(2);

                $origStartUtc = TestHarness::cairoToUtc("{$day} 10:00:00");
                $origEndUtc   = TestHarness::cairoToUtc("{$day} 12:00:00");

                $resId = $h->insertReservationRaw(
                    $fx['student1_id'],
                    $fx['room1_id'],
                    $origStartUtc,
                    $origEndUtc,
                    'confirmed',
                    $fx['admin_id']
                );

                $service = new ReservationService($h->pdo());
                $modRes = $service->requestModification($resId, $fx['student1_id'], [
                    'proposed_room_id'   => $fx['room2_id'],
                    'proposed_starts_at' => "{$day} 13:00",
                    'proposed_ends_at'   => "{$day} 15:00",
                ]);
                assertTrue($modRes['success']);
                $modId = (int) $modRes['data']['id'];

                // Block the proposed room slot with a closure before admin reviews
                $h->addClosure(
                    $fx['room2_id'],
                    TestHarness::cairoToUtc("{$day} 13:00:00"),
                    TestHarness::cairoToUtc("{$day} 15:00:00"),
                    'Maintenance block',
                    $fx['admin_id']
                );

                $approve = $service->approveModification($modId, $fx['admin_id']);

                assertFalse($approve['success']);
                assertStringStartsWith(
                    'Modification could not be approved and was marked as no longer available:',
                    $approve['message']
                );

                $mStmt = $h->pdo()->prepare('SELECT status FROM reservation_modifications WHERE id = ?');
                $mStmt->execute([$modId]);
                assertEquals('invalidated', $mStmt->fetchColumn());

                $rStmt = $h->pdo()->prepare('SELECT room_id, starts_at, ends_at, status FROM reservations WHERE id = ?');
                $rStmt->execute([$resId]);
                $orig = $rStmt->fetch();
                assertEquals($fx['room1_id'], (int) $orig['room_id']);
                assertEquals($origStartUtc, $orig['starts_at']);
                assertEquals($origEndUtc, $orig['ends_at']);
                assertEquals('confirmed', $orig['status']);
            },
        ],
    ];
}
