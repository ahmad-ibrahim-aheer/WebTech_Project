<?php // Small form used on the teacher pages to choose a course ?>
<form method="get">
    <label>Course
        <select name="course_id">
            <?php foreach (teacher_courses() as $c) { ?>
                <option value="<?= $c['id'] ?>" <?= $course && $course['id'] == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
            <?php } ?>
        </select>
    </label>
    <?php if (isset($date)) { ?>
        <label>Date <input type="date" name="date" value="<?= e($date) ?>" max="<?= date('Y-m-d') ?>" required></label>
    <?php } ?>
    <button>Open</button>
</form>
