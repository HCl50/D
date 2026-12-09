<?php
require_once __DIR__ . '/lib/app.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('prompt.php');
}
csrf_check();

$prompt = isset($_POST['prompt']) ? (string)$_POST['prompt'] : '';
$action = (string)($_POST['action'] ?? 'save');
$path = __DIR__ . '/system_prompt.txt';

if ($action === 'reset') {
    if (is_file($path) && !@unlink($path)) {
        app_log('恢复默认提示词失败');
        redirect('prompt.php?w=2');
    }
    redirect('prompt.php?w=3');
}

$current = load_system_prompt();

if ($prompt === '' || $prompt === $current) {
    redirect('prompt.php?w=2');
}

$tmp = $path . '.tmp';
if (@file_put_contents($tmp, $prompt) === false || !@rename($tmp, $path)) {
    @unlink($tmp);
    app_log('提示词写入失败');
    redirect('prompt.php?w=2');
}

redirect('prompt.php?w=1');
