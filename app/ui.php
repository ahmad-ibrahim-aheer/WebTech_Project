<?php
/**
 * Small HTML component helpers shared by every page: icons, badges, stat
 * cards, progress bars, charts (pure CSS/SVG) and form controls.
 * Every dynamic value passes through e() before it reaches the page.
 */

function icon(string $name, string $class = ''): string
{
    return '<span class="icon material-symbols-outlined ' . e($class) . '" aria-hidden="true">' . e($name) . '</span>';
}

function badge(string $text, string $tone = 'neutral'): string
{
    return '<span class="badge badge-' . e($tone) . '">' . e($text) . '</span>';
}

function status_label(string $status): string
{
    return [
        'under_review' => 'Under Review',
        'more_info' => 'More Info Required',
        'action_planned' => 'Action Planned',
        'low' => 'Low Concern',
        'moderate' => 'Moderate Concern',
        'high' => 'High Concern',
        'midterm' => 'Midterm',
    ][$status] ?? ucwords(str_replace('_', ' ', $status));
}

function status_tone(string $status): string
{
    $map = [
        'success' => ['present', 'approved', 'graded', 'resolved', 'active', 'enrolled', 'low', 'completed', 'held', 'registered', 'published', 'reviewed', 'open'],
        'warning' => ['late', 'under_review', 'more_info', 'pending', 'moderate', 'returned', 'overdue', 'draft', 'full'],
        'danger' => ['absent', 'rejected', 'high', 'missed', 'inactive', 'cancelled', 'suspended', 'withdrawn', 'dropped', 'archived', 'closed'],
        'info' => ['submitted', 'scheduled', 'upcoming', 'action_planned', 'request', 'today'],
        'primary' => ['complaint', 'live'],
    ];
    foreach ($map as $tone => $statuses) {
        if (in_array($status, $statuses, true)) {
            return $tone;
        }
    }
    return 'neutral';
}

function status_badge(string $status): string
{
    return badge(status_label($status), status_tone($status));
}

function attendance_tone(float $percent): string
{
    $min = (float)setting('risk_attendance_threshold', 75);
    return $percent >= $min ? 'success' : ($percent >= $min - 15 ? 'warning' : 'danger');
}

function marks_tone(float $percent): string
{
    return $percent >= 70 ? 'success' : ($percent >= 50 ? 'warning' : 'danger');
}

/**
 * Round avatar: the user's photo when they have one and the viewer may see it, otherwise their initials.
 * Pass the person's users.id as $userId to enable the photo.
 */
function avatar(string $name, string $size = '', ?int $userId = null): string
{
    $hue = abs(crc32($name)) % 4;
    $photo = $userId ? (avatar_photos()[$userId] ?? null) : null;
    if ($photo && can_view_avatar(current_user(), $userId, $photo['role'])) {
        $src = url('avatar.php?u=' . $userId . '&v=' . substr(md5($photo['path']), 0, 10));
        return '<span class="avatar has-photo ' . e($size) . '" aria-hidden="true"><img src="' . e($src) . '" alt="" loading="lazy" decoding="async"></span>';
    }
    return '<span class="avatar avatar-' . $hue . ' ' . e($size) . '" aria-hidden="true">' . e(initials($name)) . '</span>';
}

function stat_card(string $label, $value, string $icon, string $hint = '', string $tone = 'primary', ?string $href = null): string
{
    $tag = $href ? 'a href="' . e(url($href)) . '"' : 'div';
    $end = $href ? 'a' : 'div';
    return '<' . $tag . ' class="stat-card">'
        . '<span class="stat-icon tone-' . e($tone) . '">' . icon($icon) . '</span>'
        . '<span class="stat-body"><span class="stat-label">' . e($label) . '</span>'
        . '<span class="stat-value' . (mb_strlen((string)$value) > 8 ? ' is-long' : '') . '">' . e($value) . '</span>'
        . ($hint !== '' ? '<span class="stat-hint">' . e($hint) . '</span>' : '')
        . '</span></' . $end . '>';
}

function progress_bar(float $percent, ?string $tone = null, string $label = ''): string
{
    $tone ??= attendance_tone($percent);
    $width = max(0, min(100, $percent));
    return '<div class="progress" role="progressbar" aria-valuenow="' . e(round($percent)) . '" aria-valuemin="0" aria-valuemax="100"'
        . ($label !== '' ? ' aria-label="' . e($label) . '"' : '') . '>'
        . '<span class="progress-fill tone-' . e($tone) . '" style="width:' . $width . '%"></span></div>';
}

function empty_state(string $icon, string $title, string $text = '', string $actionHtml = ''): string
{
    return '<div class="empty-state">' . icon($icon) . '<h3>' . e($title) . '</h3>'
        . ($text !== '' ? '<p>' . e($text) . '</p>' : '') . $actionHtml . '</div>';
}

