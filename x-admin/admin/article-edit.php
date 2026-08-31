<?php
/** 文章编辑（新增/编辑/复制） */
require_once __DIR__ . '/_init.php';
admin_head('写文章');
show_flash();

$id   = (int)gp('id', 0);
$copy = (int)gp('copy', 0);

$article = [
    'id' => 0, 'type' => 'article', 'title' => '', 'slug' => '', 'excerpt' => '',
    'content_md' => '', 'content_html' => '', 'category_id' => 0,
    'status' => 'draft', 'cover' => '', 'sort' => 0,
    'seo_title' => '', 'seo_keywords' => '', 'seo_description' => '',
    'published_at' => date('Y-m-d H:i:s'),
];
$selTags = [];

if ($id) {
    $a = db()->one('SELECT * FROM contents WHERE id=:id', [':id' => $id]);
    if (!$a) { flash('err', '文章不存在'); redirect('articles.php'); }
    $article = array_merge($article, $a);
    foreach (db()->all('SELECT tag_id FROM content_tags WHERE content_id=:id', [':id'=>$id]) as $t) $selTags[] = (int)$t['tag_id'];
} elseif ($copy) {
    $a = db()->one('SELECT * FROM contents WHERE id=:id', [':id' => $copy]);
    if ($a) { $article = array_merge($article, $a); $article['id']=0; $article['title'].='（副本）'; $article['slug']='';
        foreach (db()->all('SELECT tag_id FROM content_tags WHERE content_id=:id', [':id'=>$copy]) as $t) $selTags[]=(int)$t['tag_id']; }
}

// 保存
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title   = trim(post('title',''));
    $contentMd= post('content_md','');
    $slugIn  = trim(post('slug',''));
    $catId   = (int)post('category_id',0);
    $status  = post('status','draft') === 'published' ? 'published' : 'draft';
    $cover   = trim(post('cover',''));
    $excerpt = trim(post('excerpt',''));
    $sort    = (int)post('sort',0);
    $pubAt   = trim(post('published_at','')) ?: date('Y-m-d H:i:s');
    $seoT    = trim(post('seo_title',''));
    $seoK    = trim(post('seo_keywords',''));
    $seoD    = trim(post('seo_description',''));
    // 前端传逗号分隔字符串（如 "1,2,3"），需先拆分再转 int
    $tagIds  = array_filter(array_map('intval', explode(',', (string)post('tag_ids',''))));

    if ($title === '') { flash('err','请填写标题'); redirect('article-edit.php'.($id?'?id='.$id:'')); }

    $base = make_slug($slugIn !== '' ? $slugIn : $title, 'post');
    // 插件可拦截 slug 生成（如调用翻译 API 将中文标题翻译为英文 slug）
    $base = hook()->filter('slug.make', $base, ['title'=>$title, 'type'=>'article', 'id'=>$id, 'input'=>$slugIn]);
    $slug = $base;
    $i = 2;
    while ((int)db()->val("SELECT id FROM contents WHERE slug=:s AND id<>:id", [':s'=>$slug,':id'=>$id])) {
        $slug = $base . '-' . ($i++);
    }

    $html = md_to_html($contentMd);
    $excerpt = $excerpt !== '' ? $excerpt : excerpt($html);

    $data = [
        'type'=>$article['type'], 'title'=>$title, 'slug'=>$slug, 'excerpt'=>$excerpt,
        'content_md'=>$contentMd, 'content_html'=>$html, 'category_id'=>$catId,
        'status'=>$status, 'cover'=>$cover, 'sort'=>$sort,
        'seo_title'=>$seoT, 'seo_keywords'=>$seoK, 'seo_description'=>$seoD,
        'published_at'=>$pubAt, 'updated_at'=>date('Y-m-d H:i:s'),
    ];

    hook()->fire('content.save', ['data'=>&$data, 'id'=>$id, 'type'=>'article']);

    // 记录旧 slug / 旧分类 / 旧标签（用于增量生成时重建受影响的旧关联页）
    $oldSlug = null;
    $oldCategoryId = 0;
    $oldTagIds = [];
    if ($id) {
        $old = db()->one('SELECT slug,category_id FROM contents WHERE id=:id', [':id'=>$id]);
        if ($old) {
            if ($old['slug'] !== $slug) $oldSlug = $old['slug'];
            $oldCategoryId = (int)$old['category_id'];
        }
        foreach (db()->all('SELECT tag_id FROM content_tags WHERE content_id=:id', [':id'=>$id]) as $t) $oldTagIds[] = (int)$t['tag_id'];
        db()->update('contents', $data, 'id=:id', [':id'=>$id]);
        flash('ok','文章已更新');
    } else {
        $data['author_id'] = (int)$CURRENT_USER['id'];
        $data['created_at'] = date('Y-m-d H:i:s');
        $data['views'] = 0;
        $id = (int)db()->insert('contents', $data);
        flash('ok','文章已创建');
    }

    // 处理标签关联
    db()->run('DELETE FROM content_tags WHERE content_id=:id', [':id'=>$id]);
    foreach ($tagIds as $tid) {
        db()->run('INSERT OR IGNORE INTO content_tags (content_id,tag_id) VALUES (:c,:t)', [':c'=>$id,':t'=>$tid]);
    }

    // 智能增量生成静态（已发布则生成详情页，草稿则清理旧文件；同步更新列表/索引/旧关联页）
    try { (new StaticGenerator())->generateContent($id, $oldSlug, $oldCategoryId, $oldTagIds); } catch (Throwable $e) { flash('err','静态生成失败：'.$e->getMessage()); }

    redirect('article-edit.php?id='.$id);
}

