<?php
require_once __DIR__ . '/lib/app.php';
require_login();

$cacheFile = app_config()['cache']['diary_stats'];
$cacheTtl = (int)app_config()['cache']['ttl'];
$refresh = ((string)($_GET['refresh'] ?? '') === '1');

$fromCache = false;
$cacheData = null;

if (!$refresh && is_file($cacheFile) && (time() - filemtime($cacheFile) < $cacheTtl)) {
    $decoded = json_decode((string)file_get_contents($cacheFile), true);
    if (is_array($decoded)) {
        $cacheData = $decoded;
        $fromCache = true;
    }
}

function parse_diary_date_time($dateStr)
{
    $parts = split_diary_date($dateStr);
    if ($parts['date'] === '') {
        return null;
    }
    $raw = trim($parts['date'] . ' ' . $parts['time']);
    try {
        return new DateTime($raw);
    } catch (Exception $e) {
        try {
            return new DateTime($parts['date']);
        } catch (Exception $e2) {
            return null;
        }
    }
}

function analyze_diaries(array $diaries): array
{
    $result = [
        'total'             => 0,
        'byYear'            => [],
        'byMonth'           => [],
        'byWeekday'         => [],
        'firstEntry'        => null,
        'lastEntry'         => null,
        'mostActiveDay'     => null,
        'mostActiveMonth'   => null,
        'wordStats'         => [
            'totalChars'      => 0,
            'avgChars'        => 0,
            'maxChars'        => 0,
            'minChars'        => 0,
            'charDistribution' => [
                '0-100'    => 0,
                '101-300'  => 0,
                '301-500'  => 0,
                '501-800'  => 0,
                '801-1200' => 0,
                '1200+'    => 0,
            ],
            'longestDiary'    => null,
            'shortestDiary'   => null,
        ],
        'wordTrendByMonth'  => [],
        'wordTrendByWeek'   => [],
    ];

    if (empty($diaries)) {
        return $result;
    }

    $result['total'] = count($diaries);
    $months = array_fill_keys(['01', '02', '03', '04', '05', '06', '07', '08', '09', '10', '11', '12'], 0);
    $weekdayNames = ['周日', '周一', '周二', '周三', '周四', '周五', '周六'];
    $weekdays = array_fill_keys($weekdayNames, 0);
    $allDates = [];
    $maxCount = 0;
    $minChars = PHP_INT_MAX;

    foreach ($diaries as $diary) {
        $charCount = (int)($diary['num'] ?? 0);
        if ($charCount <= 0) {
            $text = preg_replace('/\s+/u', ' ', strip_tags((string)($diary['words'] ?? '')));
            $charCount = mb_strlen(trim((string)$text), 'UTF-8');
        }

        $date = parse_diary_date_time($diary['date'] ?? '');
        if ($date === null) {
            continue;
        }

        $year    = $date->format('Y');
        $month   = $date->format('m');
        $weekday = (int)$date->format('w');

        $result['byYear'][$year] = ($result['byYear'][$year] ?? 0) + 1;
        $months[$month]++;
        $weekdays[$weekdayNames[$weekday]]++;

        $dateKey = $date->format('Y-m-d');
        $allDates[$dateKey] = ($allDates[$dateKey] ?? 0) + 1;
        if ($allDates[$dateKey] > $maxCount) {
            $maxCount = $allDates[$dateKey];
            $result['mostActiveDay'] = ['date' => $dateKey, 'count' => $maxCount];
        }

        $yearMonth = $date->format('Y-m');
        if (!isset($result['wordTrendByMonth'][$yearMonth])) {
            $result['wordTrendByMonth'][$yearMonth] = ['count' => 0, 'totalChars' => 0];
        }
        $result['wordTrendByMonth'][$yearMonth]['count']++;
        $result['wordTrendByMonth'][$yearMonth]['totalChars'] += $charCount;

        $yearWeek = $date->format('o-\WW');
        $weekStart = (clone $date)->modify('monday this week')->format('Y-m-d');
        if (!isset($result['wordTrendByWeek'][$yearWeek])) {
            $result['wordTrendByWeek'][$yearWeek] = ['count' => 0, 'totalChars' => 0, 'startDate' => $weekStart];
        }
        $result['wordTrendByWeek'][$yearWeek]['count']++;
        $result['wordTrendByWeek'][$yearWeek]['totalChars'] += $charCount;

        $result['wordStats']['totalChars'] += $charCount;

        if ($charCount > $result['wordStats']['maxChars']) {
            $result['wordStats']['maxChars'] = $charCount;
            $result['wordStats']['longestDiary'] = ['date' => $dateKey, 'length' => $charCount];
        }
        if ($charCount < $minChars) {
            $minChars = $charCount;
            $result['wordStats']['minChars'] = $charCount;
            $result['wordStats']['shortestDiary'] = ['date' => $dateKey, 'length' => $charCount];
        }

        if ($charCount <= 100) {
            $result['wordStats']['charDistribution']['0-100']++;
        } elseif ($charCount <= 300) {
            $result['wordStats']['charDistribution']['101-300']++;
        } elseif ($charCount <= 500) {
            $result['wordStats']['charDistribution']['301-500']++;
        } elseif ($charCount <= 800) {
            $result['wordStats']['charDistribution']['501-800']++;
        } elseif ($charCount <= 1200) {
            $result['wordStats']['charDistribution']['801-1200']++;
        } else {
            $result['wordStats']['charDistribution']['1200+']++;
        }
    }

    $result['wordStats']['avgChars'] = $result['total'] > 0
        ? (int)round($result['wordStats']['totalChars'] / $result['total'])
        : 0;
    if ($result['total'] === 0) {
        $result['wordStats']['minChars'] = 0;
    }

    $result['byMonth'] = $months;
    $sortedMonths = $months;
    arsort($sortedMonths);
    $topMonth = (string)key($sortedMonths);
    $result['mostActiveMonth'] = ['month' => $topMonth, 'count' => $sortedMonths[$topMonth] ?? 0];

    $result['byWeekday'] = $weekdays;

    if (!empty($allDates)) {
        ksort($allDates);
        $result['firstEntry'] = (string)key($allDates);
        $result['lastEntry'] = (string)array_key_last($allDates);
    }

    ksort($result['byYear']);
    ksort($result['wordTrendByMonth']);
    ksort($result['wordTrendByWeek']);

    return $result;
}

