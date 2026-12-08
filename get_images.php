<?php
require_once __DIR__ . '/lib/app.php';
require_login_api(true);

header('Content-Type: application/json; charset=utf-8');

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid ID']);
    exit;
}

try {
    $stmt = db()->prepare('SELECT image FROM ds WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    $count = $row ? (int)$row['image'] : 0;
    echo json_encode([
        'id'     => $id,
        'images' => list_diary_images($id, $count),
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    app_log('读取图片列表失败：' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['id' => $id, 'images' => [], 'error' => '读取失败']);
}
