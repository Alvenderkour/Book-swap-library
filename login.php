<?php
require __DIR__ . '/config.php';
if (current_user()) redirect('index.php');

$error = null;
$email = '';
$next = safe_next($_GET['next'] ?? $_POST['next'] ?? null);

if (is_post()) {
    csrf_check();
    $email = strtolower(trim($_POST['email'] ?? ''));
    $st = db()->prepare('SELECT id, name, password_hash FROM users WHERE email = ?');
    $st->execute([$email]);
    $row = $st->fetch();

    if ($row && password_verify($_POST['password'] ?? '', $row['password_hash'])) {
        login_user((int)$row['id']);
        flash('success', 'Welcome back, ' . explode(' ', $row['name'])[0] . '!');
        redirect($next);
    }
    $error = 'Incorrect email or password.';
}

$pageTitle = 'Log in';
require __DIR__ . '/includes/header.php';
$input = 'mt-1 block w-full rounded-lg border-slate-300 focus:border-indigo-500 focus:ring-indigo-500';
?>
<div class="mx-auto max-w-md">
    <div class="rounded-2xl bg-white p-8 shadow-sm ring-1 ring-slate-200">
        <h1 class="font-serif text-2xl font-bold">Welcome back</h1>
        <p class="mt-1 text-sm text-slate-500">Log in to manage your books and swap requests.</p>

        <?php if ($error): ?>
            <div class="mt-4 rounded-lg bg-rose-50 px-4 py-2 text-sm text-rose-700"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" class="mt-6 space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="next" value="<?= e($next) ?>">
            <label class="block">
                <span class="text-sm font-medium">Email</span>
                <input type="email" name="email" value="<?= e($email) ?>" class="<?= $input ?>" required autofocus>
            </label>
            <label class="block">
                <span class="text-sm font-medium">Password</span>
                <input type="password" name="password" class="<?= $input ?>" required>
            </label>
            <button class="w-full rounded-lg bg-indigo-600 py-2.5 font-semibold text-white hover:bg-indigo-700">Log in</button>
        </form>

        <div class="mt-6 rounded-lg bg-slate-50 p-3 text-xs text-slate-500">
            <strong>Demo accounts</strong> (password <code>password123</code>):
            ayesha@example.com · bilal@example.com · sara@example.com
        </div>
        <p class="mt-6 text-center text-sm text-slate-500">New here? <a href="register.php" class="font-medium text-indigo-600 hover:underline">Create an account</a></p>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