if ($cacheData === null) {
    try {
        $stmt = db()->query("SELECT date, words, num FROM ds WHERE hid != 'hid'");
        $cacheData = analyze_diaries($stmt->fetchAll());
        $json = json_encode($cacheData, JSON_UNESCAPED_UNICODE);
        if ($json !== false) {
            $tmp = $cacheFile . '.tmp';
            if (@file_put_contents($tmp, $json) !== false) {
                @rename($tmp, $cacheFile);
            }
        }
        $fromCache = false;
    } catch (Throwable $e) {
        app_log('统计生成失败：' . $e->getMessage());
        $cacheData = analyze_diaries([]);
        $fromCache = false;
    }
}

$isDark = is_dark();

$monthlyData = ['labels' => [], 'averages' => [], 'totals' => []];
foreach (($cacheData['wordTrendByMonth'] ?? []) as $month => $data) {
    $monthlyData['labels'][] = (string)$month;
    $monthlyData['averages'][] = $data['count'] > 0 ? (int)round($data['totalChars'] / $data['count']) : 0;
    $monthlyData['totals'][] = (int)$data['totalChars'];
}

$weeklyData = ['labels' => [], 'averages' => [], 'totals' => []];
$recentWeeks = array_slice($cacheData['wordTrendByWeek'] ?? [], -20, null, true);
foreach ($recentWeeks as $data) {
    $weeklyData['labels'][] = (string)$data['startDate'];
    $weeklyData['averages'][] = $data['count'] > 0 ? (int)round($data['totalChars'] / $data['count']) : 0;
    $weeklyData['totals'][] = (int)$data['totalChars'];
}

$chineseMonths = [
    '01' => '1月', '02' => '2月', '03' => '3月', '04' => '4月',
    '05' => '5月', '06' => '6月', '07' => '7月', '08' => '8月',
    '09' => '9月', '10' => '10月', '11' => '11月', '12' => '12月',
];

$distLabels = array_keys($cacheData['wordStats']['charDistribution'] ?? []);
$distValues = array_values($cacheData['wordStats']['charDistribution'] ?? []);
$monthValues = array_values($cacheData['byMonth'] ?? array_fill(0, 12, 0));
$weekdayNames = array_keys($cacheData['byWeekday'] ?? array_fill_keys(['周日', '周一', '周二', '周三', '周四', '周五', '周六'], 0));
$weekdayValues = array_values($cacheData['byWeekday'] ?? array_fill(0, 7, 0));
$yearlyLabels = array_keys($cacheData['byYear'] ?? []);
$yearlyValues = array_values($cacheData['byYear'] ?? []);

$formatDate = static function ($value, string $format = 'Y-m-d'): string {
    if (empty($value)) {
        return '—';
    }
    $ts = strtotime((string)$value);
    return $ts === false ? '—' : date($format, $ts);
};