$cats   = db()->all("SELECT * FROM categories ORDER BY sort ASC, id ASC");
$tags   = db()->all("SELECT * FROM tags ORDER BY id ASC");
?>
<div class="card">
<form method="post" id="article-form">
  <?= Auth::csrfField() ?>
  <input type="hidden" name="type" value="article">
  <input type="hidden" id="tag_ids" name="tag_ids" value="<?= e(implode(',', $selTags)) ?>">

  <div class="grid grid-3" style="grid-template-columns:1fr 320px;align-items:start" id="layout">
    <div>
      <div class="form-row">
        <label>标题 <span class="req">*</span></label>
        <input type="text" name="title" id="title" value="<?= e($article['title']) ?>" required placeholder="输入文章标题">
      </div>

      <div class="form-row">
        <label>正文（Markdown）</label>
        <div class="editor-bar">
          <button type="button" data-cmd="heading">H</button>
          <button type="button" data-wrap="**">B</button>
          <button type="button" data-wrap="*"><em>I</em></button>
          <button type="button" data-wrap="~~"><s>S</s></button>
          <button type="button" data-cmd="code">Code</button>
          <button type="button" data-cmd="codeblock">{ }</button>
          <button type="button" data-cmd="link">链接</button>
          <button type="button" data-cmd="image">🖼 图片</button>
          <button type="button" data-cmd="attach">📎 附件</button>
          <button type="button" data-cmd="list">列表</button>
          <button type="button" class="preview-toggle" id="togglePreview">👁 预览</button>
        </div>
        <textarea name="content_md" id="content_md" placeholder="在此输入 Markdown 内容…"><?= e($article['content_md']) ?></textarea>
        <div class="preview" id="preview" style="display:none"></div>
      </div>

      <div class="form-row">
        <label>摘要 <span class="hint">（留空自动从正文截取）</span></label>
        <textarea name="excerpt" style="min-height:80px" placeholder="一句话概括文章内容…"><?= e($article['excerpt']) ?></textarea>
      </div>
    </div>

    <aside>
      <div class="form-row">
        <label>发布</label>
        <div style="display:flex;gap:8px">
          <select name="status" style="flex:1">
            <option value="draft" <?= $article['status']==='draft'?'selected':'' ?>>草稿</option>
            <option value="published" <?= $article['status']==='published'?'selected':'' ?>>已发布</option>
          </select>
          <button type="submit" class="btn btn-primary">保存</button>
        </div>
      </div>
      <div class="form-row">
        <label>分类</label>
        <select name="category_id">
          <option value="0">未分类</option>
          <?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= (int)$article['category_id']===(int)$c['id']?'selected':'' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="form-row">
        <label>标签 <span class="hint">（点击选中/取消）</span></label>
        <div class="tag-input-wrap" id="tagBox">
          <?php foreach ($tags as $t): ?>
            <span class="chip-x" data-tag="<?= $t['id'] ?>" data-name="<?= e($t['name']) ?>">
              <?= e($t['name']) ?> <b data-x="<?= $t['id'] ?>">×</b>
            </span>
          <?php endforeach; ?>
          <input type="text" id="tagAdd" placeholder="+ 新标签" style="flex:1">
        </div>
        <div class="hint">点击标签选中/取消；输入新标签名回车创建</div>
      </div>
      <div class="form-row">
        <label>别名 (Slug) <span class="hint">（URL，留空自动生成）</span></label>
        <input type="text" name="slug" value="<?= e($article['slug']) ?>" placeholder="auto">
      </div>
      <div class="form-row">
        <label>封面图 <span class="hint">（URL）</span></label>
        <input type="url" name="cover" value="<?= e($article['cover']) ?>" placeholder="https://…">
      </div>
      <div class="form-row grid grid-2">
        <div><label>排序</label><input type="number" name="sort" value="<?= (int)$article['sort'] ?>"></div>
        <div><label>发布时间</label><input type="text" name="published_at" value="<?= e($article['published_at']) ?>"></div>
      </div>
      <details style="margin-top:8px">
        <summary style="cursor:pointer;padding:8px 0;font-weight:600">SEO 优化</summary>
        <div class="form-row" style="margin-top:12px">
          <label>SEO 标题</label><input type="text" name="seo_title" value="<?= e($article['seo_title']) ?>">
        </div>
        <div class="form-row">
          <label>关键词</label><input type="text" name="seo_keywords" value="<?= e($article['seo_keywords']) ?>">
        </div>
        <div class="form-row">
          <label>描述</label><textarea name="seo_description" style="min-height:60px"><?= e($article['seo_description']) ?></textarea>
        </div>
      </details>
    </aside>
  </div>
