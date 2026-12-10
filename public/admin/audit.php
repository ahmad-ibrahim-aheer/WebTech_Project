<?php
require __DIR__ . '/../../app/bootstrap.php';
$user = require_role('admin');

$where = ['1 = 1'];
$params = [];
$prefixes = db_column("SELECT DISTINCT action FROM audit_logs ORDER BY action");
$groups = [];
foreach ($prefixes as $a) $groups[explode('.', $a)[0]] = ucfirst(str_replace('_', ' ', explode('.', $a)[0]));
ksort($groups);
if (array_key_exists(get('area'), $groups)) {
    $where[] = 'l.action LIKE ?';
    $params[] = get('area') . '.%';
}
if (($q = trim(get('q'))) !== '') {
    $where[] = '(LOWER(u.name) LIKE ? OR LOWER(u.email) LIKE ? OR LOWER(l.action) LIKE ?)';
    $like = '%' . mb_strtolower($q) . '%';
    array_push($params, $like, $like, $like);
}
if (valid_date(get('from'))) { $where[] = 'l.created_at >= ?'; $params[] = get('from') . ' 00:00:00'; }
if (valid_date(get('to'))) { $where[] = 'l.created_at <= ?'; $params[] = get('to') . ' 23:59:59'; }
$sqlWhere = implode(' AND ', $where);

$total = (int)db_value("SELECT COUNT(*) FROM audit_logs l LEFT JOIN users u ON u.id = l.user_id WHERE $sqlWhere", $params);
if (get('export') === 'csv') {
    send_csv('audit-log-' . date('Y-m-d') . '.csv', ['Time', 'User', 'Email', 'Action', 'Entity', 'Entity ID', 'Details', 'IP address'],
        db_all("SELECT l.created_at, u.name, u.email, l.action, l.entity_type, l.entity_id, l.details, l.ip_address
                FROM audit_logs l LEFT JOIN users u ON u.id = l.user_id WHERE $sqlWhere ORDER BY l.created_at DESC, l.id DESC LIMIT 10000", $params));
}
$page = paginate($total, 25);
$rows = db_all("SELECT l.*, u.name AS actor, r.name AS role FROM audit_logs l LEFT JOIN users u ON u.id = l.user_id LEFT JOIN roles r ON r.id = u.role_id
                WHERE $sqlWhere ORDER BY l.created_at DESC, l.id DESC LIMIT {$page['limit']} OFFSET {$page['offset']}", $params);

layout_start('Audit Log', ['subtitle' => $total . ' recorded actions · read-only',
    'actions' => '<a class="btn btn-ghost" href="' . e(query_with(['export' => 'csv', 'page' => null])) . '">' . icon('download') . ' Export CSV</a>']);
?>
<form method="get" class="filters card">
  <?= field('Search', input('q', $q, 'search', ['placeholder' => 'User or action']), '', 'grow') ?>
  <?= field('Area', select('area', $groups, get('area') ?: null, ['class' => 'input select'], 'All areas')) ?>
  <?= field('From', input('from', get('from'), 'date')) ?>
  <?= field('To', input('to', get('to'), 'date')) ?>
  <button class="btn btn-secondary"><?= icon('filter_list') ?> Apply</button>
</form>

<?php if (!$rows): ?>
  <div class="card"><?= empty_state('history', 'No matching entries') ?></div>
<?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Time</th><th>User</th><th>Action</th><th>Entity</th><th>Details</th><th>IP</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r):
          $details = json_decode((string)$r['details'], true);
          $summary = [];
          if (is_array($details)) {
              foreach ($details as $k => $v) $summary[] = $k . ': ' . (is_scalar($v) || $v === null ? var_export($v, true) : json_encode($v, JSON_UNESCAPED_UNICODE));
          }
      ?>
        <tr>
          <td class="nowrap small"><?= e(fmt_datetime($r['created_at'])) ?></td>
          <td><?= e($r['actor'] ?? 'System / visitor') ?><?= $r['role'] ? '<br><span class="small muted">' . e(ucfirst($r['role'])) . '</span>' : '' ?></td>
          <td><code><?= e($r['action']) ?></code></td>
          <td class="small"><?= e(($r['entity_type'] ?? '—') . ($r['entity_id'] ? ' #' . $r['entity_id'] : '')) ?></td>
          <td class="small audit-details"><?= e(mb_strimwidth(implode(' · ', $summary), 0, 220, '…')) ?></td>
          <td class="mono small"><?= e($r['ip_address'] ?? '') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= pagination_links($page) ?>
<?php endif; ?>
<?php layout_end();
