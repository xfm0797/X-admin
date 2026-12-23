<?php
/** 标签管理 */
require_once __DIR__ . '/_init.php';
admin_head('标签管理');
show_flash();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('act','');
    if ($act === 'create') {
        $name = trim(post('name',''));
        if ($name === '') { flash('err','请输入标签名'); redirect('tags.php'); }
        $slug = make_slug($name, 'tag');
        $ex = db()->one('SELECT id FROM tags WHERE slug=:s',[':s'=>$slug]);
        if ($ex) { flash('err','标签已存在'); redirect('tags.php'); }
        db()->insert('tags',['name'=>$name,'slug'=>$slug,'created_at'=>date('Y-m-d H:i:s')]);
        flash('ok','标签已创建'); redirect('tags.php');
    }
    if ($act === 'rename') {
        $id = (int)post('id',0); $name = trim(post('name',''));
        if ($id && $name !== '') {
            db()->update('tags',['name'=>$name], 'id=:id',[':id'=>$id]); flash('ok','已重命名');
            // 标签名变化影响文章页标签展示与搜索索引
            $gen = new StaticGenerator();
            try {
                $gen->generateTags($id);
                // 引用该标签的文章页需要重建，否则仍显示旧标签名
                foreach (db()->all('SELECT content_id FROM content_tags WHERE tag_id=:id', [':id'=>$id]) as $cr) {
                    $gen->generateArticles((int)$cr['content_id']);
                }
                $gen->generateSearchIndex();
            } catch(Throwable $e){}
        }
        redirect('tags.php');
    }
    if ($act === 'delete') {
        $id = (int)post('id',0);
        $t = db()->one('SELECT * FROM tags WHERE id=:id',[':id'=>$id]);
        // 先记录引用该标签的文章，删除关联后再重建它们的详情页
        $affected = array_column(db()->all('SELECT content_id FROM content_tags WHERE tag_id=:id',[':id'=>$id]), 'content_id');
        db()->run('DELETE FROM content_tags WHERE tag_id=:id',[':id'=>$id]);
        db()->delete('tags','id=:id',[':id'=>$id]);
        if ($t) { foreach (glob(CONTENT_PATH.'/tag/'.preg_quote($t['slug'],'/').'*.html') as $f) @unlink($f); }
        // 重建首页/Sitemap/RSS/搜索索引，以及原引用该标签的文章页
        $gen = new StaticGenerator();
        try {
            foreach ($affected as $cid) $gen->generateArticles((int)$cid);
            $gen->generateIndex(); $gen->generateSitemap(); $gen->generateRss(); $gen->generateSearchIndex();
        } catch(Throwable $e){}
        flash('ok','标签已删除'); redirect('tags.php');
    }
}

$tags = db()->all("SELECT t.*, (SELECT COUNT(*) FROM content_tags WHERE tag_id=t.id) AS cnt FROM tags t ORDER BY cnt DESC, t.id ASC");
?>
<div class="card">
  <h2>新增标签</h2>
  <form method="post" style="display:flex;gap:8px">
    <?= Auth::csrfField() ?><input type="hidden" name="act" value="create">
    <input type="text" name="name" placeholder="标签名" required style="flex:1">
    <button class="btn btn-primary" type="submit">添加</button>
  </form>
</div>

<div class="card" style="padding:0">
  <div class="toolbar" style="padding:16px 16px 0"><h2 style="margin:0">标签列表（<?= count($tags) ?>）</h2></div>
  <table>
    <thead><tr><th>标签名</th><th>别名</th><th class="t-center">文章数</th><th class="t-center">操作</th></tr></thead>
    <tbody>
    <?php if (empty($tags)): ?><tr><td colspan="4" class="t-center" style="padding:30px;color:#9ca3af">暂无标签</td></tr><?php endif; ?>
    <?php foreach ($tags as $t): ?>
      <tr>
        <td><span class="chip chip-pub">#<?= e($t['name']) ?></span></td>
        <td><code><?= e($t['slug']) ?></code></td>
        <td class="t-center"><?= (int)$t['cnt'] ?></td>
        <td class="t-center">
          <form method="post" style="display:inline-flex;gap:4px;align-items:center">
            <?= Auth::csrfField() ?><input type="hidden" name="act" value="rename"><input type="hidden" name="id" value="<?= $t['id'] ?>">
            <input type="text" name="name" value="<?= e($t['name']) ?>" style="width:120px;padding:4px 8px">
            <button class="btn-sm btn-ghost" type="submit">改名</button>
          </form>
          <form method="post" data-delete="确定删除标签 <?= e($t['name']) ?> 吗？" style="display:inline">
            <?= Auth::csrfField() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= $t['id'] ?>">
            <button class="btn-sm btn-danger" type="submit">删除</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php admin_foot();
