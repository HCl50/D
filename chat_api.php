<?php
require_once __DIR__ . '/lib/app.php';
require_login_api(true);

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => '仅支持 POST 请求']);
    exit;
}

csrf_check();

$message = isset($_POST['message']) ? trim((string)$_POST['message']) : '';
$diaryId = isset($_POST['diary_id']) ? (int)$_POST['diary_id'] : 0;
$stream = isset($_POST['stream']) && !in_array(strtolower((string)$_POST['stream']), ['0', 'false', ''], true);
$history = [];

if (isset($_POST['conversation_history'])) {
    $decoded = json_decode((string)$_POST['conversation_history'], true);
    if (is_array($decoded)) {
        $history = $decoded;
    }
}

if ($message === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => '消息不能为空']);
    exit;
}

try {
    $pdo = db();

    $stmt = $pdo->prepare('SELECT * FROM ds WHERE id = ? LIMIT 1');
    $stmt->execute([$diaryId]);
    $diary = $stmt->fetch();
    if (!$diary) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => '日记不存在']);
        exit;
    }

    // 先保存用户消息
    $msgid = next_chat_msgid($pdo, $diaryId);
    $now = date('Y-m-d H:i:s');
    $insert = $pdo->prepare('INSERT INTO chat (id, msgid, content, time, role) VALUES (?, ?, ?, ?, ?)');
    $insert->execute([$diaryId, $msgid, $message, $now, 'user']);

    $messages = build_chat_messages($message, $history, $diary);

    if ($stream) {
        stream_chat_response($pdo, $diaryId, $messages);
    } else {
        try {
            $reply = ai_request($messages, [
                'model'       => app_config()['ai']['chat_model'],
                'max_tokens'  => 2000,
                'temperature' => 0.7,
            ]);
        } catch (Throwable $e) {
            app_log('深聊请求失败：' . $e->getMessage());
            http_response_code(502);
            echo json_encode(['success' => false, 'error' => '大模型暂时无法响应，请稍后重试']);
            exit;
        }
        save_chat_message($pdo, $diaryId, $reply, 'assistant');
        echo json_encode(['success' => true, 'message' => $reply], JSON_UNESCAPED_UNICODE);
    }
} catch (Throwable $e) {
    app_log('深聊接口异常：' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => '服务器繁忙，请稍后重试']);
}

function next_chat_msgid(PDO $pdo, int $diaryId): int
{
    $stmt = $pdo->prepare('SELECT COALESCE(MAX(msgid), 0) FROM chat WHERE id = ?');
    $stmt->execute([$diaryId]);
    return (int)$stmt->fetchColumn() + 1;
}

function save_chat_message(PDO $pdo, int $diaryId, string $content, string $role): void
{
    if ($content === '') {
        return;
    }
    $stmt = $pdo->prepare('INSERT INTO chat (id, msgid, content, time, role) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([
        $diaryId,
        next_chat_msgid($pdo, $diaryId),
        $content,
        date('Y-m-d H:i:s'),
        $role === 'assistant' ? 'assistant' : 'user',
    ]);
}

function build_chat_messages(string $userMessage, array $history, array $diary): array
{
    $systemPrompt = @file_get_contents(__DIR__ . '/system_prompt.txt');
    if ($systemPrompt === false || trim($systemPrompt) === '') {
        $systemPrompt = '你是一个温柔、敏锐的日记陪伴者。请用中文回复，适度使用 Markdown。';
    }

    $diaryDate = (string)($diary['date'] ?? '未知日期');
    $diarySc = (string)($diary['sc'] ?? '未知');
    $diaryWords = (string)($diary['words'] ?? '日记内容为空');

    $messages = [
        ['role' => 'system', 'content' => $systemPrompt],
        ['role' => 'system', 'content' => '【请注意】请注意你现在的任务，你已经完成了分析日记，用户现在希望就这篇日记以及你的分析跟你继续聊天，你的一切风格与分析日记时保持一致，但作为聊天，你不需要每次都输出分析日记时的大篇幅，最少输出字数现在调整为200字'],
        ['role' => 'user', 'content' => '以下为日记时间：' . $diaryDate],
        ['role' => 'user', 'content' => '以下为当前时间：' . date('Y-m-d H:i:s')],
        ['role' => 'user', 'content' => '本篇日记用户给出的心情评分为' . $diarySc . '分（1-5分,高分代表心情好,1-3分均为心情差,5分是默认评分,一般表示不作评价;0分总是表示本内容非日记,而是回忆记录内容等其他内容）'],
        ['role' => 'user', 'content' => '以下为日记内容：' . $diaryWords],
    ];

    $cleanHistory = [];
    foreach (array_slice($history, -30) as $item) {
        if (!is_array($item)) {
            continue;
        }
        $role = strtolower((string)($item['role'] ?? 'user'));
        if ($role === 'ai') {
            $role = 'assistant';
        }
        if (!in_array($role, ['assistant', 'user', 'system'], true)) {
            $role = 'user';
        }
        $content = isset($item['content']) ? (string)$item['content'] : '';
        if ($content === '') {
            continue;
        }
        $cleanHistory[] = ['role' => $role, 'content' => $content];
    }

    if (!empty($cleanHistory)) {
        $last = end($cleanHistory);
        if (!$last || $last['role'] !== 'user' || $last['content'] !== $userMessage) {
            $cleanHistory[] = ['role' => 'user', 'content' => $userMessage];
        }
        $messages = array_merge($messages, $cleanHistory);
    } else {
        $messages[] = ['role' => 'user', 'content' => $userMessage];
    }

    return $messages;
}