/**
 * Horizontal bar list. $rows: [['label' => ..., 'value' => number, 'meta' => text, 'tone' => ...], ...]
 */
function bar_list(array $rows, string $suffix = '%', ?float $max = null): string
{
    if (!$rows) {
        return '<p class="muted">No data yet.</p>';
    }
    $max ??= max(1, max(array_map(fn($r) => (float)$r['value'], $rows)));
    $html = '<ul class="bar-list">';
    foreach ($rows as $row) {
        $width = $max > 0 ? min(100, (float)$row['value'] / $max * 100) : 0;
        $html .= '<li><div class="bar-list-head"><span class="bar-list-label">' . e($row['label']) . '</span>'
            . '<span class="bar-list-value">' . e(num($row['value']) . $suffix) . (isset($row['meta']) ? ' <span class="muted">' . e($row['meta']) . '</span>' : '') . '</span></div>'
            . '<div class="progress"><span class="progress-fill tone-' . e($row['tone'] ?? 'primary') . '" style="width:' . round($width, 1) . '%"></span></div></li>';
    }
    return $html . '</ul>';
}

/** Vertical column chart. $rows: [['label' => ..., 'value' => number, 'tone' => ...], ...] */
function column_chart(array $rows, string $suffix = '', ?float $max = null, string $title = 'Column chart'): string
{
    if (!$rows) {
        return '<p class="muted">No data yet.</p>';
    }
    $max ??= max(1, max(array_map(fn($r) => (float)$r['value'], $rows)));
    // With many columns, whole numbers keep the value labels from running together; the exact value is in the tooltip.
    $decimals = count($rows) > 6 ? 0 : 1;
    $summary = implode('; ', array_map(fn($r) => $r['label'] . ' ' . num($r['value']) . $suffix, $rows));
    $html = '<div class="column-chart" role="img" aria-label="' . e($title . ': ' . $summary) . '">';
    foreach ($rows as $row) {
        $height = $max > 0 ? max(2, (float)$row['value'] / $max * 100) : 2;
        $html .= '<div class="column" title="' . e($row['label'] . ': ' . num($row['value']) . $suffix) . '">'
            . '<span class="column-value">' . e(num($row['value'], $decimals) . $suffix) . '</span>'
            . '<span class="column-bar tone-' . e($row['tone'] ?? 'primary') . '" style="height:' . round($height, 1) . '%"></span>'
            . '<span class="column-label">' . e($row['label']) . '</span></div>';
    }
    return $html . '</div>';
}

/** Line chart as inline SVG. $points: [['label' => ..., 'value' => 0..100], ...] */
function line_chart(array $points, string $suffix = '%', float $max = 100, string $title = 'Performance trend'): string
{
    if (count($points) < 2) {
        return '<p class="muted">At least two assessments are needed to draw a trend.</p>';
    }
    $w = 600; $h = 220; $padX = 40; $padTop = 16; $padBottom = 40;
    $n = count($points);
    $stepX = ($w - 2 * $padX) / ($n - 1);
    $coords = [];
    foreach (array_values($points) as $i => $p) {
        $x = $padX + $i * $stepX;
        $y = $padTop + ($h - $padTop - $padBottom) * (1 - min($max, max(0, (float)$p['value'])) / $max);
        $coords[] = [round($x, 1), round($y, 1), $p];
    }
    // Label every k-th point when the labels would collide (about 6.5 units per character); the latest point is always labelled.
    $labels = array_map(fn($p) => mb_strimwidth((string)$p['label'], 0, 14, '…'), array_values($points));
    $every = max(1, (int)ceil((max(array_map('mb_strwidth', $labels)) * 6.5 + 10) / $stepX));
    static $chartId = 0;
    $gradient = 'line-fill-' . (++$chartId);
    $svg = '<svg class="line-chart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="' . e($title) . '">'
        . '<defs><linearGradient id="' . $gradient . '" x1="0" y1="0" x2="0" y2="1">'
        . '<stop offset="0" stop-color="#6247D4" stop-opacity=".22"/><stop offset="1" stop-color="#836EEC" stop-opacity="0"/></linearGradient></defs>';
    foreach ([0, 25, 50, 75, 100] as $tick) {
        $y = $padTop + ($h - $padTop - $padBottom) * (1 - $tick / $max);
        $svg .= '<line x1="' . $padX . '" x2="' . ($w - $padX) . '" y1="' . $y . '" y2="' . $y . '" class="grid-line"/>'
            . '<text x="' . ($padX - 8) . '" y="' . ($y + 4) . '" class="axis-label" text-anchor="end">' . $tick . '</text>';
    }
    $line = implode(' ', array_map(fn($c) => $c[0] . ',' . $c[1], $coords));
    $area = $coords[0][0] . ',' . ($h - $padBottom) . ' ' . $line . ' ' . end($coords)[0] . ',' . ($h - $padBottom);
    $svg .= '<polygon points="' . $area . '" class="area" style="fill:url(#' . $gradient . ')"/><path d="M' . str_replace(' ', ' L', $line) . '" class="line" pathLength="1"/>';
    foreach ($coords as $i => [$x, $y, $p]) {
        $svg .= '<circle cx="' . $x . '" cy="' . $y . '" r="4.5" class="dot"><title>' . e($p['label'] . ': ' . num($p['value']) . $suffix) . '</title></circle>'
            . '<text x="' . $x . '" y="' . ($y - 10) . '" class="point-label" text-anchor="middle">' . e(num($p['value'], 0)) . '</text>'
            . (($n - 1 - $i) % $every === 0 ? '<text x="' . $x . '" y="' . ($h - $padBottom + 20) . '" class="axis-label" text-anchor="middle">' . e($labels[$i]) . '</text>' : '');
    }
    return $svg . '</svg>';
}

