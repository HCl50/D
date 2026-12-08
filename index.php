<?php
require_once __DIR__ . '/lib/app.php';
require_login();

try {
    $allDiaries = db()->query('SELECT * FROM ds ORDER BY id DESC')->fetchAll();
} catch (Throwable $e) {
    app_log('首页读取失败：' . $e->getMessage());
    $allDiaries = [];
    $loadError = '数据暂时无法加载，请稍后再试';
}

// 可见日记（隐藏的既不出现在列表，也不计入统计）
$visibleDiaries = array_values(array_filter($allDiaries, static function ($row) {
    return ($row['hid'] ?? '') !== 'hid';
}));

/* ------------------------------ 统计 ------------------------------ */
$totalWords = 0;
$totalImages = 0;
foreach ($visibleDiaries as $row) {
    $totalWords += (int)($row['num'] ?? 0);
    $totalImages += (int)($row['image'] ?? 0);
}
$totalDiaries = count($visibleDiaries);

/* ------------------------------ 按真实时间排序 ------------------------------ */
$withTime = [];
foreach ($visibleDiaries as $row) {
    $d = split_diary_date($row['date'] ?? '');
    $ts = strtotime(trim($d['date'] . ' ' . $d['time']));
    if ($ts === false) {
        $ts = strtotime($d['date']);
    }
    $row['_ts'] = $ts === false ? 0 : $ts;
    $withTime[] = $row;
}
usort($withTime, static function ($a, $b) {
    if ($a['_ts'] === $b['_ts']) {
        return (int)$b['id'] <=> (int)$a['id'];
    }
    return $b['_ts'] <=> $a['_ts'];
});

/* ------------------------------ 往年今日 ------------------------------ */
$currentYear = (int)date('Y');
$currentDay  = date('m-d');

$yearBuckets = [];
foreach ($visibleDiaries as $row) {
    $d = split_diary_date($row['date'] ?? '');
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d['date'], $m)) {
        continue;
    }
    $yearBuckets[(int)$m[1]][] = $row;
}

$onThisDay = [];
krsort($yearBuckets);
foreach ($yearBuckets as $year => $rows) {
    if ($year === $currentYear) {
        continue;
    }
    $pick = null;
    // 优先同月同日
    foreach ($rows as $row) {
        if (substr((string)$row['date'], 5, 5) === $currentDay) {
            $pick = $row;
            break;
        }
    }
    // 否则找该年内最接近的一天
    if ($pick === null) {
        $target = strtotime($year . '-' . $currentDay . ' 12:00:00');
        $bestDiff = null;
        foreach ($rows as $row) {
            $d = split_diary_date($row['date'] ?? '');
            $ts = strtotime($d['date'] . ' 12:00:00');
            if ($ts === false) {
                continue;
            }
            $diff = abs($ts - $target);
            if ($bestDiff === null || $diff < $bestDiff) {
                $bestDiff = $diff;
                $pick = $row;
            }
        }
    }
    if ($pick !== null) {
        $onThisDay[] = $pick;
    }
}

/* ------------------------------ 随机一篇 ------------------------------ */
$randomDiary = null;
if (!empty($visibleDiaries)) {
    $randomDiary = $visibleDiaries[array_rand($visibleDiaries)];
}
$randomIds = array_map(static function ($row) {
    return (int)$row['id'];
}, $visibleDiaries);

/* ------------------------------ 问候语 ------------------------------ */
$hour = (int)date('G');
if ($hour >= 5 && $hour < 11) {
    $greeting = '早上好';
} elseif ($hour >= 11 && $hour < 13) {
    $greeting = '中午好';
} elseif ($hour >= 13 && $hour < 18) {
    $greeting = '下午好';
} else {
    $greeting = '晚上好';
}

$lines = [
    '风有风的方向，你有你的倔强，而我总会在你停下来的地方想起你。',
    '有些人一出现，世界就亮了一下；你也是这样的光。',
    '即使今天有点难过，也会因为想到某个人，而温柔地撑过去。',
    '喜欢是悄悄落在心里的雪，慢慢化开，全是你。',
    '有些路自己走很累，但想到你曾和我并肩，我就又能走一会。',
    '你来了，我的世界就多了一声呼吸；你转身，我的心又跟着走了一步。',
    '故事没有写完，但你已经是我最温柔的一句。',
    '哪怕今天有点灰，我也记得你笑起来的那束光。',
    '有些心动会迟到，但永远不会消失。',
    '当我想起你时，连风都变得轻一点。',
];
$quote = $lines[array_rand($lines)];

