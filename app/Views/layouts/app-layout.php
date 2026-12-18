<?php
/**
 * app-layout.php
 * Shared layout for all authenticated pages (student + admin).
 * Editorial Studio Workspace: Collapsible Obsidian Sidebar + Floating Context Topbar
 * + Native-App Mobile Bottom Tab Bar + Shared Native <dialog> Modals.
 *
 * Variables expected before include:
 *   $pageTitle   (string)  — page title shown in <title> and page header
 *   $currentUser (array)   — ['id', 'name', 'email', 'role']
 *   $content     (string)  — rendered page HTML (output buffering pattern)
 *
 * Optional:
 *   $pageSubtitle (string) — subtitle shown below the page heading
 *   $pageActions  (string) — HTML for action buttons in the page header
 *   $pageStyles   (string) — optional extra <link> tags for module CSS
 *   $pageScripts  (string) — optional extra <script> tags
 */

$pageTitle    = $pageTitle    ?? 'LockedIn';
$pageSubtitle = $pageSubtitle ?? '';
$pageActions  = $pageActions  ?? '';
$pageStyles   = $pageStyles   ?? '';
$pageScripts  = $pageScripts  ?? '';
$currentUser  = $currentUser  ?? ['name' => '', 'email' => '', 'role' => 'student'];
$basePath     = defined('BASE_PATH') ? BASE_PATH : '';

$isAdmin     = ($currentUser['role'] ?? '') === 'admin';
$userName    = htmlspecialchars($currentUser['name']  ?? '');
$userEmail   = htmlspecialchars($currentUser['email'] ?? '');
$userInitial = mb_strtoupper(mb_substr($currentUser['name'] ?? 'U', 0, 1));

// Compare paths without the optional application subdirectory.
$requestPath = strtok($_SERVER['REQUEST_URI'] ?? '/', '?');
$currentPath = $basePath !== '' && strpos($requestPath, $basePath) === 0
    ? substr($requestPath, strlen($basePath))
    : $requestPath;

$isActiveIn = static fn(array $paths): bool => in_array($currentPath, $paths, true);

$adminNav = [
    [
        'href'   => $basePath . '/admin/dashboard.php',
        'label'  => 'Overview',
        'short'  => 'Home',
        'active' => $isActiveIn(['/admin/dashboard.php']),
        'icon'   => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
    ],
    [
        'href'   => $basePath . '/admin/reservations.php',
        'label'  => 'Reservations',
        'short'  => 'Queue',
        'active' => $isActiveIn(['/admin/reservations.php', '/admin/reservation-details.php']),
        'icon'   => '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
    ],
    [
        'href'   => $basePath . '/admin/modifications.php',
        'label'  => 'Modifications',
        'short'  => 'Changes',
        'active' => $isActiveIn(['/admin/modifications.php', '/admin/modification-details.php']),
        'icon'   => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
    ],
    [
        'href'   => $basePath . '/admin/rooms.php',
        'label'  => 'Rooms & Floors',
        'short'  => 'Rooms',
        'active' => $isActiveIn([
            '/admin/rooms.php', '/admin/room-form.php',
            '/admin/floors.php', '/admin/floor-form.php',
            '/admin/facilities.php', '/admin/facility-form.php',
            '/admin/operating-hours.php', '/admin/operating-hours-editor.php',
            '/admin/closures.php', '/admin/closure-form.php',
        ]),
        'icon'   => '<path d="M3 21h18M5 21V7l7-4 7 4v14M9 9h.01M15 9h.01M9 13h.01M15 13h.01"/>',
    ],
    [
        'href'   => $basePath . '/admin/reports.php',
        'label'  => 'Reports',
        'short'  => 'Reports',
        'active' => $isActiveIn(['/admin/reports.php']),
        'icon'   => '<path d="M3 3v18h18"/><path d="M7 15v3M12 9v9M17 12v6"/>',
    ],
];

