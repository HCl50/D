<?php
require_once __DIR__ . '/lib/app.php';
require_login();

$q = trim((string)($_GET['words'] ?? ''));

$extraHead = <<<'HTML'
<style>
    .search-loading { text-align: center; padding: 20px 0; }
    .search-loading .mdui-spinner { margin: 0 auto; }
    .search-hint { text-align: center; color: gray; font-size: 14px; padding: 18px 0; }
</style>
HTML;

page_open('搜索 · D', $extraHead);
?>
<div class="toolbar mdui-toolbar mdui-appbar-fixed" style="height:65px;">
  <a href="index.php" class="mdui-btn mdui-btn-icon" aria-label="返回">
    <i class="mdui-icon material-icons">chevron_left</i>
  </a>
  <h2>D</h2>
</div>

<div class="mdui-container">
    <br /><br />
    <div align="center">
        <h2>搜索</h2>
        <p class="g">Recall It.</p>
        <br />
    </div>

    <div class="input-container">
        <div style="position:relative;width:90%">
            <input type="text" class="google-input" id="words" value="<?= h($q) ?>"
                   placeholder=" " autocomplete="off" style="width:100%" <?= $q === '' ? 'autofocus' : '' ?>>
            <label for="words" class="input-label">搜索</label>
        </div>
        <br />
        <br />
        <button id="search-btn" type="button"
                class="mdui-btn mdui-color-indigo-a200 mdui-ripple mdui-float-right"
                style="border-radius:27px;margin-left:4px">搜索</button>
    </div>
    <br /><br />

    <div id="res">
        <?php if ($q === ''): ?>
            <div class="search-hint">输入关键词，找回那些被时间藏起来的片段。</div>
        <?php else: ?>
            <?php
            try {
                echo render_search_results($q);
            } catch (Throwable $e) {
                app_log('搜索页渲染失败：' . $e->getMessage());
                echo '<div class="search-hint">搜索暂时不可用，请稍后重试。</div>';
            }
            ?>
        <?php endif; ?>
    </div>
</div>

<script>
    (function () {
        var input = document.getElementById('words');
        var button = document.getElementById('search-btn');
        var res = document.getElementById('res');
        var timer = null;
        var seq = 0;
        var current = <?= js_str($q) ?>;

        function showHint() {
            res.innerHTML = '<div class="search-hint">输入关键词，找回那些被时间藏起来的片段。</div>';
        }

        function run(keyword) {
            keyword = keyword.trim();
            if (keyword === '') {
                seq++;
                current = '';
                showHint();
                history.replaceState(null, '', 'search.php');
                return;
            }
            if (keyword === current) return;
            current = keyword;
            var mySeq = ++seq;
            res.innerHTML = '<div class="search-loading"><div class="mdui-spinner mdui-spinner-colorable"></div></div>';
            history.replaceState(null, '', 'search.php?words=' + encodeURIComponent(keyword));

            fetch('sever_search.php?words=' + encodeURIComponent(keyword), {headers: {'X-Requested-With': 'fetch'}})
                .then(function (response) {
                    if (!response.ok) throw new Error('HTTP ' + response.status);
                    return response.text();
                })
                .then(function (text) {
                    if (mySeq !== seq) return;
                    res.innerHTML = text;
                })
                .catch(function () {
                    if (mySeq !== seq) return;
                    res.innerHTML = '<div class="search-hint">搜索失败，请稍后重试。</div>';
                });
        }

        function schedule() {
            clearTimeout(timer);
            timer = setTimeout(function () {
                run(input.value);
            }, 280);
        }

        input.addEventListener('input', schedule);
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                clearTimeout(timer);
                run(input.value);
            }
        });
        button.addEventListener('click', function () {
            clearTimeout(timer);
            run(input.value);
        });
    })();
</script>
<?php page_close(); ?>
