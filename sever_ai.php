<?php
require_once __DIR__ . '/lib/app.php';
require_login_api(false);
csrf_check();

set_time_limit(180);
header('Content-Type: text/html; charset=utf-8');

$diaryId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

function clean_html_tags($string): string
{
    $string = preg_replace('/<br\s*\/?>/i', "\n", (string)$string);
    return preg_replace('/<\/?[a-z][a-z0-9]*[^<>]*>/i', '', $string);
}

function analysis_shell(int $diaryId, string $content, ?string $generatedAt = null): string
{
    $token = h(csrf_token());
    $html = '<h3 align="center">大模型阅读了你的日记</h3>
        <div class="mdui-progress"><div class="mdui-progress-determinate" style="width: 100%;"></div></div>
        <h5 align="center" style="color:gray">每一份记录都值得被认真对待</h5>';
    if ($generatedAt !== null) {
        $html .= '<h5 style="color:gray;">生成时间：' . h($generatedAt) . '</h5>';
    }
    $html .= $content;
    $html .= '<br /><br /><div style="padding-top:10px" class="mdui-row-xs-2">
      <div class="mdui-col">
        <a href="chat.php?id=' . $diaryId . '&from=analyse"><button style="border-radius:7px;height:40px" class="mdui-btn-block mdui-btn mdui-btn-raised mdui-ripple">继续聊</button></a>
      </div>
      <div class="mdui-col">
        <a href="del_ai.php?id=' . $diaryId . '&token=' . $token . '"><button style="border-radius:7px;height:40px" class="mdui-btn-block mdui-btn mdui-btn-raised mdui-ripple">重新生成</button></a>
      </div>
    </div>';
    return $html;
}

try {
    $pdo = db();

    // 已有分析结果直接返回
    if ($diaryId > 0) {
        $stmt = $pdo->prepare('SELECT content, date FROM ai WHERE id = ? LIMIT 1');
        $stmt->execute([$diaryId]);
        $cached = $stmt->fetch();
        if ($cached) {
            echo analysis_shell($diaryId, (string)$cached['content'], (string)$cached['date']);
            exit;
        }
    }

    if ($diaryId > 0) {
        $stmt = $pdo->prepare('SELECT * FROM ds WHERE id = ? LIMIT 1');
        $stmt->execute([$diaryId]);
    } else {
        $stmt = $pdo->query('SELECT * FROM ds ORDER BY id DESC LIMIT 1');
    }
    $row = $stmt->fetch();
    if (!$row) {
        echo '<h3 align="center">未找到日记内容</h3>';
        exit;
    }

    $diaryId = (int)$row['id'];

    $stmt = $pdo->prepare('SELECT content, date FROM ai WHERE id = ? LIMIT 1');
    $stmt->execute([$diaryId]);
    $cached = $stmt->fetch();
    if ($cached) {
        echo analysis_shell($diaryId, (string)$cached['content'], (string)$cached['date']);
        exit;
    }

    $diaryContent = clean_html_tags($row['words'] ?? '');
    $diaryDate = (string)$row['date'];
    $sc = (int)$row['sc'];
    $tag = (int)($row['tag'] ?? 0);

    $options = [
        0 => '无',
        1 => '喜悦/幸福',
        2 => '悲伤/忧郁',
        3 => '愤怒/激动',
        4 => '矛盾/起伏',
        5 => '平静/中性',
    ];

    $systemPrompt = @file_get_contents(__DIR__ . '/system_prompt.txt');
    if ($systemPrompt === false || trim($systemPrompt) === '') {
        $systemPrompt = '你是一位温柔、敏锐的日记陪伴者，请用中文回应，语气诚恳克制。';
    }

    $messages = [
        ['role' => 'system', 'content' => $systemPrompt],
        ['role' => 'user', 'content' => '以下为日记时间：' . $diaryDate],
        ['role' => 'user', 'content' => '以下为当前时间：' . date('Y-m-d H:i:s')],
        ['role' => 'user', 'content' => '本篇日记用户给出的心情评分为' . $sc . '分（1-5分,高分代表心情好,1-3分均为心情差,5分是默认评分,一般表示不作评价;0分总是表示本内容非日记,而是回忆记录内容等其他内容）'],
        ['role' => 'user', 'content' => '以下为日记内容：' . $diaryContent],
    ];
    if ($tag !== 0) {
        $messages[] = [
            'role' => 'user',
            'content' => '本篇日记很重要，用户特别标记了心情标签为：' . ($options[$tag] ?? ''),
        ];
    }

    try {
        $aiContent = ai_request($messages, ['enable_thinking' => false]);
    } catch (Throwable $e) {
        app_log('AI 分析失败（日记 ' . $diaryId . '）：' . $e->getMessage());
        http_response_code(502);
        echo '<p style="text-align:center;color:gray">大模型暂时无法响应，请稍后重试。</p>';
        exit;
    }

    $now = date('Y-m-d H:i:s');

    $pdo->beginTransaction();
    try {
        $insert = $pdo->prepare('INSERT INTO ai (id, content, date) VALUES (?, ?, ?)');
        $insert->execute([$diaryId, $aiContent, $now]);

        $update = $pdo->prepare('UPDATE ds SET ai = 1 WHERE id = ?');
        $update->execute([$diaryId]);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        app_log('保存 AI 分析失败：' . $e->getMessage());
    }

    echo analysis_shell($diaryId, $aiContent, $now);
} catch (Throwable $e) {
    app_log('AI 分析接口异常：' . $e->getMessage());
    echo '<h3 align="center">系统异常</h3><p align="center">请稍后再试。</p>';
}
