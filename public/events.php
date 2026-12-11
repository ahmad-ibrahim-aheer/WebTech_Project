<?php
require __DIR__ . '/../app/bootstrap.php';
$user = require_login();
$isAdmin = $user['role'] === 'admin';
$sid = $user['role'] === 'student' ? (int)$user['student']['id'] : 0;
$categories = ['workshop' => 'Workshop', 'seminar' => 'Seminar', 'career_fair' => 'Career fair', 'sports' => 'Sports',
    'competition' => 'Competition', 'cultural' => 'Cultural', 'other' => 'Other'];

if (is_post()) {
    try {
        $action = post('action');
        if (in_array($action, ['register', 'unregister'], true)) {
            ensure($sid > 0, 'Only students can register for events.');
            $event = db_one('SELECT * FROM events WHERE id = ?', [post_int('event_id')]);
            ensure($event !== null && (int)$event['requires_registration'] === 1, 'This event does not take registrations.');
            ensure(strtotime($event['starts_at']) > time(), 'Registration has closed — the event has started.');
            if ($action === 'register') {
                db_transaction(function () use ($event, $sid) {
                    $count = (int)db_value('SELECT COUNT(*) FROM event_registrations WHERE event_id = ?', [$event['id']]);
                    ensure($event['capacity'] === null || $count < (int)$event['capacity'], 'Sorry, this event is full.');
                    ensure(!db_value('SELECT 1 FROM event_registrations WHERE event_id = ? AND student_id = ?', [$event['id'], $sid]), 'You are already registered.');
                    db_insert('event_registrations', ['event_id' => $event['id'], 'student_id' => $sid, 'registered_at' => now()]);
                });
                notify((int)$user['id'], 'Registered: ' . $event['title'], 'See you on ' . fmt_datetime($event['starts_at']) . ' at ' . $event['venue'] . '.', 'events.php');
                flash('success', 'You are registered for ' . $event['title'] . '.');
            } else {
                db_query('DELETE FROM event_registrations WHERE event_id = ? AND student_id = ?', [$event['id'], $sid]);
                flash('success', 'Your registration has been cancelled.');
            }
            audit('event.' . $action, 'event', (int)$event['id']);
            redirect('events.php');
        }

        ensure($isAdmin, 'Only administrators can manage events.');
        if ($action === 'delete') {
            $id = post_int('event_id');
            db_query('DELETE FROM events WHERE id = ?', [$id]);
            audit('event.delete', 'event', $id);
            flash('success', 'Event deleted.');
            redirect('events.php');
        }
        $title = trim(post('title'));
        $date = post('date');
        $start = post('start_time');
        $end = post('end_time');
        $capacity = post('capacity') === '' ? null : post_int('capacity');
        ensure($title !== '' && mb_strlen($title) <= 200, 'Enter a title.');
        ensure(array_key_exists(post('category'), $categories), 'Choose a category.');
        ensure(trim(post('venue')) !== '', 'Enter a venue.');
        ensure(valid_date($date) && valid_time($start) && valid_time($end), 'Enter a valid date and times.');
        ensure($start < $end, 'The event must end after it starts.');
        ensure($capacity === null || $capacity > 0, 'Capacity must be a positive number.');
        $eid = db_insert('events', ['title' => $title, 'description' => trim(post('description')) ?: null, 'category' => post('category'),
            'venue' => trim(post('venue')), 'starts_at' => "$date $start:00", 'ends_at' => "$date $end:00",
            'requires_registration' => post('requires_registration') ? 1 : 0, 'capacity' => $capacity, 'created_by' => $user['id'], 'created_at' => now()]);
        if (post('announce')) {
            db_insert('announcements', ['title' => $title, 'content' => trim(post('description')) . "\n\n" . fmt_date($date, 'l, d F Y') . ', ' . fmt_time($start) . ' · ' . trim(post('venue')),
                'category' => 'event', 'created_by' => $user['id'], 'target_type' => 'all', 'target_value' => null, 'published_at' => now()]);
            notify(announcement_recipients('all', ''), 'New event: ' . $title, fmt_date($date) . ' at ' . trim(post('venue')), 'events.php');
        }
        audit('event.create', 'event', $eid, ['title' => $title]);
        flash('success', 'Event created.');
        redirect('events.php');
    } catch (ValidationError $e) {
        flash('error', $e->getMessage());
        redirect('events.php');
    }
}

