<?php
require_once __DIR__ . '/lib/app.php';
require_login();

$id = (int)($_GET['id'] ?? 0);
$row = get_diary($id);

if ($row === null) {
    page_open('分析 · D');
    ?>
    <div class="toolbar mdui-toolbar mdui-appbar-fixed" style="height:65px;">
        <a href="index.php" class="mdui-btn mdui-btn-icon" aria-label="返回">
            <i class="mdui-icon material-icons">chevron_left</i>
        </a>
        <h2>D</h2>
    </div>
    <div class="mdui-container"><br /><br /><div class="error">这篇日记不存在。</div></div>
    <?php
    page_close();
    exit;
}

$parts = split_diary_date($row['date'] ?? '');

$extraHead = <<<'HTML'
<script src="https://cdn.yahc.top/js/marked.js"></script>
<style>
    .analysis-loading { text-align: center; padding-top: 6px; }
    .analysis-loading .elapsed { color: gray; font-size: 13px; }
    .analysis-error { text-align: center; padding: 20px 0; }
    .analysis-error .mdui-btn { border-radius: 27px; margin-top: 10px; }
    .content img { max-width: 100%; }
    .panel-body { padding: 12px 16px 4px; }
    .mdui-panel-item { background: var(--panel); }
</style>
HTML;

page_open('分析-' . $parts['date'] . ' · D', $extraHead);
?>
<div class="toolbar mdui-toolbar mdui-appbar-fixed" style="height:65px;">
  <a href="d.php?id=<?= $id ?>" class="mdui-btn mdui-btn-icon" aria-label="返回">
    <i class="mdui-icon material-icons">chevron_left</i>
  </a>
  <h2>分析-<?= h($parts['date']) ?></h2>
</div>

<div class="mdui-container">
    <br /><br />
    <div class="mdui-panel" mdui-panel>
        <div class="mdui-panel-item" style="border-radius:17px">
            <div class="mdui-panel-item-header">
                <div class="mdui-panel-item-title">查看日记原文</div>
                <i class="mdui-panel-item-arrow mdui-icon material-icons">keyboard_arrow_down</i>
            </div>
            <div class="mdui-panel-item-body panel-body" id="original">
                <div class="mdui-spinner mdui-spinner-colorable"></div>
            </div>
        </div>
    </div>

    <div class="content" id="content">
        <div class="analysis-loading">
            <h3 align="center">大模型正在阅读日记</h3>
            <div class="mdui-progress">
                <div class="mdui-progress-indeterminate"></div>
            </div>
            <h5 align="center" style="color:gray">每一份记录都值得被认真对待</h5>
            <p class="elapsed" id="analysis-elapsed">已等待 0 秒</p>
        </div>
    </div>
</div>

<script>
    (function () {
        var diaryId = <?= $id ?>;
        var token = window.D ? window.D.token() : '';
        var contentEl = document.getElementById('content');
        var originalEl = document.getElementById('original');
        var started = Date.now();
        var timer = setInterval(function () {
            var el = document.getElementById('analysis-elapsed');
            if (el) {
                el.textContent = '已等待 ' + Math.floor((Date.now() - started) / 1000) + ' 秒';
            }
        }, 1000);

        function renderAnalysis(text) {
            contentEl.innerHTML = window.renderMarkdown(text);
            clearInterval(timer);
        }

        function renderError(message) {
            clearInterval(timer);
            contentEl.innerHTML = '';
            var box = document.createElement('div');
            box.className = 'analysis-error';
            box.innerHTML = '<h3 align="center">请求失败</h3>' +
                '<p align="center" style="color:orange">' + window.escapeHtml(message) + '</p>' +
                '<button class="mdui-btn mdui-color-indigo-a200 mdui-ripple" id="retry-analysis">重试</button>';
            contentEl.appendChild(box);
            document.getElementById('retry-analysis').addEventListener('click', loadAnalysis);
        }

        function loadAnalysis() {
            started = Date.now();
            clearInterval(timer);
            timer = setInterval(function () {
                var el = document.getElementById('analysis-elapsed');
                if (el) {
                    el.textContent = '已等待 ' + Math.floor((Date.now() - started) / 1000) + ' 秒';
                }
            }, 1000);
            contentEl.innerHTML = '<div class="analysis-loading">' +
                '<h3 align="center">大模型正在阅读日记</h3>' +
                '<div class="mdui-progress"><div class="mdui-progress-indeterminate"></div></div>' +
                '<h5 align="center" style="color:gray">每一份记录都值得被认真对待</h5>' +
                '<p class="elapsed" id="analysis-elapsed">已等待 0 秒</p></div>';

            var controller = new AbortController();
            var timeout = setTimeout(function () { controller.abort(); }, 180000);

            fetch('sever_ai.php?id=' + diaryId + '&token=' + encodeURIComponent(token), {signal: controller.signal})
                .then(function (response) {
                    if (!response.ok) throw new Error('服务器返回 ' + response.status);
                    return response.text();
                })
                .then(function (text) {
                    clearTimeout(timeout);
                    renderAnalysis(text);
                })
                .catch(function (error) {
                    clearTimeout(timeout);
                    if (error.name === 'AbortError') {
                        renderError('响应超时，请稍后重试');
                    } else if (String(error.message || '').indexOf('服务器返回') === 0) {
                        renderError('大模型暂时无法响应，请稍后重试');
                    } else {
                        renderError('网络异常，请稍后重试');
                    }
                });
        }

        fetch('sever_d.php?id=' + diaryId)
            .then(function (response) {
                if (!response.ok) throw new Error('HTTP ' + response.status);
                return response.text();
            })
            .then(function (text) {
                originalEl.innerHTML = window.sanitizeHtml(text);
            })
            .catch(function () {
                originalEl.innerHTML = '<p class="gary" style="font-size:13px">原文加载失败</p>';
            });

        loadAnalysis();
    })();
</script>
<?php page_close(); ?>
