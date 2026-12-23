<?php
/** 静态生成 */
require_once __DIR__ . '/_init.php';
admin_head('生成静态页面');
show_flash();

$scope = gp('scope','all');
$gen = new StaticGenerator();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('act') === 'generate') {
    try {
        $log = $gen->generateAll();
        $cnt = count($log);
        flash('ok','生成完成，共写入 '.$cnt.' 个文件');
        redirect('generate.php');
    } catch (Throwable $e) {
        flash('err','生成失败：'.$e->getMessage());
        redirect('generate.php');
    }
}

// 当前静态文件统计（排除后台源码、上传文件与文档目录）
$stats = dir_stats(CONTENT_PATH, ['uploads', 'x-admin', 'docs', 'code-wiki', 'node_modules', '.git']);
$contentFiles = $stats['files']; $contentSize = $stats['size'];
$dbSize = is_file(DB_FILE) ? size_h(filesize(DB_FILE)) : '0 B';
?>
<div class="grid grid-2">
  <div class="card">
    <h2>一键生成</h2>
    <p style="color:#6b7280;font-size:13px;margin:0 0 16px">将所有已发布内容、分类、标签、首页、RSS、Sitemap、搜索索引渲染为主题模板并写入<strong>站点根目录</strong>。前端访问将完全直出静态 HTML，不经过 PHP。<br><span style="color:#9ca3af">提示：发布/更新/删除单篇内容时系统已自动增量生成，通常无需手动全量生成。</span></p>
    <ul style="color:#4b5563;font-size:13px;line-height:2;padding-left:20px;margin:0 0 16px">
      <li>首页及分页</li>
      <li>所有分类列表页（含分页）</li>
      <li>所有标签列表页</li>
      <li>所有已发布文章/单页详情页</li>
      <li>sitemap.xml / rss.xml / robots.txt</li>
      <li>search.html 搜索页 + search-index.json 搜索索引</li>
      <li>主题资源文件（css/js/img）</li>
    </ul>
    <form method="post"><?= Auth::csrfField() ?><input type="hidden" name="act" value="generate"><button class="btn btn-success btn-block" type="submit">⚡ 立即全量生成</button></form>
  </div>
  <div class="card">
    <h2>当前状态</h2>
    <table>
      <tbody>
        <tr><th>静态文件数</th><td><?= $contentFiles ?></td></tr>
        <tr><th>静态目录大小</th><td><?= size_h($contentSize) ?></td></tr>
        <tr><th>数据库大小</th><td><?= $dbSize ?></td></tr>
        <tr><th>当前主题</th><td><?= e(setting('theme', DEFAULT_THEME)) ?></td></tr>
        <tr><th>输出目录</th><td><code>站点根目录（/）</code></td></tr>
      </tbody>
    </table>
    <div style="margin-top:16px;display:flex;gap:8px;flex-wrap:wrap">
      <a class="btn btn-ghost" href="<?= e(setting('site_url',SITE_URL)) ?>" target="_blank">查看站点 ↗</a>
      <a class="btn btn-ghost" href="database.php">数据库管理</a>
      <a class="btn btn-ghost" href="themes.php">主题管理</a>
    </div>
  </div>
</div>
<?php admin_foot();
