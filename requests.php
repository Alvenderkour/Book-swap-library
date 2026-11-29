<?php
require __DIR__ . '/config.php';
$user = require_login();
$uid = (int)$user['id'];
$pdo = db();

$tab = ($_GET['tab'] ?? 'incoming') === 'outgoing' ? 'outgoing' : 'incoming';
$statusFilter = array_key_exists($_GET['status'] ?? '', STATUS_STYLES) ? $_GET['status'] : '';

// ---------------- Actions ----------------
if (is_post()) {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $rid = (int)($_POST['request_id'] ?? 0);
    $back = 'requests.php?tab=' . (($_POST['tab'] ?? '') === 'outgoing' ? 'outgoing' : 'incoming');

    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT * FROM swap_requests WHERE id = ? FOR UPDATE');
        $st->execute([$rid]);
        $r = $st->fetch();

        $isOwner = $r && (int)$r['owner_id'] === $uid;
        $isRequester = $r && (int)$r['requester_id'] === $uid;
        $ok = false;
        $msg = 'That action is not allowed.';

        if ($r && $action === 'accept' && $isOwner && $r['status'] === 'pending') {
            // Lock both books and make sure they're still available and still owned by the right people.
            $st = $pdo->prepare('SELECT id, owner_id, is_available FROM books WHERE id IN (?, ?) FOR UPDATE');
            $st->execute([$r['requested_book_id'], $r['offered_book_id']]);
            $books = array_column($st->fetchAll(), null, 'id');
            $req = $books[$r['requested_book_id']] ?? null;
            $off = $books[$r['offered_book_id']] ?? null;

            if (!$req || !$off || !$req['is_available'] || !$off['is_available']
                || (int)$req['owner_id'] !== (int)$r['owner_id'] || (int)$off['owner_id'] !== (int)$r['requester_id']) {
                $pdo->prepare("UPDATE swap_requests SET status='declined', status_note='One of the books is no longer available', responded_at=NOW() WHERE id=?")
                    ->execute([$rid]);
                $ok = true;
                $msg = 'One of the books is no longer available, so this request was closed.';
            } else {
                $pdo->prepare("UPDATE swap_requests SET status='accepted', responded_at=NOW() WHERE id=?")->execute([$rid]);
                // Take both books off the market.
                $pdo->prepare('UPDATE books SET is_available = 0 WHERE id IN (?, ?)')->execute([$r['requested_book_id'], $r['offered_book_id']]);
                // Auto-decline every other pending request that involves either book.
                $pdo->prepare("UPDATE swap_requests SET status='declined', status_note='Book was swapped with someone else', responded_at=NOW()
                               WHERE id <> ? AND status='pending'
                                 AND (requested_book_id IN (?, ?) OR offered_book_id IN (?, ?))")
                    ->execute([$rid, $r['requested_book_id'], $r['offered_book_id'], $r['requested_book_id'], $r['offered_book_id']]);
                $ok = true;
                $msg = 'Swap accepted! Arrange the hand-over, then mark it completed.';
            }
        } elseif ($r && $action === 'decline' && $isOwner && $r['status'] === 'pending') {
            $note = mb_substr(trim($_POST['note'] ?? ''), 0, 255) ?: null;
            $pdo->prepare("UPDATE swap_requests SET status='declined', status_note=?, responded_at=NOW() WHERE id=?")->execute([$note, $rid]);
            $ok = true; $msg = 'Request declined.';
        } elseif ($r && $action === 'cancel' && $isRequester && $r['status'] === 'pending') {
            $pdo->prepare("UPDATE swap_requests SET status='cancelled', responded_at=NOW() WHERE id=?")->execute([$rid]);
            $ok = true; $msg = 'Request cancelled.';
        } elseif ($r && $action === 'cancel_accepted' && ($isOwner || $isRequester) && $r['status'] === 'accepted') {
            // Called off after acceptance: put both books back on the shelf.
            $pdo->prepare("UPDATE swap_requests SET status='cancelled', status_note=? WHERE id=?")
                ->execute(['Called off by ' . $user['name'] . ' after acceptance', $rid]);
            $pdo->prepare('UPDATE books SET is_available = 1 WHERE id IN (?, ?)')->execute([$r['requested_book_id'], $r['offered_book_id']]);
            $ok = true; $msg = 'Swap called off. Both books are listed again.';
        } elseif ($r && $action === 'complete' && ($isOwner || $isRequester) && $r['status'] === 'accepted') {
            // Books change hands: transfer ownership. They stay hidden until the new owner relists them.
            $pdo->prepare('UPDATE books SET owner_id = ?, is_available = 0 WHERE id = ?')->execute([$r['requester_id'], $r['requested_book_id']]);
            $pdo->prepare('UPDATE books SET owner_id = ?, is_available = 0 WHERE id = ?')->execute([$r['owner_id'], $r['offered_book_id']]);
            $pdo->prepare("UPDATE swap_requests SET status='completed', completed_at=NOW() WHERE id=?")->execute([$rid]);
            $ok = true; $msg = 'Swap completed! Your new book is on your shelf — relist it whenever you like.';
        }

        $ok ? $pdo->commit() : $pdo->rollBack();
        flash($ok ? 'success' : 'error', $msg);
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $ex;
    }
    redirect($back);
}

