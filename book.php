<?php
require __DIR__ . '/config.php';
$user = current_user();
$id = (int)($_GET['id'] ?? 0);

$st = db()->prepare('SELECT b.*, u.name AS owner_name, u.city AS owner_city, u.created_at AS owner_since
                     FROM books b JOIN users u ON u.id = b.owner_id WHERE b.id = ?');
$st->execute([$id]);
$book = $st->fetch();
if (!$book) {
    http_response_code(404);
    $pageTitle = 'Not found';
    require __DIR__ . '/includes/header.php';
    echo '<div class="rounded-2xl bg-white p-12 text-center ring-1 ring-slate-200"><p class="text-4xl">🔎</p><p class="mt-2 font-medium">That book could not be found.</p><a href="index.php" class="text-indigo-600 hover:underline">Back to browse</a></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$isOwner = $user && (int)$book['owner_id'] === (int)$user['id'];

// ---- Handle: send swap request ----
if (is_post()) {
    $user = require_login();
    csrf_check();
    $offeredId = (int)($_POST['offered_book_id'] ?? 0);
    $message   = mb_substr(trim($_POST['message'] ?? ''), 0, 500);

    $pdo = db();
    $pdo->beginTransaction();
    try {
        // Re-check the requested book under a lock.
        $st = $pdo->prepare('SELECT id, owner_id, is_available FROM books WHERE id = ? FOR UPDATE');
        $st->execute([$id]);
        $target = $st->fetch();

        $st = $pdo->prepare('SELECT id FROM books WHERE id = ? AND owner_id = ? AND is_available = 1');
        $st->execute([$offeredId, $user['id']]);
        $offered = $st->fetch();

        $st = $pdo->prepare("SELECT 1 FROM swap_requests WHERE requested_book_id = ? AND requester_id = ? AND status = 'pending'");
        $st->execute([$id, $user['id']]);
        $duplicate = (bool)$st->fetch();

        $error = match (true) {
            !$target || !$target['is_available']             => 'This book is no longer available.',
            (int)$target['owner_id'] === (int)$user['id']    => "You can't request your own book.",
            !$offered                                        => 'Please choose one of your available books to offer.',
            $duplicate                                       => 'You already have a pending request for this book.',
            default                                          => null,
        };

        if ($error) {
            $pdo->rollBack();
            flash('error', $error);
        } else {
            $st = $pdo->prepare('INSERT INTO swap_requests (requester_id, owner_id, requested_book_id, offered_book_id, message) VALUES (?, ?, ?, ?, ?)');
            $st->execute([$user['id'], $target['owner_id'], $id, $offeredId, $message ?: null]);
            $pdo->commit();
            flash('success', 'Swap request sent! You can track it under Requests.');
            redirect('requests.php?tab=outgoing');
        }
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }
    redirect('book.php?id=' . $id);
}

// ---- Data for the view ----
$myBooks = [];
$existing = null;
if ($user && !$isOwner) {
    $st = db()->prepare('SELECT id, title, author FROM books WHERE owner_id = ? AND is_available = 1 ORDER BY title');
    $st->execute([$user['id']]);
    $myBooks = $st->fetchAll();

    $st = db()->prepare("SELECT id, status, created_at FROM swap_requests
                         WHERE requested_book_id = ? AND requester_id = ? ORDER BY id DESC LIMIT 1");
    $st->execute([$id, $user['id']]);
    $existing = $st->fetch() ?: null;
}

$st = db()->prepare("SELECT COUNT(*) FROM swap_requests WHERE requested_book_id = ? AND status = 'pending'");
$st->execute([$id]);
$interest = (int)$st->fetchColumn();

$st = db()->prepare('SELECT id, title, author, genre, book_condition, cover_url FROM books
                     WHERE owner_id = ? AND id <> ? AND is_available = 1 ORDER BY created_at DESC LIMIT 4');
$st->execute([$book['owner_id'], $id]);
$moreFromOwner = $st->fetchAll();

$pageTitle = $book['title'];
require __DIR__ . '/includes/header.php';
?>
<a href="index.php" class="mb-6 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-800">← Back to browse</a>

<div class="grid gap-8 md:grid-cols-3">
    <div class="overflow-hidden rounded-2xl shadow-sm ring-1 ring-slate-200"><?= book_cover($book, 'h-96') ?></div>

    <div class="md:col-span-2">
        <div class="flex flex-wrap items-center gap-2 text-xs">
            <span class="rounded-full bg-indigo-50 px-2.5 py-1 font-medium text-indigo-700"><?= e($book['genre']) ?></span>
            <span class="rounded-full bg-slate-100 px-2.5 py-1 font-medium"><?= e(condition_label($book['book_condition'])) ?> condition</span>
            <?php if (!$book['is_available']): ?><span class="rounded-full bg-slate-800 px-2.5 py-1 font-medium text-white">Not available</span><?php endif; ?>
            <?php if ($interest): ?><span class="rounded-full bg-amber-50 px-2.5 py-1 font-medium text-amber-700">🔥 <?= $interest ?> pending request<?= $interest > 1 ? 's' : '' ?></span><?php endif; ?>
        </div>
        <h1 class="mt-3 font-serif text-3xl font-bold"><?= e($book['title']) ?></h1>
        <p class="mt-1 text-lg text-slate-600">by <?= e($book['author']) ?></p>

        <?php if ($book['description']): ?>
            <p class="mt-5 whitespace-pre-line leading-relaxed text-slate-700"><?= e($book['description']) ?></p>
        <?php endif; ?>

        <div class="mt-6 flex items-center gap-3 rounded-xl bg-white p-4 ring-1 ring-slate-200">
            <div class="grid h-11 w-11 place-items-center rounded-full bg-indigo-100 font-bold text-indigo-700"><?= e(mb_strtoupper(mb_substr($book['owner_name'], 0, 1))) ?></div>
            <div class="text-sm">
                <p class="font-medium"><?= e($book['owner_name']) ?><?= $isOwner ? ' (you)' : '' ?></p>
                <p class="text-slate-500"><?= $book['owner_city'] ? e($book['owner_city']) . ' · ' : '' ?>Member since <?= date('M Y', strtotime($book['owner_since'])) ?></p>
            </div>
        </div>

        <!-- Swap action panel -->
        <div class="mt-6">
            <?php if (!$user): ?>
                <a href="login.php?next=<?= urlencode('book.php?id=' . $id) ?>" class="inline-block rounded-lg bg-indigo-600 px-5 py-2.5 font-semibold text-white hover:bg-indigo-700">Log in to request a swap</a>
            <?php elseif ($isOwner): ?>
                <div class="flex flex-wrap gap-2">
                    <a href="my-books.php?edit=<?= $id ?>" class="rounded-lg bg-slate-900 px-5 py-2.5 font-semibold text-white hover:bg-slate-700">Edit this book</a>
                    <a href="requests.php?tab=incoming" class="rounded-lg bg-white px-5 py-2.5 font-semibold ring-1 ring-slate-300 hover:bg-slate-50">View requests</a>
                </div>
            <?php elseif (!$book['is_available']): ?>
                <p class="rounded-lg bg-slate-100 px-4 py-3 text-sm text-slate-600">This book isn't available for swapping right now.</p>
            <?php elseif ($existing && $existing['status'] === 'pending'): ?>
                <div class="rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-200">
                    You requested this book <?= time_ago($existing['created_at']) ?>. Waiting for the owner to respond —
                    <a href="requests.php?tab=outgoing" class="font-semibold underline">track it</a>.
                </div>
            <?php elseif (!$myBooks): ?>
                <div class="rounded-xl bg-sky-50 px-4 py-3 text-sm text-sky-800 ring-1 ring-sky-200">
                    To request a swap you need at least one available book to offer.
                    <a href="my-books.php" class="font-semibold underline">Add a book</a>
                </div>
            <?php else: ?>
                <button type="button" data-modal-open="swapModal" class="rounded-lg bg-indigo-600 px-6 py-3 font-semibold text-white shadow hover:bg-indigo-700">🔄 Request a swap</button>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($moreFromOwner): ?>
    <section class="mt-12">
        <h2 class="mb-4 font-serif text-xl font-bold">More from <?= e(explode(' ', $book['owner_name'])[0]) ?></h2>
        <div class="grid grid-cols-2 gap-4 md:grid-cols-4">
            <?php foreach ($moreFromOwner as $m): ?>
                <a href="book.php?id=<?= (int)$m['id'] ?>" class="overflow-hidden rounded-xl bg-white ring-1 ring-slate-200 hover:shadow-md">
                    <?= book_cover($m, 'h-40') ?>
                    <div class="p-3"><p class="line-clamp-1 text-sm font-semibold"><?= e($m['title']) ?></p><p class="line-clamp-1 text-xs text-slate-500"><?= e($m['author']) ?></p></div>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<?php if ($user && !$isOwner && $myBooks && $book['is_available']): ?>
<!-- Swap request modal -->
<div id="swapModal" class="modal fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4" role="dialog" aria-modal="true">
    <div class="w-full max-w-lg rounded-2xl bg-white p-6 shadow-xl">
        <div class="flex items-start justify-between">
            <div>
                <h2 class="font-serif text-xl font-bold">Request a swap</h2>
                <p class="text-sm text-slate-500">You'd receive <strong><?= e($book['title']) ?></strong>. What will you offer?</p>
            </div>
            <button type="button" data-modal-close class="text-slate-400 hover:text-slate-700" aria-label="Close">✕</button>
        </div>
        <form method="post" class="mt-5 space-y-4">
            <?= csrf_field() ?>
            <div class="max-h-60 space-y-2 overflow-y-auto pr-1">
                <?php foreach ($myBooks as $i => $mb): ?>
                    <label class="flex cursor-pointer items-center gap-3 rounded-xl p-3 ring-1 ring-slate-200 has-[:checked]:bg-indigo-50 has-[:checked]:ring-2 has-[:checked]:ring-indigo-500">
                        <input type="radio" name="offered_book_id" value="<?= (int)$mb['id'] ?>" class="text-indigo-600" <?= $i === 0 ? 'checked' : '' ?> required>
                        <span><span class="block text-sm font-medium"><?= e($mb['title']) ?></span><span class="block text-xs text-slate-500"><?= e($mb['author']) ?></span></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <label class="block">
                <span class="text-sm font-medium">Message to <?= e(explode(' ', $book['owner_name'])[0]) ?> <span class="text-slate-400">(optional)</span></span>
                <textarea name="message" rows="3" maxlength="500" data-counter="msgCount" class="mt-1 w-full rounded-lg border-slate-300 focus:border-indigo-500 focus:ring-indigo-500" placeholder="Hi! I'd love to swap…"></textarea>
                <span class="text-xs text-slate-400"><span id="msgCount">0</span>/500</span>
            </label>
            <div class="flex justify-end gap-2">
                <button type="button" data-modal-close class="rounded-lg px-4 py-2 font-medium text-slate-600 hover:bg-slate-100">Cancel</button>
                <button class="rounded-lg bg-indigo-600 px-5 py-2 font-semibold text-white hover:bg-indigo-700">Send request</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
