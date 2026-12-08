<?php
require_once __DIR__ . '/lib/app.php';
require_login();

$idInput = trim((string)($_GET['i'] ?? ''));
$record = $idInput !== '' ? get_diary((int)$idInput) : null;
$isNew = $record === null;

$dateValue = $isNew ? '' : (string)$record['date'];
$scValue = $isNew ? 5 : max(0, min(5, (int)$record['sc']));
$tagValue = $isNew ? 0 : max(0, min(5, (int)$record['tag']));
$imageCount = $isNew ? 0 : (int)$record['image'];
$recordId = $isNew ? 0 : (int)$record['id'];

$defaultTemplate = "<b>备注:  </b><br />\n"
    . "<b>主要事件:</b><br />\n"
    . "  <b>1.</b>  <br />\n"
    . "  <b>2.</b>  <br />\n"
    . "  <b>3.</b>  <br />\n"
    . "  <b>4.</b>  <br />\n"
    . "  <b>5.</b>  <br />\n"
    . "  <b>6.</b>  <br />\n"
    . "  <b>7.</b>  <br />\n"
    . "<b>心情:</b>  <br />\n"
    . "<b>其他:</b><br />";

if ($isNew) {
    $editorContent = $defaultTemplate;
} else {
    $cleaned = htmlspecialchars_decode((string)$record['words'], ENT_QUOTES | ENT_HTML5);
    $cleaned = html_entity_decode($cleaned, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $editorContent = $cleaned;
}

$options = [
    0 => ['text' => '无', 'color' => 'transparent'],
    1 => ['text' => '喜悦/幸福', 'color' => '#FF9E9E'],
    2 => ['text' => '悲伤/忧郁', 'color' => '#A5C4FF'],
    3 => ['text' => '愤怒/激动', 'color' => '#FF6B6B'],
    4 => ['text' => '矛盾/起伏', 'color' => '#6BFF6B'],
    5 => ['text' => '平静/中性', 'color' => '#D9D9D9'],
];

$extraHead = <<<'HTML'
<style>
    .title-marker::before {
        content: "";
        display: inline-block;
        width: 10px;
        height: 10px;
        border-radius: 50%;
        margin-right: 5px;
        margin-bottom: 3px;
        vertical-align: middle;
    }
    textarea.google-input {
        width: 100%;
        min-height: 50vh;
        padding: 17px;
        border-radius: 17px;
        font-size: 16px;
        letter-spacing: .3px;
    }
    .editor-meta {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        padding: 6px 6px 0;
        font-size: 13px;
        color: gray;
        width: 90%;
    }
    .tag-row {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 16px;
        margin: 20px auto;
        max-width: 800px;
        width: 90%;
    }
    .tag-row select {
        box-sizing: border-box;
        flex: 1;
        max-width: 300px;
        padding: 8px 12px;
        border: 0;
        border-radius: 17px;
        font-family: inherit;
        font-size: 15px;
        background: var(--bg);
        color: var(--fg);
    }
    .tag-preview {
        flex: 1;
        max-width: 300px;
        display: flex;
        align-items: center;
        font-size: 15px;
    }
    .color-dot {
        display: inline-block;
        width: 12px;
        height: 12px;
        border-radius: 50%;
        margin-right: 8px;
        flex: none;
    }
    .mdui-select-menu { border-radius: 17px; }
    .mdui-select-menu .mdui-menu-item { padding-left: 36px !important; position: relative; }
    .mdui-select-menu .mdui-menu-item::before {
        content: "";
        position: absolute;
        left: 12px;
        top: 50%;
        transform: translateY(-50%);
        width: 12px;
        height: 12px;
        border-radius: 50%;
    }
    .mdui-select-menu .mdui-menu-item[data-color="1"]::before { background-color: #FF9E9E; }
    .mdui-select-menu .mdui-menu-item[data-color="2"]::before { background-color: #A5C4FF; }
    .mdui-select-menu .mdui-menu-item[data-color="3"]::before { background-color: #FF6B6B; }
    .mdui-select-menu .mdui-menu-item[data-color="4"]::before { background-color: #6BFF6B; }
    .mdui-select-menu .mdui-menu-item[data-color="5"]::before { background-color: #D9D9D9; }
    .file-hint { font-size: 13px; color: gray; padding-left: 4px; }
    .form-actions { display: flex; justify-content: flex-end; padding: 0 6px 30px; }
</style>
HTML;

page_open(($isNew ? '新建' : '编辑') . ' · D', $extraHead);
?>
<div class="mdui-dialog" id="confirmDialog" style="border-radius: 27px;">
  <div class="mdui-dialog-title">确认操作</div>
  <div class="mdui-dialog-content" id="confirmContent"></div>
  <div class="mdui-dialog-actions">
    <button class="mdui-btn mdui-ripple" mdui-dialog-cancel>取消</button>
    <button class="mdui-btn mdui-ripple" id="confirmAction">确认</button>
  </div>
</div>

<div class="toolbar mdui-toolbar mdui-appbar-fixed" style="height:65px;">
  <a href="<?= $isNew ? 'index.php' : 'd.php?id=' . $recordId ?>" class="mdui-btn mdui-btn-icon" aria-label="返回">
    <i class="mdui-icon material-icons">chevron_left</i>
  </a>
  <h2>D</h2>
</div>

<div class="mdui-container">
    <br /><br />
    <div align="center">
        <h2><?= $isNew ? '新建' : '编辑' ?></h2>
        <p class="g">Record It.</p>
    </div>
    <br />

    <div class="tools mdui-center mdui-row" style="padding-bottom:17px">
        <h4 class="g" data-icon="widgets">更多操作</h4>
        <div class="mdui-col-xs-4" align="center">
            <div class="mdui-typo" id="hide-wrap">
                <button class="mdui-btn mdui-btn-icon mdui-color-theme-accent mdui-ripple"
                        id="hide-btn" <?= $isNew ? 'disabled' : '' ?> aria-label="隐藏">
                    <i class="mdui-icon material-icons">visibility_off</i>
                </button>
                <div class="mdui-text-color-theme-secondary mdui-m-t-1">隐藏</div>
            </div>
        </div>
        <div class="mdui-col-xs-4" align="center">
            <div class="mdui-typo" id="del-wrap">
                <button class="mdui-btn mdui-btn-icon mdui-color-theme-accent mdui-ripple"
                        id="del-btn" <?= $isNew ? 'disabled' : '' ?> aria-label="移入回收站">
                    <i class="mdui-icon material-icons">delete</i>
                </button>
                <div class="mdui-text-color-theme-secondary mdui-m-t-1">回收站</div>
            </div>
        </div>
        <div class="mdui-col-xs-4" align="center">
            <div class="mdui-typo" data-href="login.php?w=3">
                <button class="mdui-btn mdui-btn-icon mdui-color-theme-accent mdui-ripple" aria-label="退出">
                    <i class="mdui-icon material-icons">exit_to_app</i>
                </button>
                <div class="mdui-text-color-theme-secondary mdui-m-t-1">退出</div>
            </div>
        </div>
    </div><br />

    <div class="input-container">
        <form action="sever_w.php" method="post" enctype="multipart/form-data" id="diary-form">
            <?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= $isNew ? '' : $recordId ?>">

            <?php if (!$isNew): ?>
                <div style="width:90%"><input type="text" class="google-input" name="date"
                     value="<?= h($dateValue) ?>" aria-label="日期" style="width:100%"></div>
                <br /><br />
            <?php endif; ?>

            <div style="width:90%">
                <input type="number" class="google-input" name="sc" value="<?= $scValue ?>"
                       min="0" max="5" step="1" aria-label="心情评分" style="width:100%">
            </div><br /><br />

            <div class="tag-row">
                <select name="tag" mdui-select onchange="updateSelectedDisplay(this)" aria-label="心情标签">
                    <?php foreach ($options as $value => $data): ?>
                        <option value="<?= $value ?>" data-color="<?= h($data['color']) ?>"
                            <?= $tagValue === $value ? 'selected' : '' ?>><?= h($data['text']) ?></option>
                    <?php endforeach; ?>
                </select>
                <div id="selected-display" class="tag-preview">
                    <span id="color-dot" class="color-dot" style="background:<?= h($options[$tagValue]['color']) ?>"></span>
                    <span id="selected-text"><?= h($options[$tagValue]['text']) ?></span>
                </div>
            </div>

            <br />
            <textarea name="words" class="google-input" id="words" spellcheck="false"
                      aria-label="日记正文"><?= h($editorContent) ?></textarea>
            <div class="editor-meta">
                <span>支持 HTML 排版标签</span>
                <span id="word-count"></span>
            </div>

            <br /><br />
            <label>
                <input type="file" id="file" name="images[]" style="left:-9999px;position:absolute;" multiple
                       accept="image/jpeg,image/png,image/gif">
                <div class="mdui-chip">
                    <span class="mdui-chip-icon"><i class="mdui-icon material-icons">perm_media</i></span>
                    <span class="mdui-chip-title">选择图片(可选)</span>
                </div>
            </label>
            <span class="file-hint" id="file-hint"><?= $isNew ? '' : '已上传图片' . $imageCount . '张' ?></span>
            <div class="form-actions">
                <button type="submit" class="mdui-btn mdui-color-pink-a200 mdui-ripple"
                        style="border-radius:27px">保存</button>
            </div>
        </form>
    </div>
</div>

<script>
    function updateSelectedDisplay(select) {
        var option = select.options[select.selectedIndex];
        document.getElementById('color-dot').style.background = option.getAttribute('data-color');
        document.getElementById('selected-text').textContent = option.text;
    }

    (function () {
        var token = window.D ? window.D.token() : '';
        var recordId = <?= $recordId ?>;
        var isNew = <?= $isNew ? 'true' : 'false' ?>;
        var form = document.getElementById('diary-form');
        var textarea = document.getElementById('words');
        var counter = document.getElementById('word-count');
        var dirty = false;

        function updateCount() {
            var text = textarea.value.replace(/<[^>]*>/g, '').replace(/\s+/g, '');
            var length = Array.from ? Array.from(text).length : text.length;
            counter.textContent = length + ' 字';
        }
        updateCount();
        textarea.addEventListener('input', function () {
            dirty = true;
            updateCount();
        });
        form.addEventListener('input', function () { dirty = true; });
        form.addEventListener('change', function () { dirty = true; });
        form.addEventListener('submit', function () { dirty = false; });

        window.addEventListener('beforeunload', function (e) {
            if (!dirty) return;
            e.preventDefault();
            e.returnValue = '确定要离开吗？未保存的内容将丢失。';
            return e.returnValue;
        });

        var fileInput = document.getElementById('file');
        var fileHint = document.getElementById('file-hint');
        fileInput.addEventListener('change', function () {
            if (fileInput.files && fileInput.files.length) {
                fileHint.textContent = '已选择 ' + fileInput.files.length + ' 张图片';
            }
        });

        if (isNew) return;

        var dialog = new mdui.Dialog('#confirmDialog', {modal: true, closeOnEsc: true});
        function confirmGo(message, url) {
            document.getElementById('confirmContent').textContent = message;
            document.getElementById('confirmAction').onclick = function () {
                dirty = false;
                window.location.href = url;
            };
            dialog.open();
        }
        document.getElementById('hide-btn').addEventListener('click', function () {
            confirmGo('确认要隐藏这篇日记吗？', 'hid.php?id=' + recordId + '&token=' + encodeURIComponent(token));
        });
        document.getElementById('del-btn').addEventListener('click', function () {
            confirmGo('确认要将这篇日记移入回收站吗？', 'del.php?id=' + recordId + '&token=' + encodeURIComponent(token));
        });
    })();
</script>
<?php page_close(); ?>