$show = get('show') === 'past' ? 'past' : 'upcoming';
$events = db_all('SELECT e.*, (SELECT COUNT(*) FROM event_registrations r WHERE r.event_id = e.id) AS registered,
           (SELECT 1 FROM event_registrations r WHERE r.event_id = e.id AND r.student_id = ?) AS mine
    FROM events e WHERE ' . ($show === 'past' ? 'e.ends_at < ? ORDER BY e.starts_at DESC' : 'e.ends_at >= ? ORDER BY e.starts_at'), [$sid, now()]);

layout_start('Events', ['subtitle' => 'Workshops, seminars, sports and career events on campus']);
?>
<div class="grid <?= $isAdmin ? 'cols-main' : '' ?>">
  <div>
    <nav class="tabs" aria-label="Events">
      <a class="tab <?= $show === 'upcoming' ? 'is-active' : '' ?>" href="?show=upcoming">Upcoming</a>
      <a class="tab <?= $show === 'past' ? 'is-active' : '' ?>" href="?show=past">Past</a>
    </nav>
    <?php if (!$events): ?><div class="card"><?= empty_state('event', 'No ' . $show . ' events') ?></div><?php endif; ?>
    <div class="grid cols-2">
      <?php foreach ($events as $ev):
          $full = $ev['capacity'] !== null && (int)$ev['registered'] >= (int)$ev['capacity'];
          $open = (int)$ev['requires_registration'] === 1 && strtotime($ev['starts_at']) > time();
      ?>
        <article class="card">
          <div class="row between"><?= badge($categories[$ev['category']] ?? ucfirst($ev['category']), 'primary') ?>
            <?php if ($ev['mine']): ?><?= badge('Registered', 'success') ?><?php elseif ($full && $open): ?><?= badge('Full', 'warning') ?><?php endif; ?></div>
          <h2 class="mt-sm"><?= e($ev['title']) ?></h2>
          <p class="small muted mt-sm"><?= icon('calendar_today', 'small') ?> <?= e(fmt_date($ev['starts_at'], 'D, d M Y')) ?> · <?= e(fmt_time($ev['starts_at'])) ?>–<?= e(fmt_time($ev['ends_at'])) ?></p>
          <p class="small muted"><?= icon('location_on', 'small') ?> <?= e($ev['venue']) ?></p>
          <?php if ($ev['description']): ?><p class="mt-sm"><?= e($ev['description']) ?></p><?php endif; ?>
          <div class="row between mt">
            <span class="small muted"><?= (int)$ev['requires_registration'] ? (int)$ev['registered'] . ($ev['capacity'] ? ' / ' . (int)$ev['capacity'] : '') . ' registered' : 'Open to all — no registration' ?></span>
            <div class="row">
              <?php if ($sid && $open): ?>
                <form method="post"><?= csrf_field() ?><input type="hidden" name="event_id" value="<?= (int)$ev['id'] ?>">
                  <?php if ($ev['mine']): ?>
                    <button class="btn btn-ghost btn-sm" name="action" value="unregister">Cancel registration</button>
                  <?php elseif (!$full): ?>
                    <button class="btn btn-primary btn-sm" name="action" value="register"><?= icon('how_to_reg') ?> Register</button>
                  <?php endif; ?>
                </form>
              <?php endif; ?>
              <?php if ($isAdmin): ?>
                <form method="post" data-confirm="Delete this event and its registrations?"><?= csrf_field() ?><input type="hidden" name="event_id" value="<?= (int)$ev['id'] ?>">
                  <button class="btn btn-danger btn-sm" name="action" value="delete" aria-label="Delete event"><?= icon('delete') ?></button></form>
              <?php endif; ?>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </div>

  <?php if ($isAdmin): ?>
    <div data-dialog="Create event" data-dialog-icon="event">
      <?php card_start('Create event'); ?>
        <form method="post" class="form">
          <?= csrf_field() ?><input type="hidden" name="action" value="create">
          <?= field('Title', input('title', '', 'text', ['required' => true, 'maxlength' => 200])) ?>
          <?= field('Category', select('category', $categories, 'workshop', ['class' => 'input select'])) ?>
          <?= field('Venue', input('venue', '', 'text', ['required' => true, 'maxlength' => 120])) ?>
          <?= field('Date', input('date', date('Y-m-d', strtotime('+7 days')), 'date', ['required' => true])) ?>
          <div class="form-grid">
            <?= field('Starts', input('start_time', '10:00', 'time', ['required' => true])) ?>
            <?= field('Ends', input('end_time', '12:00', 'time', ['required' => true])) ?>
          </div>
          <?= field('Description', textarea('description', '', ['rows' => 3, 'maxlength' => 2000])) ?>
          <label class="checkbox"><input type="checkbox" name="requires_registration" value="1" checked> Students must register</label>
          <?= field('Capacity (optional)', input('capacity', '', 'number', ['min' => 1])) ?>
          <label class="checkbox"><input type="checkbox" name="announce" value="1"> Also post an announcement to everyone</label>
          <div class="form-actions"><button class="btn btn-primary"><?= icon('add') ?> Create event</button></div>
        </form>
      <?php card_end(); ?>
    </div>
  <?php endif; ?>
</div>
<?php layout_end();
