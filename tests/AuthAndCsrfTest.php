<?php
/**
 * tests/AuthAndCsrfTest.php
 * SDD Section 6.1 Unit Test Cases: UT-01 through UT-07
 * Covers AuthService (UC-01, UC-02, UC-04) and Csrf (UC-07 / all forms).
 */

declare(strict_types=1);

/**
 * @return array<string, array{label:string, fn:callable}>
 */
function getAuthAndCsrfTests(): array
{
    return [
        'UT-01' => [
            'label' => 'AuthService::register — New student account',
            'fn'    => static function (TestHarness $h): void {
                $service = new AuthService($h->pdo());
                $res = $service->register('New Student', 'new.student@test.local', 'StrongPass123');

                assertTrue($res['success'], 'Expected success = true');
                assertEquals('Account created successfully.', $res['message']);

                $stmt = $h->pdo()->prepare('SELECT role FROM users WHERE email = ?');
                $stmt->execute(['new.student@test.local']);
                assertEquals('student', $stmt->fetchColumn(), 'Created user role must be student');
            },
        ],

        'UT-02' => [
            'label' => 'AuthService::register — Email already registered',
            'fn'    => static function (TestHarness $h): void {
                $h->createUser('Existing User', 'dup@test.local', 'Student@1234', 'student');
                $before = (int) $h->pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn();

                $service = new AuthService($h->pdo());
                $res = $service->register('Another User', 'dup@test.local', 'Student@1234');

                assertFalse($res['success'], 'Expected success = false');
                assertEquals(
                    'This email address is already registered. Try signing in instead.',
                    $res['message']
                );
                $after = (int) $h->pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn();
                assertEquals($before, $after, 'No new user row should be inserted');
            },
        ],

        'UT-03' => [
            'label' => 'AuthService::login — Wrong password',
            'fn'    => static function (TestHarness $h): void {
                $h->createUser('Student One', 'student1@test.local', 'Student@1234', 'student');
                Auth::startSession();

                $service = new AuthService($h->pdo());
                $res = $service->login('student1@test.local', 'WrongPassword!');

                assertFalse($res['success'], 'Expected success = false');
                assertEquals('Incorrect email or password. Please try again.', $res['message']);
                assertNull(Auth::user(), 'Session user must remain null');
            },
        ],

        'UT-04' => [
            'label' => 'AuthService::login — Valid credentials',
            'fn'    => static function (TestHarness $h): void {
                $h->createUser('Student One', 'student1@test.local', 'Student@1234', 'student');
                Auth::startSession();
                $oldSessionId = session_id();

                $service = new AuthService($h->pdo());
                $res = $service->login('student1@test.local', 'Student@1234');

                assertTrue($res['success'], 'Expected success = true');
                assertEquals('Signed in successfully.', $res['message']);

                $sessionUser = Auth::user();
                assertTrue($sessionUser !== null, 'Session user must be populated');
                assertEquals(['id', 'name', 'email', 'role'], array_keys($sessionUser));
                assertEquals('student1@test.local', $sessionUser['email']);
                assertEquals('student', $sessionUser['role']);
                assertTrue(session_id() !== $oldSessionId, 'Session ID must be regenerated on login');
            },
        ],

        'UT-05' => [
            'label' => 'AuthService::changePassword — New password too short',
            'fn'    => static function (TestHarness $h): void {
                $userId = $h->createUser('Student One', 'student1@test.local', 'Student@1234', 'student');
                $stmt = $h->pdo()->prepare('SELECT password_hash FROM users WHERE id = ?');
                $stmt->execute([$userId]);
                $hashBefore = (string) $stmt->fetchColumn();

                $service = new AuthService($h->pdo());
                $res = $service->changePassword($userId, 'student1@test.local', 'Student@1234', 'abc', 'abc');

                assertFalse($res['success'], 'Expected success = false');
                assertEquals('Please fix the highlighted password errors.', $res['message']);
                assertEquals(
                    'Password must be at least 8 characters.',
                    $res['data']['errors']['new_password'] ?? null
                );

                $stmt->execute([$userId]);
                $hashAfter = (string) $stmt->fetchColumn();
                assertEquals($hashBefore, $hashAfter, 'Password hash must remain unchanged');
            },
        ],

        'UT-06' => [
            'label' => 'Csrf::validate — Empty token',
            'fn'    => static function (TestHarness $h): void {
                Auth::startSession();
                Csrf::generate();

                assertFalse(Csrf::validate(''), 'Empty token must return false');
            },
        ],

        'UT-07' => [
            'label' => 'Csrf::validate — Matching token',
            'fn'    => static function (TestHarness $h): void {
                Auth::startSession();
                $token = Csrf::generate();

                assertTrue(Csrf::validate($token), 'Generated token must validate as true');
            },
        ],
    ];
}
