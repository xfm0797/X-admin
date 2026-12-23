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

    /** 校验跳转目标：只允许站内相对路径或同源绝对 URL，否则返回 $fallback（防开放重定向） */
    public static function safeRedirectTarget($url, $fallback = '/') {
        $url = str_replace(["\r", "\n"], '', trim((string)$url));
        if ($url === '') return $fallback;
        // 站内相对路径：以单个 / 开头，排除 // 与 /\ 这类协议相对写法
        if ($url[0] === '/' && !in_array($url[1] ?? '', ['/', '\\'], true)) return $url;
        // 绝对 URL：host 必须与当前站点一致，通过后降级为路径
        $p = parse_url($url);
        if (!$p || empty($p['host'])) return $fallback;
        $host = strtolower($p['host'] . (isset($p['port']) ? ':' . $p['port'] : ''));
        if ($host !== strtolower($_SERVER['HTTP_HOST'] ?? '')) return $fallback;
        $path = $p['path'] ?? '/';
        return $path . (isset($p['query']) ? '?' . $p['query'] : '');
    }

    /** 登录失败计数（简单限速，5 分钟 5 次） */
    public static function loginThrottle($username) {
        $key = 'lf_' . md5($username . ($_SERVER['REMOTE_ADDR'] ?? ''));
        $n = (int)($_SESSION[$key]['n'] ?? 0);
        $t = (int)($_SESSION[$key]['t'] ?? 0);
        if (time() - $t > 300) { $n = 0; }
        $n++;
        $_SESSION[$key] = ['n' => $n, 't' => time()];
        return $n > 5 ? false : true;
    }
}
