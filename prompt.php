<?php
require_once __DIR__ . '/lib/app.php';
require_login();

$promptPath = __DIR__ . '/system_prompt.txt';
$hasCustomPrompt = is_file($promptPath);
$prompt = load_system_prompt();

$extraHead = <<<'HTML'
<style>
    textarea.google-input {
        width: 100%;
        min-height: 50vh;
        padding: 17px;
        border-radius: 17px;
        font-size: 15px;
        line-height: 1.65;
    }
    .prompt-actions { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 8px 4px 30px; }
    .prompt-status { font-size: 13px; color: gray; }
</style>
HTML;

page_open('D - 提示词编辑', $extraHead);
?>
<div class="toolbar mdui-toolbar mdui-appbar-fixed" style="height:65px;">
  <a href="index.php" class="mdui-btn mdui-btn-icon" aria-label="返回">
    <i class="mdui-icon material-icons">chevron_left</i>
  </a>
  <h2>编辑提示词</h2>
</div>

<div class="mdui-container">
    <br /><br />
    <form action="sever_edit_prompt.php" method="post">
        <?= csrf_field() ?>
        <textarea name="prompt" class="google-input" spellcheck="false"
                  aria-label="系统提示词"><?= h($prompt) ?></textarea>
        <br />
        <div class="prompt-actions">
            <span class="prompt-status">
                <?php
                $w = (string)($_GET['w'] ?? '');
                if ($w === '1') {
                    echo '提示词已更新';
                } elseif ($w === '2') {
                    echo '提示词未更新，系统错误或内容未修改';
                } elseif ($w === '3') {
                    echo '已恢复默认提示词';
                }
                ?>
            </span>
            <span style="display:flex;gap:10px;align-items:center">
                <?php if ($hasCustomPrompt): ?>
                    <button type="submit" name="action" value="reset"
                            class="mdui-btn mdui-ripple" style="border-radius:27px"
                            onclick="return confirm('确定恢复默认提示词吗？')">恢复默认</button>
                <?php endif; ?>
                <button type="submit" name="action" value="save"
                        class="mdui-btn mdui-color-pink-a200 mdui-ripple"
                        style="border-radius:27px">保存</button>
            </span>
        </div>
    </form>
</div>
<?php page_close(); ?>
