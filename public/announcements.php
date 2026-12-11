<?php
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();
$canPost = in_array($user['role'], ['teacher', 'admin'], true);

$categories = ['general' => 'General', 'academic' => 'Academic', 'examination' => 'Examination', 'assignment' => 'Assignment',
    'timetable' => 'Timetable', 'cancellation' => 'Class cancellation', 'event' => 'Event', 'urgent' => 'Urgent'];

// Teachers may only target their own courses; admins can target anyone.
$teacherCourses = $user['role'] === 'teacher' ? options_from(teacher_courses((int)$user['teacher']['id']), 'id', 'course_code') : [];

if (is_post() && $canPost) {
    try {
        if (post('action') === 'delete') {
            $a = db_one('SELECT * FROM announcements WHERE id = ?', [post_int('id')]);
            ensure($a !== null, 'Announcement not found.');
            ensure($user['role'] === 'admin' || (int)$a['created_by'] === (int)$user['id'], 'You can only delete your own announcements.');
            db_query('DELETE FROM announcements WHERE id = ?', [$a['id']]);
            audit('announcement.delete', 'announcement', (int)$a['id'], ['title' => $a['title']]);
            flash('success', 'Announcement deleted.');
            redirect('announcements.php');
        }

        $title = trim(post('title'));
        $content = trim(post('content'));
        $category = post('category');
        ensure($title !== '' && mb_strlen($title) <= 200, 'Enter a title (up to 200 characters).');
        ensure(mb_strlen($content) >= 5 && mb_strlen($content) <= 5000, 'Write the announcement (5 to 5000 characters).');
        ensure(array_key_exists($category, $categories), 'Choose a category.');

        if ($user['role'] === 'teacher') {
            $type = 'course';
            $value = (string)post_int('course_id');
            ensure(array_key_exists((int)$value, $teacherCourses), 'Choose one of your courses.');
        } else {
            $type = post('target_type');
            $value = match ($type) {
                'all' => null,
                'role' => in_array(post('role'), ['student', 'teacher'], true) ? post('role') : '',
                'department' => (string)post_int('department_id'),
                'semester' => (string)post_int('semester'),
                'course' => (string)post_int('admin_course_id'),
                default => '',
            };
            ensure($value !== '' && $value !== '0', 'Choose who should receive this announcement.');
        }

        $aid = db_insert('announcements', ['title' => $title, 'content' => $content, 'category' => $category, 'created_by' => $user['id'],
            'target_type' => $type, 'target_value' => $value, 'published_at' => now()]);
        $recipients = array_values(array_diff(announcement_recipients($type, (string)$value), [(int)$user['id']]));
        notify($recipients, 'Announcement: ' . $title, mb_strimwidth($content, 0, 140, '…'), 'announcements.php#a' . $aid);
        audit('announcement.create', 'announcement', $aid, ['target' => $type, 'value' => $value, 'recipients' => count($recipients)]);
        flash('success', 'Announcement published to ' . count($recipients) . ' people.');
        redirect('announcements.php');
    } catch (ValidationError $e) {
        flash('error', $e->getMessage());
        redirect('announcements.php');
    }
}

[$visSql, $params] = announcement_visibility($user);
$where = $visSql;
$filter = get('category');
if (array_key_exists($filter, $categories)) {
    $where .= ' AND a.category = ?';
    $params[] = $filter;
}
$total = (int)db_value("SELECT COUNT(*) FROM announcements a WHERE $where", $params);
$page = paginate($total, 10);
$rows = db_all("SELECT a.*, u.name AS author FROM announcements a LEFT JOIN users u ON u.id = a.created_by WHERE $where
                ORDER BY a.published_at DESC LIMIT {$page['limit']} OFFSET {$page['offset']}", $params);

layout_start('Announcements', ['subtitle' => 'University, department and course notices']);
?>
    <form method="get" class="filters">
      <?= field('Category', select('category', $categories, $filter ?: null, ['class' => 'input select', 'data-autosubmit' => ''], 'All categories')) ?>
      <noscript><button class="btn btn-ghost">Filter</button></noscript>
    </form>
    <?php if (!$rows): ?>
      <div class="card"><?= empty_state('campaign', 'No announcements', 'Nothing has been announced yet.') ?></div>
    <?php endif; ?>
    <?php if ($rows): ?><div class="announce-list">
      <?php foreach ($rows as $a): ?>
        <article class="card announce-card" id="a<?= (int)$a['id'] ?>">
          <div class="row between">
            <div class="row"><?= badge($categories[$a['category']] ?? ucfirst($a['category']), $a['category'] === 'urgent' || $a['category'] === 'cancellation' ? 'danger' : 'primary') ?>
              <span class="small muted"><?= e(announcement_target_label($a)) ?></span></div>
            <span class="small muted" title="<?= e(fmt_datetime($a['published_at'])) ?>"><?= e(time_ago($a['published_at'])) ?></span>
          </div>
          <h2 class="mt-sm"><?= e($a['title']) ?></h2>
          <p class="description mt-sm"><?= e($a['content']) ?></p>
          <div class="row between mt">
            <span class="small muted"><?= icon('person', 'small') ?> <?= e($a['author'] ?? 'Administration') ?></span>
            <?php if ($canPost && ($user['role'] === 'admin' || (int)$a['created_by'] === (int)$user['id'])): ?>
              <form method="post" data-confirm="Delete this announcement?">
                <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                <button class="btn btn-danger btn-sm"><?= icon('delete') ?> Delete</button>
              </form>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div><?php endif; ?>
    <?= pagination_links($page) ?>

  <?php if ($canPost): ?>
    <div data-dialog="New announcement" data-dialog-icon="campaign">
      <?php card_start('New announcement'); ?>
        <form method="post" class="form">
          <?= csrf_field() ?>
          <?= field('Title', input('title', '', 'text', ['required' => true, 'maxlength' => 200])) ?>
          <?= field('Category', select('category', $categories, 'general', ['class' => 'input select'])) ?>
          <?php if ($user['role'] === 'teacher'): ?>
            <?= field('Course', select('course_id', $teacherCourses, null, ['class' => 'input select', 'required' => true], 'Choose a course'), 'Teachers post to the students of their own courses.') ?>
          <?php else: ?>
            <?= field('Audience', select('target_type', ['all' => 'Everyone', 'role' => 'A role', 'department' => 'A department', 'semester' => 'A semester', 'course' => 'A course'], 'all', ['class' => 'input select'])) ?>
            <div class="form-grid">
              <?= field('Role', select('role', ['student' => 'Students', 'teacher' => 'Teachers'], null, ['class' => 'input select'], '—')) ?>
              <?= field('Department', select('department_id', department_options(), null, ['class' => 'input select'], '—')) ?>
              <?= field('Semester', select('semester', semester_options(), null, ['class' => 'input select'], '—')) ?>
              <?= field('Course', select('admin_course_id', options_from(db_all("SELECT id, course_code FROM courses WHERE status = 'active' ORDER BY course_code"), 'id', 'course_code'), null, ['class' => 'input select'], '—')) ?>
            </div>
            <p class="small muted">Fill in the field that matches the audience you chose.</p>
          <?php endif; ?>
          <?= field('Message', textarea('content', '', ['rows' => 6, 'required' => true, 'maxlength' => 5000])) ?>
          <div class="form-actions"><button class="btn btn-primary"><?= icon('campaign') ?> Publish</button></div>
        </form>
      <?php card_end(); ?>
    </div>
  <?php endif; ?>
<?php layout_end();
