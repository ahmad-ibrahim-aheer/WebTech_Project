<?php
// Student: AI assistant
require 'config.php';
require 'ai.php';
allow(['student']);

$question = $_GET['question'] ?? '';

require 'header.php';
?>
<h2>AI Student Assistant</h2>
<form method="get">
    <label>Ask about your attendance, marks, assignments or study plan
        <input name="question" id="question" value="<?= e($question) ?>" required></label>
    <button>Ask</button>
    <button type="button" class="ask">Show my attendance</button>
    <button type="button" class="ask">Show my marks</button>
    <button type="button" class="ask">Make a study plan</button>
</form>

<?php if ($question != '') { ?>
    <div class="card">
        <b>Answer</b>
        <ul>
            <?php foreach (answer_question($question, $user['id']) as $line) { ?><li><?= e($line) ?></li><?php } ?>
        </ul>
    </div>
<?php } ?>
<?php require 'footer.php'; ?>
