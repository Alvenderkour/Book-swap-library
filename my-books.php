<?php
require __DIR__ . '/config.php';
$user = require_login();
$uid = (int)$user['id'];
$pdo = db();

function find_my_book(PDO $pdo, int $bookId, int $uid): ?array
{
    $st = $pdo->prepare('SELECT * FROM books WHERE id = ? AND owner_id = ?');
    $st->execute([$bookId, $uid]);
    return $st->fetch() ?: null;
}

/** Number of pending/accepted swaps a book is part of. */
function active_swaps(PDO $pdo, int $bookId): int
{
    $st = $pdo->prepare("SELECT COUNT(*) FROM swap_requests
                         WHERE (requested_book_id = ? OR offered_book_id = ?) AND status IN ('pending','accepted')");
    $st->execute([$bookId, $bookId]);
    return (int)$st->fetchColumn();
}

$errors = [];
$form = ['title' => '', 'author' => '', 'genre' => 'Fiction', 'book_condition' => 'good', 'description' => '', 'cover_url' => ''];
$editing = null;

if (isset($_GET['edit'])) {
    $editing = find_my_book($pdo, (int)$_GET['edit'], $uid);
    if (!$editing) { flash('error', 'Book not found.'); redirect('my-books.php'); }
    $form = array_intersect_key($editing, $form);
}

if (is_post()) {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $bookId = (int)($_POST['book_id'] ?? 0);

    switch ($action) {
        case 'save':
            [$data, $errors] = validate_book($_POST);
            if ($errors) { $form = array_map(fn($v) => (string)$v, $data); break; }
            if ($bookId) {
                if (!find_my_book($pdo, $bookId, $uid)) { flash('error', 'Book not found.'); redirect('my-books.php'); }
                $st = $pdo->prepare('UPDATE books SET title=?, author=?, genre=?, book_condition=?, description=?, cover_url=? WHERE id=? AND owner_id=?');
                $st->execute([...array_values($data), $bookId, $uid]);
                flash('success', '“' . $data['title'] . '” updated.');
            } else {
                $st = $pdo->prepare('INSERT INTO books (owner_id, title, author, genre, book_condition, description, cover_url) VALUES (?,?,?,?,?,?,?)');
                $st->execute([$uid, ...array_values($data)]);
                flash('success', '“' . $data['title'] . '” is now listed for swapping.');
            }
            redirect('my-books.php');

        case 'toggle':
            $b = find_my_book($pdo, $bookId, $uid);
            if (!$b) { flash('error', 'Book not found.'); redirect('my-books.php'); }
            if ($b['is_available'] && active_swaps($pdo, $bookId)) {
                flash('error', 'This book is part of a pending or accepted swap. Resolve those requests first.');
            } else {
                $pdo->prepare('UPDATE books SET is_available = 1 - is_available WHERE id = ?')->execute([$bookId]);
                flash('success', $b['is_available'] ? 'Book hidden from browse.' : 'Book is listed again.');
            }
            redirect('my-books.php');

        case 'delete':
            $b = find_my_book($pdo, $bookId, $uid);
            if (!$b) { flash('error', 'Book not found.'); redirect('my-books.php'); }
            if (active_swaps($pdo, $bookId)) {
                flash('error', "Can't delete a book that's in a pending or accepted swap.");
            } else {
                $pdo->prepare('DELETE FROM books WHERE id = ? AND owner_id = ?')->execute([$bookId, $uid]);
                flash('success', '“' . $b['title'] . '” deleted.');
            }
            redirect('my-books.php');
    }
}

$st = $pdo->prepare("SELECT b.*,
        (SELECT COUNT(*) FROM swap_requests r WHERE r.requested_book_id = b.id AND r.status = 'pending') AS pending_requests,
        (SELECT COUNT(*) FROM swap_requests r WHERE (r.requested_book_id = b.id OR r.offered_book_id = b.id) AND r.status = 'accepted') AS in_accepted
    FROM books b WHERE b.owner_id = ? ORDER BY b.is_available DESC, b.created_at DESC");
$st->execute([$uid]);
$books = $st->fetchAll();

$pageTitle = 'My books';
require __DIR__ . '/includes/header.php';
$input = 'mt-1 block w-full rounded-lg border-slate-300 focus:border-indigo-500 focus:ring-indigo-500';
$err = fn(string $f) => isset($errors[$f]) ? '<span class="text-xs text-rose-600">' . e($errors[$f]) . '</span>' : '';
?>
<div class="grid gap-8 lg:grid-cols-3">
    <!-- Add / edit form -->
    <aside class="lg:col-span-1">
        <div class="sticky top-24 rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
            <h2 class="font-serif text-xl font-bold"><?= $editing ? 'Edit book' : 'List a book' ?></h2>
            <form method="post" class="mt-4 space-y-3">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="book_id" value="<?= $editing ? (int)$editing['id'] : 0 ?>">
                <label class="block"><span class="text-sm font-medium">Title *</span>
                    <input name="title" value="<?= e($form['title']) ?>" class="<?= $input ?>" required maxlength="200"><?= $err('title') ?></label>
                <label class="block"><span class="text-sm font-medium">Author *</span>
                    <input name="author" value="<?= e($form['author']) ?>" class="<?= $input ?>" required maxlength="150"><?= $err('author') ?></label>
                <div class="grid grid-cols-2 gap-3">
                    <label class="block"><span class="text-sm font-medium">Genre</span>
                        <select name="genre" class="<?= $input ?>">
                            <?php foreach (GENRES as $g): ?><option <?= $g === $form['genre'] ? 'selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?>
                        </select></label>
                    <label class="block"><span class="text-sm font-medium">Condition</span>
                        <select name="book_condition" class="<?= $input ?>">
                            <?php foreach (CONDITIONS as $k => $l): ?><option value="<?= $k ?>" <?= $k === $form['book_condition'] ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
                        </select></label>
                </div>
                <label class="block"><span class="text-sm font-medium">Description</span>
                    <textarea name="description" rows="3" maxlength="2000" class="<?= $input ?>" placeholder="Edition, notes, wear…"><?= e($form['description']) ?></textarea><?= $err('description') ?></label>
                <label class="block"><span class="text-sm font-medium">Cover image URL</span>
                    <input id="coverUrl" name="cover_url" type="url" value="<?= e($form['cover_url']) ?>" class="<?= $input ?>" placeholder="https://…"><?= $err('cover_url') ?></label>
                <img id="coverPreview" alt="" class="<?= $form['cover_url'] ? '' : 'hidden' ?> h-40 w-full rounded-lg object-cover" src="<?= e($form['cover_url']) ?>">
                <div class="flex gap-2 pt-2">
                    <button class="flex-1 rounded-lg bg-indigo-600 py-2.5 font-semibold text-white hover:bg-indigo-700"><?= $editing ? 'Save changes' : 'Add book' ?></button>
                    <?php if ($editing): ?><a href="my-books.php" class="rounded-lg px-4 py-2.5 font-medium text-slate-600 ring-1 ring-slate-300 hover:bg-slate-50">Cancel</a><?php endif; ?>
                </div>
            </form>
        </div>
    </aside>

    <!-- Book list -->
    <section class="lg:col-span-2">
        <div class="mb-4 flex items-end justify-between">
            <div>
                <h1 class="font-serif text-2xl font-bold">My books</h1>
                <p class="text-sm text-slate-500"><?= count($books) ?> book<?= count($books) === 1 ? '' : 's' ?> on your shelf</p>
            </div>
        </div>

        <?php if (!$books): ?>
            <div class="rounded-2xl border-2 border-dashed border-slate-200 bg-white p-12 text-center">
                <p class="text-4xl">📖</p>
                <p class="mt-2 font-medium">Your shelf is empty</p>
                <p class="text-sm text-slate-500">Add a book you're happy to swap using the form.</p>
            </div>
        <?php else: ?>
            <ul class="space-y-3">
                <?php foreach ($books as $b): ?>
                    <li class="flex gap-4 rounded-2xl bg-white p-3 shadow-sm ring-1 ring-slate-200 <?= $b['is_available'] ? '' : 'opacity-70' ?>">
                        <a href="book.php?id=<?= (int)$b['id'] ?>" class="w-20 shrink-0 overflow-hidden rounded-lg"><?= book_cover($b, 'h-28') ?></a>
                        <div class="flex min-w-0 flex-1 flex-col">
                            <div class="flex flex-wrap items-center gap-2">
                                <a href="book.php?id=<?= (int)$b['id'] ?>" class="truncate font-semibold hover:text-indigo-700"><?= e($b['title']) ?></a>
                                <?php if ($b['in_accepted']): ?>
                                    <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">Swap in progress</span>
                                <?php elseif ($b['is_available']): ?>
                                    <span class="rounded-full bg-sky-100 px-2 py-0.5 text-xs font-semibold text-sky-800">Listed</span>
                                <?php else: ?>
                                    <span class="rounded-full bg-slate-200 px-2 py-0.5 text-xs font-semibold text-slate-700">Hidden</span>
                                <?php endif; ?>
                                <?php if ($b['pending_requests']): ?>
                                    <a href="requests.php?tab=incoming" class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800"><?= (int)$b['pending_requests'] ?> request<?= $b['pending_requests'] > 1 ? 's' : '' ?></a>
                                <?php endif; ?>
                            </div>
                            <p class="text-sm text-slate-500"><?= e($b['author']) ?> · <?= e($b['genre']) ?> · <?= e(condition_label($b['book_condition'])) ?></p>
                            <div class="mt-auto flex flex-wrap gap-2 pt-2 text-sm">
                                <a href="my-books.php?edit=<?= (int)$b['id'] ?>" class="rounded-lg px-3 py-1 ring-1 ring-slate-300 hover:bg-slate-50">Edit</a>
                                <?php if (!$b['in_accepted']): ?>
                                    <form method="post"><?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle"><input type="hidden" name="book_id" value="<?= (int)$b['id'] ?>">
                                        <button class="rounded-lg px-3 py-1 ring-1 ring-slate-300 hover:bg-slate-50"><?= $b['is_available'] ? 'Hide' : 'Relist' ?></button>
                                    </form>
                                    <form method="post" data-confirm="Delete “<?= e($b['title']) ?>”? This can't be undone."><?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete"><input type="hidden" name="book_id" value="<?= (int)$b['id'] ?>">
                                        <button class="rounded-lg px-3 py-1 text-rose-600 ring-1 ring-rose-200 hover:bg-rose-50">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
