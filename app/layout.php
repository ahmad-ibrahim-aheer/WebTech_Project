<?php
/**
 * Page shell: <head>, role-based sidebar navigation, top bar and flash messages.
 *
 * Usage in a page:
 *   layout_start('Attendance', ['subtitle' => '...', 'actions' => '<a ...>']);
 *   ...page HTML...
 *   layout_end();
 */

function nav_for(string $role): array
{
    $common = [
        ['announcements.php', 'Announcements', 'campaign'],
        ['events.php', 'Events', 'event'],
    ];
    return match ($role) {
        'student' => [
            'Overview' => [
                ['student/dashboard.php', 'Dashboard', 'space_dashboard'],
                ['student/assistant.php', 'AI Assistant', 'auto_awesome'],
            ],
            'Academics' => [
                ['student/courses.php', 'My Courses', 'menu_book'],
                ['timetable.php', 'Timetable', 'calendar_month'],
                ['student/attendance.php', 'Attendance', 'fact_check'],
                ['student/assignments.php', 'Assignments', 'assignment', ['student/assignment.php']],
                ['student/results.php', 'Results', 'grading'],
            ],
            'Campus' => array_merge($common, [
                ['student/requests.php', 'Requests & Complaints', 'support_agent'],
            ]),
        ],
        'teacher' => [
            'Overview' => [
                ['teacher/dashboard.php', 'Dashboard', 'space_dashboard'],
            ],
            'Teaching' => [
                ['teacher/courses.php', 'My Courses', 'menu_book'],
                ['timetable.php', 'Timetable', 'calendar_month'],
                ['teacher/attendance.php', 'Attendance', 'fact_check'],
                ['teacher/assignments.php', 'Assignments', 'assignment', ['teacher/submissions.php']],
                ['teacher/results.php', 'Marks & Results', 'grading'],
                ['support.php', 'Academic Support', 'volunteer_activism'],
            ],
            'Campus' => $common,
        ],
        'admin' => [
            'Overview' => [
                ['admin/dashboard.php', 'Dashboard', 'space_dashboard'],
            ],
            'Management' => [
                ['admin/students.php', 'Students', 'groups'],
                ['admin/teachers.php', 'Teachers', 'badge'],
                ['admin/courses.php', 'Courses', 'menu_book', ['admin/course.php']],
                ['admin/departments.php', 'Departments & Sessions', 'account_tree'],
                ['admin/timetable.php', 'Timetable', 'calendar_month'],
            ],
            'Services' => array_merge([
                ['admin/requests.php', 'Requests & Complaints', 'support_agent'],
            ], $common),
            'Insights' => [
                ['admin/reports.php', 'Reports', 'monitoring'],
                ['support.php', 'Academic Support', 'volunteer_activism'],
                ['admin/audit.php', 'Audit Log', 'history'],
                ['admin/settings.php', 'Settings', 'settings'],
            ],
        ],
        default => [],
    };
}

function portal_name(string $role): string
{
    return ['student' => 'Student Portal', 'teacher' => 'Faculty Portal', 'admin' => 'Admin Console'][$role] ?? 'Portal';
}

function html_head(string $title, string $bodyClass = ''): void
{
    ?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title) ?> — <?= e(config('app_name')) ?></title>
  <meta name="description" content="<?= e(config('app_name')) ?> — <?= e(config('institution')) ?> smart campus portal for students, faculty and administration.">
  <meta name="theme-color" content="#6247D4">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <meta name="base-url" content="<?= e(base_url()) ?>">
  <link rel="manifest" href="<?= e(url('manifest.webmanifest')) ?>">
  <meta name="application-name" content="<?= e(config('app_name')) ?>">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-title" content="<?= e(config('app_name')) ?>">
  <meta name="apple-mobile-web-app-status-bar-style" content="default">
  <link rel="icon" href="<?= e(url('assets/brand/favicon.svg')) ?>" type="image/svg+xml">
  <link rel="alternate icon" href="<?= e(url('assets/brand/favicon.ico')) ?>">
  <link rel="apple-touch-icon" href="<?= e(url('assets/brand/apple-touch-icon.png')) ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700&family=Red+Hat+Mono:wght@400;500&display=swap">
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,300..600,0..1,0&display=block">
  <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
  <script src="<?= e(asset('js/app.js')) ?>" defer></script>
