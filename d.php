<?php
require_once __DIR__ . '/lib/app.php';
require_login();

$id = (int)($_GET['id'] ?? 0);
$row = get_diary($id);
$search = (string)($_GET['search'] ?? '');
$from = (string)($_GET['from'] ?? '');

if ($row === null) {
    page_open('未找到 · D');
    ?>
    <div class="toolbar mdui-toolbar mdui-appbar-fixed" style="height:65px;">
        <a href="index.php" class="mdui-btn mdui-btn-icon" aria-label="返回">
            <i class="mdui-icon material-icons">chevron_left</i>
        </a>
        <h2>D</h2>
    </div>
    <div class="mdui-container">
        <br /><br />
        <div class="error">这篇日记不存在，可能已被删除。</div>
    </div>
    <?php
    page_close();
    exit;
}

$d = split_diary_date($row['date'] ?? '');
$tag = (int)($row['tag'] ?? 0);

$backHref = 'index.php';
if ($search !== '') {
    $backHref = 'search.php?words=' . rawurlencode($search);
} elseif ($from === 'images') {
    $backHref = 'images.php';
} elseif ($from === 'calendar') {
    $backHref = 'calendar.php';
}

$options = [
    0 => '无',
    1 => '喜悦/幸福',
    2 => '悲伤/忧郁',
    3 => '愤怒/激动',
    4 => '矛盾/起伏',
    5 => '平静/中性',
];

$content = sanitize_html($row['words'] ?? '');
$content = process_single_line_breaks($content);
if ($search !== '') {
    $content = str_replace($search, '<b class="bk">' . h($search) . '</b>', $content);
}

$images = list_diary_images((int)$row['id'], (int)($row['image'] ?? 0));

$extraHead = <<<'HTML'
<style>
    .title-marker::after {
        content: "";
        display: inline-block;
        width: 12px;
        height: 12px;
        border-radius: 50%;
        margin-left: 10px;
        margin-bottom: 3px;
        vertical-align: middle;
    }
    .content { padding-top: 4px; }
    .content img { max-width: 100%; }
    .meta-block blockquote { margin: 0; }
    .meta-block p { margin: 6px 0; }
    .diary-images img { margin-bottom: 16px; }
    .diary-images img:last-child { margin-bottom: 0; }
</style>
HTML;

page_open($d['date'] . ' · D', $extraHead);
?>
<div class="toolbar mdui-toolbar mdui-appbar-fixed" style="height:65px;">
  <a href="<?= h($backHref) ?>" class="mdui-btn mdui-btn-icon" aria-label="返回">
    <i class="mdui-icon material-icons">chevron_left</i>
  </a>
  <h2<?= $tag !== 0 ? ' class="title-marker" data-color="' . $tag . '"' : '' ?>><?= h($d['date']) ?></h2>
</div>

<div class="mdui-container">
    <br /><br />
    <div class="tools mdui-center mdui-row" style="padding-bottom:17px">
        <br />
        <div class="mdui-col-xs-4" align="center">
            <div class="mdui-typo" data-href="w.php?i=<?= (int)$row['id'] ?>">
                <button class="mdui-btn mdui-btn-icon mdui-color-theme-accent mdui-ripple" aria-label="编辑">
                    <i class="mdui-icon material-icons">edit</i>
                </button>
            </div>
        </div>
        <div class="mdui-col-xs-4" align="center">
            <div class="mdui-typo" data-href="ai.php?id=<?= (int)$row['id'] ?>">
                <button class="mdui-btn mdui-btn-icon mdui-color-theme-accent mdui-ripple" aria-label="AI 分析">
                    <i class="mdui-icon material-icons">free_breakfast</i>
                </button>
            </div>
        </div>
        <div class="mdui-col-xs-4" align="center">
            <div class="mdui-typo" data-href="chat.php?id=<?= (int)$row['id'] ?>">
                <button class="mdui-btn mdui-btn-icon mdui-color-theme-accent mdui-ripple" aria-label="深聊">
                    <i class="mdui-icon material-icons">chat_bubble</i>
                </button>
            </div>
        </div>
    </div>

    <div class="content meta-block">
        <div class="mdui-typo">
            <blockquote>
                <p><i class="mdui-icon material-icons">date_range</i>&nbsp;&nbsp;<?= h($d['date'] . ' ' . $d['weekday']) ?></p>
                <p><i class="mdui-icon material-icons">access_time</i>&nbsp;&nbsp;<?= h($d['time']) ?></p>
                <p><i class="mdui-icon material-icons">format_size</i>&nbsp;&nbsp;<?= (int)($row['num'] ?? 0) ?>字</p>
                <p><i class="mdui-icon material-icons">star_border</i>&nbsp;&nbsp;<?= h($row['sc'] ?? 0) ?></p>
                <?php if ($tag !== 0): ?>
                    <p class="title-marker" data-color="<?= $tag ?>">
                        <i class="mdui-icon material-icons">bookmark_border</i>&nbsp;&nbsp;<?= h($options[$tag] ?? '') ?>
                    </p>
                <?php endif; ?>
            </blockquote>
        </div>
    </div>

    <?php if (!empty($images)): ?>
        <div class="content diary-images">
            <?php foreach ($images as $imagePath): ?>
                <img class="image" src="<?= h($imagePath) ?>" alt="日记图片" loading="lazy" decoding="async">
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="content">
        <?= $content !== '' ? $content : '<p class="gary">（这篇日记没有正文）</p>' ?>
    </div>
</div>
<?php page_close(); ?>
