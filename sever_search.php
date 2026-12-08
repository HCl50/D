<?php
require_once __DIR__ . '/lib/app.php';
require_login_api(false);

$q = trim((string)($_GET['words'] ?? ''));
header('Content-Type: text/html; charset=utf-8');

if ($q === '') {
    echo '<div class="search-hint">输入关键词，找回那些被时间藏起来的片段。</div>';
    exit;
}

try {
    echo render_search_results($q);
} catch (Throwable $e) {
    app_log('搜索失败：' . $e->getMessage());
    http_response_code(500);
    echo '<div class="search-hint">搜索出错了，请稍后再试。</div>';
}
