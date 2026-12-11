<?php
require __DIR__ . '/../../app/bootstrap.php';
$user = require_role('student');
$sid = (int)$user['student']['id'];

$id = get_int('id');
$request = $id ? db_one('SELECT * FROM requests WHERE id = ? AND student_id = ?', [$id, $sid]) : null;
if ($id && !$request) {
    http_response_code(404);
    render_error_page(404, 'Request not found', 'This request does not exist or belongs to another student.');
}

if (is_post()) {
    try {
        if (post('action') === 'reply' && $request) {
            // Student answers a "more information required" request; it goes back to review.
            ensure($request['status'] === 'more_info', 'This request is not waiting for more information.');
            $note = trim(post('note'));
            ensure($note !== '', 'Write the information you were asked for.');
            $file = store_upload('attachment', 'requests/' . $request['id']);
            db_transaction(function () use ($request, $note, $file, $user) {
                $data = ['status' => 'under_review', 'updated_at' => now()];
                if ($file) $data += ['attachment_path' => $file['path'], 'attachment_name' => $file['name']];
                db_update('requests', $data, 'id = ?', [$request['id']]);
                db_insert('request_history', ['request_id' => $request['id'], 'from_status' => 'more_info', 'to_status' => 'under_review',
                    'note' => mb_substr($note, 0, 2000), 'changed_by' => $user['id'], 'changed_at' => now()]);
            });
            notify(db_column("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.name = 'admin' AND u.status = 'active'"),
                'Student replied: ' . $request['subject'], 'New information was added to the request.', 'admin/requests.php?id=' . $request['id']);
            audit('request.reply', 'request', (int)$request['id']);
            flash('success', 'Your reply has been sent and the request is back under review.');
            redirect('student/requests.php?id=' . $request['id']);
        }

        $kind = post('kind') === 'complaint' ? 'complaint' : 'request';
        $category = post('category');
        $subject = trim(post('subject'));
        $description = trim(post('description'));
        ensure(array_key_exists($category, request_categories($kind)), 'Choose a category for your ' . $kind . '.');
        ensure($subject !== '' && mb_strlen($subject) <= 200, 'Enter a subject (up to 200 characters).');
        ensure(mb_strlen($description) >= 10 && mb_strlen($description) <= 5000, 'Describe your ' . $kind . ' in 10 to 5000 characters.');
        $open = (int)db_value("SELECT COUNT(*) FROM requests WHERE student_id = ? AND status IN ('submitted', 'under_review', 'more_info')", [$sid]);
        ensure($open < 10, 'You already have 10 open requests. Wait for some to be handled before adding more.');

        $newId = db_transaction(function () use ($sid, $kind, $category, $subject, $description, $user) {
            $rid = db_insert('requests', ['student_id' => $sid, 'kind' => $kind, 'category' => $category, 'subject' => $subject,
                'description' => $description, 'status' => 'submitted', 'assigned_department_id' => $user['student']['department_id'],
                'created_at' => now(), 'updated_at' => now()]);
            $file = store_upload('attachment', 'requests/' . $rid);
            if ($file) db_update('requests', ['attachment_path' => $file['path'], 'attachment_name' => $file['name']], 'id = ?', [$rid]);
            db_insert('request_history', ['request_id' => $rid, 'from_status' => null, 'to_status' => 'submitted', 'note' => null,
                'changed_by' => $user['id'], 'changed_at' => now()]);
            return $rid;
        });
        notify(db_column("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.name = 'admin' AND u.status = 'active'"),
            'New ' . $kind . ': ' . $subject, request_categories()[$category] . ' from ' . $user['name'], 'admin/requests.php?id=' . $newId);
        audit('request.create', 'request', $newId, ['kind' => $kind, 'category' => $category]);
        flash('success', ucfirst($kind) . ' submitted. You will be notified when its status changes.');
        redirect('student/requests.php?id=' . $newId);
    } catch (ValidationError $e) {
        flash('error', $e->getMessage());
        redirect_back('student/requests.php');
    }
}

