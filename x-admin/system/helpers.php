<?php
/**
 * X-admin v0.1.6 工具函数
 */

/** HTML 转义输出 */
function e($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** 跳转 */
function redirect($url) {
    header('Location: ' . $url);
    exit;
}

/** 取 GET 参数 */
function gp($key, $default = null) {
    return isset($_GET[$key]) ? $_GET[$key] : $default;
}

/** 取 POST 参数 */
function post($key = null, $default = null) {
    if ($key === null) return $_POST;
    return isset($_POST[$key]) ? $_POST[$key] : $default;
}

/** JSON 输出 */
function json_out($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/** 随机字符串 */
function rand_str($len = 16) {
    return substr(bin2hex(random_bytes(ceil($len / 2))), 0, $len);
}

/** URL slug 生成（兼容中文：清洗为空时返回 fallback） */
function make_slug($str, $fallback = '') {
    $str = trim($str);
    $str = strtolower($str);
    // 空格/常见分隔符 -> -
    $str = preg_replace('/[\s_]+/u', '-', $str);

    // 优先提取 ASCII 英文/数字部分（如有英文用英文）
    $ascii = preg_replace('/[^a-z0-9\-]+/', '', $str);
    $ascii = preg_replace('/-+/', '-', $ascii);
    $ascii = trim($ascii, '-');

    if ($ascii !== '') {
        // 有英文部分，直接使用
        $str = $ascii;
    } else {
        // 纯中文（无 ASCII 字母数字）：转拼音
        if (!function_exists('zh2pinyin')) require_once SYSTEM_PATH . '/pinyin.php';
        $pinyin = zh2pinyin($str);
        // 只保留拼音字母数字和连字符
        $pinyin = preg_replace('/[^a-z0-9\-]+/', '', $pinyin);
        $pinyin = preg_replace('/-+/', '-', $pinyin);
        $pinyin = trim($pinyin, '-');
        $str = $pinyin;
    }

    if ($str === '') {
        $str = $fallback !== '' ? $fallback : ('post-' . substr(md5(uniqid('', true)), 0, 8));
    }
    return $str;
}

/** 日期格式化 */
function fmt_date($t, $fmt = 'Y-m-d') {
    if (empty($t)) return '';
    $ts = is_numeric($t) ? (int)$t : strtotime($t);
    return date($fmt, $ts);
}

/** 闪存消息 */
function flash($key, $msg = null) {
    if ($msg === null) {
        $v = $_SESSION['_flash'][$key] ?? null;
        unset($_SESSION['_flash'][$key]);
        return $v;
    }
    $_SESSION['_flash'][$key] = $msg;
}

/** 截断文本 */
function excerpt($html, $len = 200) {
    $text = trim(strip_tags($html));
    $text = preg_replace('/\s+/', ' ', $text);
    $strLen = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
    if ($strLen > $len) {
        $text = (function_exists('mb_substr') ? mb_substr($text, 0, $len, 'UTF-8') : substr($text, 0, $len)) . '...';
    }
    return $text;
}

/** 安全路径拼接（防目录穿越） */
function safe_path($base, $name) {
    $name = basename($name);
    $base = rtrim($base, '/\\');
    return $base . '/' . $name;
}

/** 递归删除目录 */
function rrmdir($dir) {
    if (!is_dir($dir)) return;
    foreach (scandir($dir) as $f) {
        if ($f === '.' || $f === '..') continue;
        $p = $dir . '/' . $f;
        is_dir($p) ? rrmdir($p) : unlink($p);
    }
    rmdir($dir);
}

/** 递归拷贝目录 */
function rcopy($src, $dst) {
    if (!is_dir($src)) return false;
    if (!is_dir($dst)) @mkdir($dst, 0755, true);
    foreach (scandir($src) as $f) {
        if ($f === '.' || $f === '..') continue;
        $s = $src . '/' . $f;
        $d = $dst . '/' . $f;
        if (is_dir($s)) rcopy($s, $d);
        else copy($s, $d);
    }
    return true;
}

/** 可读文件大小 */
function size_h($b) {
    $u = ['B', 'KB', 'MB', 'GB'];
    $i = 0;
    while ($b >= 1024 && $i < count($u) - 1) { $b /= 1024; $i++; }
    return round($b, 2) . ' ' . $u[$i];
}

/** 统计目录下的文件数与总大小（可排除指定名称的子目录） */
function dir_stats($dir, array $skipDirs = []) {
    $out = ['files' => 0, 'size' => 0];
    if (!is_dir($dir)) return $out;
    $it = new RecursiveIteratorIterator(
        new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            function ($file) use ($skipDirs) {
                return !$file->isDir() || !in_array($file->getFilename(), $skipDirs, true);
            }
        )
    );
    foreach ($it as $f) {
        if ($f->isFile()) { $out['files']++; $out['size'] += $f->getSize(); }
    }
    return $out;
}

/** 当前请求 URL */
function here() {
    $p = $_SERVER['REQUEST_URI'] ?? '/';
    return htmlspecialchars($p, ENT_QUOTES, 'UTF-8');
}
