<?php
/**
 * public/profile.php
 * Basic profile page — Member 1.
 * Students may update their name. Password update is also available.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../app/Core/Auth.php';
require_once __DIR__ . '/../app/Core/Csrf.php';
require_once __DIR__ . '/../app/Services/AuthService.php';

Auth::startSession();
Auth::requireLogin();

$currentUser = Auth::user();
$authService = new AuthService($pdo);
$errors      = [];
$success     = '';
$old         = ['name' => $currentUser['name']];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::validate($_POST['csrf_token'] ?? '')) {
        $errors['general'] = 'Session expired. Please refresh and try again.';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'update_name') {
            $name = trim($_POST['name'] ?? '');
            $old  = ['name' => $name];

            $result = $authService->updateName(Auth::id(), $name);

            if ($result['success']) {
                $currentUser = Auth::user();
                $old         = ['name' => $currentUser['name']];
                $success     = $result['message'];
            } else {
                $errors = $result['data']['errors'] ?? ['general' => $result['message']];
            }

        } elseif ($action === 'change_password') {
            $current = $_POST['current_password'] ?? '';
            $new     = $_POST['new_password']     ?? '';
            $confirm = $_POST['confirm_password'] ?? '';

            $result = $authService->changePassword(
                Auth::id(),
                $currentUser['email'],
                $current,
                $new,
                $confirm
            );

            if ($result['success']) {
                $success = $result['message'];
            } else {
                $errors = $result['data']['errors'] ?? ['general' => $result['message']];
            }
        }
    }
}

$csrfField = Csrf::field();
$pageTitle = 'My Profile';
$pageSubtitle = 'Manage your account details, security settings, and workspace preferences.';
$basePath = defined('BASE_PATH') ? BASE_PATH : '';

$isAdminProfile = ($currentUser['role'] ?? '') === 'admin';
$nameParts      = preg_split('/\s+/', trim((string) ($currentUser['name'] ?? 'U')));
$avatarInitials = mb_strtoupper(
    mb_substr($nameParts[0] ?? 'U', 0, 1)
    . (isset($nameParts[1]) ? mb_substr($nameParts[1], 0, 1) : '')
);

ob_start();
?>

<?php if ($success): ?>
    <div class="alert alert--success" role="alert" data-auto-dismiss="5000">
        <svg class="alert__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
             stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
            <polyline points="22 4 12 14.01 9 11.01"/>
        </svg>
        <div class="alert__body"><p><?= htmlspecialchars($success) ?></p></div>
    </div>
<?php endif; ?>

<?php if (!empty($errors['general'])): ?>
    <div class="alert alert--danger" role="alert">
        <div class="alert__body"><p><?= htmlspecialchars($errors['general']) ?></p></div>
    </div>
<?php endif; ?>

<!-- ── Profile Hero Cover & Identity Banner ─────────────────────── -->
<section class="profile-hero" aria-label="Account overview">
    <div class="profile-hero__cover" aria-hidden="true"></div>
    <div class="profile-hero__body">
        <div class="profile-hero__identity">
            <div class="profile-hero__avatar-wrap">
                <div id="profile-avatar-preview"
                     class="profile-hero__avatar"
                     data-user-avatar="<?= htmlspecialchars($currentUser['email']) ?>"
                     aria-hidden="true"><?= htmlspecialchars($avatarInitials) ?></div>
                <label for="profile-photo-input" class="profile-avatar-upload-btn" title="Upload profile photo">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/>
                        <circle cx="12" cy="13" r="4"/>
                    </svg>
                    <span class="sr-only">Upload profile photo</span>
                </label>
                <input id="profile-photo-input"
                       type="file"
                       accept="image/*"
                       data-profile-photo-input="<?= htmlspecialchars($currentUser['email']) ?>"
                       class="sr-only">
            </div>
            <div class="profile-hero__info">
                <div class="profile-hero__name-row">
                    <h2 class="profile-hero__name"><?= htmlspecialchars($currentUser['name']) ?></h2>
                    <span class="badge badge--<?= $isAdminProfile ? 'admin' : 'student' ?>">
                        <?= ucfirst(htmlspecialchars($currentUser['role'])) ?>
                    </span>
                    <span class="badge badge--active">Active Account</span>
                </div>
                <p class="profile-hero__email"><?= htmlspecialchars($currentUser['email']) ?></p>
                <div class="profile-photo-controls">
                    <button type="button" class="profile-photo-link" data-trigger-photo-upload>Change photo</button>
                    <button type="button" id="profile-photo-remove" class="profile-photo-link profile-photo-link--remove"
                            data-remove-photo="<?= htmlspecialchars($currentUser['email']) ?>" style="display:none;">Remove photo</button>
                </div>
            </div>
        </div>

        <div class="profile-hero__actions">
            <?php if ($isAdminProfile): ?>
                <a href="<?= htmlspecialchars($basePath) ?>/admin/dashboard.php" class="btn btn--secondary btn--sm">Admin Overview</a>
                <a href="<?= htmlspecialchars($basePath) ?>/admin/reservations.php" class="btn btn--primary btn--sm">Review Queue</a>
            <?php else: ?>
                <a href="<?= htmlspecialchars($basePath) ?>/student/reservations.php" class="btn btn--secondary btn--sm">My Reservations</a>
                <a href="<?= htmlspecialchars($basePath) ?>/student/rooms.php" class="btn btn--primary btn--sm">Book a Study Room</a>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- ── Account Details Strip ────────────────────────────────────── -->
<div class="profile-summary-strip">
    <div class="profile-summary-card">
        <div class="profile-summary-card__icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>
            </svg>
        </div>
        <div>
            <p class="profile-summary-card__label">Account Role</p>
            <p class="profile-summary-card__value"><?= $isAdminProfile ? 'Administrator' : 'University Student' ?></p>
        </div>
    </div>

    <div class="profile-summary-card">
        <div class="profile-summary-card__icon profile-summary-card__icon--accent" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/>
            </svg>
        </div>
        <div>
            <p class="profile-summary-card__label">University Email</p>
            <p class="profile-summary-card__value"><?= htmlspecialchars($currentUser['email']) ?></p>
        </div>
    </div>

    <div class="profile-summary-card">
        <div class="profile-summary-card__icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>
            </svg>
        </div>
        <div>
            <p class="profile-summary-card__label">Booking Timezone</p>
            <p class="profile-summary-card__value">Africa/Cairo (Local)</p>
        </div>
    </div>
</div>

<!-- ── Settings Cards ───────────────────────────────────────────── -->
<div class="profile-grid">

    <!-- Update name -->
    <div class="panel">
        <div class="panel__header">
            <h2 class="panel__title profile-panel-heading">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>
                </svg>
                Personal information
            </h2>
        </div>
        <div class="panel__body">
            <form method="POST" action="<?= htmlspecialchars($basePath) ?>/profile.php" novalidate>
                <?= $csrfField ?>
                <input type="hidden" name="action" value="update_name">
                <div class="form-stack">
                    <div class="form-group">
                        <label class="form-label form-label--required" for="name">Full name</label>
                        <input class="form-control<?= isset($errors['name']) ? ' form-control--error' : '' ?>"
                               type="text" id="name" name="name"
                               value="<?= htmlspecialchars($old['name'] ?? $currentUser['name']) ?>"
                               required maxlength="120">
                        <?php if (isset($errors['name'])): ?>
                            <span class="form-error"><?= htmlspecialchars($errors['name']) ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Email address</label>
                        <input class="form-control" type="email"
                               value="<?= htmlspecialchars($currentUser['email']) ?>" disabled>
                        <span class="form-hint">Email address is tied to your university account and cannot be changed.</span>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Role</label>
                        <div>
                            <span class="badge badge--<?= $isAdminProfile ? 'admin' : 'student' ?>">
                                <?= ucfirst(htmlspecialchars($currentUser['role'])) ?>
                            </span>
                        </div>
                    </div>
                    <div>
                        <button class="btn btn--primary" type="submit">Save changes</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Change password -->
    <div class="panel">
        <div class="panel__header">
            <h2 class="panel__title profile-panel-heading">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                </svg>
                Security &amp; password
            </h2>
        </div>
        <div class="panel__body">
            <form method="POST" action="<?= htmlspecialchars($basePath) ?>/profile.php" novalidate>
                <?= $csrfField ?>
                <input type="hidden" name="action" value="change_password">
                <div class="form-stack">
                    <div class="form-group">
                        <label class="form-label form-label--required" for="current_password">Current password</label>
                        <div class="password-field">
                            <input class="form-control<?= isset($errors['current_password']) ? ' form-control--error' : '' ?>"
                                   type="password" id="current_password" name="current_password"
                                   autocomplete="current-password" required>
                            <button type="button" class="password-field__toggle" data-toggle-password="current_password"
                                    aria-label="Show password" aria-pressed="false">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true">
                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>
                                </svg>
                            </button>
                        </div>
                        <?php if (isset($errors['current_password'])): ?>
                            <span class="form-error"><?= htmlspecialchars($errors['current_password']) ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label class="form-label form-label--required" for="new_password">New password</label>
                        <div class="password-field">
                            <input class="form-control<?= isset($errors['new_password']) ? ' form-control--error' : '' ?>"
                                   type="password" id="new_password" name="new_password"
                                   autocomplete="new-password" required minlength="8">
                            <button type="button" class="password-field__toggle" data-toggle-password="new_password"
                                    aria-label="Show password" aria-pressed="false">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true">
                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>
                                </svg>
                            </button>
                        </div>
                        <span class="form-hint">Minimum 8 characters.</span>
                        <?php if (isset($errors['new_password'])): ?>
                            <span class="form-error"><?= htmlspecialchars($errors['new_password']) ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label class="form-label form-label--required" for="confirm_password">Confirm new password</label>
                        <div class="password-field">
                            <input class="form-control<?= isset($errors['confirm_password']) ? ' form-control--error' : '' ?>"
                                   type="password" id="confirm_password" name="confirm_password"
                                   autocomplete="new-password" required>
                            <button type="button" class="password-field__toggle" data-toggle-password="confirm_password"
                                    aria-label="Show password" aria-pressed="false">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true">
                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>
                                </svg>
                            </button>
                        </div>
                        <?php if (isset($errors['confirm_password'])): ?>
                            <span class="form-error"><?= htmlspecialchars($errors['confirm_password']) ?></span>
                        <?php endif; ?>
                    </div>
                    <div>
                        <button class="btn btn--secondary" type="submit">Update password</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

</div>

<!-- ── Active Session Footer Bar ────────────────────────────────── -->
<section class="profile-session-bar" aria-label="Account session">
    <div>
        <p class="profile-session-bar__title">Active Session</p>
        <p class="profile-session-bar__sub">Signed in as <?= htmlspecialchars($currentUser['email']) ?>. Sign out when using a shared campus computer.</p>
    </div>
    <a href="<?= htmlspecialchars($basePath) ?>/logout.php" class="btn btn--danger btn--sm">Sign out</a>
</section>

<?php
$content = ob_get_clean();
require __DIR__ . '/../app/Views/layouts/app-layout.php';
