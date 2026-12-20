<?php
/**
 * D 日记 · 公共库
 *
 * 统一处理：错误日志、会话、鉴权、数据库连接、CSRF、HTML 转义、
 * 日记渲染、图片上传、页面骨架等。所有页面只需 require 本文件。
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

/** @return array 读取全局配置（单例） */
function app_config(): array
{
    static $config = null;
    if ($config === null) {
        $config = require __DIR__ . '/../config.php';
    }
    return $config;
}

/** 记录错误，不向用户暴露细节 */
function app_log(string $message): void
{
    error_log('[D] ' . $message);
}

/** 清除统计缓存，写操作后保证数据立即生效 */
function clear_stats_cache(): void
{
    $file = app_config()['cache']['diary_stats'] ?? '';
    if ($file !== '' && is_file($file) && !@unlink($file)) {
        app_log('无法删除统计缓存：' . $file);
    }
}

/** HTML 转义 */
function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** 将值安全地嵌入 <script> */
function js_str($value): string
{
    return json_encode(
        $value,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE
    );
}

/* --------------------------------------------------------------------------
 * 会话与鉴权
 * ------------------------------------------------------------------------ */

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $config = app_config();
    @ini_set('session.use_strict_mode', '1');
    @ini_set('session.use_only_cookies', '1');
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params([
            'lifetime' => (int)$config['auth']['session_lifetime'],
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        ]);
    } else {
        session_set_cookie_params((int)$config['auth']['session_lifetime'], '/');
    }
    session_start();
}

/** 是否已完成安装（存在 config.local.php 或环境变量提供了账号与密钥） */
function is_installed(): bool
{
    return !empty(app_config()['installed']);
}

function is_logged_in(): bool
{
    start_session();
    $hash = (string)app_config()['auth']['password_hash'];
    if ($hash === '') {
        return false;
    }
    $current = isset($_SESSION['password']) ? (string)$_SESSION['password'] : '';
    return $current !== '' && hash_equals($hash, $current);
}

/** 页面级鉴权：未安装跳转安装页，未登录跳转登录页 */
function require_login(): void
{
    if (!is_installed()) {
        header('Location: install.php');
        exit;
    }
    if (!is_logged_in()) {
        header('Location: login.php?w=2');
        exit;
    }
}

/** 接口级鉴权：未安装返回 503，未登录返回 401 */
function require_login_api(bool $json = true, int $status = 401): void
{
    if (!is_installed()) {
        http_response_code(503);
        if ($json) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => '系统尚未安装']);
        } else {
            echo '系统尚未安装';
        }
        exit;
    }
    if (is_logged_in()) {
        return;
    }
    http_response_code($status);
    if ($json) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => '未授权访问']);
    } else {
        echo '未授权访问';
    }
    exit;
}

/* --------------------------------------------------------------------------
 * CSRF
 * ------------------------------------------------------------------------ */

function csrf_token(): string
{
    start_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return (string)$_SESSION['csrf'];
}

function csrf_valid($token): bool
{
    return is_string($token) && $token !== '' && hash_equals(csrf_token(), $token);
}

function csrf_field(): string
{
    return '<input type="hidden" name="token" value="' . h(csrf_token()) . '">';
}

function csrf_meta(): string
{
    return '<meta name="csrf-token" content="' . h(csrf_token()) . '">';
}

/** 校验写操作请求，失败直接结束 */
function csrf_check(): void
{
    $token = $_POST['token'] ?? $_GET['token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!csrf_valid($token)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo '请求已过期，请刷新页面后重试';
        exit;
    }
}

/* --------------------------------------------------------------------------
 * 数据库
 * ------------------------------------------------------------------------ */

/** 构建 MySQL DSN，支持 host 中携带端口（如 127.0.0.1:3306） */
function build_mysql_dsn(string $host, string $dbName = '', string $charset = 'utf8mb4'): string
{
    $port = '';
    if (preg_match('/^([^:]+):(\d+)$/', $host, $m)) {
        $host = $m[1];
        $port = ';port=' . (int)$m[2];
    }
    $dsn = 'mysql:host=' . $host . $port . ';charset=' . $charset;
    if ($dbName !== '') {
        $dsn .= ';dbname=' . $dbName;
    }
    return $dsn;
}

