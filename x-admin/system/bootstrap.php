<?php
/**
 * X-admin v0.1.6 系统启动引导
 * 加载核心类、启动会话、连接数据库、初始化钩子
 */

if (DEBUG_MODE) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(0);
    ini_set('display_errors', '0');
}

// 字符集
header('Content-Type: text/html; charset=utf-8');

// 加载核心类（手动 require，免依赖 Composer，兼容免费虚拟主机）
require_once SYSTEM_PATH . '/helpers.php';
require_once SYSTEM_PATH . '/Markdown.php';
require_once SYSTEM_PATH . '/Database.php';
require_once SYSTEM_PATH . '/Hook.php';
require_once SYSTEM_PATH . '/Auth.php';
require_once SYSTEM_PATH . '/Generator.php';

// 安全会话
if (session_status() === PHP_SESSION_NONE) {
    session_name(SESSION_NAME);
    // 仅在 HTTPS 部署时开启安全 cookie 标志
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    ini_set('session.cookie_httponly', '1');
    // SameSite 与传输层无关，HTTP 站点同样需要 CSRF 兜底（Lax 兼容性好，Strict 可能误伤外链跳转登录态）
    ini_set('session.cookie_samesite', $https ? 'Strict' : 'Lax');
    if ($https) {
        ini_set('session.cookie_secure', '1');
    }
    session_start();
}

// 数据库连接（单例）
function db() {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = Database::connect();
    }
    return $pdo;
}

// 钩子实例
function hook() {
    static $h = null;
    if ($h === null) {
        $h = new Hook();
        $h->loadPlugins();
    }
    return $h;
}

// 系统设置缓存（使用全局变量，便于 set_setting 同请求内刷新）
function setting($key, $default = null) {
    global $XA_SETTINGS_CACHE;
    if ($XA_SETTINGS_CACHE === null) {
        $XA_SETTINGS_CACHE = [];
        try {
            foreach (db()->all("SELECT k, v FROM settings") as $r) {
                $XA_SETTINGS_CACHE[$r['k']] = $r['v'];
            }
        } catch (Throwable $e) { /* 表可能未建 */ }
    }
    return $XA_SETTINGS_CACHE[$key] ?? $default;
}

// 写入设置（兼容旧版 SQLite，使用 INSERT OR REPLACE），同步刷新缓存
function set_setting($key, $value) {
    db()->run("INSERT OR REPLACE INTO settings(k,v) VALUES(:k,:v)", [':k'=>$key, ':v'=>(string)$value]);
    global $XA_SETTINGS_CACHE;
    if (is_array($XA_SETTINGS_CACHE)) $XA_SETTINGS_CACHE[$key] = (string)$value;
}

// 全局当前管理员
function current_user() {
    return Auth::user();
}
