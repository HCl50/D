<?php
require_once __DIR__ . '/lib/app.php';
require_login();
csrf_check();

$id = (int)($_GET['id'] ?? ($_POST['id'] ?? 0));
if ($id <= 0) {
    redirect('index.php');
}

try {
    $pdo = db();
    $pdo->beginTransaction();

    $delete = $pdo->prepare('DELETE FROM ai WHERE id = ?');
    $delete->execute([$id]);

    $reset = $pdo->prepare('UPDATE ds SET ai = 0 WHERE id = ?');
    $reset->execute([$id]);

    $pdo->commit();
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    app_log('重置分析失败：' . $e->getMessage());
}

redirect('ai.php?id=' . $id);