/** @return PDO 单例连接；自动兼容旧部署的不同账号 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $config = app_config()['db'];
    if ((string)$config['user'] === '') {
        throw new RuntimeException('数据库尚未配置，请先访问 install.php');
    }
    $candidates = [[
        'user' => $config['user'],
        'pass' => $config['pass'],
    ]];
    foreach ($config['fallbacks'] as $fallback) {
        $candidates[] = $fallback;
    }

    $dsn = build_mysql_dsn(
        (string)$config['host'],
        (string)$config['name'],
        (string)$config['charset']
    );

    $lastError = null;
    foreach ($candidates as $candidate) {
        try {
            $pdo = new PDO($dsn, $candidate['user'], $candidate['pass'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            return $pdo;
        } catch (PDOException $e) {
            $lastError = $e;
            app_log('数据库连接失败（账号 ' . $candidate['user'] . '）：' . $e->getMessage());
        }
    }

    throw new RuntimeException('数据库连接失败', 0, $lastError);
}

/** 按 id 读取一篇日记 */
function get_diary($id): ?array
{
    $id = (int)$id;
    if ($id <= 0) {
        return null;
    }
    $stmt = db()->prepare('SELECT * FROM ds WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** 读取当前可展示的日记（排除隐藏） */
function get_visible_diaries(): array
{
    return db()->query("SELECT * FROM ds WHERE hid != 'hid' ORDER BY id DESC")->fetchAll();
}

/** 关键词搜索（转义 LIKE 通配符，排除隐藏日记） */
function search_diaries(string $keyword): array
{
    $keyword = trim($keyword);
    if ($keyword === '') {
        return [];
    }
    $like = '%' . addcslashes($keyword, '\\%_') . '%';
    $stmt = db()->prepare(
        "SELECT id, date, sc, num, image, tag, ai FROM ds
         WHERE hid != 'hid' AND (words LIKE ? OR date LIKE ?)
         ORDER BY id DESC LIMIT 300"
    );
    $stmt->execute([$like, $like]);
    return $stmt->fetchAll();
}

/* --------------------------------------------------------------------------
 * 通用文本 / HTML 工具
 * ------------------------------------------------------------------------ */

/** 拆分 “2024-01-02 星期二 03:04:05pm” */
function split_diary_date($date): array
{
    $parts = preg_split('/\s+/', trim((string)$date));
    return [
        'date'    => $parts[0] ?? '',
        'weekday' => $parts[1] ?? '',
        'time'    => $parts[2] ?? '',
    ];
}

/** 统计正文字数（忽略 HTML 标签与空白） */
function count_text_chars($html): int
{
    $text = strip_tags((string)$html);
    $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $cleanText = preg_replace('/\s+/u', '', $decoded);
    return mb_strlen($cleanText, 'UTF-8');
}

/** 保留排版标签，移除可执行内容，防止存储型 XSS */
function sanitize_html($html): string
{
    $html = (string)$html;

    // 移除脚本 / 样式 / 内嵌对象及其内容
    $html = preg_replace('#<\s*(script|style|iframe|object|embed|link|meta)[^>]*>.*?<\s*/\s*\1\s*>#is', '', $html);
    $html = preg_replace('#<\s*(script|style|iframe|object|embed|link|meta)[^>]*/?>#i', '', $html);

    // 移除内联事件处理器
    $html = preg_replace('#\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html);

    // 移除 javascript: 协议
    $html = preg_replace('#(href|src)\s*=\s*(["\'])\s*javascript:[^"\']*\2#i', '$1="#"', $html);

    return $html;
}

/** 为单换行补充空行，保持原有阅读节奏 */
function process_single_line_breaks($input): string
{
    $pattern = '/(?<!<br \/>)<br \/>(?!<br \/>)/';
    return preg_replace($pattern, '<br /><br />', (string)$input);
}

/* --------------------------------------------------------------------------
 * 主题
 * ------------------------------------------------------------------------ */

/** 是否深色：与原逻辑一致（7:00-18:59 浅色，其余深色） */
function is_dark(): bool
{
    $hour = (int)date('G');
    return !($hour > 6 && $hour < 19);
}

/* --------------------------------------------------------------------------
 * 列表渲染
 * ------------------------------------------------------------------------ */

/**
 * 渲染一条日记列表项。
 *
 * @param array $row  日记记录
 * @param array $opts search: 搜索关键词；variant: index|search
 */
function render_diary_item(array $row, array $opts = []): string
{
    $id      = (int)($row['id'] ?? 0);
    $search  = $opts['search'] ?? null;
    $variant = $opts['variant'] ?? 'index';

    $d = split_diary_date($row['date'] ?? '');
    $dateLabel = trim($d['date'] . ' ' . $d['weekday']);
    $timeLabel = $d['time'];
    $sc        = (int)($row['sc'] ?? 0);
    $num       = (int)($row['num'] ?? 0);
    $image     = (int)($row['image'] ?? 0);
    $tag       = (int)($row['tag'] ?? 0);
    $hasAi     = (int)($row['ai'] ?? 0) === 1;

    $icon = $image === 0 ? 'gesture' : 'camera';
    if ($variant === 'search') {
        $icon = $image === 0 ? 'book' : 'perm_media';
    } elseif ($sc === 0) {
        $icon = 'bubble_chart';
    }

    $href = 'd.php?id=' . $id;
    if ($variant === 'search' && $search !== null && $search !== '') {
        $href .= '&search=' . rawurlencode((string)$search);
    }

    $titleHtml = h($dateLabel);
    if ($variant !== 'search') {
        if ($hasAi) {
            $titleHtml .= '<sup><i class="mdui-icon material-icons">free_breakfast</i></sup>';
        }
        if ($tag !== 0) {
            $titleHtml = '<div class="title-marker" data-color="' . $tag . '">' . $titleHtml . '</div>';
        }
    }

    $meta = '<span>' . h($timeLabel) . '&nbsp;&nbsp;&nbsp;*' . $sc
        . '&nbsp;&nbsp;&nbsp;&nbsp;' . $num . '字&nbsp;&nbsp;[' . $id . ']</span>';

    return '<li class="mdui-list-item mdui-ripple" data-href="' . h($href) . '" role="link" tabindex="0">'
        . '<i class="mdui-list-item-icon mdui-icon material-icons">' . $icon . '</i>'
        . '<div class="mdui-list-item-content">' . $titleHtml
        . '<div class="mdui-list-item-text mdui-list-item-one-line">' . $meta . '</div>'
        . '</div></li>';
}

/** 空状态提示 */
function render_empty(string $text, string $icon = 'inbox'): string
{
    return '<div class="empty-state"><i class="mdui-icon material-icons">' . h($icon) . '</i>'
        . '<p>' . h($text) . '</p></div>';
}

/** 渲染搜索结果片段（供搜索页与接口复用） */
function render_search_results(string $keyword): string
{
    $keyword = trim($keyword);
    if ($keyword === '') {
        return '';
    }
    $rows = search_diaries($keyword);
    $html = '<b>共' . count($rows) . '个结果</b><br /><br />';
    if (empty($rows)) {
        return $html . render_empty('没有找到包含该关键词的日记', 'search_off');
    }
    $html .= '<ul class="mdui-list">';
    foreach ($rows as $row) {
        $html .= render_diary_item($row, ['variant' => 'search', 'search' => $keyword]);
    }
    return $html . '</ul>';
}

/* --------------------------------------------------------------------------
 * 页面骨架
 * ------------------------------------------------------------------------ */

/**
 * 输出文档头与 <body> 起始标签。
 * $extraHead 用于追加页面专属的 <link>/<script>/<style>。
 */
function page_open(string $title, string $extraHead = '', string $bodyClass = 'mdui-appbar-with-toolbar'): void
{
    $dark = is_dark();
    $bodyClass = trim($bodyClass . ($dark ? ' mdui-theme-layout-dark' : ''));
    $themeColor = $dark ? 'rgb(21,19,23)' : 'rgb(236,230,238)';

    echo '<!DOCTYPE html>' . "\n";
    echo '<html lang="zh-CN" data-theme="' . ($dark ? 'dark' : 'light') . '">' . "\n<head>\n";
    echo '<meta charset="utf-8">' . "\n";
    echo '<title>' . h($title) . '</title>' . "\n";
    echo '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">' . "\n";
    echo '<meta name="theme-color" content="' . $themeColor . '">' . "\n";
    echo csrf_meta() . "\n";
    echo '<link rel="stylesheet" href="assets/vendor/mdui.min.css?v=1">' . "\n";
    echo '<link rel="stylesheet" href="assets/vendor/mdui.css?v=1">' . "\n";
    echo '<link rel="stylesheet" href="assets/theme.css?v=4">' . "\n";
    if ($extraHead !== '') {
        echo $extraHead . "\n";
    }
    echo '<script src="assets/vendor/mdui.min.js?v=1"></script>' . "\n";
    echo '<script src="assets/theme.js?v=4"></script>' . "\n";
    echo "</head>\n";
    echo '<body class="' . h($bodyClass) . '">' . "\n";
}

function page_close(): void
{
    echo "\n</body>\n</html>\n";
}

/** 重定向并结束 */
function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/* --------------------------------------------------------------------------
 * 图片上传
 * ------------------------------------------------------------------------ */

/** 处理上传图片：校验类型 / 尺寸，纠正方向并压缩为 jpg */
function save_uploaded_images(array $files, int $id, int $startCount = 0): int
{
    $config = app_config()['upload'];
    $dir = $config['dir'];
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        app_log('无法创建上传目录：' . $dir);
        return 0;
    }

    $names = $files['name'] ?? null;
    if ($names === null) {
        return 0;
    }
    $isBatch = is_array($names);
    $count = $isBatch ? count($names) : 1;
    $saved = 0;
    $sequence = $startCount + 1;

    for ($i = 0; $i < $count; $i++) {
        $error = $isBatch ? ($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) : ($files['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error !== UPLOAD_ERR_OK) {
            continue;
        }

        $tmp  = $isBatch ? $files['tmp_name'][$i] : $files['tmp_name'];
        $size = $isBatch ? (int)$files['size'][$i] : (int)$files['size'];
        if ($size <= 0 || $size > (int)$config['max_bytes']) {
            app_log('图片超出大小限制：' . $size);
            continue;
        }
        if (!is_uploaded_file($tmp)) {
            continue;
        }

        // 跳过已存在的序号，避免覆盖历史图片
        while (is_file($dir . '/' . $id . '_' . $sequence . '.jpg')) {
            $sequence++;
        }

        $target = $dir . '/' . $id . '_' . $sequence . '.jpg';
        if (convert_image_to_jpeg($tmp, $target, (int)$config['jpeg_quality'])) {
            $saved++;
            $sequence++;
        }
    }

    return $saved;
}

/** 将上传图片解码、纠正方向后压缩保存为 jpeg */
function convert_image_to_jpeg(string $source, string $target, int $quality): bool
{
    if (!function_exists('imagecreatefromjpeg')) {
        app_log('GD 扩展不可用，无法处理图片');
        return false;
    }

    $info = @getimagesize($source);
    if ($info === false) {
        app_log('无法识别的图片文件：' . basename($source));
        return false;
    }

    switch ($info[2]) {
        case IMAGETYPE_JPEG:
            $image = @imagecreatefromjpeg($source);
            break;
        case IMAGETYPE_PNG:
            $image = @imagecreatefrompng($source);
            break;
        case IMAGETYPE_GIF:
            $image = @imagecreatefromgif($source);
            break;
        default:
            app_log('不支持的图片类型：' . $info[2]);
            return false;
    }

    if (!$image) {
        app_log('图片解码失败：' . basename($source));
        return false;
    }

    // 修正 EXIF 方向（PHP 8 下 imagerotate 失败时保留原图）
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $exif = @exif_read_data($source);
        if (!empty($exif['Orientation'])) {
            $rotation = 0;
            switch ((int)$exif['Orientation']) {
                case 3:
                    $rotation = 180;
                    break;
                case 6:
                    $rotation = -90;
                    break;
                case 8:
                    $rotation = 90;
                    break;
            }
            if ($rotation !== 0) {
                $rotated = @imagerotate($image, $rotation, 0);
                if ($rotated !== false) {
                    if (PHP_VERSION_ID < 80000) {
                        imagedestroy($image);
                    }
                    $image = $rotated;
                }
            }
        }
    }

    // 限制长边尺寸，降低存储与带宽（保持等比）
    $maxDimension = (int)(app_config()['upload']['max_dimension'] ?? 2560);
    if ($maxDimension > 0 && function_exists('imagescale')) {
        $width  = imagesx($image);
        $height = imagesy($image);
        if (max($width, $height) > $maxDimension) {
            $scaled = $width >= $height
                ? @imagescale($image, $maxDimension)
                : @imagescale($image, -1, $maxDimension);
            if ($scaled) {
                if (PHP_VERSION_ID < 80000) {
                    imagedestroy($image);
                }
                $image = $scaled;
            }
        }
    }

    // 透明背景填白，避免 PNG/GIF 变黑
    if ($info[2] === IMAGETYPE_PNG || $info[2] === IMAGETYPE_GIF) {
        $width  = imagesx($image);
        $height = imagesy($image);
        $canvas = imagecreatetruecolor($width, $height);
        if ($canvas) {
            $white = imagecolorallocate($canvas, 255, 255, 255);
            imagefilledrectangle($canvas, 0, 0, $width, $height, $white);
            imagecopy($canvas, $image, 0, 0, 0, 0, $width, $height);
            if (PHP_VERSION_ID < 80000) {
                imagedestroy($image);
            }
            $image = $canvas;
        }
    }

    $result = imagejpeg($image, $target, $quality);
    if (PHP_VERSION_ID < 80000) {
        imagedestroy($image);
    }
    return (bool)$result;
}

/** 读取某篇日记实际存在的图片列表 */
function list_diary_images(int $id, int $maxCount): array
{
    $images = [];
    if ($id <= 0) {
        return $images;
    }
    $maxCount = min(500, max(0, $maxCount));
    for ($i = 1; $i <= $maxCount; $i++) {
        $path = 'upload/' . $id . '_' . $i . '.jpg';
        if (is_file(__DIR__ . '/../' . $path)) {
            $images[] = $path;
        }
    }
    return $images;
}

/* --------------------------------------------------------------------------
 * AI
 * ------------------------------------------------------------------------ */

/** 读取系统提示词：优先用户自定义文件，其次默认提示词 */
function load_system_prompt(): string
{
    $root = dirname(__DIR__);
    $custom = $root . '/system_prompt.txt';
    if (is_file($custom)) {
        $content = trim((string)file_get_contents($custom));
        if ($content !== '') {
            return $content;
        }
    }
    $default = $root . '/system_prompt.default.txt';
    if (is_file($default)) {
        $content = trim((string)file_get_contents($default));
        if ($content !== '') {
            return $content;
        }
    }
    return '你是一位温柔、敏锐、克制的日记陪伴者。请用中文回应，真诚而具体，不过度说教。';
}

/**
 * 调用大模型（非流式），带重试。
 *
 * @throws RuntimeException
 */
function ai_request(array $messages, array $overrides = []): string
{
    $config = app_config()['ai'];
    if ((string)$config['key'] === '') {
        throw new RuntimeException('尚未配置 AI API Key，请在 install.php 或提示词设置中配置');
    }
    $payload = array_merge([
        'model'       => $config['model'],
        'messages'    => $messages,
        'temperature' => 0.5,
        'max_tokens'  => 1750,
        'top_p'       => 0.9,
        'stream'      => false,
    ], $overrides);

    $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
    if ($body === false) {
        throw new RuntimeException('请求编码失败');
    }

    $lastError = '未知错误';
    for ($attempt = 1; $attempt <= 3; $attempt++) {
        $ch = curl_init($config['url']);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $config['key'],
            ],
            CURLOPT_TIMEOUT        => 180,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        if (PHP_VERSION_ID < 80000) {
            curl_close($ch);
        }

        if ($curlError === '' && $httpCode === 200 && is_string($response) && $response !== '') {
            $data = json_decode($response, true);
            if (isset($data['choices'][0]['message']['content'])) {
                return (string)$data['choices'][0]['message']['content'];
            }
            $lastError = '响应格式异常';
        } else {
            $lastError = $curlError !== '' ? $curlError : ('HTTP ' . $httpCode);
        }

        app_log('AI 请求失败（第 ' . $attempt . ' 次）：' . $lastError);
        if ($attempt < 3) {
            sleep(1);
        }
    }

    throw new RuntimeException($lastError);
}

/* 兜底异常处理：避免向用户输出堆栈或白屏 */
set_exception_handler(static function (Throwable $e): void {
    app_log('未捕获异常：' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());

    $message = '系统暂时不可用，请稍后再试';
    if (headers_sent()) {
        echo '<div style="margin:20px auto;max-width:620px;padding:14px 18px;border-radius:17px;'
            . 'text-align:center;font-family:sans-serif;background:#f4f4f4;color:#333">' . $message . '</div>';
        return;
    }

    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1"><title>D</title></head>'
        . '<body style="margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;'
        . 'background:rgb(236,230,238);color:#000;font-family:sans-serif">'
        . '<div style="padding:24px 28px;border-radius:27px;background:rgb(253,247,255);text-align:center">'
        . $message . '</div></body></html>';
});
