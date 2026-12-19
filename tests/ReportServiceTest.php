<?php
/**
 * tests/ReportServiceTest.php
 * SDD Section 6.1 Unit Test Case: UT-25
 * Covers ReportService::getRoomUtilizationReport (UC-19).
 */

declare(strict_types=1);

/**
 * @return array<string, array{label:string, fn:callable}>
 */
function getReportServiceTests(): array
{
    return [
        'UT-25' => [
            'label' => 'ReportService::getRoomUtilizationReport — No available hours in range',
            'fn'    => static function (TestHarness $h): void {
                $fx = $h->seedBaseFixtures();
                $day = TestHarness::futureCairoDate(1);

                // Room 3 has zero operating hours configured in seedBaseFixtures()
                $service = new ReportService(new ReportRepository($h->pdo()));
                $res = $service->getRoomUtilizationReport([
                    'from'    => $day,
                    'to'      => $day,
                    'room_id' => $fx['room3_id'],
                ]);

                assertTrue($res['success'], 'Expected success = true');
                $rows = $res['data']['rows'] ?? [];
                assertEquals(1, count($rows), 'Expected exactly one room row');
                assertNull($rows[0]['utilization'], 'Utilization must be null when available hours are 0');
                assertEquals('N/A', $rows[0]['utilization_display'], 'utilization_display must be N/A');
            },
        ],
    ];
}
