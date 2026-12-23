<?php
/** 分类管理 */
require_once __DIR__ . '/_init.php';
admin_head('分类管理');
show_flash();

// 处理提交
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = post('act','');
    if ($act === 'save') {
        $id = (int)post('id',0);
        $name = trim(post('name',''));
        $slugIn = trim(post('slug',''));
        $desc = trim(post('description',''));
        $parent = (int)post('parent_id',0);
        $sort = (int)post('sort',0);
        if ($name === '') { flash('err','请填写分类名'); redirect('categories.php'); }
        $base = make_slug($slugIn !== '' ? $slugIn : $name, 'category');
        $slug = $base; $i = 2;
        while ((int)db()->val("SELECT id FROM categories WHERE slug=:s AND id<>:id", [':s'=>$slug,':id'=>$id])) {
            $slug = $base . '-' . ($i++);
        }
        $data = ['name'=>$name,'slug'=>$slug,'description'=>$desc,'parent_id'=>$parent,'sort'=>$sort];
        $oldSlug = null;
        if ($id) {
            $old = db()->val('SELECT slug FROM categories WHERE id=:id',[':id'=>$id]);
            if ($old && $old !== $slug) $oldSlug = $old;
            db()->update('categories',$data,'id=:id',[':id'=>$id]); flash('ok','分类已更新');
        }
        else { $data['created_at']=date('Y-m-d H:i:s'); db()->insert('categories',$data); flash('ok','分类已创建'); }
        // slug 变更：删除旧分类静态文件（含分页变体）
        if ($oldSlug) {
            foreach (glob(CONTENT_PATH.'/category/'.preg_quote($oldSlug,'/').'*.html') as $f) @unlink($f);
            // 旧 slug 下文章的 URL 不变（文章 slug 未变），但导航/sitemap 需更新
        }
        $gen = new StaticGenerator();
        try {
            $gen->generateCategories($id ?: null);
            // 分类名/slug 变化会影响该分类下文章页中的分类链接与名称，逐篇重建
            if ($id) {
                foreach (db()->all("SELECT id FROM contents WHERE type='article' AND category_id=:c", [':c' => $id]) as $ar) {
                    $gen->generateArticles((int)$ar['id']);
                }
            }
            // 分类变化影响首页列表（分类名）、Sitemap、RSS、搜索索引
            $gen->generateIndex();
            $gen->generateSitemap();
            $gen->generateRss();
            $gen->generateSearchIndex();
        } catch(Throwable $e){}
        redirect('categories.php');
    }
    if ($act === 'delete') {
        $id = (int)post('id',0);
        if ($id == 1) { flash('err','默认分类不可删除'); redirect('categories.php'); }
        $cnt = db()->count('contents',"category_id=:id",[':id'=>$id]);
        if ($cnt > 0) { flash('err','该分类下有 '.$cnt.' 篇文章，请先转移文章'); redirect('categories.php'); }
        $c = db()->one('SELECT * FROM categories WHERE id=:id',[':id'=>$id]);
        db()->delete('categories','id=:id',[':id'=>$id]);
        if ($c) { foreach (glob(CONTENT_PATH.'/category/'.preg_quote($c['slug'],'/').'*.html') as $f) @unlink($f); }
        // 重建首页/Sitemap/RSS/搜索索引
        $gen = new StaticGenerator();
        try { $gen->generateIndex(); $gen->generateSitemap(); $gen->generateRss(); $gen->generateSearchIndex(); } catch(Throwable $e){}
        flash('ok','分类已删除');
        redirect('categories.php');
    }
}

$editId = (int)gp('edit',0);
$editing = ['id'=>0,'name'=>'','slug'=>'','description'=>'','parent_id'=>0,'sort'=>0];
if ($editId) { $e = db()->one('SELECT * FROM categories WHERE id=:id',[':id'=>$editId]); if($e) $editing=$e; }

$cats = db()->all("SELECT c.*, (SELECT COUNT(*) FROM contents WHERE category_id=c.id AND type='article') AS cnt FROM categories c ORDER BY c.sort ASC, c.id ASC");
?>
<div class="grid grid-2" style="align-items:start">
  <div class="card">
    <h2><?= $editId ? '编辑分类' : '新增分类' ?></h2>
    <form method="post">
      <?= Auth::csrfField() ?>
      <input type="hidden" name="act" value="save">
      <input type="hidden" name="id" value="<?= (int)$editing['id'] ?>">
      <div class="form-row"><label>分类名 <span class="req">*</span></label><input type="text" name="name" value="<?= e($editing['name']) ?>" required></div>
      <div class="form-row"><label>别名 (Slug)</label><input type="text" name="slug" value="<?= e($editing['slug']) ?>" placeholder="自动生成"></div>
      <div class="form-row"><label>父分类</label>
        <select name="parent_id">
          <option value="0">无（顶级分类）</option>
          <?php foreach ($cats as $c): if ((int)$c['id']===$editId) continue; ?><option value="<?= $c['id'] ?>" <?= (int)$editing['parent_id']===(int)$c['id']?'selected':'' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="form-row"><label>描述</label><textarea name="description" style="min-height:60px"><?= e($editing['description']) ?></textarea></div>
      <div class="form-row"><label>排序</label><input type="number" name="sort" value="<?= (int)$editing['sort'] ?>"></div>
      <button class="btn btn-primary" type="submit"><?= $editId?'更新':'添加' ?></button>
      <?php if ($editId): ?><a class="btn btn-ghost" href="categories.php">取消</a><?php endif; ?>
    </form>
  </div>

  <div class="card" style="padding:0">
    <div class="toolbar" style="padding:16px 16px 0"><h2 style="margin:0">分类列表（<?= count($cats) ?>）</h2></div>
    <table>
      <thead><tr><th>分类</th><th>别名</th><th class="t-center">文章数</th><th class="t-center">排序</th><th class="t-center">操作</th></tr></thead>
      <tbody>
      <?php foreach ($cats as $c): ?>
        <tr>
          <td><?= e($c['name']) ?><?= $c['description']?'<div style="color:#9ca3af;font-size:12px">'.e(mb_substr($c['description'],0,30)).'</div>':'' ?></td>
          <td><code><?= e($c['slug']) ?></code></td>
          <td class="t-center"><?= (int)$c['cnt'] ?></td>
          <td class="t-center"><?= (int)$c['sort'] ?></td>
          <td class="t-center">
            <a class="btn-sm btn-primary" href="?edit=<?= $c['id'] ?>">编辑</a>
            <?php if ((int)$c['id']!==1): ?>
            <form method="post" data-delete="确定删除分类 <?= e($c['name']) ?> 吗？" style="display:inline">
              <?= Auth::csrfField() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?= $c['id'] ?>">
              <button class="btn-sm btn-danger" type="submit">删除</button>
            </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php admin_foot();
