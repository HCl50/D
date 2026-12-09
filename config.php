<?php
/**
 * D 日记 · 基础配置
 *
 * 这里只放"可以公开"的默认值。
 * 数据库账号、登录密钥、AI API Key 等敏感信息由 install.php 写入 config.local.php，
 * config.local.php 已被 .gitignore 忽略，不会进入版本库。
 *
 * 也可以通过环境变量覆盖（优先级高于 config.local.php）：
 *   D_DB_HOST / D_DB_NAME / D_DB_USER / D_DB_PASS
 *   D_AUTH_HASH / D_AI_URL / D_AI_KEY / D_AI_MODEL / D_AI_CHAT_MODEL
 *   D_TIMEZONE
 */

$env = static function (string $key, string $default = ''): string {
    $value = getenv($key);
    return ($value === false || $value === '') ? $default : $value;
};

$config = [
    'installed' => false,

    'app' => [
        'name'     => 'D',
        'timezone' => 'Asia/Shanghai',
    ],

    'db' => [
        'host'    => 'localhost',
        'name'    => 'd',
        'user'    => '',
        'pass'    => '',
        'charset' => 'utf8mb4',
        'fallbacks' => [],
    ],

    'auth' => [
        // 访问密钥的 md5 值，由 install.php 生成
        'password_hash'    => '',
        'session_lifetime' => 86400,
    ],

    'ai' => [
        'url'        => 'https://api.siliconflow.cn/v1/chat/completions',
        'key'        => '',
        'model'      => 'deepseek-ai/DeepSeek-V3.1',
        'chat_model' => 'deepseek-ai/DeepSeek-V3.1',
    ],

    'upload' => [
        'dir'           => __DIR__ . '/upload',
        'max_bytes'     => 15 * 1024 * 1024,
        'jpeg_quality'  => 70,
        'max_dimension' => 2560,
        'thumb_width'   => 320,
    ],

    'cache' => [
        'diary_stats' => __DIR__ . '/diary_analysis_cache.json',
        'ttl'         => 3600,
    ],
];

// 读取安装时生成的本地配置
$localFile = __DIR__ . '/config.local.php';
if (is_file($localFile)) {
    $local = require $localFile;
    if (is_array($local)) {
        $config = array_replace_recursive($config, $local);
    }
}

// 环境变量优先级最高
$config['app']['timezone'] = $env('D_TIMEZONE', $config['app']['timezone']);
$config['db']['host']      = $env('D_DB_HOST', $config['db']['host']);
$config['db']['name']      = $env('D_DB_NAME', $config['db']['name']);
$config['db']['user']      = $env('D_DB_USER', $config['db']['user']);
$config['db']['pass']      = $env('D_DB_PASS', $config['db']['pass']);
$config['auth']['password_hash'] = $env('D_AUTH_HASH', $config['auth']['password_hash']);
$config['ai']['url']       = $env('D_AI_URL', $config['ai']['url']);
$config['ai']['key']       = $env('D_AI_KEY', $config['ai']['key']);
$config['ai']['model']     = $env('D_AI_MODEL', $config['ai']['model']);
$config['ai']['chat_model'] = $env('D_AI_CHAT_MODEL', $config['ai']['chat_model']);

$config['installed'] = is_file($localFile)
    || ($config['db']['user'] !== '' && $config['auth']['password_hash'] !== '');

date_default_timezone_set($config['app']['timezone'] ?: 'Asia/Shanghai');

return $config;
