<?php
require_once __DIR__ . '/lib/app.php';
require_login();

$diaryId = (int)($_GET['id'] ?? 0);
$row = get_diary($diaryId);

if ($row === null) {
    page_open('深聊 · D');
    ?>
    <div class="toolbar mdui-toolbar mdui-appbar-fixed" style="height:65px;">
        <a href="index.php" class="mdui-btn mdui-btn-icon" aria-label="返回">
            <i class="mdui-icon material-icons">chevron_left</i>
        </a>
        <h2>深聊</h2>
    </div>
    <div class="mdui-container"><br /><br /><div class="error">这篇日记不存在。</div></div>
    <?php
    page_close();
    exit;
}

$parts = split_diary_date($row['date'] ?? '');
$from = (string)($_GET['from'] ?? '');
$backHref = $from === 'analyse' ? 'ai.php?id=' . $diaryId : 'd.php?id=' . $diaryId;

$analysisResult = '';
$chatHistory = [];
try {
    $pdo = db();
    $stmt = $pdo->prepare('SELECT content FROM ai WHERE id = ? LIMIT 1');
    $stmt->execute([$diaryId]);
    $analysis = $stmt->fetch();
    if ($analysis) {
        $analysisResult = (string)$analysis['content'];
    }

    $stmt = $pdo->prepare('SELECT msgid, content, time, role FROM chat WHERE id = ? ORDER BY msgid ASC');
    $stmt->execute([$diaryId]);
    $chatHistory = $stmt->fetchAll();
} catch (Throwable $e) {
    app_log('深聊数据读取失败：' . $e->getMessage());
}

$extraHead = <<<'HTML'
<script src="https://cdn.yahc.top/js/marked.js"></script>
<style>
    .chat-container {
        max-width: 700px;
        margin: 0 auto;
        padding: 20px 10px 10px;
        width: 100%;
    }
    .chat-messages {
        padding: 10px;
        min-height: 300px;
        display: block;
    }
    .chat-hint { text-align: center; color: gray; font-size: 13px; padding: 24px 0; }
    .message {
        margin: 8px 0;
        padding: 12px 16px;
        border-radius: 18px;
        max-width: 85%;
        word-wrap: break-word;
        position: relative;
        clear: both;
        animation: bubbleIn .22s ease both;
    }
    @keyframes bubbleIn {
        from { opacity: 0; transform: translateY(4px); }
        to   { opacity: 1; transform: none; }
    }
    .user-message {
        color: var(--fg);
        margin-left: auto;
        margin-right: 0;
        text-align: right;
        border-bottom-right-radius: 5px;
        white-space: pre-line;
    }
    .ai-message {
        background-color: transparent;
        color: var(--fg);
        margin-left: 0;
        margin-right: auto;
        border-bottom-left-radius: 5px;
    }
    .message-time {
        font-size: 11px;
        color: gray;
        margin-top: 4px;
        text-align: right;
        opacity: .7;
    }
    .ai-message .message-time { text-align: left; }
    .analysis-header {
        font-weight: bold;
        margin-bottom: 8px;
        color: #1a73e8;
        font-size: 14px;
    }
    .message img { max-width: 100%; }
    .input-area {
        position: fixed;
        bottom: 0;
        left: 0;
        right: 0;
        z-index: 10;
        background: var(--bg);
        padding: 10px 10px calc(10px + env(safe-area-inset-bottom));
        border-top: 1px solid var(--border);
        transition: background-color .28s ease;
    }
    .input-inner { max-width: 700px; margin: 0 auto; position: relative; }
    .message-input {
        box-sizing: border-box;
        width: calc(100% - 56px);
        padding: 12px 15px;
        border-radius: 24px;
        border: 1px solid var(--border);
        background: var(--panel);
        color: var(--fg);
        outline: none;
        font-size: 16px;
        font-family: inherit;
        transition: border-color .2s, box-shadow .2s;
    }
    .message-input:focus { border-color: var(--accent); box-shadow: 0 0 0 3px rgba(26,115,232,.12); }
    .send-button {
        position: absolute;
        right: 2px;
        top: 50%;
        transform: translateY(-50%);
        background: none;
        border: none;
        color: var(--accent);
        font-size: 24px;
        cursor: pointer;
        padding: 6px;
    }
    .send-button:disabled { opacity: .4; cursor: default; }
    .typing-indicator {
        display: none;
        padding: 10px 15px;
        max-width: 50%;
        margin: 8px 0;
        background-color: transparent;
        margin-right: auto;
    }
    .typing-dots { display: inline-block; }
    .typing-dots span {
        display: inline-block;
        width: 8px;
        height: 8px;
        border-radius: 50%;
        background-color: #888;
        margin: 0 1.5px;
        animation: typing 1.4s infinite ease-in-out;
    }
    .typing-dots span:nth-child(1) { animation-delay: 0s; }
    .typing-dots span:nth-child(2) { animation-delay: .2s; }
    .typing-dots span:nth-child(3) { animation-delay: .4s; }
    @keyframes typing { 0%, 60%, 100% { opacity: 1; } 30% { opacity: .8; } }
    body { padding-bottom: 100px; }
