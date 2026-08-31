<?php
/**
 * X-admin v0.1.6 全局配置文件
 * MIT License - 开源免费，可自由修改分发
 *
 * 动静分离 CMS：后台 PHP 动态管理，前端纯静态 HTML 直出
 */

// ====== 站点基本配置 ======
// 站点访问 URL（静态站点对外地址，末尾不带斜杠）
// 部署后请改为你的实际域名，例如 https://example.com
// Web 环境下未配置时自动从当前请求推导，减少部署必填项
if (!defined('SITE_URL')) {
    if (PHP_SAPI !== 'cli' && !empty($_SERVER['HTTP_HOST'])) {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https')
            ? 'https' : 'http';
        define('SITE_URL', $scheme . '://' . $_SERVER['HTTP_HOST']);
    } else {
        define('SITE_URL', 'http://localhost');
    }
}
// 后台访问 URL（末尾不带斜杠）。Web 环境下自动推导：SITE_URL + 代码目录名 + /admin，
// 无论入口是 admin/ 还是 admin/api/ 下的脚本都得到正确结果（目录改名也兼容）
if (!defined('ADMIN_URL')) {
    if (PHP_SAPI !== 'cli' && !empty($_SERVER['HTTP_HOST'])) {
        define('ADMIN_URL', rtrim(SITE_URL, '/') . '/' . basename(str_replace('\\', '/', __DIR__)) . '/admin');
    } else {
        define('ADMIN_URL', 'http://localhost/x-admin/admin');
    }
}

// ====== 路径配置（自动识别，一般无需修改）======
// 代码目录（本文件所在目录，即 x-admin/）
define('ROOT_PATH', str_replace('\\', '/', __DIR__));
// 站点根目录（静态输出根，即代码目录的上一级）
define('WEB_ROOT', str_replace('\\', '/', dirname(__DIR__)));
define('SYSTEM_PATH', ROOT_PATH . '/system');
define('ADMIN_PATH', ROOT_PATH . '/admin');
define('DATA_PATH', ROOT_PATH . '/data');
define('THEMES_PATH', ROOT_PATH . '/themes');
define('PLUGINS_PATH', ROOT_PATH . '/plugins');
// 以下两个路径支持外部覆盖（CI 构建/CLI 脚本可提前 define 指向独立输出目录）
if (!defined('CONTENT_PATH'))  define('CONTENT_PATH',  WEB_ROOT);                // 静态 HTML 输出根（默认站点根目录）
if (!defined('UPLOADS_PATH'))  define('UPLOADS_PATH',  WEB_ROOT . '/uploads');   // 上传文件目录

// ====== 数据库配置（单文件 SQLite3，零配置）======
define('DB_FILE', DATA_PATH . '/xadmin.db');
define('DB_KEY', ''); // 如需加密可填写 SQLite 密钥（需 PDO sqlite 加密扩展，留空表示不加密）

// ====== 安全配置 ======
// 默认管理员账户（首次安装写入数据库，请安装后立即在后台修改密码）
define('DEFAULT_ADMIN_USER', 'admin');
define('DEFAULT_ADMIN_PASS', 'admin888'); // 仅用于首次安装初始化

// Session 名称（防止跨站冲突）
define('SESSION_NAME', 'XADMIN_SESSID');
// CSRF Token 有效期（秒）
define('CSRF_EXPIRE', 3600);
// 是否调试模式（生产环境请设为 false）
define('DEBUG_MODE', false);

// ====== 静态生成配置 ======
// 生成静态文件时是否对 HTML 压缩空白
define('HTML_MINIFY', false);
// 默认主题
define('DEFAULT_THEME', 'default');

// ====== 时区 ======
date_default_timezone_set('Asia/Shanghai');

// ====== 版本 ======
define('XA_VERSION', '0.1.6');
