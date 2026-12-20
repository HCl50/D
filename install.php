<?php
/**
 * D 日记 · 安装 / 系统设置
 *
 * 首次访问：填写数据库、登录密钥与可选的 AI 配置，自动建表并生成 config.local.php。
 * 安装完成后：需登录后才能再次访问，用于修改数据库或 AI 配置。
 */
require_once __DIR__ . '/lib/app.php';
start_session();

$installed  = is_installed();
$isSettings = $installed && is_logged_in();

/* 已安装但未登录：不暴露任何配置表单 */
if ($installed && !$isSettings) {
    page_open('已安装 · D');
    ?>
    <div class="toolbar mdui-toolbar mdui-appbar-fixed" style="height:65px;">
        <h2>D</h2>
    </div>
    <div class="mdui-container">
        <br /><br />
        <div class="tools" style="padding:23px;">
            <h3 style="margin-top:0">系统已完成安装</h3>
            <p class="gary">如需修改数据库或 AI 配置，请先登录。</p>
            <p class="gary" style="font-size:13px">忘记登录密钥时，可在文件管理器中删除 config.local.php 后重新安装。</p>
            <p style="margin-top:18px"><a class="mdui-btn mdui-color-indigo-a200 mdui-ripple"
                style="border-radius:27px" href="login.php">去登录</a></p>
        </div>
    </div>
    <?php
    page_close();
    exit;
}

$errors  = [];
$success = false;
$current = app_config();

$defaults = [
    'db_host'       => $isSettings ? (string)$current['db']['host'] : 'localhost',
    'db_name'       => $isSettings ? (string)$current['db']['name'] : 'd',
    'db_user'       => $isSettings ? (string)$current['db']['user'] : '',
    'db_create'     => $isSettings ? false : true,
    'timezone'      => $isSettings ? (string)$current['app']['timezone'] : 'Asia/Shanghai',
    'ai_url'        => $isSettings ? (string)$current['ai']['url'] : 'https://api.siliconflow.cn/v1/chat/completions',
    'ai_model'      => $isSettings ? (string)$current['ai']['model'] : 'deepseek-ai/DeepSeek-V3.1',
    'ai_chat_model' => $isSettings ? (string)$current['ai']['chat_model'] : 'deepseek-ai/DeepSeek-V3.1',
];
$values = $defaults;

/* 运行环境检查 */
$phpOk = version_compare(PHP_VERSION, '7.4.0', '>=');
$requirements = [
    'PHP >= 7.4'   => $phpOk,
    'PDO MySQL'    => extension_loaded('pdo_mysql'),
    'mbstring'     => extension_loaded('mbstring'),
    'GD 图片处理'  => extension_loaded('gd'),
    'cURL'         => extension_loaded('curl'),
    'EXIF'         => extension_loaded('exif'),
];
$blocking = !$phpOk || !$requirements['PDO MySQL'];

/**
 * 连接数据库并按需创建库与表。
 *
 * @throws RuntimeException
 */
