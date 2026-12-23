<?php
/** 登录页 */
require_once __DIR__ . '/../config.php';
require_once SYSTEM_PATH . '/bootstrap.php';

if (Auth::check()) {
    redirect(Auth::safeRedirectTarget(gp('redirect'), ADMIN_URL . '/index.php'));
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Auth::csrfVerify(post('_csrf'))) {
        $error = '表单已过期，请重试。';
    } else {
        $u = trim(post('username', ''));
        $p = post('password', '');
        if ($u === '' || $p === '') {
            $error = '请输入用户名和密码。';
        } elseif (!Auth::loginThrottle($u)) {
            $error = '尝试次数过多，请 5 分钟后再试。';
        } elseif (!Auth::login($u, $p)) {
            $error = '用户名或密码错误。';
        } else {
            redirect(Auth::safeRedirectTarget(gp('redirect'), ADMIN_URL . '/index.php'));
        }
    }
}
$token = Auth::csrfToken();
$site_title = setting('site_title', 'X-admin');
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>登录 - <?= e($site_title) ?> 后台</title>
<link rel="stylesheet" href="assets/admin.css">
</head>
<body>
<div class="login-wrap">
  <div class="login-box">
    <div class="login-logo">X</div>
    <h1>X-admin 后台</h1>
    <p class="sub">欢迎使用内容管理系统 v<?= XA_VERSION ?></p>
    <?php if ($error): ?><div class="alert err"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
      <input type="hidden" name="_csrf" value="<?= e($token) ?>">
      <input type="hidden" name="redirect" value="<?= e(gp('redirect', '')) ?>">
      <div class="form-row">
        <label>用户名</label>
        <input type="text" name="username" autofocus required value="<?= e(post('username','')) ?>">
      </div>
      <div class="form-row">
        <label>密码</label>
        <input type="password" name="password" required>
      </div>
      <button type="submit" class="btn btn-primary btn-block">登录</button>
    </form>
    <p style="text-align:center;color:#9ca3af;font-size:12px;margin:20px 0 0">默认账户 admin / admin888，安装后请立即修改</p>
  </div>
</div>
</body>
</html>