page_open('D', '', 'mdui-appbar-with-toolbar mdui-drawer-body-left');
?>
<div class="toolbar mdui-toolbar mdui-appbar-fixed" style="height:65px;">
  <button type="button" mdui-drawer="{target: '#left-drawer'}" class="mdui-btn mdui-btn-icon" aria-label="打开菜单">
    <i class="mdui-icon material-icons">menu</i>
  </button>
  <h2>D</h2>
</div>

<div class="mdui-drawer mdui-shadow-0" id="left-drawer">
    <div style="height:20vh;width:100%" class="mdui-valign">
        <h1 class="mdui-center">D<br />Record It.</h1>
    </div>
    <ul class="mdui-list" style="padding-right:17px">
        <a href="w.php"><li class="mdui-list-item mdui-ripple">
            <div class="mdui-list-item-content">&nbsp;&nbsp;新建</div>
            <i class="mdui-icon material-icons">add</i>
        </li></a>
        <a href="search.php"><li class="mdui-list-item mdui-ripple">
            <div class="mdui-list-item-content">&nbsp;&nbsp;搜索</div>
            <i class="mdui-icon material-icons">search</i>
        </li></a>
        <a href="info.php"><li class="mdui-list-item mdui-ripple">
            <div class="mdui-list-item-content">&nbsp;&nbsp;数据分析</div>
            <i class="mdui-icon material-icons">assessment</i>
        </li></a>
        <a href="images.php"><li class="mdui-list-item mdui-ripple">
            <div class="mdui-list-item-content">&nbsp;&nbsp;图库</div>
            <i class="mdui-icon material-icons">camera</i>
        </li></a>
        <a href="calendar.php"><li class="mdui-list-item mdui-ripple">
            <div class="mdui-list-item-content">&nbsp;&nbsp;日历</div>
            <i class="mdui-icon material-icons">event</i>
        </li></a>
        <a href="prompt.php"><li class="mdui-list-item mdui-ripple">
            <div class="mdui-list-item-content">&nbsp;&nbsp;大模型设置</div>
            <i class="mdui-icon material-icons">chat</i>
        </li></a>
        <a onclick="requestFullscreen()" hidden="hidden"><li class="mdui-list-item mdui-ripple">
            <div class="mdui-list-item-content">&nbsp;&nbsp;全屏显示</div>
            <i class="mdui-icon material-icons">chat</i>
        </li></a>
    </ul>
</div>

