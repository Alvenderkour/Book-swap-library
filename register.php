<?php
require __DIR__ . '/config.php';
if (current_user()) redirect('index.php');

$errors = [];
$old = ['name' => '', 'email' => '', 'city' => ''];

if (is_post()) {
    csrf_check();
    $old = [
        'name'  => trim($_POST['name'] ?? ''),
        'email' => strtolower(trim($_POST['email'] ?? '')),
        'city'  => trim($_POST['city'] ?? ''),
    ];
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['password_confirm'] ?? '';

    if ($old['name'] === '' || mb_strlen($old['name']) > 100) $errors['name'] = 'Please enter your name.';
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL))      $errors['email'] = 'Please enter a valid email.';
    if (strlen($password) < 8)                                   $errors['password'] = 'Password must be at least 8 characters.';
    if ($password !== $confirm)                                  $errors['password_confirm'] = 'Passwords do not match.';

    if (!$errors) {
        $st = db()->prepare('SELECT 1 FROM users WHERE email = ?');
        $st->execute([$old['email']]);
        if ($st->fetch()) $errors['email'] = 'An account with this email already exists.';
    }

    if (!$errors) {
        $st = db()->prepare('INSERT INTO users (name, email, password_hash, city) VALUES (?, ?, ?, ?)');
        $st->execute([$old['name'], $old['email'], password_hash($password, PASSWORD_DEFAULT), $old['city'] ?: null]);
        login_user((int)db()->lastInsertId());
        flash('success', 'Welcome aboard! Add your first book to start swapping.');
        redirect('my-books.php');
    }
}

$pageTitle = 'Create account';
require __DIR__ . '/includes/header.php';
$input = 'mt-1 block w-full rounded-lg border-slate-300 focus:border-indigo-500 focus:ring-indigo-500';
?>
<div class="mx-auto max-w-md">
    <div class="rounded-2xl bg-white p-8 shadow-sm ring-1 ring-slate-200">
        <h1 class="font-serif text-2xl font-bold">Create your account</h1>
        <p class="mt-1 text-sm text-slate-500">List your books and start swapping with other readers.</p>

        <form method="post" class="mt-6 space-y-4" novalidate>
            <?= csrf_field() ?>
            <?php foreach ([['name','Full name','text'],['email','Email','email'],['city','City (optional)','text']] as [$f,$label,$type]): ?>
                <label class="block">
                    <span class="text-sm font-medium"><?= $label ?></span>
                    <input type="<?= $type ?>" name="<?= $f ?>" value="<?= e($old[$f]) ?>" class="<?= $input ?>" <?= $f !== 'city' ? 'required' : '' ?>>
                    <?php if (isset($errors[$f])): ?><span class="text-xs text-rose-600"><?= e($errors[$f]) ?></span><?php endif; ?>
                </label>
            <?php endforeach; ?>
            <label class="block">
                <span class="text-sm font-medium">Password</span>
                <input type="password" name="password" minlength="8" class="<?= $input ?>" required>
                <?php if (isset($errors['password'])): ?><span class="text-xs text-rose-600"><?= e($errors['password']) ?></span><?php endif; ?>
            </label>
            <label class="block">
                <span class="text-sm font-medium">Confirm password</span>
                <input type="password" name="password_confirm" class="<?= $input ?>" required>
                <?php if (isset($errors['password_confirm'])): ?><span class="text-xs text-rose-600"><?= e($errors['password_confirm']) ?></span><?php endif; ?>
            </label>
            <button class="w-full rounded-lg bg-indigo-600 py-2.5 font-semibold text-white hover:bg-indigo-700">Create account</button>
        </form>
        <p class="mt-6 text-center text-sm text-slate-500">Already a member? <a href="login.php" class="font-medium text-indigo-600 hover:underline">Log in</a></p>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
