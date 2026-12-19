<?php
/**
 * tests/run_tests.php
 * CLI runner for all 25 unit test cases documented in SDD Section 6.1 (UT-01 .. UT-25).
 *
 * Usage:
 *   C:\xampp\php\php.exe tests\run_tests.php
 *
 * If your MySQL root user has a password, set DB_PASS first:
 *   $env:DB_PASS="your_password"; C:\xampp\php\php.exe tests\run_tests.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Tests can only be executed from the command line.');
}

// Buffer CLI output so headers_sent() stays false during session_regenerate_id() tests (UT-04)
ob_start();

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/AuthAndCsrfTest.php';
require_once __DIR__ . '/ReservationServiceTest.php';
require_once __DIR__ . '/ReportServiceTest.php';

try {
    $harness = new TestHarness();
} catch (Throwable $e) {
    fwrite(STDERR, "Failed to initialize test database: {$e->getMessage()}\n");
    fwrite(STDERR, "Hint: Ensure MySQL is running and set DB_USER / DB_PASS environment variables if needed.\n");
    exit(1);
}

$tests = array_merge(
    getAuthAndCsrfTests(),
    getReservationServiceTests(),
    getReportServiceTests()
);

echo "============================================================\n";
echo " InFocus / LockedIn SDD Unit Test Suite (" . count($tests) . " cases)\n";
echo " Test Database: {$harness->dbName()}\n";
echo "============================================================\n\n";

$passed = 0;
$failed = 0;

foreach ($tests as $id => $test) {
    $harness->resetDatabase();
    $harness->resetSession();

    try {
        ($test['fn'])($harness);
        $passed++;
        echo "[PASS] {$id}  {$test['label']}\n";
    } catch (Throwable $e) {
        $failed++;
        echo "[FAIL] {$id}  {$test['label']}\n";
        echo "       -> {$e->getMessage()}\n";
    }
}

$harness->resetSession();

echo "\n============================================================\n";
echo " Result: {$passed} / " . count($tests) . " test cases passed";
if ($failed > 0) {
    echo " ({$failed} failed)";
}
echo "\n============================================================\n";

ob_end_flush();
exit($failed === 0 ? 0 : 1);
