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
    // 图库已知图片数量时直接传入，省去每篇一次的数据库查询
    $countParam = $_GET['count'] ?? null;
    if ($countParam !== null && is_numeric($countParam)) {
        $count = min(500, max(0, (int)$countParam));
    } else {
        $stmt = db()->prepare('SELECT image FROM ds WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        $count = $row ? (int)$row['image'] : 0;
    }

    $images = list_diary_images($id, $count);
    $thumbWidth = (int)(app_config()['upload']['thumb_width'] ?? 320);
    $thumbs = [];
    foreach ($images as $path) {
        if (preg_match('/_(\d+)\.jpg$/', $path, $m)) {
            $thumbs[] = 'thumb.php?id=' . $id . '&n=' . (int)$m[1] . '&w=' . $thumbWidth;
        } else {
            $thumbs[] = $path;
        }
    }

    echo json_encode([
        'id'     => $id,
        'images' => $images,
        'thumbs' => $thumbs,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    app_log('读取图片列表失败：' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['id' => $id, 'images' => [], 'thumbs' => [], 'error' => '读取失败']);
}
