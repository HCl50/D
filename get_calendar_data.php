<?php
require_once __DIR__ . '/lib/app.php';
require_login_api(true);

header('Content-Type: application/json; charset=utf-8');

$year = (int)($_GET['year'] ?? date('Y'));
$month = (int)($_GET['month'] ?? date('n'));
if ($year < 1970 || $year > 2100) {
    $year = (int)date('Y');
}
if ($month < 1 || $month > 12) {
    $month = (int)date('n');
}

function build_calendar_days(int $year, int $month): array
{
    $firstDay = new DateTime(sprintf('%04d-%02d-01', $year, $month));
    $daysInMonth = (int)$firstDay->format('t');
    $firstWeekday = (int)$firstDay->format('w');

    $days = [];

    if ($firstWeekday > 0) {
        $prev = (clone $firstDay)->modify('-1 month');
        $prevDays = (int)$prev->format('t');
        for ($i = $prevDays - $firstWeekday + 1; $i <= $prevDays; $i++) {
            $days[] = ['day' => $i, 'isCurrentMonth' => false];
        }
    }

    for ($i = 1; $i <= $daysInMonth; $i++) {
        $days[] = ['day' => $i, 'isCurrentMonth' => true];
    }

    $remaining = 42 - count($days);
    for ($i = 1; $i <= $remaining; $i++) {
        $days[] = ['day' => $i, 'isCurrentMonth' => false];
    }

    return $days;
}

try {
    $startDate = sprintf('%04d-%02d-01', $year, $month);
    $endDate = date('Y-m-t', strtotime($startDate));

    // 一次查询同时得到日期映射与当月汇总
    $stmt = db()->prepare(
        "SELECT id, LEFT(date, 10) AS diary_date, num, image FROM ds
         WHERE hid != 'hid' AND LEFT(date, 10) BETWEEN ? AND ?
         ORDER BY date ASC, id ASC"
    );
    $stmt->execute([$startDate, $endDate]);

    $dateIdMap = [];
    $diaryCount = 0;
    $totalWords = 0;
    $totalImages = 0;
    while ($row = $stmt->fetch()) {
        $diaryCount++;
        $totalWords  += (int)($row['num'] ?? 0);
        $totalImages += (int)($row['image'] ?? 0);

        $date = (string)$row['diary_date'];
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            // 同一天多篇时保留最新一篇（id 更大）
            $dateIdMap[$date] = (int)$row['id'];
        }
    }

    $avgWords = $diaryCount > 0 ? (int)round($totalWords / $diaryCount) : 0;

    // 完成率：已写天数 / 已度过天数
    $selectedYm = sprintf('%04d-%02d', $year, $month);
    $nowYm = date('Y-m');
    if ($selectedYm > $nowYm) {
        $elapsedDays = 0;
    } elseif ($selectedYm === $nowYm) {
        $elapsedDays = (int)date('j');
    } else {
        $elapsedDays = (int)date('t', strtotime($startDate));
    }
    $completionRate = $elapsedDays > 0
        ? min(100, (int)round(count($dateIdMap) / $elapsedDays * 100))
        : 0;

    echo json_encode([
        'days'       => build_calendar_days($year, $month),
        'diaryDates' => array_keys($dateIdMap),
        'dateIdMap'  => $dateIdMap,
        'stats'      => [
            'diary_count'     => $diaryCount,
            'total_words'     => $totalWords,
            'total_images'    => $totalImages,
            'avg_words'       => $avgWords,
            'completion_rate' => $completionRate,
        ],
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    app_log('日历数据读取失败：' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'days'       => build_calendar_days($year, $month),
        'diaryDates' => [],
        'dateIdMap'  => [],
        'stats'      => [
            'diary_count'     => 0,
            'total_words'     => 0,
            'total_images'    => 0,
            'avg_words'       => 0,
            'completion_rate' => 0,
        ],
    ], JSON_UNESCAPED_UNICODE);
}
