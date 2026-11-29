<?php
require __DIR__ . '/config.php';
$user = current_user();

// ---- Filters ----
$q         = trim($_GET['q'] ?? '');
$genre     = in_array($_GET['genre'] ?? '', GENRES, true) ? $_GET['genre'] : '';
$condition = array_key_exists($_GET['condition'] ?? '', CONDITIONS) ? $_GET['condition'] : '';
$sort      = in_array($_GET['sort'] ?? '', ['newest', 'title', 'author'], true) ? $_GET['sort'] : 'newest';
$hideMine  = $user && !empty($_GET['hide_mine']);
$page      = max(1, (int)($_GET['page'] ?? 1));
$perPage   = 12;

$where  = ['b.is_available = 1'];
$params = [];
if ($q !== '') {
    $where[] = '(b.title LIKE :q1 OR b.author LIKE :q2 OR b.description LIKE :q3)';
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $params += [':q1' => $like, ':q2' => $like, ':q3' => $like];
}
if ($genre !== '')     { $where[] = 'b.genre = :genre';              $params[':genre'] = $genre; }
if ($condition !== '') { $where[] = 'b.book_condition = :cond';      $params[':cond'] = $condition; }
if ($hideMine)         { $where[] = 'b.owner_id <> :me';             $params[':me'] = $user['id']; }

$whereSql = implode(' AND ', $where);
$orderSql = match ($sort) { 'title' => 'b.title ASC', 'author' => 'b.author ASC, b.title ASC', default => 'b.created_at DESC, b.id DESC' };

$st = db()->prepare("SELECT COUNT(*) FROM books b WHERE $whereSql");
$st->execute($params);
$total = (int)$st->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));
$page  = min($page, $pages);
$offset = ($page - 1) * $perPage;