</head>
<body class="<?= e($bodyClass) ?>">
<div class="page-loader is-initial" data-page-loader aria-hidden="true">
  <div class="loader-stack">
    <div class="loader-mark">
      <svg class="loader-ring" viewBox="0 0 120 120" focusable="false"><circle class="track" cx="60" cy="60" r="54"/><circle class="arc" cx="60" cy="60" r="54"/></svg>
      <?= brand_mark_svg('loader-logo') ?>
    </div>
    <div class="loader-label">Campus<span>One</span><span class="loader-dots"><i></i><i></i><i></i></span></div>
  </div>
</div>
<?php
}

/** The CampusOne symbol as inline SVG, with its two shapes classed so CSS can animate them separately. */
function brand_mark_svg(string $class = ''): string
{
    static $inner = null;
    if ($inner === null) {
        $raw = (string)@file_get_contents(PUBLIC_PATH . '/assets/brand/campusone-symbol-light.svg');
        preg_match_all('~<path[^>]*\sd="([^"]+)"~', $raw, $m);
        $inner = '<g transform="translate(22.5 24)">'
            . '<path class="logo-ink" fill-rule="evenodd" d="' . e($m[1][0] ?? '') . '"/>'
            . '<path class="logo-accent" fill-rule="evenodd" d="' . e($m[1][1] ?? '') . '"/></g>';
    }
    return '<svg class="' . e($class) . '" viewBox="0 0 300 300" aria-hidden="true" focusable="false">' . $inner . '</svg>';
}

function flash_html(): string
{
    $html = '';
    foreach (take_flashes() as $f) {
        $tone = ['success' => 'success', 'error' => 'danger', 'warning' => 'warning'][$f['type']] ?? 'info';
        $iconName = ['success' => 'check_circle', 'danger' => 'error', 'warning' => 'warning'][$tone] ?? 'info';
        $html .= '<div class="alert alert-' . $tone . '" role="' . ($tone === 'danger' ? 'alert' : 'status') . '">' . icon($iconName)
            . '<span>' . e($f['message']) . '</span><button type="button" class="alert-close" data-dismiss aria-label="Dismiss">' . icon('close') . '</button></div>';
    }
    return $html ? '<div class="flash-stack">' . $html . '</div>' : '';
}

