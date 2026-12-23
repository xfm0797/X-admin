<?php
/** 仪表盘 */
require_once __DIR__ . '/_init.php';
admin_head('仪表盘');
show_flash();

$article_cnt  = db()->count('contents', "type='article'");
$page_cnt     = db()->count('contents', "type='page'");
$cat_cnt       = db()->count('categories');
$tag_cnt       = db()->count('tags');
$link_cnt      = db()->count('links');
$draft_cnt     = db()->count('contents', "type='article' AND status='draft'");
$pub_cnt       = db()->count('contents', "type='article' AND status='published'");
$total_views   = (int)db()->val("SELECT COALESCE(SUM(views),0) FROM contents WHERE type='article' AND status='published'");

// 最近文章（仅文章，不含单页）
$recent = db()->all("SELECT id,title,slug,status,views,published_at,created_at FROM contents WHERE type='article' ORDER BY id DESC LIMIT 8");

$db_size = is_file(DB_FILE) ? size_h(filesize(DB_FILE)) : '0 B';
// 仅统计静态生成器产出的文件，排除 uploads（用户上传）、x-admin（后台源码）、文档与版本库目录
$content_files = dir_stats(CONTENT_PATH, ['uploads', 'x-admin', 'docs', 'code-wiki', 'node_modules', '.git'])['files'];
?>
<div class="stats">
  <div class="stat"><div class="num"><?= $article_cnt ?></div><div class="lbl">文章（发布 <?= $pub_cnt ?> / 草稿 <?= $draft_cnt ?>）</div></div>
  <div class="stat"><div class="num"><?= $page_cnt ?></div><div class="lbl">单页</div></div>
  <div class="stat"><div class="num"><?= $cat_cnt ?></div><div class="lbl">分类</div></div>
  <div class="stat"><div class="num"><?= $tag_cnt ?></div><div class="lbl">标签</div></div>
  <div class="stat"><div class="num"><?= $link_cnt ?></div><div class="lbl">友情链接</div></div>
  <div class="stat"><div class="num"><?= $total_views ?></div><div class="lbl">总阅读量</div></div>
  <div class="stat"><div class="num"><?= $content_files ?></div><div class="lbl">静态文件</div></div>
</div>

<div class="quick-actions" style="display:flex;gap:12px;margin-bottom:20px;flex-wrap:wrap">
  <a class="btn btn-primary" href="article-edit.php" style="padding:12px 24px;font-size:15px">✍ 写文章</a>
  <a class="btn btn-ghost" href="page-edit.php" style="padding:12px 24px">📄 写单页</a>
  <a class="btn btn-ghost" href="categories.php" style="padding:12px 24px">📂 分类</a>
  <a class="btn btn-ghost" href="tags.php" style="padding:12px 24px">🏷 标签</a>
  <a class="btn btn-ghost" href="menus.php" style="padding:12px 24px">☰ 导航菜单</a>
  <a class="btn btn-ghost" href="links.php" style="padding:12px 24px">🔗 友链</a>
</div>

<div class="grid grid-2">
  <div class="card">
    <div class="toolbar"><h2>最近文章</h2><a class="btn-sm btn-primary" href="article-edit.php">+ 写新文章</a></div>
    <table>
      <thead><tr><th>标题</th><th class="t-center">状态</th><th class="t-center">阅读</th><th>时间</th></tr></thead>
      <tbody>
      <?php if (empty($recent)): ?>
        <tr><td colspan="4" class="t-center" style="color:#9ca3af">暂无文章</td></tr>
      <?php else: foreach ($recent as $r): ?>
        <tr>
          <td><a href="article-edit.php?id=<?= $r['id'] ?>"><?= e($r['title']) ?></a></td>
          <td class="t-center"><span class="chip <?= $r['status']==='published'?'chip-pub':'chip-draft' ?>"><?= $r['status']==='published'?'已发布':'草稿' ?></span></td>
          <td class="t-center"><?= (int)$r['views'] ?></td>
          <td><?= e(fmt_date($r['published_at'] ?: $r['created_at'])) ?></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>

  <div class="card">
    <h2>系统信息</h2>
    <table>
      <tbody>
        <tr><th>系统版本</th><td>X-admin v<?= XA_VERSION ?></td></tr>
        <tr><th>PHP 版本</th><td><?= PHP_VERSION ?></td></tr>
        <tr><th>SQLite3</th><td><?= extension_loaded('pdo_sqlite') ? '已启用 (PDO)' : '未启用' ?></td></tr>
        <tr><th>数据库大小</th><td><?= $db_size ?>（<code>data/xadmin.db</code>）</td></tr>
        <tr><th>当前主题</th><td><?= e(setting('theme', DEFAULT_THEME)) ?></td></tr>
        <tr><th>启用插件</th><td><?php $pl = json_decode(setting('enabled_plugins','[]'),true) ?: []; echo count($pl); ?> 个</td></tr>
        <tr><th>站点状态</th><td><?= (int)setting('site_status',1) ? '<span class="chip chip-on">开放</span>' : '<span class="chip chip-off">关闭</span>' ?></td></tr>
      </tbody>
    </table>
    <div style="margin-top:16px;display:flex;gap:8px;flex-wrap:wrap">
      <a class="btn btn-success" href="generate.php">⚡ 一键生成静态</a>
      <a class="btn btn-ghost" href="database.php">数据库管理</a>
      <a class="btn btn-ghost" href="settings.php">系统设置</a>
    </div>
  </div>
</div>

<?php admin_foot();
