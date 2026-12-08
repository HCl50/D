<?php
require_once __DIR__ . '/lib/app.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('prompt.php');
}
csrf_check();

$prompt = isset($_POST['prompt']) ? (string)$_POST['prompt'] : '';
$path = __DIR__ . '/system_prompt.txt';
$current = is_file($path) ? (string)file_get_contents($path) : '';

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
