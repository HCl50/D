<?php
require_once __DIR__ . '/lib/app.php';
start_session();

if (!is_installed()) {
    redirect('install.php');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('login.php');
}

$password = isset($_POST['password']) ? (string)$_POST['password'] : '';
$hash = (string)app_config()['auth']['password_hash'];

if ($password === '' || !hash_equals($hash, md5($password))) {
    // 轻微延时，降低暴力尝试速度
    usleep(300000);
    redirect('login.php?w=1');
}

session_regenerate_id(true);
$_SESSION['password'] = $hash;
$_SESSION['csrf'] = bin2hex(random_bytes(16));

redirect('index.php');