$st = db()->prepare("SELECT b.*, u.name AS owner_name, u.city AS owner_city
                     FROM books b JOIN users u ON u.id = b.owner_id
                     WHERE $whereSql ORDER BY $orderSql LIMIT $perPage OFFSET $offset");
$st->execute($params);
$books = $st->fetchAll();

$stats = db()->query("SELECT (SELECT COUNT(*) FROM books WHERE is_available = 1) AS books,
                             (SELECT COUNT(*) FROM users) AS readers,
                             (SELECT COUNT(*) FROM swap_requests WHERE status = 'completed') AS swaps")->fetch();

function page_url(int $p): string
{
    return 'index.php?' . http_build_query(array_merge($_GET, ['page' => $p]));
}

$pageTitle = 'Browse books';
require __DIR__ . '/includes/header.php';
?>
<section class="mb-8 overflow-hidden rounded-3xl bg-gradient-to-br from-indigo-600 via-indigo-700 to-purple-700 px-6 py-10 text-white sm:px-10">
    <h1 class="font-serif text-3xl font-bold sm:text-4xl">Give a book. Get a book.</h1>
    <p class="mt-2 max-w-xl text-indigo-100">Swap the books you've finished for ones you haven't read yet — with readers near you.</p>
    <div class="mt-6 flex flex-wrap gap-6 text-sm">
        <div><span class="block text-2xl font-bold"><?= (int)$stats['books'] ?></span>books available</div>
        <div><span class="block text-2xl font-bold"><?= (int)$stats['readers'] ?></span>readers</div>
        <div><span class="block text-2xl font-bold"><?= (int)$stats['swaps'] ?></span>swaps completed</div>
    </div>
</section>

<form id="filterForm" method="get" class="mb-6 grid gap-3 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200 sm:grid-cols-12">
    <div class="relative sm:col-span-5">
        <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400">🔍</span>
        <input id="searchInput" type="search" name="q" value="<?= e($q) ?>" placeholder="Search title, author, description…"
               class="w-full rounded-lg border-slate-300 pl-9 focus:border-indigo-500 focus:ring-indigo-500" autocomplete="off">
    </div>
    <select name="genre" class="auto-submit rounded-lg border-slate-300 sm:col-span-2">
        <option value="">All genres</option>
        <?php foreach (GENRES as $g): ?><option <?= $g === $genre ? 'selected' : '' ?>><?= e($g) ?></option><?php endforeach; ?>
    </select>
    <select name="condition" class="auto-submit rounded-lg border-slate-300 sm:col-span-2">
        <option value="">Any condition</option>
        <?php foreach (CONDITIONS as $k => $label): ?><option value="<?= $k ?>" <?= $k === $condition ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?>
    </select>
    <select name="sort" class="auto-submit rounded-lg border-slate-300 sm:col-span-2">
        <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest</option>
        <option value="title"  <?= $sort === 'title'  ? 'selected' : '' ?>>Title A–Z</option>
        <option value="author" <?= $sort === 'author' ? 'selected' : '' ?>>Author A–Z</option>
    </select>
    <button class="rounded-lg bg-slate-900 px-4 py-2 font-medium text-white hover:bg-slate-700 sm:col-span-1">Go</button>
    <?php if ($user): ?>
        <label class="flex items-center gap-2 text-sm text-slate-600 sm:col-span-12">
            <input type="checkbox" name="hide_mine" value="1" class="auto-submit rounded text-indigo-600" <?= $hideMine ? 'checked' : '' ?>>
            Hide my own books
        </label>
    <?php endif; ?>
</form>

<div class="mb-4 flex items-center justify-between text-sm text-slate-500">
    <p><?= $total ?> book<?= $total === 1 ? '' : 's' ?> found<?= $q !== '' ? ' for “' . e($q) . '”' : '' ?></p>
    <?php if ($q || $genre || $condition || $hideMine): ?><a href="index.php" class="text-indigo-600 hover:underline">Clear filters</a><?php endif; ?>
</div>

<?php if (!$books): ?>
    <div class="rounded-2xl border-2 border-dashed border-slate-200 bg-white p-12 text-center">
        <p class="text-4xl">📭</p>
        <p class="mt-2 font-medium">No books match your search.</p>
        <p class="text-sm text-slate-500">Try different keywords, or <a class="text-indigo-600 hover:underline" href="my-books.php">list one of yours</a>.</p>
    </div>
<?php else: ?>
    <div class="grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-4">
        <?php foreach ($books as $b): $mine = $user && (int)$b['owner_id'] === (int)$user['id']; ?>
            <a href="book.php?id=<?= (int)$b['id'] ?>" class="group overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 transition hover:-translate-y-0.5 hover:shadow-md">
                <div class="relative">
                    <?= book_cover($b) ?>
                    <?php if ($mine): ?><span class="absolute left-2 top-2 rounded-full bg-white/90 px-2 py-0.5 text-xs font-semibold text-indigo-700">Yours</span><?php endif; ?>
                </div>
                <div class="p-4">
                    <h3 class="line-clamp-1 font-semibold group-hover:text-indigo-700"><?= e($b['title']) ?></h3>
                    <p class="line-clamp-1 text-sm text-slate-500"><?= e($b['author']) ?></p>
                    <div class="mt-3 flex flex-wrap gap-1.5 text-xs">
                        <span class="rounded-full bg-slate-100 px-2 py-0.5"><?= e($b['genre']) ?></span>
                        <span class="rounded-full bg-slate-100 px-2 py-0.5"><?= e(condition_label($b['book_condition'])) ?></span>
                    </div>
                    <p class="mt-3 text-xs text-slate-400">by <?= e($b['owner_name']) ?><?= $b['owner_city'] ? ' · ' . e($b['owner_city']) : '' ?></p>
                </div>
            </a>
        <?php endforeach; ?>
    </div>

    <?php if ($pages > 1): ?>
        <nav class="mt-8 flex justify-center gap-1">
            <?php for ($p = 1; $p <= $pages; $p++): ?>
                <a href="<?= e(page_url($p)) ?>" class="rounded-lg px-3 py-1.5 text-sm <?= $p === $page ? 'bg-indigo-600 text-white' : 'bg-white ring-1 ring-slate-200 hover:bg-slate-50' ?>"><?= $p ?></a>
            <?php endfor; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
