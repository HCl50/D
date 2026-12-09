<?php
/**
 * D 日记 · 全局配置
 *
 * 所有可调参数集中于此。推荐通过环境变量覆盖，避免在多台服务器上修改源码：
 *   D_DB_HOST / D_DB_NAME / D_DB_USER / D_DB_PASS
 *   D_AI_URL / D_AI_KEY / D_AI_MODEL / D_AI_CHAT_MODEL
 *   D_TIMEZONE
 *
 * 说明：数据库账号保持对旧部署的兼容——首选 D_DB_USER（默认 d），
 * 若连接失败会自动尝试备用账号（root），因此升级后无需改动数据库。
 */

$env = static function (string $key, string $default): string {
    $value = getenv($key);
    return ($value === false || $value === '') ? $default : $value;
};

date_default_timezone_set($env('D_TIMEZONE', 'Asia/Shanghai'));

return [
    'db' => [
        'host'    => $env('D_DB_HOST', 'localhost'),
        'name'    => $env('D_DB_NAME', 'd'),
        'user'    => $env('D_DB_USER', 'd'),
        'pass'    => $env('D_DB_PASS', '***REMOVED***'),
        'charset' => 'utf8mb4',
        // 兼容旧部署中另一套可用账号；仅当首选账号不可用时才尝试
        'fallbacks' => [
            ['user' => 'root', 'pass' => '***REMOVED***'],
        ],
    ],

    'auth' => [
        // 访问密钥的 md5 值（保持与历史数据一致）
        'password_hash' => '***REMOVED***',
        'session_lifetime' => 86400,
    ],

    'ai' => [
        'url'        => $env('D_AI_URL', 'https://api.siliconflow.cn/v1/chat/completions'),
        'key'        => $env('D_AI_KEY', '***REMOVED***'),
        'model'      => $env('D_AI_MODEL', 'deepseek-ai/DeepSeek-V3.1'),
        'chat_model' => $env('D_AI_CHAT_MODEL', 'deepseek-ai/DeepSeek-V3.1'),
    ],

    'upload' => [
        'dir'           => __DIR__ . '/upload',
        'max_bytes'     => 15 * 1024 * 1024,
        'jpeg_quality'  => 70,
        // 上传时若长边超过该值则等比缩小，降低存储与加载成本
        'max_dimension' => 2560,
        // 图库缩略图宽度
        'thumb_width'   => 320,
    ],

    'cache' => [
        'diary_stats' => __DIR__ . '/diary_analysis_cache.json',
        'ttl'         => 3600,
    ],
];
