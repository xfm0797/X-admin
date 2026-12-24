<?php
/** 系统设置 */
require_once __DIR__ . '/_init.php';
admin_head('系统设置');
show_flash();

$fields = [
  'site' => '站点信息', 'account' => '账户与安全', 'gen' => '生成设置'
];
$keys = ['site_title','site_description','site_keywords','site_url','site_icp','site_footer',
         'admin_email','site_status','posts_per_page','allow_register','comment_audit'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sec = post('section','');
    if ($sec === 'site') {
        foreach (['site_title','site_description','site_keywords','site_url','site_icp','site_footer','admin_email'] as $k) {
            set_setting($k, trim(post($k,'')));
        }
        set_setting('site_status', (string)(int)post('site_status',1));
        flash('ok','站点信息已保存');
    }
    elseif ($sec === 'gen') {
        set_setting('posts_per_page', (string)max(1, (int)post('posts_per_page',10)));
        flash('ok','生成设置已保存');
    }
    elseif ($sec === 'api') {
        $act = post('act','');
        if ($act === 'api_reset') {
            set_setting('api_token', bin2hex(random_bytes(24)));
            flash('ok','API Token 已重置，旧 Token 立即失效');
        } elseif ($act === 'api_public') {
            set_setting('api_public', post('api_public','0') === '1' ? '1' : '0');
            flash('ok','只读公开接口设置已保存');
        }
        redirect('settings.php#api');
    }
    elseif ($sec === 'account') {
        $old = post('old_pass',''); $new1 = post('new_pass',''); $new2 = post('new_pass2','');
        if ($new1 !== '') {
            if ($new1 !== $new2) { flash('err','两次输入的新密码不一致'); redirect('settings.php#account'); }
            $u = db()->one('SELECT * FROM users WHERE id=:id',[':id'=>(int)$CURRENT_USER['id']]);
            if (!$u || !password_verify($old, $u['password'])) { flash('err','原密码错误'); redirect('settings.php#account'); }
            if (strlen($new1) < 6) { flash('err','新密码至少 6 位'); redirect('settings.php#account'); }
            db()->update('users',['password'=>password_hash($new1,PASSWORD_BCRYPT)],'id=:id',[':id'=>(int)$CURRENT_USER['id']]);
            flash('ok','密码已修改');
        }
        $nick = trim(post('nickname',''));
        $email = trim(post('email',''));
        db()->update('users',['nickname'=>$nick,'email'=>$email],'id=:id',[':id'=>(int)$CURRENT_USER['id']]);
        flash('ok','账户信息已更新');
    }
    redirect('settings.php');
}

$s = function($k,$d=''){ return setting($k,$d); };

