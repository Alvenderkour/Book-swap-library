<?php
require __DIR__ . '/config.php';
if (is_post()) {
    csrf_check();
    $_SESSION = [];
    session_regenerate_id(true);
    flash('info', 'You have been logged out.');
}
redirect('index.php');