$studentNav = [
    [
        'href'   => $basePath . '/student/dashboard.php',
        'label'  => 'Dashboard',
        'short'  => 'Home',
        'active' => $isActiveIn(['/student/dashboard.php']),
        'icon'   => '<path d="M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5.5v-6.5h-5V21H4a1 1 0 0 1-1-1z"/>',
    ],
    [
        'href'   => $basePath . '/student/rooms.php',
        'label'  => 'Browse Rooms',
        'short'  => 'Rooms',
        'active' => $isActiveIn(['/student/rooms.php', '/student/room-details.php']),
        'icon'   => '<circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
    ],
    [
        'href'   => $basePath . '/student/reservations.php',
        'label'  => 'My Reservations',
        'short'  => 'Bookings',
        'active' => $isActiveIn([
            '/student/reservations.php',
            '/student/reservation-details.php',
            '/student/reservation-cancel.php',
            '/student/reservation-modify.php',
        ]),
        'icon'   => '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
    ],
];

$navItems         = $isAdmin ? $adminNav : $studentNav;
$showQuickReserve = !$isAdmin && !$isActiveIn(['/student/rooms.php']);
$homeUrl          = $basePath . ($isAdmin ? '/admin/dashboard.php' : '/student/dashboard.php');
$workspaceLabel   = $isAdmin ? 'Admin Console' : 'Student Workspace';
$todayLabel       = date('D, d M Y');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?> — LockedIn</title>

    <link rel="stylesheet" href="<?= htmlspecialchars($basePath) ?>/assets/css/variables.css">
    <link rel="stylesheet" href="<?= htmlspecialchars($basePath) ?>/assets/css/base.css">
    <link rel="stylesheet" href="<?= htmlspecialchars($basePath) ?>/assets/css/layout.css">
    <link rel="stylesheet" href="<?= htmlspecialchars($basePath) ?>/assets/css/components.css">
    <?= $pageStyles ?>
</head>
<body>
<a class="skip-link" href="#main-content">Skip to main content</a>