<div class="mdui-container">
    <br /><br />

    <?php if (!empty($loadError)): ?>
        <div class="error"><?= h($loadError) ?></div>
    <?php endif; ?>

    <div class="mdui-center tools" style="position: relative;">
        <h2 style="font-weight: 300; font-style: italic;"><?= h($greeting) ?></h2>
        <i class="mdui-icon material-icons"
           style="position: absolute; top: 17px; right: 17px; transform: translate(30%, -30%); opacity: 0.2; font-size:70px">format_quote</i>
        <p style="font-weight: 400; font-style: italic;"><?= h($quote) ?></p>
    </div><br />

    <div class="tools mdui-center mdui-row" style="padding-bottom:17px">
        <h4 class="g" data-icon="explore">开始</h4>
        <div class="mdui-col-xs-4" align="center">
            <div class="mdui-typo" data-href="w.php">
                <button class="mdui-btn mdui-btn-icon mdui-color-theme-accent mdui-ripple">
                    <i class="mdui-icon material-icons">add</i>
                </button>
                <div class="mdui-text-color-theme-secondary mdui-m-t-1">新建</div>
            </div>
        </div>
        <div class="mdui-col-xs-4" align="center">
            <div class="mdui-typo" data-href="search.php">
                <button class="mdui-btn mdui-btn-icon mdui-color-theme-accent mdui-ripple">
                    <i class="mdui-icon material-icons">search</i>
                </button>
                <div class="mdui-text-color-theme-secondary mdui-m-t-1">搜索</div>
            </div>
        </div>
        <div class="mdui-col-xs-4" align="center">
            <div class="mdui-typo" data-href="login.php?w=3">
                <button class="mdui-btn mdui-btn-icon mdui-color-theme-accent mdui-ripple">
                    <i class="mdui-icon material-icons">exit_to_app</i>
                </button>
                <div class="mdui-text-color-theme-secondary mdui-m-t-1">退出</div>
            </div>
        </div>
    </div><br />

    <div class="tools mdui-center mdui-row" style="padding-bottom:23px;padding-left:0;width:calc(98% - 23px);">
        <h4 class="g" data-icon="assessment" style="margin-left:23px">数据概览</h4>
        <div class="mdui-col-xs-4" align="center">
            <div class="mdui-typo">
                <div class="mdui-text-color-theme-text">总日记数</div>
                <div class="mdui-typo-headline mdui-m-t-1"><?= $totalDiaries ?></div>
                <div class="mdui-text-color-theme-secondary mdui-m-t-1">篇</div>
            </div>
        </div>
        <div class="mdui-col-xs-4" align="center">
            <div class="mdui-typo">
                <div class="mdui-text-color-theme-text">总字数</div>
                <div class="mdui-typo-headline mdui-m-t-1"><?= $totalWords ?></div>
                <div class="mdui-text-color-theme-secondary mdui-m-t-1"><?= round($totalWords / 10000, 2) ?>万字</div>
            </div>
        </div>
        <div class="mdui-col-xs-4" align="center">
            <div class="mdui-typo">
                <div class="mdui-text-color-theme-text">图片</div>
                <div class="mdui-typo-headline mdui-m-t-1"><?= $totalImages ?>张</div>
                <div class="mdui-text-color-theme-secondary mdui-m-t-1">已上传</div>
            </div>
        </div>
    </div><br />

    <div class="tools mdui-center">
        <h4 class="g" data-icon="event">往年今日</h4>
        <ul class="mdui-list">
            <?php if (empty($onThisDay)): ?>
                <li><?= render_empty('还没有往年今日的记录', 'event_note') ?></li>
            <?php else: ?>
                <?php foreach ($onThisDay as $row): ?>
                    <?= render_diary_item($row) ?>
                <?php endforeach; ?>
            <?php endif; ?>
        </ul>
    </div><br />

    <div class="tools mdui-center">
        <h4 class="g" data-icon="blur_on">随机跳转</h4>
        <ul class="mdui-list">
            <?php if ($randomDiary === null): ?>
                <li><?= render_empty('没有可用的日记', 'menu_book') ?></li>
            <?php else: ?>
                <?= render_diary_item($randomDiary) ?>
                <li class="mdui-list-item mdui-ripple" id="shuffle-item" role="button" tabindex="0">
                    <i class="mdui-list-item-icon mdui-icon material-icons">shuffle</i>
                    <div class="mdui-list-item-content gary">换一篇</div>
                </li>
            <?php endif; ?>
        </ul>
    </div><br />

    <ul class="mdui-list">
        <?php if (empty($withTime)): ?>
            <li><?= render_empty('还没有日记，去写下第一篇吧', 'edit_note') ?></li>
        <?php else: ?>
            <?php
            $lastMonth = null;
            foreach ($withTime as $row):
                $currentMonth = substr((string)$row['date'], 0, 7);
                if ($currentMonth !== $lastMonth):
                    $lastMonth = $currentMonth;
            ?>
                <li class="mdui-subheader"><?= h($currentMonth) ?></li>
            <?php endif; ?>
                <?= render_diary_item($row) ?>
            <?php endforeach; ?>
        <?php endif; ?>
    </ul>
</div>

<script>
    function requestFullscreen() {
        var element = document.getElementById('body') || document.documentElement;
        if (element.requestFullscreen) {
            element.requestFullscreen();
        } else if (element.webkitRequestFullscreen) {
            element.webkitRequestFullscreen();
        }
    }

    (function () {
        var ids = <?= js_str($randomIds) ?>;
        var item = document.getElementById('shuffle-item');
        if (!item || !ids.length) return;
        function shuffle() {
            if (!ids.length) return;
            var id = ids[Math.floor(Math.random() * ids.length)];
            window.location.href = 'd.php?id=' + id;
        }
        item.addEventListener('click', shuffle);
        item.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                shuffle();
            }
        });
    })();
</script>
<?php page_close(); ?>
