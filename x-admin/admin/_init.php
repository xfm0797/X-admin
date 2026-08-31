<?php
/**
 * X-admin 后台公共初始化
 * 负责：加载系统、鉴权、CSRF 校验、输出后台框架头尾
 */
require_once __DIR__ . '/../config.php';
require_once SYSTEM_PATH . '/bootstrap.php';

// 输出缓冲：后台各页面目前是「先 admin_head() 输出，后处理 POST 并 redirect()」的结构，
// 依赖 php.ini 的 output_buffering 才能正常跳转。在 output_buffering=Off 的环境
// （部分 PHP-FPM 加固配置）会因 headers already sent 静默跳转失败、用户看到半页白屏。
// 这里统一开启输出缓冲作为兜底；长期建议将各页面重构为「先处理 POST，后输出」的 PRG 模式。
if (ob_get_level() === 0) ob_start();

Auth::requireLogin();
if ($_SERVER['REQUEST_METHOD'] === 'POST') Auth::csrfGuard();

$CURRENT_USER = current_user();

/** 后台菜单 */
function admin_menu() {
    return [
        ['仪表盘',   'index.php',     'icon-dash'],
        ['文章管理', 'articles.php',  'icon-post'],
        ['单页管理', 'pages.php',     'icon-page'],
        ['分类管理', 'categories.php','icon-cat'],
        ['标签管理', 'tags.php',      'icon-tag'],
        ['导航菜单', 'menus.php',     'icon-link'],
        ['友情链接', 'links.php',     'icon-link'],
        ['文件上传', 'uploads.php',   'icon-file'],
        ['主题管理', 'themes.php',    'icon-theme'],
        ['插件管理', 'plugins.php',   'icon-plugin'],
        ['数据库',   'database.php',  'icon-db'],
        ['系统设置', 'settings.php',  'icon-set'],
    ];
}

/** 当前菜单激活判断 */
function is_active($file) {
    $cur = basename($_SERVER['SCRIPT_NAME']);
    return $cur === $file ? ' active' : '';
}

/** 后台头 */
function admin_head($title = '管理后台') {
    global $CURRENT_USER;
    $site_title = setting('site_title', 'X-admin');
    $count = 0;
    try { $count = db()->count('contents', "type='article' AND status='draft'"); } catch (Throwable $e) {}
    $base = rtrim(dirname($_SERVER['SCRIPT_NAME']) ?: '/', '/');
    $admin_assets = $base . '/assets';
    ?><!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title><?= e($title) ?> - <?= e($site_title) ?> 后台</title>
<link rel="stylesheet" href="<?= e($admin_assets) ?>/admin.css">
</head>
<body>
<div class="app">
  <aside class="sidebar">
    <div class="logo">
      <span class="logo-mark">X</span>
      <span class="logo-text">X-admin</span>
    </div>
    <nav class="menu">
      <?php foreach (admin_menu() as $m): ?>
        <a class="menu-item<?= is_active($m[1]) ?>" href="<?= e($m[1]) ?>">
          <i class="ic <?= e($m[2]) ?>"></i><span><?= e($m[0]) ?></span>
          <?php if ($m[1] === 'articles.php' && $count > 0): ?>
            <span class="badge"><?= $count ?></span>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-foot">
      <a class="btn-gen" href="generate.php">⚡ 生成静态</a>
    </div>
  </aside>
  <div class="main">
    <header class="topbar">
      <div class="topbar-title"><?= e($title) ?></div>
      <div class="topbar-right">
        <a class="link" href="<?= e(setting('site_url', SITE_URL)) ?>" target="_blank">🌐 查看站点</a>
        <a class="link" href="help.php">📖 帮助</a>
        <a class="link" href="generate.php">⚡ 生成</a>
        <span class="user">
          <span class="avatar"><?= e(mb_substr($CURRENT_USER['nickname'] ?: $CURRENT_USER['username'], 0, 1)) ?></span>
          <?= e($CURRENT_USER['nickname'] ?: $CURRENT_USER['username']) ?>
        </span>
        <a class="link logout" href="logout.php">退出</a>
      </div>
    </header>
    <div class="content">
<?php
    // 仍在使用默认密码时，每个后台页面顶部强提醒
    if (!empty($_SESSION['weak_pwd'])) {
        echo '<div class="alert err">⚠️ 安全警告：您仍在使用默认密码，攻击者可凭公开文档直接登录。请立即前往 <a href="settings.php" style="text-decoration:underline">系统设置</a> 修改密码！</div>';
    }
}

/** 后台尾 */
function admin_foot() {
    ?>
    </div><!-- /.content -->
    <footer class="app-foot">X-admin v<?= XA_VERSION ?> · MIT License · Powered by PHP+SQLite3</footer>
  </div><!-- /.main -->
</div><!-- /.app -->
<script src="<?= e(rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/assets/admin.js') ?>"></script>
</body>
</html>
<?php
}

/** 提示消息 */
function show_flash() {
    if ($m = flash('ok')) echo '<div class="alert ok">✓ ' . e($m) . '</div>';
    if ($m = flash('err')) echo '<div class="alert err">✗ ' . e($m) . '</div>';
}
