<?php
require_once __DIR__ . '/lib/app.php';
require_login();
csrf_check();

$id = (int)($_GET['id'] ?? ($_POST['id'] ?? 0));
if ($id <= 0) {
    redirect('index.php');
}

try {
    $stmt = db()->prepare("UPDATE ds SET hid = 'hid' WHERE id = ?");
    $stmt->execute([$id]);
    clear_stats_cache();
} catch (Throwable $e) {
    app_log('隐藏日记失败：' . $e->getMessage());
}

redirect('index.php');
