<?php
/**
 * 图库缩略图。
 * 按需生成并缓存到 upload/thumbs/，避免图库直接加载原图。
 */
require_once __DIR__ . '/lib/app.php';

// 允许浏览器缓存缩略图（会话默认会发送 no-cache 头）
if (session_status() !== PHP_SESSION_ACTIVE) {
    @session_cache_limiter('');
}

$config = app_config()['upload'];
$defaultWidth = (int)($config['thumb_width'] ?? 320);

$id = (int)($_GET['id'] ?? 0);
$n  = (int)($_GET['n'] ?? 0);
$w  = (int)($_GET['w'] ?? $defaultWidth);
$w  = max(80, min(480, $w));

function serve_jpeg(string $path, bool $cacheable): void
{
    if (!is_file($path)) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: image/jpeg');
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . (string)filesize($path));
    header($cacheable
        ? 'Cache-Control: private, max-age=604800, immutable'
        : 'Cache-Control: private, max-age=3600');
    readfile($path);
    exit;
}

if (!is_logged_in() || $id <= 0 || $n <= 0) {
    http_response_code(403);
    exit;
}

$source = $config['dir'] . '/' . $id . '_' . $n . '.jpg';
if (!is_file($source)) {
    http_response_code(404);
    exit;
}

$thumbDir = $config['dir'] . '/thumbs';
if (!is_dir($thumbDir)) {
    @mkdir($thumbDir, 0755, true);
}

$thumb = $thumbDir . '/' . $id . '_' . $n . '_' . $w . '.jpg';
if (is_file($thumb) && filemtime($thumb) >= filemtime($source)) {
    serve_jpeg($thumb, true);
}

$info = @getimagesize($source);
if ($info === false || $info[0] <= 0 || $info[1] <= 0) {
    serve_jpeg($source, false);
}
if ($info[0] <= $w) {
    serve_jpeg($source, false);
}

$image = @imagecreatefromjpeg($source);
if (!$image) {
    serve_jpeg($source, false);
}

$srcWidth  = imagesx($image);
$srcHeight = imagesy($image);
$newWidth  = $w;
$newHeight = max(1, (int)round($srcHeight * $newWidth / $srcWidth));

$canvas = imagecreatetruecolor($newWidth, $newHeight);
if (!$canvas) {
    serve_jpeg($source, false);
}
imagecopyresampled($canvas, $image, 0, 0, 0, 0, $newWidth, $newHeight, $srcWidth, $srcHeight);

$ok = @imagejpeg($canvas, $thumb, 78);
if (PHP_VERSION_ID < 80000) {
    imagedestroy($canvas);
    imagedestroy($image);
}

if (!$ok || !is_file($thumb)) {
    serve_jpeg($source, false);
}

serve_jpeg($thumb, true);
