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
    elseif ($sec === 'account') {
        $old = post('old_pass',''); $new1 = post('new_pass',''); $new2 = post('new_pass2','');
        if ($new1 !== '') {
            if ($new1 !== $new2) { flash('err','两次输入的新密码不一致'); redirect('settings.php#account'); }
            $u = db()->one('SELECT * FROM users WHERE id=:id',[':id'=>(int)$CURRENT_USER['id']]);
            if (!$u || !password_verify($old, $u['password'])) { flash('err','原密码错误'); redirect('settings.php#account'); }
            if (strlen($new1) < 8) { flash('err','新密码至少 8 位'); redirect('settings.php#account'); }
            db()->update('users',['password'=>password_hash($new1,PASSWORD_BCRYPT)],'id=:id',[':id'=>(int)$CURRENT_USER['id']]);
            unset($_SESSION['weak_pwd']);   // 已改密，清除弱口令提醒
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
      <div class="form-row"><label>新密码 <span class="hint">（至少 8 位）</span></label><input type="password" name="new_pass"></div>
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
<?php admin_foot();