// ---------------- Query ----------------
$col = $tab === 'incoming' ? 'r.owner_id' : 'r.requester_id';
$sql = "SELECT r.*,
            rb.title AS req_title, rb.author AS req_author, rb.cover_url AS req_cover, rb.book_condition AS req_cond,
            ob.title AS off_title, ob.author AS off_author, ob.cover_url AS off_cover, ob.book_condition AS off_cond,
            ru.name AS requester_name, ru.email AS requester_email, ru.city AS requester_city,
            ou.name AS owner_name, ou.email AS owner_email, ou.city AS owner_city
        FROM swap_requests r
        JOIN books rb ON rb.id = r.requested_book_id
        JOIN books ob ON ob.id = r.offered_book_id
        JOIN users ru ON ru.id = r.requester_id
        JOIN users ou ON ou.id = r.owner_id
        WHERE $col = ?" . ($statusFilter ? ' AND r.status = ?' : '') . "
        ORDER BY FIELD(r.status,'pending','accepted','completed','declined','cancelled'), r.updated_at DESC";
$st = $pdo->prepare($sql);
$st->execute($statusFilter ? [$uid, $statusFilter] : [$uid]);
$requests = $st->fetchAll();

$st = $pdo->prepare("SELECT
        SUM(owner_id = :u1 AND status = 'pending') AS incoming_pending,
        SUM(requester_id = :u2 AND status = 'pending') AS outgoing_pending
    FROM swap_requests WHERE owner_id = :u3 OR requester_id = :u4");
$st->execute([':u1' => $uid, ':u2' => $uid, ':u3' => $uid, ':u4' => $uid]);
$counts = $st->fetch();

/** Progress steps for the status tracker. */
function tracker(array $r): string
{
    $failed = in_array($r['status'], ['declined', 'cancelled'], true);
    $steps = [
        ['Requested', $r['created_at'], true],
        [$failed ? ucfirst($r['status']) : 'Accepted', $r['responded_at'], $r['status'] !== 'pending'],
        ['Completed', $r['completed_at'], $r['status'] === 'completed'],
    ];
    if ($failed) array_pop($steps);
    $html = '<ol class="flex items-center gap-2 text-xs">';
    foreach ($steps as $i => [$label, $at, $done]) {
        $dot = !$done ? 'bg-slate-200 text-slate-400' : ($failed && $i === 1 ? 'bg-rose-500 text-white' : 'bg-indigo-600 text-white');
        $html .= '<li class="flex items-center gap-2">'
               . ($i ? '<span class="h-px w-6 ' . ($done ? ($failed ? 'bg-rose-300' : 'bg-indigo-300') : 'bg-slate-200') . '"></span>' : '')
               . '<span class="grid h-5 w-5 place-items-center rounded-full text-[10px] font-bold ' . $dot . '">' . ($done ? ($failed && $i === 1 ? '✕' : '✓') : $i + 1) . '</span>'
               . '<span class="' . ($done ? 'font-medium text-slate-700' : 'text-slate-400') . '">' . e($label)
               . ($done && $at ? ' <span class="text-slate-400 font-normal">· ' . e(time_ago($at)) . '</span>' : '') . '</span></li>';
    }
    return $html . '</ol>';
}

$pageTitle = 'Swap requests';
require __DIR__ . '/includes/header.php';
$tabCls = fn($t) => $tab === $t ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-800';
?>
<div class="mb-6 flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="font-serif text-2xl font-bold">Swap requests</h1>
        <p class="text-sm text-slate-500">Respond to readers who want your books and track the swaps you've asked for.</p>
    </div>
    <form method="get" class="flex items-center gap-2">
        <input type="hidden" name="tab" value="<?= $tab ?>">
        <select name="status" class="auto-submit rounded-lg border-slate-300 text-sm">
            <option value="">All statuses</option>
            <?php foreach (array_keys(STATUS_STYLES) as $s): ?><option value="<?= $s ?>" <?= $s === $statusFilter ? 'selected' : '' ?>><?= ucfirst($s) ?></option><?php endforeach; ?>
        </select>
    </form>
</div>

<div class="mb-6 inline-flex rounded-xl bg-slate-200/70 p-1 text-sm font-medium">
    <a href="?tab=incoming" class="rounded-lg px-4 py-2 <?= $tabCls('incoming') ?>">Incoming
        <?php if ($counts['incoming_pending']): ?><span class="ml-1 rounded-full bg-rose-500 px-1.5 text-[10px] text-white"><?= (int)$counts['incoming_pending'] ?></span><?php endif; ?></a>
    <a href="?tab=outgoing" class="rounded-lg px-4 py-2 <?= $tabCls('outgoing') ?>">Sent
        <?php if ($counts['outgoing_pending']): ?><span class="ml-1 rounded-full bg-amber-500 px-1.5 text-[10px] text-white"><?= (int)$counts['outgoing_pending'] ?></span><?php endif; ?></a>
</div>

<?php if (!$requests): ?>
    <div class="rounded-2xl border-2 border-dashed border-slate-200 bg-white p-12 text-center">
        <p class="text-4xl"><?= $tab === 'incoming' ? '📬' : '✉️' ?></p>
        <p class="mt-2 font-medium"><?= $tab === 'incoming' ? 'No requests for your books yet' : "You haven't requested any swaps yet" ?></p>
        <p class="text-sm text-slate-500"><?= $tab === 'incoming' ? 'List more books to get noticed.' : '<a href="index.php" class="text-indigo-600 hover:underline">Browse books</a> to find your next read.' ?></p>
    </div>
<?php else: ?>
    <div class="space-y-4">
        <?php foreach ($requests as $r):
            $incoming = $tab === 'incoming';
            $other = $incoming ? $r['requester_name'] : $r['owner_name'];
            $otherEmail = $incoming ? $r['requester_email'] : $r['owner_email'];
            // From *my* point of view: what I give / what I get.
            $give = $incoming ? ['t' => $r['req_title'], 'a' => $r['req_author'], 'c' => $r['req_cover'], 'id' => $r['requested_book_id']]
                              : ['t' => $r['off_title'], 'a' => $r['off_author'], 'c' => $r['off_cover'], 'id' => $r['offered_book_id']];
            $get  = $incoming ? ['t' => $r['off_title'], 'a' => $r['off_author'], 'c' => $r['off_cover'], 'id' => $r['offered_book_id']]
                              : ['t' => $r['req_title'], 'a' => $r['req_author'], 'c' => $r['req_cover'], 'id' => $r['requested_book_id']];
        ?>
            <article class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                <header class="flex flex-wrap items-center justify-between gap-2">
                    <p class="text-sm">
                        <?php if ($incoming): ?><strong><?= e($other) ?></strong> wants to swap with you
                        <?php else: ?>You asked <strong><?= e($other) ?></strong> for a swap<?php endif; ?>
                        <span class="text-slate-400">· <?= time_ago($r['created_at']) ?></span>
                    </p>
                    <?= status_badge($r['status']) ?>
                </header>

                <div class="mt-4 grid items-center gap-3 sm:grid-cols-[1fr_auto_1fr]">
                    <?php foreach ([['You give', $give], null, ['You get', $get]] as $side):
                        if ($side === null): ?>
                            <div class="text-center text-2xl text-indigo-500">⇄</div>
                        <?php continue; endif; [$label, $bk] = $side; ?>
                        <a href="book.php?id=<?= (int)$bk['id'] ?>" class="flex items-center gap-3 rounded-xl bg-slate-50 p-3 hover:bg-slate-100">
                            <div class="w-12 shrink-0 overflow-hidden rounded"><?= book_cover(['title' => $bk['t'], 'author' => $bk['a'], 'cover_url' => $bk['c']], 'h-16') ?></div>
                            <div class="min-w-0"><p class="text-[11px] font-semibold uppercase tracking-wide text-slate-400"><?= $label ?></p>
                                <p class="truncate text-sm font-semibold"><?= e($bk['t']) ?></p><p class="truncate text-xs text-slate-500"><?= e($bk['a']) ?></p></div>
                        </a>
                    <?php endforeach; ?>
                </div>

                <?php if ($r['message']): ?>
                    <blockquote class="mt-4 border-l-4 border-indigo-200 pl-3 text-sm italic text-slate-600">“<?= e($r['message']) ?>”</blockquote>
                <?php endif; ?>
                <?php if ($r['status_note']): ?>
                    <p class="mt-3 text-xs text-slate-500">Note: <?= e($r['status_note']) ?></p>
                <?php endif; ?>

                <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-4">
                    <?= tracker($r) ?>

                    <div class="flex flex-wrap gap-2 text-sm">
                        <?php $hidden = csrf_field() . '<input type="hidden" name="request_id" value="' . (int)$r['id'] . '"><input type="hidden" name="tab" value="' . $tab . '">'; ?>
                        <?php if ($r['status'] === 'pending' && $incoming): ?>
                            <form method="post"><?= $hidden ?><input type="hidden" name="action" value="accept">
                                <button class="rounded-lg bg-emerald-600 px-4 py-1.5 font-semibold text-white hover:bg-emerald-700">Accept</button></form>
                            <form method="post" data-prompt="Optional: tell <?= e($other) ?> why (leave blank to skip)" data-prompt-field="note"><?= $hidden ?>
                                <input type="hidden" name="action" value="decline"><input type="hidden" name="note" value="">
                                <button class="rounded-lg px-4 py-1.5 font-semibold text-rose-600 ring-1 ring-rose-200 hover:bg-rose-50">Decline</button></form>
                        <?php elseif ($r['status'] === 'pending'): ?>
                            <form method="post" data-confirm="Cancel this swap request?"><?= $hidden ?><input type="hidden" name="action" value="cancel">
                                <button class="rounded-lg px-4 py-1.5 font-medium text-slate-600 ring-1 ring-slate-300 hover:bg-slate-50">Cancel request</button></form>
                        <?php elseif ($r['status'] === 'accepted'): ?>
                            <a href="mailto:<?= e($otherEmail) ?>?subject=<?= rawurlencode('Book swap: ' . $r['req_title']) ?>" class="rounded-lg px-4 py-1.5 font-medium text-indigo-700 ring-1 ring-indigo-200 hover:bg-indigo-50">✉ Contact <?= e(explode(' ', $other)[0]) ?></a>
                            <form method="post" data-confirm="Confirm you've exchanged the books? Ownership will transfer."><?= $hidden ?><input type="hidden" name="action" value="complete">
                                <button class="rounded-lg bg-indigo-600 px-4 py-1.5 font-semibold text-white hover:bg-indigo-700">Mark completed</button></form>
                            <form method="post" data-confirm="Call off this swap? Both books will be relisted."><?= $hidden ?><input type="hidden" name="action" value="cancel_accepted">
                                <button class="rounded-lg px-4 py-1.5 font-medium text-slate-500 hover:bg-slate-100">Call off</button></form>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