<div id="app-workspace" class="app-workspace">

    <!-- ── Left Collapsible Obsidian Sidebar ────────────────────── -->
    <aside class="app-sidebar" aria-label="Primary sidebar">
        <div class="app-sidebar__top">
            <a href="<?= htmlspecialchars($homeUrl) ?>" class="sidebar-brand" aria-label="LockedIn home">
                <span class="sidebar-brand__mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                         stroke-linecap="round" stroke-linejoin="round">
                        <rect x="4" y="10" width="16" height="11" rx="3"/>
                        <path d="M8 10V7a4 4 0 0 1 8 0v3"/>
                        <circle cx="12" cy="15.5" r="1.5" fill="currentColor" stroke="none"/>
                    </svg>
                </span>
                <span class="sidebar-brand__text">
                    <span class="sidebar-brand__name">Locked<span>In</span></span>
                    <span class="sidebar-brand__tag"><?= htmlspecialchars($workspaceLabel) ?></span>
                </span>
            </a>
            <button id="sidebar-collapse-toggle"
                    class="sidebar-collapse-btn"
                    type="button"
                    aria-label="Collapse sidebar"
                    aria-pressed="false"
                    title="Toggle sidebar">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                     stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <polyline points="15 18 9 12 15 6"/>
                </svg>
            </button>
        </div>

        <?php if (!$isAdmin): ?>
            <div class="sidebar-cta-wrap">
                <a href="<?= htmlspecialchars($basePath) ?>/student/rooms.php" class="sidebar-cta" title="Book a Study Room">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"
                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>
                    </svg>
                    <span class="sidebar-cta__label">Book a Room</span>
                </a>
            </div>
        <?php endif; ?>

        <nav class="app-sidebar__nav" aria-label="Main navigation">
            <span class="sidebar-section-label"><?= $isAdmin ? 'Administration' : 'Study Spaces' ?></span>
            <?php foreach ($navItems as $item): ?>
                <a href="<?= htmlspecialchars($item['href']) ?>"
                   class="sidebar-nav__link<?= $item['active'] ? ' sidebar-nav__link--active' : '' ?>"
                   title="<?= htmlspecialchars($item['label']) ?>"
                   <?= $item['active'] ? 'aria-current="page"' : '' ?>>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <?= $item['icon'] ?>
                    </svg>
                    <span class="sidebar-nav__label"><?= htmlspecialchars($item['label']) ?></span>
                </a>
            <?php endforeach; ?>

            <span class="sidebar-section-label">Account</span>
            <a href="<?= htmlspecialchars($basePath) ?>/profile.php"
               class="sidebar-nav__link<?= $isActiveIn(['/profile.php']) ? ' sidebar-nav__link--active' : '' ?>"
               title="My Profile"
               <?= $isActiveIn(['/profile.php']) ? 'aria-current="page"' : '' ?>>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
                     stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>
                </svg>
                <span class="sidebar-nav__label">My Profile</span>
            </a>
        </nav>

        <div class="app-sidebar__footer">
            <a href="<?= htmlspecialchars($basePath) ?>/profile.php" class="sidebar-user" title="<?= $userName ?>">
                <span class="sidebar-user__avatar" aria-hidden="true"><?= $userInitial ?></span>
                <span class="sidebar-user__meta">
                    <span class="sidebar-user__name"><?= $userName ?></span>
                    <span class="sidebar-user__role"><?= $userEmail ?></span>
                </span>
            </a>
            <a href="<?= htmlspecialchars($basePath) ?>/logout.php" class="sidebar-logout" title="Sign out">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                     stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>
                </svg>
                <span class="sidebar-user__logout-label">Sign out</span>
            </a>
        </div>
    </aside>

    <!-- ── Right Main Viewport ──────────────────────────────────── -->
    <div class="app-viewport">

        <!-- Floating Top Context Bar -->
        <header class="app-topbar" role="banner">
            <div class="app-topbar__left">
                <button id="mobile-nav-toggle"
                        class="mobile-nav-toggle"
                        type="button"
                        aria-controls="mobile-nav"
                        aria-expanded="false"
                        aria-label="Open navigation menu">
                    <span class="icon-bar" aria-hidden="true"></span>
                    <span class="icon-bar" aria-hidden="true"></span>
                    <span class="icon-bar" aria-hidden="true"></span>
                </button>
                <div class="app-topbar__crumb">
                    <span class="app-topbar__crumb-root"><?= htmlspecialchars($workspaceLabel) ?></span>
                    <span aria-hidden="true">/</span>
                    <span class="app-topbar__crumb-current"><?= htmlspecialchars($pageTitle) ?></span>
                </div>
            </div>

            <div class="app-topbar__right">
                <span class="topbar-date-pill">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>
                    </svg>
                    <?= htmlspecialchars($todayLabel) ?>
                </span>

                <?php if ($showQuickReserve): ?>
                    <a href="<?= htmlspecialchars($basePath) ?>/student/rooms.php" class="btn btn--primary btn--sm">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                             stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>
                        </svg>
                        Book a Room
                    </a>
                <?php endif; ?>

                <div class="user-menu" role="navigation" aria-label="User account">
                    <button id="user-menu-toggle"
                            class="user-menu__toggle"
                            type="button"
                            aria-haspopup="true"
                            aria-controls="user-menu-dropdown"
                            aria-expanded="false">
                        <span class="user-menu__avatar" aria-hidden="true"><?= $userInitial ?></span>
                        <span class="user-menu__name"><?= $userName ?></span>
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <polyline points="6 9 12 15 18 9"/>
                        </svg>
                    </button>
                    <div id="user-menu-dropdown" class="user-menu__dropdown" role="menu">
                        <div class="user-menu__header">
                            <div class="user-menu__header-name"><?= $userName ?></div>
                            <div class="user-menu__header-email"><?= $userEmail ?></div>
                        </div>
                        <a href="<?= htmlspecialchars($basePath) ?>/profile.php" class="user-menu__dropdown-item" role="menuitem">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
                                 stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>
                            </svg>
                            My Profile
                        </a>
                        <hr class="user-menu__dropdown-divider">
                        <a href="<?= htmlspecialchars($basePath) ?>/logout.php" class="user-menu__dropdown-item user-menu__dropdown-item--danger" role="menuitem">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
                                 stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>
                            </svg>
                            Sign out
                        </a>
                    </div>
                </div>
            </div>
        </header>

        <!-- Main Content -->
        <main id="main-content" class="page-main" tabindex="-1">
            <div class="page-container">
                <?php if ($pageTitle || $pageSubtitle || $pageActions): ?>
                    <div class="page-header<?= $pageActions ? ' page-header--with-actions' : '' ?>">
                        <div>
                            <?php if ($pageTitle): ?>
                                <h1 class="page-header__title"><?= htmlspecialchars($pageTitle) ?></h1>
                            <?php endif; ?>
                            <?php if ($pageSubtitle): ?>
                                <p class="page-header__subtitle"><?= htmlspecialchars($pageSubtitle) ?></p>
                            <?php endif; ?>
                        </div>
                        <?php if ($pageActions): ?>
                            <div class="page-header__actions"><?= $pageActions ?></div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?= $content ?? '' ?>
            </div>
        </main>

        <!-- Footer -->
        <footer class="site-footer" role="contentinfo">
            <span>&copy; <?= date('Y') ?> LockedIn — University Study Room Reservation Platform</span>
            <span>All times shown in Africa/Cairo local time</span>
        </footer>

    </div><!-- .app-viewport -->
