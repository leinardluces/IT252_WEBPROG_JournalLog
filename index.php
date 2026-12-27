<?php
$categories = ['Family','Food','Travel','Rest','Events','Activities'];
$moods = ['Happy','Relaxed','Grateful','Furious','Excited','Gloomy'];
$emoji = [
    'Family'=>'🏡', 'Food'=>'🍽️', 'Travel'=>'✈️', 'Rest'=>'💤', 'Events'=>'🎉', 'Activities'=>'🎨',
    'Happy'=>'😊', 'Relaxed'=>'😌', 'Grateful'=>'🙏', 'Furious'=>'😡', 'Excited'=>'🤩', 'Gloomy'=>'😔',
];
$dataFile = __DIR__ . '/journal.json';

function escape(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function field(array $source, string $key): string {
    return is_string($source[$key] ?? null) ? trim($source[$key]) : '';
}

function loadEntries(string $path): array {
    $json = file_exists($path) ? @file_get_contents($path) : '';
    if ($json === false) throw new RuntimeException();
    if (trim($json) === '') return [];
    $entries = json_decode($json, true);
    if (!is_array($entries) || substr(ltrim($json), 0, 1) !== '[') throw new RuntimeException();
    foreach ($entries as $entry) {
        foreach (['title','date','category','mood','story'] as $key) {
            if (!is_string($entry[$key] ?? null)) throw new RuntimeException();
        }
    }
    return $entries;
}

$q = field($_GET, 'q');
$filter = field($_GET, 'category');
$title = field($_POST, 'title');
$date = field($_POST, 'date');
$category = field($_POST, 'category');
$mood = field($_POST, 'mood');
$story = field($_POST, 'story');
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$errors = [];
if ($post) {
    if (mb_strlen($title, 'UTF-8') < 3) $errors[] = 'Enter a title of at least 3 characters.';
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
        || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])) $errors[] = 'Select a valid date.';
    if (!in_array($category, $categories, true)) $errors[] = 'Choose a category from the list.';
    if (!in_array($mood, $moods, true)) $errors[] = 'Choose a mood from the list.';
    if (mb_strlen($story, 'UTF-8') < 10) $errors[] = 'Write at least 10 characters for your story.';
}