function stream_chat_response(PDO $pdo, int $diaryId, array $messages): void
{
    @ini_set('output_buffering', 'off');
    @ini_set('zlib.output_compression', '0');
    while (ob_get_level() > 0) {
        @ob_end_flush();
    }

    ignore_user_abort(true);
    set_time_limit(0);

    header('Content-Type: text/event-stream; charset=utf-8');
    header('Cache-Control: no-cache, no-transform');
    header('X-Accel-Buffering: no');

    $config = app_config()['ai'];
    $payload = json_encode([
        'model'       => $config['chat_model'],
        'messages'    => $messages,
        'max_tokens'  => 2000,
        'temperature' => 0.7,
        'stream'      => true,
    ], JSON_UNESCAPED_UNICODE);

    if ($payload === false) {
        echo "data: " . json_encode(['error' => '请求编码失败'], JSON_UNESCAPED_UNICODE) . "\n\n";
        echo "data: [DONE]\n\n";
        flush();
        return;
    }

    $buffer = '';
    $full = '';

    $ch = curl_init($config['url']);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $config['key'],
            'Accept: text/event-stream',
        ],
        CURLOPT_TIMEOUT        => 120,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_WRITEFUNCTION  => function ($curl, $data) use (&$buffer, &$full) {
            $buffer .= $data;
            while (($pos = strpos($buffer, "\n")) !== false) {
                $line = trim(substr($buffer, 0, $pos));
                $buffer = substr($buffer, $pos + 1);
                if ($line === '' || strpos($line, 'data:') !== 0) {
                    continue;
                }
                $payloadLine = trim(substr($line, 5));
                if ($payloadLine === '' || $payloadLine === '[DONE]') {
                    continue;
                }
                $json = json_decode($payloadLine, true);
                if (!is_array($json)) {
                    continue;
                }
                if (isset($json['choices'][0]['delta']['content'])) {
                    $chunk = (string)$json['choices'][0]['delta']['content'];
                    if ($chunk !== '') {
                        $full .= $chunk;
                        echo 'data: ' . json_encode(['content' => $chunk], JSON_UNESCAPED_UNICODE) . "\n\n";
                        @flush();
                    }
                }
            }
            return strlen($data);
        },
    ]);

    curl_exec($ch);
    $error = curl_error($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if (PHP_VERSION_ID < 80000) {
        curl_close($ch);
    }

    if ($error !== '') {
        app_log('深聊流式请求失败：' . $error);
        echo 'data: ' . json_encode(['error' => '连接中断，请稍后重试'], JSON_UNESCAPED_UNICODE) . "\n\n";
    } elseif ($httpCode !== 0 && $httpCode !== 200) {
        app_log('深聊流式请求返回 HTTP ' . $httpCode);
        echo 'data: ' . json_encode(['error' => '大模型暂时无法响应，请稍后重试'], JSON_UNESCAPED_UNICODE) . "\n\n";
    } elseif ($full === '') {
        echo 'data: ' . json_encode(['error' => '大模型暂时没有返回内容'], JSON_UNESCAPED_UNICODE) . "\n\n";
    }

    if ($full !== '') {
        try {
            save_chat_message($pdo, $diaryId, $full, 'assistant');
        } catch (Throwable $e) {
            app_log('保存深聊回复失败：' . $e->getMessage());
        }
    }

    echo "data: [DONE]\n\n";
    @flush();
}
