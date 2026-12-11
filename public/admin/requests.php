<?php
require __DIR__ . '/../../app/bootstrap.php';
$user = require_role('admin');
$statuses = ['submitted', 'under_review', 'more_info', 'approved', 'rejected', 'resolved'];

$id = get_int('id') ?: post_int('id');
$request = $id ? db_one('SELECT r.*, u.name AS student_name, u.email, s.registration_number, s.user_id, p.code AS program, d.name AS department
                         FROM requests r JOIN students s ON s.id = r.student_id JOIN users u ON u.id = s.user_id
                         LEFT JOIN programs p ON p.id = s.program_id LEFT JOIN departments d ON d.id = r.assigned_department_id WHERE r.id = ?', [$id]) : null;
if ($id && !$request) {
    http_response_code(404);
    render_error_page(404, 'Request not found', 'This request does not exist.');
}

if (is_post() && $request) {
    try {
        if (post('action') === 'assign') {
            $dept = post_int('department_id') ?: null;
            ensure($dept === null || (bool)db_value('SELECT 1 FROM departments WHERE id = ?', [$dept]), 'Choose a department.');
            db_update('requests', ['assigned_department_id' => $dept, 'updated_at' => now()], 'id = ?', [$request['id']]);
            audit('request.assign', 'request', (int)$request['id'], ['department_id' => $dept]);
            flash('success', 'Assignment updated.');
        } else {
            request_change_status($request, post('status'), trim(post('note')), (int)$user['id']);
            flash('success', 'Status changed to ' . status_label(post('status')) . '. The student was notified.');
        }
    } catch (ValidationError $e) {
        flash('error', $e->getMessage());
    }
    redirect('admin/requests.php?id=' . $request['id']);
}

if ($request) {
    $history = db_all('SELECT h.*, u.name AS actor FROM request_history h LEFT JOIN users u ON u.id = h.changed_by WHERE h.request_id = ? ORDER BY h.changed_at, h.id', [$request['id']]);
    $next = request_transitions($request['status']);
    $others = db_all('SELECT id, subject, status, created_at FROM requests WHERE student_id = ? AND id <> ? ORDER BY created_at DESC LIMIT 5', [$request['student_id'], $request['id']]);
    layout_start($request['subject'], ['subtitle' => ucfirst($request['kind']) . ' #' . $request['id'] . ' · ' . (request_categories()[$request['category']] ?? $request['category']) . ' · opened ' . fmt_datetime($request['created_at']),
        'actions' => '<a class="btn btn-ghost" href="' . e(url('admin/requests.php')) . '">' . icon('arrow_back') . ' All requests</a>']);
    ?>
    <div class="grid cols-main">
      <div class="stack">
        <?php card_start('Description', status_badge($request['status'])); ?>
          <p class="description"><?= e($request['description']) ?></p>
          <?php if ($request['attachment_path']): ?>
            <p class="mt"><a class="btn btn-secondary btn-sm" href="<?= e(url('download.php?type=request&id=' . $request['id'])) ?>"><?= icon('attach_file') ?> <?= e($request['attachment_name']) ?></a></p>
          <?php endif; ?>
        <?php card_end(); ?>

        <?php card_start('Update status'); ?>
          <?php if (!$next): ?>
            <p class="muted">This <?= e($request['kind']) ?> is resolved. No further changes are possible.</p>
          <?php else: ?>
            <form method="post" class="form">
              <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$request['id'] ?>"><input type="hidden" name="action" value="status">
              <?= field('Move to', select('status', array_combine($next, array_map('status_label', $next)), $next[0], ['class' => 'input select'])) ?>
              <?= field('Response to the student', textarea('note', '', ['rows' => 3, 'maxlength' => 2000]), 'Required when rejecting or asking for more information. The student sees this.') ?>
              <div class="form-actions"><button class="btn btn-primary"><?= icon('send') ?> Update and notify</button></div>
            </form>
          <?php endif; ?>
        <?php card_end(); ?>

        <?php card_start('History'); ?>
          <ol class="timeline">
            <?php foreach ($history as $h): ?>
              <li><span class="timeline-dot"></span>
                <div class="row"><?= $h['from_status'] ? status_badge($h['from_status']) . ' → ' : '' ?><?= status_badge($h['to_status']) ?><span class="small muted"><?= e(fmt_datetime($h['changed_at'])) ?> · <?= e($h['actor'] ?? 'System') ?></span></div>
                <?php if ($h['note']): ?><p class="mt-sm"><?= e($h['note']) ?></p><?php endif; ?>
              </li>
            <?php endforeach; ?>
          </ol>
        <?php card_end(); ?>
      </div>

      <div class="stack">
        <?php card_start('Student'); ?>
          <div class="cell-user"><?= avatar($request['student_name'], '', (int)$request['user_id']) ?><span><a href="<?= e(url('admin/students.php?id=' . $request['student_id'])) ?>"><?= e($request['student_name']) ?></a><small><?= e($request['registration_number']) ?> · <?= e($request['program']) ?></small></span></div>
          <?php if ($others): ?>
            <p class="small muted mt">Other requests by this student</p>
            <ul class="list small">
              <?php foreach ($others as $o): ?><li><div class="list-body"><a href="<?= e(url('admin/requests.php?id=' . $o['id'])) ?>"><?= e($o['subject']) ?></a></div><?= status_badge($o['status']) ?></li><?php endforeach; ?>
            </ul>
          <?php endif; ?>
        <?php card_end(); ?>
        <?php card_start('Handled by'); ?>
          <form method="post" class="form">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$request['id'] ?>"><input type="hidden" name="action" value="assign">
            <?= field('Department', select('department_id', department_options(), $request['assigned_department_id'], ['class' => 'input select'], 'Central administration')) ?>
            <div class="form-actions"><button class="btn btn-ghost">Save</button></div>
          </form>
        <?php card_end(); ?>
      </div>
    </div>
    <?php
    layout_end();
    exit;
}

$where = ['1 = 1'];
$params = [];
$status = in_array(get('status'), $statuses, true) ? get('status') : (get('status') === 'all' ? 'all' : 'open');
if ($status === 'open') $where[] = "r.status IN ('submitted', 'under_review', 'more_info')";
elseif ($status !== 'all') { $where[] = 'r.status = ?'; $params[] = $status; }
if (in_array(get('kind'), ['request', 'complaint'], true)) { $where[] = 'r.kind = ?'; $params[] = get('kind'); }
if (array_key_exists(get('category'), request_categories())) { $where[] = 'r.category = ?'; $params[] = get('category'); }
if (($q = trim(get('q'))) !== '') {
    $where[] = '(LOWER(r.subject) LIKE ? OR LOWER(u.name) LIKE ? OR LOWER(s.registration_number) LIKE ?)';
    $like = '%' . mb_strtolower($q) . '%';
    array_push($params, $like, $like, $like);
}
$sqlWhere = implode(' AND ', $where);
$total = (int)db_value("SELECT COUNT(*) FROM requests r JOIN students s ON s.id = r.student_id JOIN users u ON u.id = s.user_id WHERE $sqlWhere", $params);
$page = paginate($total, 15);
$rows = db_all("SELECT r.*, u.name AS student_name, s.registration_number FROM requests r JOIN students s ON s.id = r.student_id JOIN users u ON u.id = s.user_id
                WHERE $sqlWhere ORDER BY CASE r.status WHEN 'submitted' THEN 0 WHEN 'under_review' THEN 1 WHEN 'more_info' THEN 2 ELSE 3 END, r.updated_at DESC
                LIMIT {$page['limit']} OFFSET {$page['offset']}", $params);
$counts = array_column(db_all('SELECT status, COUNT(*) AS n FROM requests GROUP BY status'), 'n', 'status');

layout_start('Requests & Complaints', ['subtitle' => (($counts['submitted'] ?? 0) + ($counts['under_review'] ?? 0) + ($counts['more_info'] ?? 0)) . ' open']);
?>
<div class="grid cols-4">
  <?= stat_card('New', $counts['submitted'] ?? 0, 'inbox', 'Waiting to be picked up', 'info', 'admin/requests.php?status=submitted') ?>
  <?= stat_card('Under review', $counts['under_review'] ?? 0, 'pending', '', 'warning', 'admin/requests.php?status=under_review') ?>
  <?= stat_card('Waiting on student', $counts['more_info'] ?? 0, 'help', 'More info requested', 'neutral', 'admin/requests.php?status=more_info') ?>
  <?= stat_card('Resolved', $counts['resolved'] ?? 0, 'task_alt', 'All time', 'success', 'admin/requests.php?status=resolved') ?>
</div>

<form method="get" class="filters card mt">
  <?= field('Search', input('q', $q, 'search', ['placeholder' => 'Subject, student or registration number']), '', 'grow') ?>
  <?= field('Status', select('status', ['open' => 'Open', 'all' => 'All'] + array_combine($statuses, array_map('status_label', $statuses)), $status, ['class' => 'input select'])) ?>
  <?= field('Type', select('kind', ['request' => 'Requests', 'complaint' => 'Complaints'], get('kind') ?: null, ['class' => 'input select'], 'Both')) ?>
  <?= field('Category', select('category', request_categories(), get('category') ?: null, ['class' => 'input select'], 'All')) ?>
  <button class="btn btn-secondary"><?= icon('filter_list') ?> Apply</button>
</form>

<?php if (!$rows): ?>
  <div class="card"><?= empty_state('inbox', 'Nothing here', 'No requests match these filters.') ?></div>
<?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Subject</th><th>Student</th><th>Type</th><th>Status</th><th>Opened</th><th>Updated</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <td><a class="strong" href="<?= e(url('admin/requests.php?id=' . $r['id'])) ?>"><?= e($r['subject']) ?></a><br><span class="small muted">#<?= (int)$r['id'] ?> · <?= e(request_categories()[$r['category']] ?? $r['category']) ?></span></td>
          <td><?= e($r['student_name']) ?><br><span class="small muted mono"><?= e($r['registration_number']) ?></span></td>
          <td><?= badge(ucfirst($r['kind']), $r['kind'] === 'complaint' ? 'primary' : 'neutral') ?></td>
          <td><?= status_badge($r['status']) ?></td>
          <td class="small nowrap"><?= e(fmt_date($r['created_at'])) ?></td>
          <td class="small muted nowrap"><?= e(time_ago($r['updated_at'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= pagination_links($page) ?>
<?php endif; ?>
<?php layout_end();