$entries = [];
$save = $post && !$errors;
try {
    // Keep the entire read-modify-write sequence under one lock.
    $lock = @fopen($dataFile . '.lock', 'c');
    if (!$lock || !flock($lock, $save ? LOCK_EX : LOCK_SH)) throw new RuntimeException();
    $entries = loadEntries($dataFile);
    if ($save) {
        $updated = $entries;
        array_unshift($updated, compact('title','date','category','mood','story'));
        $json = json_encode($updated, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
        $temp = $dataFile . '.tmp';
        if (@file_put_contents($temp, $json) !== strlen($json) || !@rename($temp, $dataFile)) {
            throw new RuntimeException();
        }
    }
} catch (Exception $e) {
    $errors[] = 'Could not access journal.json. Check its contents and folder permissions. Nothing was saved.';
} finally {
    if (is_resource($lock)) fclose($lock);
}
if ($post && !$errors) {
    header('Location: index.php#entries', true, 303);
    exit;
}

$matches = array_filter($entries, function ($entry) use ($q, $filter) {
    return ($filter === '' || $entry['category'] === $filter)
        && ($q === '' || mb_stripos(implode(' ', array_intersect_key($entry, array_flip(['title','story','category','mood','date']))), $q, 0, 'UTF-8') !== false);
});
require __DIR__ . '/header.php';
?>
<dialog id="entry-dialog" class="editor rounded-3 shadow p-3 p-md-4" aria-labelledby="entry-heading">
<div class="d-flex align-items-center justify-content-between">
    <h2 id="entry-heading" class="mb-0">Write your Entry</h2>
    <button type="button" class="btn-close" aria-label="Close" onclick="this.closest('dialog').close()"></button>
</div>
<?php if ($errors): ?>
<div role="alert" class="alert alert-danger mt-4"><ul class="mb-0">
    <?php foreach ($errors as $error): ?><li><?= escape($error) ?></li><?php endforeach ?>
</ul></div>
<?php endif ?>
<form method="post" action="index.php" class="row g-3 mt-0" novalidate>
    <label class="col-md-8">Entry Title
        <input class="form-control" name="title" type="text" value="<?= escape($title) ?>" required>
    </label>
    <label class="col-md-4">Date
        <input class="form-control" name="date" type="date" value="<?= escape($date) ?>" required>
    </label>
    <?php foreach (['category'=>$categories, 'mood'=>$moods] as $name=>$choices): ?>
    <label class="col-sm-6"><?= ucfirst($name) ?>
        <select class="form-select" name="<?= $name ?>" required>
            <option value="" disabled hidden <?= in_array(field($_POST, $name), $choices, true) ? '' : 'selected' ?>>Choose a <?= $name ?></option>
            <?php foreach ($choices as $choice): ?>
            <option value="<?= escape($choice) ?>" <?= field($_POST, $name) === $choice ? 'selected' : '' ?>><?= $emoji[$choice] ?> <?= escape($choice) ?></option>
            <?php endforeach ?>
        </select>
    </label>
    <?php endforeach ?>
    <label>Journal Story
        <textarea class="form-control" name="story" rows="6" required><?= escape($story) ?></textarea>
    </label>
    <div class="d-flex justify-content-end align-items-center gap-3">
        <button type="button" class="cancel" onclick="this.closest('dialog').close()">Cancel</button>
        <button type="submit" class="btn">Save entry</button>
    </div>
</form>
</dialog>
<?php if ($errors || isset($_GET['write'])): ?>
<script>document.getElementById('entry-dialog').showModal();</script>
<?php endif ?>
<section class="hero row g-0 rounded overflow-hidden">
    <img class="col-md-4 object-fit-cover" src="assets/image-hero.jfif" alt="A Christmas tree glowing beside the fireplace">
    <div class="col-md-8 p-4 d-flex flex-column">
        <h2>Welcome!</h2>
        <p>The holidays are more than just celebrations. They're a collection of little moments, unexpected experiences, and memories worth keeping. This is my personal journal of Christmas break, one story at a time.</p>
        <button type="button" class="btn mt-auto" onclick="document.getElementById('entry-dialog').showModal()">Write your Entry</button>
    </div>
</section>
<section id="entries">
<h2>Journal Entries</h2>
<form method="get" action="index.php#entries" class="d-flex flex-wrap gap-2 mb-3">
    <input class="form-control" type="search" name="q" aria-label="Search memories" placeholder="Search" value="<?= escape($q) ?>">
    <select class="form-select" name="category" aria-label="Filter by category" onchange="this.form.requestSubmit()">
        <option value="">All</option>
        <?php foreach ($categories as $choice): ?>
        <option <?= $filter === $choice ? 'selected' : '' ?>><?= escape($choice) ?></option>
        <?php endforeach ?>
    </select>
</form>
<div class="row g-2">
<?php foreach ($matches as $entry): ?>
    <div class="col-md-6">
        <article class="rounded p-3 h-100">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h3 class="m-0"><?= escape($entry['title']) ?></h3>
                <small><?= escape(date('F j, Y', strtotime($entry['date']))) ?></small>
            </div>
            <?php foreach (['category','mood'] as $key): ?>
            <span class="tag <?= escape($entry[$key]) ?>"><span aria-hidden="true"><?= $emoji[$entry[$key]] ?? '' ?></span> <?= escape($entry[$key]) ?></span>
            <?php endforeach ?>
            <p class="mt-2 mb-0"><?= escape($entry['story']) ?></p>
        </article>
    </div>
<?php endforeach ?>
</div>
<?php if (!$matches): ?>
<p class="text-center my-5"><?= $entries ? 'No journal entries match your search.' : 'Your journal is empty. Write your first holiday memory!' ?></p>
<?php endif ?>
</section>
<?php require __DIR__ . '/footer.php'; ?>