</form>
</div>

<script>
window.XA_CSRF = <?= json_encode(Auth::csrfToken()) ?>;
(function(){
  var sel = <?= json_encode(array_values($selTags)) ?>;
  var box = document.getElementById('tagBox');
  function refresh(){
    document.getElementById('tag_ids').value = sel.join(',');
    box.querySelectorAll('.chip-x').forEach(function(el){
      var id = parseInt(el.dataset.tag);
      var selected = sel.indexOf(id) >= 0;
      el.style.display = selected ? '' : 'none';
      el.classList.toggle('selected', selected);
    });
  }
  // 点击标签名切换选中/取消（点击 × 也能取消）
  box.addEventListener('click', function(e){
    var b = e.target.closest('b[data-x]');
    if(b){ e.stopPropagation(); var id = parseInt(b.dataset.x); sel = sel.filter(function(x){return x!==id;}); refresh(); return; }
    var chip = e.target.closest('.chip-x');
    if(!chip || chip === box) return;
    var id = parseInt(chip.dataset.tag);
    var idx = sel.indexOf(id);
    if(idx >= 0){ sel.splice(idx,1); } else { sel.push(id); }
    refresh();
  });
  var add = document.getElementById('tagAdd');
  add.addEventListener('keydown', function(e){
    if(e.key==='Enter' || e.keyCode===13){
      e.preventDefault();
      var name = add.value.trim(); if(!name) return;
      // 检查是否已存在（大小写不敏感，遍历避免 CSS 选择器特殊字符问题）
      var chips = box.querySelectorAll('.chip-x');
      var exist = null;
      for(var i=0;i<chips.length;i++){
        if(chips[i].dataset.name.toLowerCase() === name.toLowerCase()){ exist = chips[i]; break; }
      }
      if(exist){
        var id = parseInt(exist.dataset.tag);
        if(sel.indexOf(id)<0) sel.push(id);
        add.value=''; refresh(); return;
      }
      fetch('api/tag.php', {method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded','X-CSRF-Token':window.XA_CSRF},
        body:'name='+encodeURIComponent(name)})
        .then(function(r){return r.json();})
        .then(function(res){
          if(res && res.id){
            sel.push(res.id);
            var span = document.createElement('span');
            span.className='chip-x selected'; span.dataset.tag=res.id; span.dataset.name=res.name;
            span.textContent = res.name + ' ';
            var b = document.createElement('b'); b.dataset.x=res.id; b.textContent='×';
            span.appendChild(b);
            box.insertBefore(span, add);
            add.value=''; refresh();
          } else if(res && res.error){ alert(res.error); }
        });
    }
  });
  refresh();
  // 预览切换
  var tp = document.getElementById('togglePreview');
  var ta = document.getElementById('content_md');
  var pv = document.getElementById('preview');
  tp.addEventListener('click', function(){
    if(pv.style.display==='none'){ pv.style.display='block'; ta.style.display='none'; tp.textContent='✎ 编辑';
      fetch('api/preview.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:'md='+encodeURIComponent(ta.value)})
        .then(function(r){return r.text();}).then(function(h){pv.innerHTML=h;});
    } else { pv.style.display='none'; ta.style.display='block'; tp.textContent='👁 预览'; }
  });
})();
</script>
<?php admin_foot();