function install_database(string $host, string $name, string $user, string $pass, bool $createDb): PDO
{
    $baseDsn = build_mysql_dsn($host, '', 'utf8mb4');
    $dbDsn   = build_mysql_dsn($host, $name, 'utf8mb4');
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];

    $pdo = null;
    try {
        $pdo = new PDO($dbDsn, $user, $pass, $options);
    } catch (PDOException $e) {
        if (!$createDb) {
            throw new RuntimeException('无法连接数据库：' . $e->getMessage());
        }
        // 数据库可能尚不存在：先连接服务器并尝试创建
        $server = new PDO($baseDsn, $user, $pass, $options);
        $server->exec(
            'CREATE DATABASE IF NOT EXISTS `' . $name . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
        );
        $pdo = new PDO($dbDsn, $user, $pass, $options);
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS ds (
        id INT PRIMARY KEY,
        date VARCHAR(64) NOT NULL DEFAULT '',
        words LONGTEXT,
        sc INT NOT NULL DEFAULT 5,
        hid VARCHAR(16) NOT NULL DEFAULT '',
        num INT NOT NULL DEFAULT 0,
        image INT NOT NULL DEFAULT 0,
        tag INT NOT NULL DEFAULT 0,
        ai INT NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS ai (
        id INT PRIMARY KEY,
        content LONGTEXT,
        date DATETIME NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS chat (
        id INT NOT NULL,
        msgid INT NOT NULL,
        content LONGTEXT,
        time DATETIME NULL,
        role VARCHAR(20),
        PRIMARY KEY (id, msgid)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS del (
        id INT,
        date VARCHAR(64),
        words LONGTEXT,
        sc INT,
        hid VARCHAR(16)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    return $pdo;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valid($_POST['token'] ?? '')) {
        $errors[] = '页面已过期，请刷新后重试。';
    } else {
        $values['db_host']       = trim((string)($_POST['db_host'] ?? ''));
        $values['db_name']       = trim((string)($_POST['db_name'] ?? ''));
        $values['db_user']       = trim((string)($_POST['db_user'] ?? ''));
        $values['db_create']     = !empty($_POST['db_create']);
        $values['timezone']      = trim((string)($_POST['timezone'] ?? 'Asia/Shanghai'));
        $values['ai_url']        = trim((string)($_POST['ai_url'] ?? ''));
        $values['ai_model']      = trim((string)($_POST['ai_model'] ?? ''));
        $values['ai_chat_model'] = trim((string)($_POST['ai_chat_model'] ?? ''));

        $dbPass     = (string)($_POST['db_pass'] ?? '');
        $password   = (string)($_POST['password'] ?? '');
        $password2  = (string)($_POST['password2'] ?? '');
        $aiKey      = (string)($_POST['ai_key'] ?? '');
        $aiKeyClear = !empty($_POST['ai_key_clear']);

        if ($values['db_host'] === '') {
            $errors[] = '请填写数据库地址。';
        }
        if (!preg_match('/^[A-Za-z0-9_]+$/', $values['db_name'])) {
            $errors[] = '数据库名只能包含字母、数字和下划线。';
        }
        if ($values['db_user'] === '') {
            $errors[] = '请填写数据库用户名。';
        }
        if (!in_array($values['timezone'], timezone_identifiers_list(), true)) {
            $errors[] = '时区不合法，请填写如 Asia/Shanghai。';
        }
        if ($values['ai_url'] !== '' && !filter_var($values['ai_url'], FILTER_VALIDATE_URL)) {
            $errors[] = 'AI 接口地址格式不正确。';
        }
        if ($values['ai_model'] === '') {
            $values['ai_model'] = 'deepseek-ai/DeepSeek-V3.1';
        }
        if ($values['ai_chat_model'] === '') {
            $values['ai_chat_model'] = 'deepseek-ai/DeepSeek-V3.1';
        }

        // 密码：首次安装必填；设置模式下留空表示保持不变
        if (!$isSettings || $password !== '') {
            if (mb_strlen($password, 'UTF-8') < 6) {
                $errors[] = '登录密钥至少需要 6 个字符。';
            } elseif ($password !== $password2) {
                $errors[] = '两次输入的登录密钥不一致。';
            }
        }

        if ($isSettings) {
            if ($dbPass === '') {
                $dbPass = (string)$current['db']['pass'];
            }
            if ($aiKeyClear) {
                $aiKey = '';
            } elseif ($aiKey === '') {
                $aiKey = (string)$current['ai']['key'];
            }
        }

        if (empty($errors)) {
            try {
                install_database(
                    $values['db_host'],
                    $values['db_name'],
                    $values['db_user'],
                    $dbPass,
                    (bool)$values['db_create']
                );

                // 上传目录
                $uploadDir = __DIR__ . '/upload';
                foreach ([$uploadDir, $uploadDir . '/thumbs'] as $dir) {
                    if (!is_dir($dir)) {
                        @mkdir($dir, 0755, true);
                    }
                }
                if (!is_dir($uploadDir) || !is_writable($uploadDir)) {
                    $errors[] = 'upload 目录不可写，请检查目录权限。';
                }

                // 默认提示词
                $customPrompt = __DIR__ . '/system_prompt.txt';
                $defaultPrompt = __DIR__ . '/system_prompt.default.txt';
                if (!is_file($customPrompt) && is_file($defaultPrompt)) {
                    @copy($defaultPrompt, $customPrompt);
                }

                if (empty($errors)) {
                    $passwordHash = $isSettings
                        ? ($password !== '' ? md5($password) : (string)$current['auth']['password_hash'])
                        : md5($password);

                    $configData = [
                        'installed' => true,
                        'app' => [
                            'timezone' => $values['timezone'],
                        ],
                        'db' => [
                            'host'    => $values['db_host'],
                            'name'    => $values['db_name'],
                            'user'    => $values['db_user'],
                            'pass'    => $dbPass,
                            'charset' => 'utf8mb4',
                            'fallbacks' => [],
                        ],
                        'auth' => [
                            'password_hash' => $passwordHash,
                        ],
                        'ai' => [
                            'url'        => $values['ai_url'],
                            'key'        => $aiKey,
                            'model'      => $values['ai_model'],
                            'chat_model' => $values['ai_chat_model'],
                        ],
                    ];

                    $configPath = __DIR__ . '/config.local.php';
                    $tmpPath = $configPath . '.tmp';
                    $content = "<?php\n// 由 install.php 自动生成，请勿提交到版本库\nreturn "
                        . var_export($configData, true) . ";\n";

                    if (@file_put_contents($tmpPath, $content) === false || !@rename($tmpPath, $configPath)) {
                        @unlink($tmpPath);
                        $errors[] = '无法写入 config.local.php，请检查目录权限。';
                    } else {
                        @chmod($configPath, 0640);
                        clear_stats_cache();
                        if ($isSettings) {
                            $_SESSION['password'] = $passwordHash;
                            $success = true;
                        } else {
                            $success = true;
                        }
                    }
                }
            } catch (Throwable $e) {
                app_log('安装失败：' . $e->getMessage());
                $errors[] = '安装失败：' . $e->getMessage();
            }
        }
    }
}

$extraHead = <<<'HTML'
<style>
    .install-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 0 16px; }
    .field { margin: 14px 0; }
    .field > span { display: block; margin: 0 0 6px 8px; font-size: 13px; color: gray; }
    .field .google-input { width: 100%; }
    .checkbox-row { display: flex; align-items: center; gap: 8px; margin: 14px 0 4px; font-size: 14px; }
    .checkbox-row input { width: 17px; height: 17px; }
    .req-list { display: flex; flex-wrap: wrap; gap: 8px 16px; margin: 6px 0 0; padding: 0; list-style: none; font-size: 13px; }
    .req-list li { display: flex; align-items: center; gap: 6px; }
    .req-ok { color: #2e9e5b; }
    .req-bad { color: #d14b4b; }
    .install-errors {
        margin: 12px 0;
        padding: 12px 16px;
        border-radius: 17px;
        background: rgba(209, 75, 75, .10);
        color: #c0392b;
        font-size: 14px;
        line-height: 1.7;
    }
    .install-success {
        margin: 12px 0;
        padding: 14px 18px;
        border-radius: 17px;
        background: rgba(46, 158, 91, .12);
        color: #247a46;
        font-size: 14px;
    }
    .install-actions { display: flex; justify-content: flex-end; gap: 10px; padding: 8px 0 4px; }
    .install-note { font-size: 12px; color: gray; margin-top: 10px; line-height: 1.7; }
    @media (max-width: 640px) {
        .install-grid { grid-template-columns: 1fr; gap: 0; }
    }
</style>
HTML;

page_open(($isSettings ? '系统设置' : '安装') . ' · D', $extraHead);
?>
<div class="toolbar mdui-toolbar mdui-appbar-fixed" style="height:65px;">
  <h2><?= $isSettings ? '系统设置' : 'D' ?></h2>
</div>

<div class="mdui-container">
    <br /><br />
    <div align="center">
        <h2><?= $isSettings ? '系统设置' : '初始化 D' ?></h2>
        <p class="g"><?= $isSettings ? '修改数据库与 AI 配置' : '几步完成部署，开始记录' ?></p>
    </div>
    <br />

    <?php if (!$isSettings): ?>
        <div class="tools mdui-center">
            <h4 class="g" data-icon="checklist">运行环境</h4>
            <ul class="req-list">
                <?php foreach ($requirements as $label => $ok): ?>
                    <li class="<?= $ok ? 'req-ok' : 'req-bad' ?>">
                        <i class="mdui-icon material-icons" style="font-size:18px"><?= $ok ? 'check_circle' : 'error_outline' ?></i>
                        <?= h($label) ?>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p class="install-note">至少需要 PHP 7.4 与 PDO MySQL。GD 用于图片压缩，cURL 用于 AI 功能。</p>
            <p class="install-note">当前 PHP 版本：<?= h(PHP_VERSION) ?>，已适配 PHP 8.4。</p>
        </div>
        <br />
    <?php endif; ?>

    <div class="tools mdui-center" style="padding-bottom:23px">
        <h4 class="g" data-icon="storage">数据库</h4>

        <?php if (!empty($errors)): ?>
            <div class="install-errors">
                <?php foreach ($errors as $error): ?>
                    <div><?= h($error) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="install-success">
                <?php if ($isSettings): ?>
                    配置已保存。
                <?php else: ?>
                    安装完成。现在可以前往 <a href="login.php">登录页</a> 使用你设置的密钥登录。
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (!$success || $isSettings): ?>
        <form method="post" action="install.php">
            <?= csrf_field() ?>

            <div class="install-grid">
                <label class="field">
                    <span>数据库地址</span>
                    <input class="google-input" type="text" name="db_host" required
                           value="<?= h($values['db_host']) ?>" placeholder="localhost">
                </label>
                <label class="field">
                    <span>数据库名</span>
                    <input class="google-input" type="text" name="db_name" required
                           value="<?= h($values['db_name']) ?>" placeholder="d">
                </label>
                <label class="field">
                    <span>数据库用户名</span>
                    <input class="google-input" type="text" name="db_user" required
                           value="<?= h($values['db_user']) ?>" autocomplete="username">
                </label>
                <label class="field">
                    <span>数据库密码<?= $isSettings ? '（留空保持不变）' : '' ?></span>
                    <input class="google-input" type="password" name="db_pass"
                           autocomplete="new-password" placeholder="<?= $isSettings ? '留空保持不变' : '' ?>">
                </label>
            </div>

            <label class="checkbox-row">
                <input type="checkbox" name="db_create" value="1" <?= $values['db_create'] ? 'checked' : '' ?>>
                <span>数据库不存在时自动创建（需要账号有 CREATE 权限）</span>
            </label>

            <div class="install-grid">
                <label class="field">
                    <span>时区</span>
                    <input class="google-input" type="text" name="timezone" required
                           value="<?= h($values['timezone']) ?>" placeholder="Asia/Shanghai">
                </label>
                <label class="field">
                    <span>登录密钥<?= $isSettings ? '（留空保持不变）' : '' ?></span>
                    <input class="google-input" type="password" name="password"
                           autocomplete="new-password" <?= $isSettings ? '' : 'required' ?>
                           placeholder="<?= $isSettings ? '留空保持不变' : '至少 6 个字符' ?>">
                </label>
                <label class="field">
                    <span>确认登录密钥</span>
                    <input class="google-input" type="password" name="password2"
                           autocomplete="new-password" placeholder="再次输入">
                </label>
            </div>

            <br />
            <h4 class="g" data-icon="smart_toy">AI 配置（可选）</h4>

            <label class="field">
                <span>接口地址</span>
                <input class="google-input" type="url" name="ai_url"
                       value="<?= h($values['ai_url']) ?>">
            </label>
            <label class="field">
                <span>API Key<?= $isSettings ? '（留空保持不变）' : '' ?></span>
                <input class="google-input" type="password" name="ai_key"
                       autocomplete="new-password" placeholder="<?= $isSettings ? '留空保持不变' : '可稍后填写' ?>">
            </label>
            <?php if ($isSettings): ?>
                <label class="checkbox-row">
                    <input type="checkbox" name="ai_key_clear" value="1">
                    <span>清除已保存的 API Key</span>
                </label>
            <?php endif; ?>

            <div class="install-grid">
                <label class="field">
                    <span>分析模型</span>
                    <input class="google-input" type="text" name="ai_model"
                           value="<?= h($values['ai_model']) ?>">
                </label>
                <label class="field">
                    <span>深聊模型</span>
                    <input class="google-input" type="text" name="ai_chat_model"
                           value="<?= h($values['ai_chat_model']) ?>">
                </label>
            </div>

            <div class="install-actions">
                <button type="submit" class="mdui-btn mdui-color-pink-a200 mdui-ripple"
                        style="border-radius:27px" <?= $blocking ? 'disabled' : '' ?>>
                    <?= $isSettings ? '保存配置' : '开始安装' ?>
                </button>
            </div>

            <p class="install-note">
                配置会写入 <code>config.local.php</code>，该文件不会进入版本库。
                安装完成后，本页面需要登录才能再次访问，可用于修改数据库或 AI 配置。
            </p>
        </form>
        <?php endif; ?>
    </div>
</div>
<?php page_close(); ?>
