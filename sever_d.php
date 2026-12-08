<?php
require_once __DIR__ . '/lib/app.php';
require_login_api(false);
header('Content-Type: text/html; charset=utf-8');

$id = (int)($_GET['id'] ?? 0);
$row = get_diary($id);
if ($row === null) {
    echo '<p class="gary">未找到这篇日记。</p>';
    exit;
}

$parts = split_diary_date($row['date'] ?? '');
$content = sanitize_html($row['words'] ?? '');
$images = list_diary_images((int)$row['id'], (int)($row['image'] ?? 0));

echo '<div class="mdui-typo"><blockquote>';
echo '<p><i class="mdui-icon material-icons">date_range</i>&nbsp;&nbsp;' . h($parts['date'] . ' ' . $parts['weekday']) . '</p>';
echo '<p><i class="mdui-icon material-icons">access_time</i>&nbsp;&nbsp;' . h($parts['time']) . '</p>';
echo '<p><i class="mdui-icon material-icons">format_size</i>&nbsp;&nbsp;' . (int)($row['num'] ?? 0) . '字</p>';
echo '<p><i class="mdui-icon material-icons">star_border</i>&nbsp;&nbsp;' . h($row['sc'] ?? 0) . '</p>';
echo '</blockquote></div><br />';

foreach ($images as $imagePath) {
    echo '<img class="image" src="' . h($imagePath) . '" alt="日记图片" loading="lazy"><br /><br />';
}

echo $content;