if ($request) {
    $history = db_all('SELECT h.*, u.name AS actor FROM request_history h LEFT JOIN users u ON u.id = h.changed_by WHERE h.request_id = ? ORDER BY h.changed_at, h.id', [$request['id']]);
    layout_start($request['subject'], ['subtitle' => ucfirst($request['kind']) . ' #' . $request['id'] . ' · ' . (request_categories()[$request['category']] ?? $request['category']),
        'actions' => '<a class="btn btn-ghost" href="' . e(url('student/requests.php')) . '">' . icon('arrow_back') . ' All requests</a>']);
    ?>
    <div class="grid cols-main">
      <div class="stack">
        <?php card_start('Details', status_badge($request['status'])); ?>
          <p class="description"><?= e($request['description']) ?></p>
          <?php if ($request['attachment_path']): ?>
            <p class="mt"><a class="btn btn-secondary btn-sm" href="<?= e(url('download.php?type=request&id=' . $request['id'])) ?>"><?= icon('attach_file') ?> <?= e($request['attachment_name']) ?></a></p>
          <?php endif; ?>
          <?php if ($request['response']): ?>
            <div class="alert alert-primary mt"><?= icon('forum') ?><span><strong>Latest response:</strong> <?= e($request['response']) ?></span></div>
          <?php endif; ?>
        <?php card_end(); ?>

        <?php if ($request['status'] === 'more_info'): ?>
          <?php card_start('Provide more information'); ?>
            <form method="post" enctype="multipart/form-data" class="form">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="reply">
              <?= field('Your reply', textarea('note', '', ['rows' => 4, 'required' => true, 'maxlength' => 2000])) ?>
              <?= field('Supporting document (optional)', '<input class="input" type="file" name="attachment">', 'Replaces any earlier attachment.') ?>
              <div class="form-actions"><button class="btn btn-primary"><?= icon('send') ?> Send reply</button></div>
            </form>
          <?php card_end(); ?>
        <?php endif; ?>
      </div>
      <?php card_start('Timeline'); ?>
        <ol class="timeline">
          <?php foreach ($history as $h): ?>
            <li><span class="timeline-dot"></span>
              <div class="row"><?= status_badge($h['to_status']) ?><span class="small muted"><?= e(fmt_datetime($h['changed_at'])) ?></span></div>
              <p class="small muted mt-sm">by <?= e($h['actor'] ?? 'System') ?></p>
              <?php if ($h['note']): ?><p class="mt-sm"><?= e($h['note']) ?></p><?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ol>
      <?php card_end(); ?>
    </div>
    <?php
    layout_end();
    exit;
}

$requests = db_all('SELECT * FROM requests WHERE student_id = ? ORDER BY updated_at DESC', [$sid]);
$preset = get('new');
$presetKind = array_key_exists($preset, request_categories('complaint')) ? 'complaint' : 'request';
layout_start('Requests & Complaints', ['subtitle' => 'Submit academic requests or complaints and track their progress']);
?>
<div class="grid cols-main">
  <?php card_start('Your requests'); ?>
    <?php if (!$requests): ?>
      <?= empty_state('support_agent', 'No requests yet', 'Use the form to submit your first request or complaint.') ?>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table">
          <thead><tr><th>Subject</th><th>Type</th><th>Status</th><th>Updated</th></tr></thead>
          <tbody>
          <?php foreach ($requests as $r): ?>
            <tr>
              <td><a class="strong" href="<?= e(url('student/requests.php?id=' . $r['id'])) ?>"><?= e($r['subject']) ?></a><br><span class="small muted">#<?= (int)$r['id'] ?> · <?= e(request_categories()[$r['category']] ?? $r['category']) ?></span></td>
              <td><?= badge(ucfirst($r['kind']), $r['kind'] === 'complaint' ? 'primary' : 'neutral') ?></td>
              <td><?= status_badge($r['status']) ?></td>
              <td class="small muted nowrap"><?= e(time_ago($r['updated_at'])) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  <?php card_end(); ?>

  <?php card_start('New request or complaint', '', '', 'data-dialog="New request" data-dialog-icon="support_agent"'); ?>
    <form method="post" enctype="multipart/form-data" class="form">
      <?= csrf_field() ?>
      <?= field('Type', select('kind', ['request' => 'Request', 'complaint' => 'Complaint'], $presetKind, ['class' => 'input select'])) ?>
      <?php
      $grouped = '<select class="input select" name="category" required><option value="">Choose a category</option>';
      foreach (['request' => 'Requests', 'complaint' => 'Complaints'] as $k => $label) {
          $grouped .= '<optgroup label="' . e($label) . '">';
          foreach (request_categories($k) as $value => $text) {
              $grouped .= '<option value="' . e($value) . '"' . ($preset === $value ? ' selected' : '') . '>' . e($text) . '</option>';
          }
          $grouped .= '</optgroup>';
      }
      echo field('Category', $grouped . '</select>', 'Pick a category that matches the type above.');
      ?>
      <?= field('Subject', input('subject', '', 'text', ['required' => true, 'maxlength' => 200])) ?>
      <?= field('Description', textarea('description', '', ['rows' => 5, 'required' => true, 'minlength' => 10, 'maxlength' => 5000]), 'Include dates, course codes and anything that helps staff resolve it quickly.') ?>
      <?= field('Attachment (optional)', '<input class="input" type="file" name="attachment">', 'PDF, image or Office file up to ' . format_bytes((int)config('uploads.max_bytes')) . '.') ?>
      <div class="form-actions"><button class="btn btn-primary"><?= icon('send') ?> Submit</button></div>
    </form>
  <?php card_end(); ?>
</div>
<?php layout_end();