/** Chart colour for a status tone, matching the CSS status colours. */
function tone_color(string $tone): string
{
    return [
        'primary' => '#6247D4',
        'success' => '#16A34A',
        'warning' => '#E59A0B',
        'danger' => '#E5484D',
        'info' => '#3E63DD',
        'neutral' => '#B6A9F6',
    ][$tone] ?? '#6247D4';
}

/** Donut chart with legend. $segments: [['label' => ..., 'value' => n, 'color' => optional], ...] */
function donut_chart(array $segments): string
{
    $total = array_sum(array_map(fn($s) => (float)$s['value'], $segments));
    if ($total <= 0) {
        return '<p class="muted">No data yet.</p>';
    }
    // Brand purples first, then the status colours, so charts look like the logo.
    $palette = ['#6247D4', '#836EEC', '#141414', '#B6A9F6', '#3E63DD', '#16A34A', '#E59A0B', '#E5484D'];
    $stops = [];
    $legend = '';
    $start = 0.0;
    foreach (array_values($segments) as $i => $s) {
        $color = $s['color'] ?? $palette[$i % count($palette)];
        $end = $start + (float)$s['value'] / $total * 100;
        $stops[] = $color . ' ' . round($start, 2) . '% ' . round($end, 2) . '%';
        $legend .= '<li><span class="legend-swatch" style="background:' . $color . '"></span>' . e($s['label'])
            . '<span class="legend-value">' . e(num($s['value'])) . '</span></li>';
        $start = $end;
    }
    return '<div class="donut-wrap"><div class="donut" style="background:conic-gradient(' . implode(', ', $stops) . ')" role="img" aria-label="Distribution chart">'
        . '<span class="donut-hole"><strong>' . e(num($total)) . '</strong><small>total</small></span></div>'
        . '<ul class="legend">' . $legend . '</ul></div>';
}

/* ------------------------------------------------------------ Forms */

function html_attrs(array $attrs): string
{
    $out = '';
    foreach ($attrs as $name => $value) {
        if ($value === false || $value === null) continue;
        $out .= ' ' . e($name) . ($value === true ? '' : '="' . e($value) . '"');
    }
    return $out;
}

function field(string $label, string $control, string $hint = '', string $class = ''): string
{
    return '<label class="field ' . e($class) . '"><span class="field-label">' . e($label) . '</span>' . $control
        . ($hint !== '' ? '<span class="field-hint">' . e($hint) . '</span>' : '') . '</label>';
}

function input(string $name, $value = '', string $type = 'text', array $attrs = []): string
{
    return '<input class="input"' . html_attrs(['type' => $type, 'name' => $name, 'value' => (string)$value] + $attrs) . '>';
}

function textarea(string $name, $value = '', array $attrs = []): string
{
    return '<textarea class="input textarea"' . html_attrs(['name' => $name, 'rows' => 4] + $attrs) . '>' . e($value) . '</textarea>';
}

/** $options: value => label. */
function select(string $name, array $options, $selected = null, array $attrs = [], ?string $placeholder = null): string
{
    $html = '<select class="input select"' . html_attrs(['name' => $name] + $attrs) . '>';
    if ($placeholder !== null) {
        $html .= '<option value="">' . e($placeholder) . '</option>';
    }
    foreach ($options as $value => $label) {
        $isSelected = $selected !== null && (string)$selected === (string)$value;
        $html .= '<option value="' . e($value) . '"' . ($isSelected ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return $html . '</select>';
}

/** Key => label map from rows. */
function options_from(array $rows, string $valueKey, string $labelKey): array
{
    $options = [];
    foreach ($rows as $row) {
        $options[$row[$valueKey]] = $row[$labelKey];
    }
    return $options;
}
