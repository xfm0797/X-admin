<?php
/**
 * X-admin v0.1.6 认证与安全
 *
 * - 密码使用 password_hash (bcrypt)
 * - CSRF Token 生成与校验
 * - 登录限速（防爆破）
 */

class Auth
{
    /** 当前用户 */
    private static $user = null;

    /** 登录 */
    public static function login($username, $password) {
        $row = db()->one('SELECT * FROM users WHERE username = :u LIMIT 1', [':u' => $username]);
        if (!$row || !password_verify($password, $row['password'])) {
            return false;
        }
        // 状态正常
        if (!empty($row['status']) && $row['status'] != 1) return false;

        // 重新生成 session id 防固定
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$row['id'];
        $_SESSION['login_at'] = time();
        // 记录是否仍在使用默认弱口令，后台据此显示强提醒
        $_SESSION['weak_pwd'] = (defined('DEFAULT_ADMIN_PASS') && $password === DEFAULT_ADMIN_PASS) ? 1 : 0;
        // 登录钩子
        hook()->fire('user.login', ['user' => $row]);
        self::$user = $row;
        return true;
    }

    /** 退出 */
    public static function logout() {
        hook()->fire('user.logout', ['user' => self::user()]);
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }

    /** 是否登录 */
    public static function check() {
        return !empty($_SESSION['uid']);
    }

    /** 当前用户数据 */
    public static function user() {
        if (self::$user !== null) return self::$user;
        if (!self::check()) return null;
        $u = db()->one('SELECT id, username, nickname, email, role, status FROM users WHERE id = :id', [':id' => (int)$_SESSION['uid']]);
        self::$user = $u ?: null;
        return self::$user;
    }

    /** 要求登录，未登录跳转 */
    public static function requireLogin() {
        if (self::check()) return;
        $to = urlencode($_SERVER['REQUEST_URI'] ?? '/admin/index.php');
        redirect(ADMIN_URL . '/login.php?redirect=' . $to);
    }

    /** 生成 CSRF Token */
    public static function csrfToken() {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(16));
            $_SESSION['csrf_t'] = time();
        }
        return $_SESSION['csrf'];
    }

    /** 校验 CSRF Token */
    public static function csrfVerify($token) {
        if (empty($_SESSION['csrf']) || empty($token)) return false;
        if (time() - (int)($_SESSION['csrf_t'] ?? 0) > CSRF_EXPIRE) return false;
        return hash_equals($_SESSION['csrf'], (string)$token);
    }

    /** 输出隐藏表单字段 */
    public static function csrfField() {
        return '<input type="hidden" name="_csrf" value="' . e(self::csrfToken()) . '">';
    }

    /** 校验 POST 提交的 CSRF（失败则跳转回当前页并提示） */
    public static function csrfGuard() {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
        // 允许 AJAX 通过 HTTP_X_CSRF_TOKEN 头提交（API 调用）
        $token = post('_csrf');
        if (empty($token)) $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!self::csrfVerify($token)) {
            // AJAX 请求返回 JSON 错误
            if (self::isAjax()) {
                http_response_code(419);
                header('Content-Type: application/json; charset=utf-8');
                json_out(['error' => '419 页面已过期，请刷新页面后重试。']);
            }
            // 普通表单提交：友好提示并跳转回当前 URL（或来源页），不会白屏停住
            http_response_code(302);
            $_SESSION['csrf'] = bin2hex(random_bytes(16));
            $_SESSION['csrf_t'] = time();
            $_SESSION['_flash']['err'] = '419 页面已过期，可能是停留时间过长或登录状态变化，请重新提交。';
            $back = self::backUrl() ?: self::currentUrl();
            header('Location: ' . $back);
            exit;
        }
    }

    /** 是否为 AJAX 请求 */
    public static function isAjax() {
        return (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
            || (!empty($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)
            || !empty($_SERVER['HTTP_X_CSRF_TOKEN']);
    }

    /** 安全的来源页 URL（防 CRLF） */
    public static function backUrl() {
        if (empty($_SERVER['HTTP_REFERER'])) return null;
        $u = $_SERVER['HTTP_REFERER'];
        // 只允许同源跳转（host 一致）
        $curHost = $_SERVER['HTTP_HOST'] ?? '';
        $refHost = parse_url($u, PHP_URL_HOST);
        if ($curHost && $refHost && $curHost !== $refHost) return null;
        // 过滤 CR/LF 防止响应拆分
        $u = str_replace(["\r","\n"], '', $u);
        return $u ?: null;
    }

    /** 当前 URL（不带 query，防重复参数） */
    public static function currentUrl() {
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $uri = explode('?', $uri)[0];
        // 过滤 CR/LF
        return str_replace(["\r","\n"], '', $uri);
    }

    /** 登录失败计数（按 IP+用户名 持久化限速，5 分钟 5 次）
     *  注意：不能用 $_SESSION 计数——攻击者不带 session cookie 即可每次获得全新会话绕过限速，
     *  防爆破必须服务端持久化（此处写入 data/throttle/ 文件，免建表、兼容旧安装）。
     */
    public static function loginThrottle($username) {
        $key = md5(strtolower((string)$username) . '|' . ($_SERVER['REMOTE_ADDR'] ?? ''));
        $dir = DATA_PATH . '/throttle';
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        // 阻止 web 直连该目录（双保险，.htaccess 已拦 data/）
        $ht = $dir . '/.htaccess';
        if (!is_file($ht)) @file_put_contents($ht, "Require all denied\nDeny from all\n");
        $file = $dir . '/' . $key . '.json';
        $n = 0; $t = 0;
        if (is_file($file)) {
            $d = json_decode((string)@file_get_contents($file), true);
            if (is_array($d)) { $n = (int)($d['n'] ?? 0); $t = (int)($d['t'] ?? 0); }
        }
        if (time() - $t > 300) $n = 0;   // 超过 5 分钟重置
        $n++;
        @file_put_contents($file, json_encode(['n' => $n, 't' => time()]), LOCK_EX);
        // 顺手清理过期计数文件，避免目录膨胀
        if ($n === 1) {
            foreach (glob($dir . '/*.json') ?: [] as $f) {
                if (filemtime($f) < time() - 3600) @unlink($f);
            }
        }
        return $n <= 5;
    }

    /** 校验站内跳转目标（防 open redirect）：仅允许同源相对/绝对 URL */
    public static function safeRedirect($url, $fallback) {
        $url = (string)$url;
        if ($url === '') return $fallback;
        // 拒绝协议相对 //evil.com 与 CRLF
        if (strpos($url, '//') === 0 || preg_match('/[\r\n]/', $url)) return $fallback;
        // 相对路径直接放行
        if ($url[0] === '/' || !preg_match('#^[a-z][a-z0-9+.-]*:#i', $url)) return $url;
        // 绝对 URL 仅允许同源
        $curHost = $_SERVER['HTTP_HOST'] ?? '';
        $refHost = parse_url($url, PHP_URL_HOST);
        if ($curHost && $refHost && strcasecmp($curHost, $refHost) === 0) return $url;
        return $fallback;
    }
}