function layout_start(string $title, array $opts = []): void
{
    $user = current_user();
    $path = current_path();
    $unread = (int)db_value('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0', [$user['id']]);
    $session = db_one('SELECT name FROM academic_sessions WHERE is_current = 1 LIMIT 1');
    html_head($title, 'app-body');
    ?>
<a class="skip-link" href="#main">Skip to content</a>
<div class="app">
  <aside class="sidebar" id="sidebar" aria-label="Main navigation">
    <div class="sidebar-top">
      <a class="sidebar-brand" href="<?= e(url(home_path($user['role']))) ?>">
        <img src="<?= e(url('assets/brand/campusone-horizontal-dark.svg')) ?>" alt="<?= e(config('app_name')) ?>" width="156" height="40">
      </a>
      <span class="chip chip-dark"><?= e(config('institution_short')) ?> · <?= e(portal_name($user['role'])) ?></span>
    </div>
    <nav class="sidebar-nav">
      <?php foreach (nav_for($user['role']) as $group => $items): ?>
        <p class="nav-group"><?= e($group) ?></p>
        <ul>
          <?php foreach ($items as $item):
              $active = $path === $item[0] || in_array($path, $item[3] ?? [], true); ?>
            <li><a class="nav-link<?= $active ? ' is-active' : '' ?>" href="<?= e(url($item[0])) ?>"<?= $active ? ' aria-current="page"' : '' ?>><?= icon($item[2]) ?><span><?= e($item[1]) ?></span></a></li>
          <?php endforeach; ?>
        </ul>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-footer">
      <span><?= e($session['name'] ?? 'No active session') ?></span>
      <span class="mono"><?= e(config('institution_domain')) ?></span>
    </div>
  </aside>
  <div class="sidebar-scrim" data-sidebar-close></div>

  <div class="main">
    <header class="topbar">
      <button type="button" class="icon-btn menu-btn" data-sidebar-toggle aria-label="Open navigation" aria-controls="sidebar"><?= icon('menu') ?></button>
      <div class="topbar-title">
        <h1><?= e($title) ?></h1>
        <?php if (!empty($opts['subtitle'])): ?><p><?= e($opts['subtitle']) ?></p><?php endif; ?>
      </div>
      <div class="topbar-actions">
        <a class="icon-btn" href="<?= e(url('notifications.php')) ?>" aria-label="Notifications<?= $unread ? ' (' . $unread . ' unread)' : '' ?>">
          <?= icon('notifications') ?><?php if ($unread): ?><span class="count-dot"><?= $unread > 9 ? '9+' : $unread ?></span><?php endif; ?>
        </a>
        <div class="user-menu" data-menu>
          <button type="button" class="user-menu-btn" data-menu-toggle aria-haspopup="true" aria-expanded="false">
            <?= avatar($user['name'], '', (int)$user['id']) ?>
            <span class="user-menu-text"><strong><?= e($user['name']) ?></strong><small><?= e(ucfirst($user['role'])) ?></small></span>
            <?= icon('expand_more') ?>
          </button>
          <div class="menu" role="menu">
            <a role="menuitem" href="<?= e(url('profile.php')) ?>"><?= icon('person') ?> My profile</a>
            <a role="menuitem" href="<?= e(url('notifications.php')) ?>"><?= icon('notifications') ?> Notifications</a>
            <button type="button" role="menuitem" data-install-app hidden><?= icon('install_desktop') ?> Install app</button>
            <form method="post" action="<?= e(url('logout.php')) ?>"><?= csrf_field() ?><button type="submit" role="menuitem"><?= icon('logout') ?> Sign out</button></form>
          </div>
        </div>
      </div>
    </header>

    <main class="content" id="main" tabindex="-1">
      <?= flash_html() ?>
      <?php if (!empty($opts['actions'])): ?><div class="page-actions"><?= $opts['actions'] ?></div><?php endif; ?>
<?php
}

function layout_end(): void
{
    ?>
    </main>
    <footer class="app-footer">
      <span>© <?= date('Y') ?> <?= e(config('institution')) ?> · <?= e(config('app_name')) ?> Smart Campus Platform</span>
    </footer>
  </div>
</div>
</body>
</html>
<?php
}

/** Stand-alone error page (403, 404, 419). Stops the script. */
function render_error_page(int $code, string $title, string $message): void
{
    html_head($title, 'auth-body');
    $home = current_user() ? home_path(current_user()['role']) : 'login.php';
    ?>
<main class="error-page">
  <img src="<?= e(url('assets/brand/campusone-horizontal-light.svg')) ?>" alt="<?= e(config('app_name')) ?>" width="180" height="46">
  <p class="error-code"><?= $code ?></p>
  <h1><?= e($title) ?></h1>
  <p><?= e($message) ?></p>
  <a class="btn btn-primary" href="<?= e(url($home)) ?>"><?= icon('home') ?> Back to dashboard</a>
</main>
</body></html>
<?php
    exit;
}

/** Card wrapper helpers to keep page markup short. */
function card_start(string $title = '', string $actionsHtml = '', string $class = ''): void
{
    echo '<section class="card ' . e($class) . '">';
    if ($title !== '' || $actionsHtml !== '') {
        echo '<header class="card-header"><h2>' . e($title) . '</h2>' . ($actionsHtml !== '' ? '<div class="card-actions">' . $actionsHtml . '</div>' : '') . '</header>';
    }
}

function card_end(): void
{
    echo '</section>';
}