$mostActiveDayLabel = isset($cacheData['mostActiveDay']['date']) ? $formatDate($cacheData['mostActiveDay']['date'], 'm-d') : '—';
$mostActiveDayCount = (int)($cacheData['mostActiveDay']['count'] ?? 0);
$totalChars = (int)($cacheData['wordStats']['totalChars'] ?? 0);

$extraHead = <<<'HTML'
<script src="https://cdn.jsdelivr.net/npm/chart.js/dist/chart.umd.min.js"></script>
<style>
    .chart-container { height: 300px; position: relative; margin-top: 20px; }
    .chart-grid {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 15px;
        margin-top: 15px;
    }
    .chart-card {
        background: var(--panel);
        border-radius: 17px;
        padding: 15px;
        transition: background-color .28s ease;
    }
    .chart-title {
        text-align: center;
        margin-bottom: 10px;
        font-size: 16px;
        color: var(--fg);
        font-weight: bold;
    }
    .section-title {
        padding-top: 20px;
        font-size: 18px;
        font-weight: bold;
        margin-bottom: 15px;
        border-bottom: 1px solid var(--border);
        padding-bottom: 10px;
        color: var(--fg);
    }
    .cache-info { text-align: center; margin-top: 10px; font-size: 12px; color: #999; }
    .tools .mdui-typo-headline { font-size: 24px; }
    @media (max-width: 768px) {
        .chart-grid { grid-template-columns: 1fr; }
    }
</style>
HTML;

page_open('D', $extraHead);
?>
<div class="toolbar mdui-toolbar mdui-appbar-fixed" style="height:65px;">
  <a href="index.php" class="mdui-btn mdui-btn-icon" aria-label="返回">
    <i class="mdui-icon material-icons">chevron_left</i>
  </a>
  <h2>统计信息</h2>
</div>

<div class="mdui-container">
    <br /><br />

    <h2>数据总览</h2>
    <div class="tools mdui-center mdui-row" style="padding-bottom:23px;padding-left:0;width:calc(98% - 23px);">
        <h4 class="g" style="margin-left:23px">数据概览</h4>
        <div class="mdui-col-xs-4" align="center">
            <div class="mdui-typo">
                <div>总日记数</div>
                <div class="mdui-typo-headline mdui-m-t-1"><?= (int)($cacheData['total'] ?? 0) ?></div>
                <div class="mdui-m-t-1">篇</div>
            </div>
        </div>
        <div class="mdui-col-xs-4" align="center">
            <div class="mdui-typo">
                <div>总字数</div>
                <div class="mdui-typo-headline mdui-m-t-1"><?= $totalChars ?></div>
                <div class="mdui-m-t-1"><?= round($totalChars / 10000, 2) ?>万字</div>
            </div>
        </div>
        <div class="mdui-col-xs-4" align="center">
            <div class="mdui-typo">
                <div>最近日记</div>
                <div class="mdui-typo-headline mdui-m-t-1"><?= h($formatDate($cacheData['lastEntry'] ?? null, 'm-d')) ?></div>
                <div class="mdui-m-t-1"><?= h($formatDate($cacheData['lastEntry'] ?? null, 'Y年')) ?></div>
            </div>
        </div>
    </div>
    <br />

    <div class="tools mdui-center mdui-row" style="padding-bottom:23px;padding-left:0;width:calc(98% - 23px);">
        <h4 class="g" style="margin-left:23px">字数分析</h4>
        <div class="mdui-col-xs-4" align="center">
            <div class="mdui-typo">
                <div>平均</div>
                <div class="mdui-typo-headline mdui-m-t-1"><?= number_format((int)($cacheData['wordStats']['avgChars'] ?? 0)) ?></div>
                <div class="mdui-m-t-1">每篇</div>
            </div>
        </div>
        <div class="mdui-col-xs-4" align="center">
            <div class="mdui-typo">
                <div>最长日记</div>
                <div class="mdui-typo-headline mdui-m-t-1"><?= number_format((int)($cacheData['wordStats']['maxChars'] ?? 0)) ?>字</div>
                <div class="mdui-m-t-1"><?= h($formatDate($cacheData['wordStats']['longestDiary']['date'] ?? null)) ?></div>
            </div>
        </div>
        <div class="mdui-col-xs-4" align="center">
            <div class="mdui-typo">
                <div>最短日记</div>
                <div class="mdui-typo-headline mdui-m-t-1"><?= number_format((int)($cacheData['wordStats']['minChars'] ?? 0)) ?>字</div>
                <div class="mdui-m-t-1"><?= h($formatDate($cacheData['wordStats']['shortestDiary']['date'] ?? null)) ?></div>
            </div>
        </div>
    </div>
    <br />

    <div class="tools mdui-center mdui-row" style="padding-bottom:23px;padding-left:0;width:calc(98% - 23px);">
        <h4 class="g" style="margin-left:23px">统计概览</h4>
        <div class="mdui-col-xs-4" align="center">
            <div class="mdui-typo">
                <div>最活跃日</div>
                <div class="mdui-typo-headline mdui-m-t-1"><?= h($mostActiveDayLabel) ?></div>
                <div class="mdui-m-t-1"><?= $mostActiveDayCount ?>篇</div>
            </div>
        </div>
        <div class="mdui-col-xs-4" align="center">
            <div class="mdui-typo">
                <div>最活跃月份</div>
                <div class="mdui-typo-headline mdui-m-t-1"><?= h($chineseMonths[$cacheData['mostActiveMonth']['month'] ?? ''] ?? '无数据') ?></div>
                <div class="mdui-m-t-1"><?= (int)($cacheData['mostActiveMonth']['count'] ?? 0) ?>篇</div>
            </div>
        </div>
        <div class="mdui-col-xs-4" align="center">
            <div class="mdui-typo">
                <div>最早日记</div>
                <div class="mdui-typo-headline mdui-m-t-1"><?= h($formatDate($cacheData['firstEntry'] ?? null)) ?></div>
                <div class="mdui-m-t-1">首篇</div>
            </div>
        </div>
    </div>
    <br />

    <h2>字数趋势分析</h2>
    <div class="chart-card">
        <div class="chart-title">月度字数趋势</div>
        <div class="chart-container"><canvas id="monthlyWordTrendChart"></canvas></div>
    </div>

    <div class="chart-card" style="margin-top:20px;">
        <div class="chart-title">周度字数趋势（最近20周）</div>
        <div class="chart-container"><canvas id="weeklyWordTrendChart"></canvas></div>
    </div>

    <h4 class="section-title">详细数据分析</h4>
    <div class="chart-grid">
        <div class="chart-card">
            <div class="chart-title">字数分布</div>
            <div class="chart-container"><canvas id="charDistributionChart"></canvas></div>
        </div>
        <div class="chart-card">
            <div class="chart-title">月度分布</div>
            <div class="chart-container"><canvas id="monthlyDistributionChart"></canvas></div>
        </div>
        <div class="chart-card">
            <div class="chart-title">按星期分布</div>
            <div class="chart-container"><canvas id="weekdayDistributionChart"></canvas></div>
        </div>
        <div class="chart-card">
            <div class="chart-title">年度对比</div>
            <div class="chart-container"><canvas id="yearlyComparisonChart"></canvas></div>
        </div>
    </div>

    <div class="cache-info">
        <?php if ($fromCache): ?>
            <br />数据来自缓存，最后更新于: <?= h(date('Y-m-d H:i:s', is_file($cacheFile) ? filemtime($cacheFile) : time())) ?><br /><br />
        <?php else: ?>
            <br />数据已重新生成并缓存<br /><br />
        <?php endif; ?>
    </div>

    <div style="display:flex;justify-content:center;padding-bottom:10px">
        <a href="?refresh=1" class="mdui-btn mdui-color-indigo-a200 mdui-ripple" style="border-radius:27px">刷新数据</a>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (typeof Chart === 'undefined') return;

        Chart.defaults.font.family = "'sys', sans-serif";
        Chart.defaults.color = '#aaa';

        const isDark = <?= $isDark ? 'true' : 'false' ?>;
        const gridColor = isDark ? 'rgba(100, 100, 120, 0.3)' : 'rgba(200, 200, 220, 0.3)';
        const textColor = isDark ? '#eee' : '#333';
        const colors = {
            blue: isDark ? '#5d8aa8' : '#3498db',
            red: isDark ? '#b22222' : '#e74c3c',
            green: isDark ? '#7cfc00' : '#27ae60',
            purple: isDark ? '#9370db' : '#9b59b6'
        };

        const baseOptions = {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { labels: { color: textColor } } },
            scales: {
                x: { grid: { color: gridColor }, ticks: { color: textColor } },
                y: { grid: { color: gridColor }, ticks: { color: textColor } }
            }
        };

        const monthly = <?= js_str($monthlyData) ?>;
        new Chart(document.getElementById('monthlyWordTrendChart').getContext('2d'), {
            type: 'line',
            data: {
                labels: monthly.labels,
                datasets: [{
                    label: '平均字数/篇', data: monthly.averages,
                    borderColor: colors.blue, backgroundColor: 'rgba(52, 152, 219, 0.1)',
                    borderWidth: 2, fill: true, tension: 0.3
                }, {
                    label: '总字数', data: monthly.totals,
                    borderColor: colors.red, backgroundColor: 'rgba(231, 76, 60, 0.1)',
                    borderWidth: 2, fill: true, tension: 0.3, yAxisID: 'y1'
                }]
            },
            options: Object.assign({}, baseOptions, {
                scales: {
                    y: { beginAtZero: true, title: { display: true, text: '平均字数', color: textColor } },
                    y1: { position: 'right', beginAtZero: true, title: { display: true, text: '总字数', color: textColor }, grid: { drawOnChartArea: false } },
                    x: { title: { display: true, text: '月份', color: textColor } }
                }
            })
        });

        const weekly = <?= js_str($weeklyData) ?>;
        new Chart(document.getElementById('weeklyWordTrendChart').getContext('2d'), {
            type: 'line',
            data: {
                labels: weekly.labels,
                datasets: [{
                    label: '平均字数/篇', data: weekly.averages,
                    borderColor: colors.green, backgroundColor: 'rgba(39, 174, 96, 0.1)',
                    borderWidth: 2, fill: true, tension: 0.3
                }, {
                    label: '总字数', data: weekly.totals,
                    borderColor: colors.purple, backgroundColor: 'rgba(155, 89, 182, 0.1)',
                    borderWidth: 2, fill: true, tension: 0.3, yAxisID: 'y1'
                }]
            },
            options: Object.assign({}, baseOptions, {
                scales: {
                    y: { beginAtZero: true, title: { display: true, text: '平均字数', color: textColor } },
                    y1: { position: 'right', beginAtZero: true, title: { display: true, text: '总字数', color: textColor }, grid: { drawOnChartArea: false } },
                    x: { title: { display: true, text: '周开始日期', color: textColor } }
                }
            })
        });

        new Chart(document.getElementById('charDistributionChart').getContext('2d'), {
            type: 'bar',
            data: {
                labels: <?= js_str($distLabels) ?>,
                datasets: [{
                    label: '日记数量', data: <?= js_str($distValues) ?>,
                    backgroundColor: ['rgba(52, 152, 219, 0.7)', 'rgba(46, 204, 113, 0.7)', 'rgba(155, 89, 182, 0.7)', 'rgba(52, 73, 94, 0.7)', 'rgba(230, 126, 34, 0.7)', 'rgba(231, 76, 60, 0.7)'],
                    borderWidth: 1
                }]
            },
            options: Object.assign({}, baseOptions, {
                plugins: {
                    legend: { display: false },
                    tooltip: { callbacks: { label: function (c) { return c.dataset.label + ': ' + c.parsed.y + ' 篇'; } } }
                },
                scales: {
                    y: { beginAtZero: true, title: { display: true, text: '日记数量', color: textColor } },
                    x: { title: { display: true, text: '字数范围', color: textColor } }
                }
            })
        });

        new Chart(document.getElementById('monthlyDistributionChart').getContext('2d'), {
            type: 'bar',
            data: {
                labels: <?= js_str(array_values($chineseMonths)) ?>,
                datasets: [{ label: '日记数量', data: <?= js_str($monthValues) ?>, backgroundColor: 'rgba(52, 152, 219, 0.7)', borderWidth: 1 }]
            },
            options: Object.assign({}, baseOptions, {
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, title: { display: true, text: '日记数量', color: textColor } },
                    x: { title: { display: true, text: '月份', color: textColor } }
                }
            })
        });

        new Chart(document.getElementById('weekdayDistributionChart').getContext('2d'), {
            type: 'bar',
            data: {
                labels: <?= js_str($weekdayNames) ?>,
                datasets: [{ label: '日记数量', data: <?= js_str($weekdayValues) ?>, backgroundColor: 'rgba(46, 204, 113, 0.7)', borderWidth: 1 }]
            },
            options: Object.assign({}, baseOptions, {
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, title: { display: true, text: '日记数量', color: textColor } },
                    x: { title: { display: true, text: '星期', color: textColor } }
                }
            })
        });

        new Chart(document.getElementById('yearlyComparisonChart').getContext('2d'), {
            type: 'bar',
            data: {
                labels: <?= js_str($yearlyLabels) ?>,
                datasets: [{ label: '日记数量', data: <?= js_str($yearlyValues) ?>, backgroundColor: 'rgba(155, 89, 182, 0.7)', borderWidth: 1 }]
            },
            options: Object.assign({}, baseOptions, {
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, title: { display: true, text: '日记数量', color: textColor } },
                    x: { title: { display: true, text: '年份', color: textColor } }
                }
            })
        });
    });
</script>
<?php page_close(); ?>
