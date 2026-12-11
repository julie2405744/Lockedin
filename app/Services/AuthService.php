<?php
/**
 * app/Services/AuthService.php
 * Registration, login, logout, and profile business logic — Member 1.
 *
 * All authentication and profile operations go through this service.
 * Every write method returns: ['success' => bool, 'message' => string, 'data' => ?array]
 */

require_once __DIR__ . '/../Core/Auth.php';
require_once __DIR__ . '/../Repositories/UserRepository.php';

class AuthService
{
    private UserRepository $userRepo;

    public function __construct(PDO $pdo)
    {
        $this->userRepo = new UserRepository($pdo);
    }

    /**
     * Register a new student account.
     * Public registration ALWAYS creates a student; role is never read from input.
     */
    public function register(string $name, string $email, string $password): array
    {
        if ($this->userRepo->findByEmail($email) !== null) {
            return [
                'success' => false,
                'message' => 'This email address is already registered. Try signing in instead.',
                'data'    => ['field' => 'email'],
            ];
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);

        $id = $this->userRepo->create([
            'name'          => $name,
            'email'         => $email,
            'password_hash' => $hash,
            'role'          => 'student', // always student; never from input
        ]);

        if ($id === null) {
            return [
                'success' => false,
                'message' => 'Registration could not be completed. Please try again.',
                'data'    => null,
            ];
        }

        return [
            'success' => true,
            'message' => 'Account created successfully.',
            'data'    => ['id' => $id],
        ];
    }

    /**
     * Authenticate with email and password and start the user session.
     */
    public function login(string $email, string $password): array
    {
        $user = $this->userRepo->findByEmail($email);

        if ($user === null) {
            // Dummy verify to keep timing consistent
            password_verify($password, '$2y$10$invalid.hash.placeholder.xxxxxxxxxxxxx');
            return [
                'success' => false,
                'message' => 'Incorrect email or password. Please try again.',
                'data'    => null,
            ];
        }

        if (!password_verify($password, $user['password_hash'])) {
            return [
                'success' => false,
                'message' => 'Incorrect email or password. Please try again.',
                'data'    => null,
            ];
        }

        // Session ID is regenerated inside Auth::setUser()
        Auth::setUser([
            'id'    => $user['id'],
            'name'  => $user['name'],
            'email' => $user['email'],
            'role'  => $user['role'],
        ]);

        return [
            'success' => true,
            'message' => 'Signed in successfully.',
            'data'    => Auth::user(),
        ];
    }

    /**
     * Update the authenticated user's display name and refresh their session.
     */
    public function updateName(int $userId, string $name): array
    {
        $name = trim($name);

        if ($name === '') {
            return [
                'success' => false,
                'message' => 'Name is required.',
                'data'    => ['errors' => ['name' => 'Name is required.']],
            ];
        }

        if (mb_strlen($name) > 120) {
            return [
                'success' => false,
                'message' => 'Name must be 120 characters or fewer.',
                'data'    => ['errors' => ['name' => 'Name must be 120 characters or fewer.']],
            ];
        }

        if (!$this->userRepo->updateName($userId, $name)) {
            return [
                'success' => false,
                'message' => 'Update failed. Please try again.',
                'data'    => ['errors' => ['general' => 'Update failed. Please try again.']],
            ];
        }

        // Refresh the current session if it belongs to this user
        $currentUser = Auth::user();
        if ($currentUser !== null && (int) $currentUser['id'] === $userId) {
            Auth::setUser(array_merge($currentUser, ['name' => $name]));
        }

        return [
            'success' => true,
            'message' => 'Your name has been updated.',
            'data'    => ['name' => $name],
        ];
    }

    /**
     * Verify current password and update to a new hashed password.
     */
    public function changePassword(
        int $userId,
        string $email,
        string $currentPassword,
        string $newPassword,
        string $confirmPassword
    ): array {
        $errors = [];

        if ($currentPassword === '') {
            $errors['current_password'] = 'Current password is required.';
        }

        if ($newPassword === '') {
            $errors['new_password'] = 'New password is required.';
        } elseif (strlen($newPassword) < 8) {
            $errors['new_password'] = 'Password must be at least 8 characters.';
        }

        if ($confirmPassword === '') {
            $errors['confirm_password'] = 'Please confirm your new password.';
        } elseif ($newPassword !== $confirmPassword) {
            $errors['confirm_password'] = 'Passwords do not match.';
        }

        if ($errors !== []) {
            return [
                'success' => false,
                'message' => 'Please fix the highlighted password errors.',
                'data'    => ['errors' => $errors],
            ];
        }

        $user = $this->userRepo->findByEmail($email);

        if ($user === null || !password_verify($currentPassword, $user['password_hash'])) {
            return [
                'success' => false,
                'message' => 'Current password is incorrect.',
                'data'    => ['errors' => ['current_password' => 'Current password is incorrect.']],
            ];
        }

        $hash = password_hash($newPassword, PASSWORD_DEFAULT);

        if (!$this->userRepo->updatePassword($userId, $hash)) {
            return [
                'success' => false,
                'message' => 'Password update failed. Please try again.',
                'data'    => ['errors' => ['general' => 'Password update failed. Please try again.']],
            ];
        }

        return [
            'success' => true,
            'message' => 'Your password has been changed.',
            'data'    => null,
        ];
    }

    /**
     * Log out the current user.
     */
    public function logout(): void
    {
        Auth::logout();
    }
}