// API Token：尚未生成时自动创建，可在下方卡片中重置
$apiToken = (string)setting('api_token','');
if ($apiToken === '') {
    $apiToken = bin2hex(random_bytes(24));
    set_setting('api_token', $apiToken);
}
$apiBase = rtrim(str_replace('\\','/', dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/x-admin/admin'))), '/') . '/api/';
?>
<div class="card">
  <h2>站点信息</h2>
  <form method="post">
    <?= Auth::csrfField() ?><input type="hidden" name="section" value="site">
    <div class="grid grid-2">
      <div class="form-row"><label>站点名称</label><input type="text" name="site_title" value="<?= e($s('site_title','X-admin')) ?>"></div>
      <div class="form-row"><label>管理员邮箱</label><input type="email" name="admin_email" value="<?= e($s('admin_email','')) ?>"></div>
    </div>
    <div class="form-row"><label>站点描述</label><input type="text" name="site_description" value="<?= e($s('site_description','')) ?>"></div>
    <div class="form-row"><label>关键词</label><input type="text" name="site_keywords" value="<?= e($s('site_keywords','')) ?>"></div>
    <div class="form-row"><label>站点 URL <span class="hint">（静态站访问地址，末尾无斜杠）</span></label><input type="url" name="site_url" value="<?= e($s('site_url',SITE_URL)) ?>"></div>
    <div class="grid grid-2">
      <div class="form-row"><label>备案号</label><input type="text" name="site_icp" value="<?= e($s('site_icp','')) ?>" placeholder="如 京ICP备12345678号"></div>
      <div class="form-row"><label>站点状态</label><select name="site_status"><option value="1" <?= (int)$s('site_status',1)?'selected':'' ?>>开放访问</option><option value="0" <?= !(int)$s('site_status',1)?'selected':'' ?>>关闭站点</option></select></div>
    </div>
    <div class="form-row"><label>页脚版权 <span class="hint">（支持 HTML）</span></label><input type="text" name="site_footer" value="<?= e($s('site_footer','')) ?>"></div>
    <button class="btn btn-primary" type="submit">保存设置</button>
  </form>
</div>

<div class="card" id="account">
  <h2>账户与安全</h2>
  <form method="post">
    <?= Auth::csrfField() ?><input type="hidden" name="section" value="account">
    <div class="grid grid-2">
      <div class="form-row"><label>用户名</label><input type="text" value="<?= e($CURRENT_USER['username']) ?>" disabled></div>
      <div class="form-row"><label>昵称</label><input type="text" name="nickname" value="<?= e($CURRENT_USER['nickname']) ?>"></div>
    </div>
    <div class="form-row"><label>邮箱</label><input type="email" name="email" value="<?= e($CURRENT_USER['email']) ?>"></div>
    <hr style="border:none;border-top:1px solid #eee;margin:16px 0">
    <div class="form-row"><label>原密码</label><input type="password" name="old_pass" placeholder="修改密码时填写"></div>
    <div class="grid grid-2">
      <div class="form-row"><label>新密码 <span class="hint">（至少 6 位）</span></label><input type="password" name="new_pass"></div>
      <div class="form-row"><label>确认新密码</label><input type="password" name="new_pass2"></div>
    </div>
    <button class="btn btn-primary" type="submit">更新账户</button>
  </form>
</div>

<div class="card">
  <h2>生成设置</h2>
  <form method="post">
    <?= Auth::csrfField() ?><input type="hidden" name="section" value="gen">
    <div class="form-row"><label>每页文章数</label><input type="number" name="posts_per_page" value="<?= (int)$s('posts_per_page',10) ?>" min="1" max="100"></div>
    <button class="btn btn-primary" type="submit">保存</button>
    <a class="btn btn-success" href="generate.php">立即重新生成全部静态页</a>
  </form>
</div>

<div class="card" id="api">
  <h2>API 访问</h2>
  <p style="color:#6b7280;font-size:13px;margin:0 0 12px">外部系统可通过 Bearer Token 调用 JSON API（支持跨域）。接口前缀：<code><?= e($apiBase) ?></code></p>
  <div class="form-row">
    <label>访问 Token</label>
    <input type="text" readonly value="<?= e($apiToken) ?>" onclick="this.select()" style="font-family:monospace">
    <div class="hint">请求头任选其一：<code>Authorization: Bearer &lt;token&gt;</code> 或 <code>X-API-Token: &lt;token&gt;</code></div>
  </div>
  <form method="post"><?= Auth::csrfField() ?><input type="hidden" name="section" value="api"><input type="hidden" name="act" value="api_reset">
    <button class="btn btn-warn" type="submit" data-confirm="重置后旧 Token 立即失效，确定继续？">重置 Token</button>
  </form>

  <hr style="border:none;border-top:1px solid #eee;margin:16px 0">
  <h3 style="margin:0 0 8px">只读公开接口（供 Vue / HTML 等公开前端使用）</h3>
  <p style="color:#6b7280;font-size:13px;margin:0 0 12px">
    无需 Token，仅返回<strong>已发布</strong>内容与栏目数据，不含草稿、Markdown 源文和站点设置，可直接在浏览器中调用。
    示例：<code><?= e($apiBase) ?>index.php?r=public/contents</code>
  </p>
  <form method="post">
    <?= Auth::csrfField() ?><input type="hidden" name="section" value="api"><input type="hidden" name="act" value="api_public">
    <div class="form-row">
      <label><input type="checkbox" name="api_public" value="1" <?= setting('api_public','1') === '1' ? 'checked' : '' ?>> 开启只读公开接口（<code>?r=public/*</code>，仅 GET）</label>
    </div>
    <button class="btn btn-primary" type="submit">保存公开接口设置</button>
  </form>
  <table style="margin-top:12px">
    <thead><tr><th>路径（均只需 GET，无需 Token）</th><th>说明</th></tr></thead>
    <tbody>
      <tr><td><code>?r=public/site</code></td><td>站点名称/描述等公开信息与已发布内容统计</td></tr>
      <tr><td><code>?r=public/contents</code></td><td>已发布内容列表，支持 type/category_id/tag_id/q/slug/page/per_page</td></tr>
      <tr><td><code>?r=public/contents/{id}</code></td><td>已发布内容详情（草稿返回 404）</td></tr>
      <tr><td><code>?r=public/categories</code> / <code>?r=public/tags</code></td><td>分类与标签（仅统计已发布文章数）</td></tr>
      <tr><td><code>?r=public/menus</code> / <code>?r=public/links</code></td><td>启用的导航菜单与友情链接</td></tr>
    </tbody>
  </table>
  <table style="margin-top:16px">
    <thead><tr><th>方法</th><th>路径</th><th>说明</th></tr></thead>
    <tbody>
      <tr><td>GET</td><td><code>?r=site</code></td><td>站点信息与统计</td></tr>
      <tr><td>GET/POST/PUT/DELETE</td><td><code>?r=contents[/id]</code></td><td>文章/单页查询与增删改</td></tr>
      <tr><td>GET/POST/PUT/DELETE</td><td><code>?r=categories[/id]</code></td><td>分类管理</td></tr>
      <tr><td>GET/POST/PUT/DELETE</td><td><code>?r=tags[/id]</code></td><td>标签管理</td></tr>
      <tr><td>GET/POST/PUT/DELETE</td><td><code>?r=menus[/id]</code></td><td>导航菜单管理</td></tr>
      <tr><td>GET/POST/PUT/DELETE</td><td><code>?r=links[/id]</code></td><td>友情链接管理</td></tr>
      <tr><td>GET/POST/DELETE</td><td><code>?r=uploads[/id]</code></td><td>文件列表、上传（字段名 file）、删除</td></tr>
      <tr><td>GET/PUT</td><td><code>?r=settings</code></td><td>站点设置读写</td></tr>
      <tr><td>POST</td><td><code>?r=generate</code></td><td>全量重建静态页</td></tr>
    </tbody>
  </table>
  <div class="hint">写操作会自动同步静态页面；请求体支持 JSON 与表单，响应统一为 <code>{"ok":true,"data":...}</code> 或 <code>{"ok":false,"error":{...}}</code>。</div>
</div>
<?php admin_foot();
