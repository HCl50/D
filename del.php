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

    $stmt = $pdo->prepare('SELECT * FROM ds WHERE id = ? FOR UPDATE');
    $stmt->execute([$id]);
    $row = $stmt->fetch();

    if ($row) {
        // 移入回收站，保留原始内容
        $insert = $pdo->prepare('INSERT INTO del (id, date, words, sc, hid) VALUES (?, ?, ?, ?, ?)');
        $insert->execute([
            $row['id'],
            $row['date'],
            $row['words'],
            $row['sc'],
            $row['hid'] ?? null,
        ]);

        $delete = $pdo->prepare('DELETE FROM ds WHERE id = ?');
        $delete->execute([$id]);
    }

    $pdo->commit();
    clear_stats_cache();
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    app_log('删除日记失败：' . $e->getMessage());
}

redirect('index.php');