</div><!-- .app-workspace -->

<!-- ── Mobile Slide-Over Drawer ──────────────────────────────────── -->
<div id="mobile-nav" class="mobile-nav" role="dialog" aria-modal="true" aria-label="Navigation menu">
    <div id="mobile-nav-backdrop" class="mobile-nav__backdrop" aria-hidden="true"></div>
    <div class="mobile-nav__drawer">
        <div class="mobile-nav__header">
            <span class="sidebar-brand">
                <span class="sidebar-brand__mark" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                         stroke-linecap="round" stroke-linejoin="round">
                        <rect x="4" y="10" width="16" height="11" rx="3"/>
                        <path d="M8 10V7a4 4 0 0 1 8 0v3"/>
                        <circle cx="12" cy="15.5" r="1.5" fill="currentColor" stroke="none"/>
                    </svg>
                </span>
                <span class="sidebar-brand__name">Locked<span>In</span></span>
            </span>
            <button id="mobile-nav-close" class="mobile-nav__close"
                    type="button" aria-label="Close navigation menu">&times;</button>
        </div>
        <nav class="mobile-nav__body" aria-label="Mobile navigation">
            <?php if (!$isAdmin): ?>
                <a href="<?= htmlspecialchars($basePath) ?>/student/rooms.php" class="sidebar-cta" style="margin-bottom:12px;">
                    Book a Study Room
                </a>
            <?php endif; ?>
            <?php foreach ($navItems as $item): ?>
                <a href="<?= htmlspecialchars($item['href']) ?>"
                   class="mobile-nav__link<?= $item['active'] ? ' mobile-nav__link--active' : '' ?>"
                   <?= $item['active'] ? 'aria-current="page"' : '' ?>>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
                         stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <?= $item['icon'] ?>
                    </svg>
                    <span><?= htmlspecialchars($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
            <a href="<?= htmlspecialchars($basePath) ?>/profile.php"
               class="mobile-nav__link<?= $isActiveIn(['/profile.php']) ? ' mobile-nav__link--active' : '' ?>">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
                     stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>
                </svg>
                <span>My Profile</span>
            </a>
        </nav>
        <div class="mobile-nav__footer">
            <div class="mobile-nav__user-name"><?= $userName ?></div>
            <div class="mobile-nav__user-email"><?= $userEmail ?></div>
            <a href="<?= htmlspecialchars($basePath) ?>/logout.php" class="btn btn--danger btn--block btn--sm">Sign out</a>
        </div>
    </div>
</div>

<!-- ── Native-App Mobile Bottom Tab Bar ──────────────────────────── -->
<nav class="mobile-tabbar" aria-label="Mobile quick navigation">
    <?php foreach (array_slice($navItems, 0, 4) as $item): ?>
        <a href="<?= htmlspecialchars($item['href']) ?>"
           class="mobile-tabbar__item<?= $item['active'] ? ' mobile-tabbar__item--active' : '' ?>"
           <?= $item['active'] ? 'aria-current="page"' : '' ?>>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
                 stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <?= $item['icon'] ?>
            </svg>
            <span><?= htmlspecialchars($item['short'] ?? $item['label']) ?></span>
        </a>
    <?php endforeach; ?>
    <?php if (!$isAdmin): ?>
        <a href="<?= htmlspecialchars($basePath) ?>/profile.php"
           class="mobile-tabbar__item<?= $isActiveIn(['/profile.php']) ? ' mobile-tabbar__item--active' : '' ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
                 stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>
            </svg>
            <span>Profile</span>
        </a>
    <?php endif; ?>
</nav>

<!-- ── Shared Native Confirmation Modal ─────────────────────────── -->
<dialog id="app-confirm-dialog" class="confirm-dialog" closedby="any" aria-labelledby="app-confirm-title">
    <div class="confirm-dialog__body">
        <div id="app-confirm-icon" class="confirm-dialog__icon" aria-hidden="true">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                 stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
                <line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>
            </svg>
        </div>
        <h2 id="app-confirm-title" class="confirm-dialog__title">Confirm action</h2>
        <p id="app-confirm-message" class="confirm-dialog__message"></p>
    </div>
    <form method="dialog" class="confirm-dialog__actions">
        <button type="submit" value="cancel" class="btn btn--secondary" autofocus>Cancel</button>
        <button id="app-confirm-submit" type="submit" value="confirm" class="btn btn--primary">Confirm</button>
    </form>
</dialog>

<!-- ── Shared Native Room Quick-Preview Modal ───────────────────── -->
<dialog id="room-preview-dialog" class="app-modal app-modal--wide" closedby="any" aria-labelledby="room-preview-title">
    <div class="app-modal__header">
        <div>
            <p id="room-preview-category" class="app-modal__eyebrow">Study Room</p>
            <h2 id="room-preview-title" class="app-modal__title">Room details</h2>
        </div>
        <form method="dialog">
            <button type="submit" value="close" class="app-modal__close" aria-label="Close room preview">&times;</button>
        </form>
    </div>
    <div class="app-modal__body">
        <div id="room-preview-availability"></div>
        <div class="app-modal__specs">
            <div class="app-modal__spec">
                <p class="app-modal__spec-label">Location</p>
                <p id="room-preview-floor" class="app-modal__spec-val">—</p>
            </div>
            <div class="app-modal__spec">
                <p class="app-modal__spec-label">Capacity</p>
                <p id="room-preview-capacity" class="app-modal__spec-val">—</p>
            </div>
        </div>
        <div>
            <p class="app-modal__spec-label" style="margin-bottom:8px;">Included Facilities</p>
            <div id="room-preview-facilities" class="app-modal__chips"></div>
        </div>
    </div>
    <div class="app-modal__footer">
        <form method="dialog">
            <button type="submit" value="close" class="btn btn--secondary">Close</button>
        </form>
        <a id="room-preview-book-btn" href="#" class="btn btn--primary">Reserve This Room &rarr;</a>
    </div>
</dialog>

<!-- ── Shared Native Reservation Quick-Details Modal ────────────── -->
<dialog id="reservation-preview-dialog" class="app-modal app-modal--wide" closedby="any" aria-labelledby="res-preview-title">
    <div class="app-modal__header">
        <div>
            <p id="res-preview-id" class="app-modal__eyebrow">Reservation</p>
            <h2 id="res-preview-title" class="app-modal__title">Study Room</h2>
        </div>
        <form method="dialog">
            <button type="submit" value="close" class="app-modal__close" aria-label="Close reservation details">&times;</button>
        </form>
    </div>
    <div class="app-modal__body">
        <div id="res-preview-status-wrap"></div>
        <div class="app-modal__specs">
            <div class="app-modal__spec">
                <p class="app-modal__spec-label">Date</p>
                <p id="res-preview-date" class="app-modal__spec-val">—</p>
            </div>
            <div class="app-modal__spec">
                <p class="app-modal__spec-label">Time (Cairo)</p>
                <p id="res-preview-time" class="app-modal__spec-val mono">—</p>
            </div>
            <div class="app-modal__spec">
                <p class="app-modal__spec-label">Floor</p>
                <p id="res-preview-floor" class="app-modal__spec-val">—</p>
            </div>
            <div class="app-modal__spec">
                <p class="app-modal__spec-label">Reference</p>
                <p id="res-preview-ref" class="app-modal__spec-val mono">—</p>
            </div>
        </div>
        <div id="res-preview-reason" class="alert alert--danger" style="display:none;margin:0;"></div>
    </div>
    <div class="app-modal__footer">
        <a id="res-preview-cancel-btn" href="#" class="btn btn--danger" style="display:none;">Cancel Booking</a>
        <a id="res-preview-modify-btn" href="#" class="btn btn--secondary" style="display:none;">Request Change</a>
        <a id="res-preview-full-btn" href="#" class="btn btn--primary">Open Full Details &rarr;</a>
    </div>
</dialog>

<script src="<?= htmlspecialchars($basePath) ?>/assets/js/navigation.js" defer></script>
<?= $pageScripts ?>
</body>
</html>
