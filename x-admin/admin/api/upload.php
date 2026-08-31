<?php
/** 编辑器文件上传接口（图片/附件） */
require_once __DIR__ . '/../../config.php';
require_once SYSTEM_PATH . '/bootstrap.php';
Auth::requireLogin();

$csrf = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? (post('_csrf') ?? '');
if (!Auth::csrfVerify($csrf)) {
    json_out(['error' => 'CSRF 校验失败'], 419);
}
header('Content-Type: application/json; charset=utf-8');

if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
    $errMsg = '上传失败';
    if (!empty($_FILES['file']['error'])) {
        $errors = [
            UPLOAD_ERR_INI_SIZE   => '文件超过 php.ini 限制',
            UPLOAD_ERR_FORM_SIZE  => '文件超过表单限制',
            UPLOAD_ERR_PARTIAL    => '文件部分上传',
            UPLOAD_ERR_NO_FILE    => '无文件',
            UPLOAD_ERR_NO_TMP_DIR => '临时目录不存在',
            UPLOAD_ERR_CANT_WRITE => '写入失败',
            UPLOAD_ERR_EXTENSION  => '扩展阻止上传',
        ];
        $errMsg = $errors[$_FILES['file']['error']] ?? '上传错误';
    }
    json_out(['error' => $errMsg], 400);
}

$f = $_FILES['file'];
$orig = $f['name'];

// 安全：验证扩展名
$ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
$imgExt  = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'ico', 'bmp'];
// xml 可从白名单移除：<?xml-stylesheet?> 可引入 XSLT 执行脚本，与 SVG 同属可执行标记
$fileExt = ['pdf', 'zip', 'rar', '7z', 'txt', 'md', 'doc', 'docx', 'xls', 'xlsx',
            'ppt', 'pptx', 'mp4', 'mp3', 'wav', 'csv', 'json', 'tar', 'gz'];
$allowExt = array_merge($imgExt, $fileExt);

if (!in_array($ext, $allowExt)) {
    json_out(['error' => '不支持的文件类型：' . $ext], 400);
}

// 安全：文件大小限制 20MB
$maxSize = 20 * 1024 * 1024;
if ($f['size'] > $maxSize) {
    json_out(['error' => '文件过大，最大支持 20MB'], 400);
}

// 安全：检查实际 MIME（防止伪装扩展名）
$finfo = function_exists('mime_content_type') ? mime_content_type($f['tmp_name']) : ($f['type'] ?: '');
$isImage = in_array($ext, $imgExt);
if ($isImage) {
    $imgMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml', 'image/x-icon', 'image/bmp'];
    // SVG 的 MIME 可能是 text/xml，允许通过
    if ($ext !== 'svg' && !in_array($finfo, $imgMimes)) {
        json_out(['error' => '文件内容不是有效图片'], 400);
    }
}

// 安全：SVG 内容消毒 —— SVG 是 XML 可携带 <script>/事件属性/外部引用，
// 从同源 uploads/ 直出即构成存储型 XSS，必须剥离可执行内容
if ($ext === 'svg') {
    $svg = @file_get_contents($f['tmp_name']);
    if ($svg === false) json_out(['error' => '文件读取失败'], 400);
    // 出现可执行特征直接拒绝
    if (preg_match('/<\s*(script|iframe|embed|object|foreignObject)\b|on\w+\s*=|javascript\s*:|xlink:href\s*=\s*["\']?\s*(?!#)/i', $svg)) {
        json_out(['error' => 'SVG 包含可执行内容，已拒绝上传'], 400);
    }
}

// 按年月组织目录
$subDir = date('Y/m');
$uploadDir = UPLOADS_PATH . '/' . $subDir;
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0755, true);
}

// 生成安全文件名
$safeName = date('YmdHis') . '-' . rand_str(6) . '.' . $ext;
$dest = $uploadDir . '/' . $safeName;

if (!move_uploaded_file($f['tmp_name'], $dest)) {
    json_out(['error' => '文件保存失败'], 500);
}

$relPath = $subDir . '/' . $safeName;

// 写入数据库
try {
    db()->insert('uploads', [
        'name'       => $orig,
        'path'       => $relPath,
        'size'       => $f['size'],
        'mime'       => $finfo,
        'created_at' => date('Y-m-d H:i:s'),
    ]);
} catch (Throwable $e) {
    // 数据库写入失败不影响文件可用性
}

// 构造访问 URL（相对路径，不绑定域名，静态站点迁移后仍然有效）
$url = 'uploads/' . $relPath;

json_out([
    'url'      => $url,
    'name'     => $orig,
    'path'     => $relPath,
    'size'     => $f['size'],
    'is_image' => $isImage,
    'mime'     => $finfo,
]);
