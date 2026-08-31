<?php
/**
 * X-admin v0.1.6 CLI 静态站点构建脚本
 *
 * 用于本地预览或 CI 环境（如 GitHub Actions）构建纯静态站点，
 * 输出独立的 dist/ 目录，可直接部署到 GitHub Pages / Netlify / Vercel / Nginx。
 *
 * 用法：
 *   php x-admin/build.php
 *
 * 环境变量：
 *   SITE_URL    站点对外 URL（影响 RSS/Sitemap 绝对路径），默认 http://localhost
 *   OUTPUT_DIR  静态文件输出目录（相对仓库根或绝对路径），默认 dist
 *
 * 示例：
 *   SITE_URL=https://user.github.io/repo php x-admin/build.php
 *   OUTPUT_DIR=public php x-admin/build.php
 *
 * 注意：本脚本在 CI 临时环境中运行，会修改数据库副本（set_setting），
 *       不影响仓库内容；构建产物在 dist/，已被 .gitignore 忽略。
 */

// 仅允许 CLI 运行（防止 web 访问泄露构建细节）
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only');
}

// 仓库根目录（x-admin 的上一级）
$repoRoot = str_replace('\\', '/', dirname(__DIR__));

// 解析输出目录
$outputDir = getenv('OUTPUT_DIR') ?: 'dist';
// 规范化：去掉尾斜杠与 '.' 段，防止 'dist/'、'./dist' 等形式绕过校验
$outputDir = rtrim(str_replace('\\', '/', $outputDir), '/');
$outputDir = preg_replace('#/(\./)+#', '/', $outputDir);
$outputAbs = (strpos($outputDir, '/') === 0 || preg_match('#^[A-Z]:#i', $outputDir))
    ? $outputDir
    : $repoRoot . '/' . $outputDir;

// 安全检查：输出目录不能是仓库根/代码目录/受保护子目录，防止 rrmdir 误删
// 用归一化后的路径比较，而不是字符串相等（'.'、'uploads'、'x-admin/..' 等写法全部拦截）
$normalizedAbs = str_replace('\\', '/', (realpath($outputAbs) ?: $outputAbs));
$norm = function ($p) { return str_replace('\\', '/', (realpath($p) ?: $p)); };
$forbidden = [
    $norm($repoRoot),                                   // 仓库根本身
    $norm(__DIR__),                                     // x-admin 代码目录
    $norm($repoRoot . '/uploads'),                      // 上传文件
    $norm($repoRoot . '/assets'),                       // 静态资源
    $norm($repoRoot . '/.git'),                         // Git 元数据
];
$isForbidden = in_array($normalizedAbs, $forbidden, true);
// 也不能是仓库根的父级（OUTPUT_DIR=.. 之类）
if (!$isForbidden && strpos($norm($repoRoot), $normalizedAbs . '/') === 0) {
    $isForbidden = true;
}
if ($isForbidden || $normalizedAbs === '/' || preg_match('#^[A-Z]:$#i', $normalizedAbs)) {
    fwrite(STDERR, "✗ 非法输出目录：{$outputDir}（不能是仓库根、代码目录、uploads/assets/.git 或其父级）\n");
    exit(1);
}

// 站点 URL
$siteUrl = rtrim(getenv('SITE_URL') ?: 'http://localhost', '/');

// ====== 在 require config.php 之前覆盖路径常量 ======
define('SITE_URL',     $siteUrl);
define('CONTENT_PATH', $outputAbs);
define('UPLOADS_PATH', $outputAbs . '/uploads');

// 加载系统
require_once __DIR__ . '/config.php';
require_once SYSTEM_PATH . '/bootstrap.php';

echo "=== X-admin 静态站点构建 ===\n";
echo "输出目录：{$outputAbs}\n";
echo "站点 URL：{$siteUrl}\n";
echo "当前主题：" . setting('theme', DEFAULT_THEME) . "\n\n";

// 1. 清空输出目录（避免残留旧文件导致脏数据）
if (is_dir($outputAbs)) {
    echo "清空旧输出目录...\n";
    rrmdir($outputAbs);
}
@mkdir($outputAbs, 0755, true);

// 2. 临时覆盖数据库 site_url（构建后恢复，避免污染本地/仓库数据库）
$origUrl = setting('site_url', '');
$needRestore = ($siteUrl !== $origUrl);
if ($needRestore) {
    set_setting('site_url', $siteUrl);
    echo "✓ 临时设置 site_url 为：{$siteUrl}\n";
}

// 3. 执行全量静态生成
echo "\n生成静态文件...\n";
$gen = new StaticGenerator();
$log = $gen->generateAll();
echo "✓ 生成完成，共 " . count($log) . " 个文件\n";
foreach ($log as $f) {
    echo "  - {$f}\n";
}

// 恢复数据库 site_url 原值（本地运行不留副作用；CI 临时环境无所谓但保持干净）
if ($needRestore) {
    set_setting('site_url', $origUrl);
    echo "✓ 已恢复 site_url 原值：{$origUrl}\n";
}

// 4. 复制上传文件到输出目录（如果仓库中存在 uploads/）
$srcUploads = $repoRoot . '/uploads';
if (is_dir($srcUploads) && $srcUploads !== UPLOADS_PATH) {
    echo "\n复制上传文件...\n";
    rcopy($srcUploads, UPLOADS_PATH);
    echo "✓ 上传文件已复制到 dist/uploads/\n";
} elseif (!is_dir($srcUploads)) {
    echo "\nℹ 仓库中无 uploads/ 目录（如需部署上传文件，请将其提交到仓库）\n";
}

// 5. 创建 .nojekyll（GitHub Pages 跳过 Jekyll 处理，避免 _ 开头文件被忽略）
@file_put_contents($outputAbs . '/.nojekyll', '');
echo "✓ 已创建 .nojekyll\n";

// 6. 创建 CNAME 提示（如使用自定义域名，用户需自行在 dist/ 放 CNAME 文件）
echo "\n=== 构建完成 ===\n";
echo "静态文件已输出到：{$outputAbs}\n";
echo "部署说明：\n";
echo "  - GitHub Pages：仓库 Settings → Pages → Source 选 GitHub Actions\n";
echo "  - 自定义域名：在 dist/ 放入 CNAME 文件（含域名）\n";
echo "  - 其他平台：上传 dist/ 目录全部内容即可\n";