</style>
HTML;

page_open('深聊-' . $parts['date'] . ' · D', $extraHead);
?>
<div class="toolbar mdui-toolbar mdui-appbar-fixed" style="height:65px;">
    <a href="<?= h($backHref) ?>" class="mdui-btn mdui-btn-icon" aria-label="返回">
        <i class="mdui-icon material-icons">chevron_left</i>
    </a>
    <h2>深聊</h2>
</div>

<div class="chat-container">
    <div id="chat-messages" class="chat-messages">
        <div id="typing-indicator" class="typing-indicator">
            <div class="typing-dots"><span></span><span></span><span></span></div>
        </div>
    </div>
</div>

<div class="input-area">
    <div class="input-inner">
        <input type="text" id="message-input" class="message-input" placeholder="还想聊点什么" autocomplete="off">
        <button id="send-button" class="send-button mdui-btn mdui-btn-icon" aria-label="发送">
            <i class="mdui-icon material-icons">send</i>
        </button>
    </div>
</div>

<script>
    (function () {
        var diaryId = <?= $diaryId ?>;
        var token = window.D ? window.D.token() : '';
        var initialHistory = <?= js_str($chatHistory) ?>;
        var analysisResult = <?= js_str($analysisResult) ?>;

        var messageInput = document.getElementById('message-input');
        var sendButton = document.getElementById('send-button');
        var chatMessages = document.getElementById('chat-messages');
        var typingIndicator = document.getElementById('typing-indicator');
        var conversation = [];
        var sending = false;

        function nowTime() {
            var d = new Date();
            return String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
        }

        function scrollToBottom() {
            window.scrollTo(0, document.body.scrollHeight);
            chatMessages.scrollTop = chatMessages.scrollHeight;
        }

        function normalizeRole(role) {
            role = String(role || 'user').toLowerCase();
            return (role === 'ai' || role === 'assistant') ? 'assistant' : 'user';
        }

        function addMessage(text, role, options) {
            options = options || {};
            var isAssistant = role === 'assistant';
            var div = document.createElement('div');
            div.className = 'message ' + (isAssistant ? 'ai-message' : 'user-message');

            if (options.header) {
                var header = document.createElement('div');
                header.className = 'analysis-header';
                header.textContent = options.header;
                div.appendChild(header);
            }

            var body = document.createElement('div');
            if (isAssistant) {
                body.innerHTML = window.renderMarkdown(text);
            } else {
                body.textContent = text;
            }
            div.appendChild(body);

            var time = document.createElement('div');
            time.className = 'message-time';
            time.textContent = options.time || nowTime();
            div.appendChild(time);

            chatMessages.insertBefore(div, typingIndicator);
            scrollToBottom();
            return div;
        }

        function showTyping() {
            typingIndicator.style.display = 'block';
            chatMessages.appendChild(typingIndicator);
            scrollToBottom();
        }
        function hideTyping() {
            typingIndicator.style.display = 'none';
        }

        /* 初始化历史 */
        var hasAnalysisInHistory = initialHistory.some(function (item) {
            return normalizeRole(item.role) === 'assistant' && item.content === analysisResult;
        });

        if (analysisResult && !hasAnalysisInHistory) {
            conversation.push({role: 'assistant', content: analysisResult});
            addMessage(analysisResult, 'assistant', {header: '🌫️ 日记分析结果'});
        }
        initialHistory.forEach(function (item) {
            var role = normalizeRole(item.role);
            conversation.push({role: role, content: item.content});
            addMessage(item.content, role, {time: item.time ? String(item.time).substr(11, 5) : ''});
        });

        if (!conversation.length) {
            var hint = document.createElement('div');
            hint.className = 'chat-hint';
            hint.textContent = '关于这篇日记，想聊点什么？';
            chatMessages.insertBefore(hint, typingIndicator);
        }

        function createStreamBubble() {
            hideTyping();
            var div = document.createElement('div');
            div.className = 'message ai-message';
            var body = document.createElement('div');
            var time = document.createElement('div');
            time.className = 'message-time';
            time.textContent = nowTime();
            div.appendChild(body);
            div.appendChild(time);
            chatMessages.insertBefore(div, typingIndicator);
            return {div: div, body: body};
        }

        async function consumeStream(response) {
            var reader = response.body.getReader();
            var decoder = new TextDecoder('utf-8');
            var buffer = '';
            var full = '';
            var bubble = null;
            var scheduled = false;

            function render() {
                if (scheduled || !bubble) return;
                scheduled = true;
                requestAnimationFrame(function () {
                    scheduled = false;
                    bubble.body.innerHTML = window.renderMarkdown(full);
                    scrollToBottom();
                });
            }

            function handleEvent(chunk) {
                chunk.split('\n').forEach(function (line) {
                    line = line.trim();
                    if (line.indexOf('data:') !== 0) return;
                    var payload = line.slice(5).trim();
                    if (payload === '' || payload === '[DONE]') return;
                    var data;
                    try { data = JSON.parse(payload); } catch (e) { return; }
                    if (data.error) {
                        throw new Error(data.error);
                    }
                    if (typeof data.content === 'string' && data.content !== '') {
                        if (!bubble) bubble = createStreamBubble();
                        full += data.content;
                        render();
                    }
                });
            }

            while (true) {
                var step = await reader.read();
                if (step.done) break;
                buffer += decoder.decode(step.value, {stream: true});
                buffer = buffer.replace(/\r\n/g, '\n');
                var index;
                while ((index = buffer.indexOf('\n\n')) >= 0) {
                    handleEvent(buffer.slice(0, index));
                    buffer = buffer.slice(index + 2);
                }
            }
            if (buffer.trim() !== '') handleEvent(buffer);

            hideTyping();
            if (!bubble) {
                bubble = createStreamBubble();
            }
            bubble.body.innerHTML = window.renderMarkdown(full || '（AI 暂时没有给出回复）');
            scrollToBottom();
            if (full) {
                conversation.push({role: 'assistant', content: full});
            }
        }

        function sendMessage() {
            if (sending) return;
            var text = messageInput.value.trim();
            if (!text) return;

            sending = true;
            sendButton.disabled = true;
            addMessage(text, 'user');
            conversation.push({role: 'user', content: text});
            messageInput.value = '';
            showTyping();

            var params = new URLSearchParams({
                message: text,
                diary_id: String(diaryId),
                conversation_history: JSON.stringify(conversation.slice(-30)),
                stream: '1',
                token: token
            });

            fetch('chat_api.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-CSRF-Token': token
                },
                body: params.toString()
            })
                .then(function (response) {
                    if (!response.ok) throw new Error('HTTP ' + response.status);
                    var type = response.headers.get('content-type') || '';
                    if (type.indexOf('text/event-stream') >= 0 && response.body) {
                        return consumeStream(response);
                    }
                    return response.json().then(function (data) {
                        hideTyping();
                        if (data.success) {
                            addMessage(data.message, 'assistant');
                            conversation.push({role: 'assistant', content: data.message});
                        } else {
                            addMessage('抱歉，发生了错误：' + (data.error || '未知错误'), 'assistant');
                        }
                    });
                })
                .catch(function () {
                    hideTyping();
                    addMessage('网络异常，请稍后重试。', 'assistant');
                })
                .finally(function () {
                    sending = false;
                    sendButton.disabled = false;
                    messageInput.focus();
                    scrollToBottom();
                });
        }

        sendButton.addEventListener('click', sendMessage);
        messageInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.isComposing) {
                e.preventDefault();
                sendMessage();
            }
        });

        messageInput.focus();
        setTimeout(scrollToBottom, 80);
    })();
</script>
<?php page_close(); ?>
