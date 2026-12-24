<?php
/**
 * X-admin API v1（Bearer Token 认证 + CORS，供外部系统调用）
 *
 * 入口：x-admin/api/index.php
 * 路由：/x-admin/api/index.php?r=contents/1 或 /x-admin/api/v1/contents/1
 * 认证：Authorization: Bearer <token>，或 X-API-Token: <token>
 * Token 在后台「系统设置 → API 访问」中生成/重置（settings.api_token）
 *
 * 所有写操作与后台保持一致：slug 唯一、Markdown 转 HTML、标签同步，
 * 并在变更后触发静态页重建，避免静态站点与数据库不一致。
 */

class Api
{
    /** 允许通过 API 读写的站点设置（不含 api_token，避免外部调用自我锁死） */
    const SETTING_KEYS = [
        'site_title', 'site_description', 'site_keywords', 'site_url',
        'site_icp', 'site_footer', 'admin_email', 'site_status',
        'posts_per_page', 'theme',
    ];

    /** @var string[] 路由段，如 contents/12 → ['contents','12'] */
    private static $segments = [];
    /** @var string 当前请求方法 */
    private static $method = 'GET';
    /** @var array 请求体（表单或 JSON） */
    private static $body = [];

    /** @var bool 是否为 /api/v1/ 请求（{code,message,data} 信封，供 Android 等客户端使用） */
    private static $v1 = false;

    /** 入口 */
    public static function run()
    {
        self::harden();
        self::cors();
        self::$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        self::$body   = self::parseBody();

        // 兼容表单提交无法发 PUT/DELETE 的场景：POST + _method=PUT
        $override = strtoupper((string)(self::$body['_method'] ?? ($_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] ?? '')));
        if (self::$method === 'POST' && in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
            self::$method = $override;
        }
        unset(self::$body['_method']);

        self::parseRoute();

        // /api/v1/* 使用 {code,message,data} 信封；?r= 形式保持 {ok,data} 兼容旧客户端
        $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
        self::$v1 = (bool)preg_match('#/api/v1(/|$)#i', $uri)
            || str_starts_with((string)($_GET['r'] ?? ''), 'v1/');

        // CORS 预检请求不鉴权，直接返回
        if (self::$method === 'OPTIONS') {
            self::preflight();
        }

        // public/* 为只读公开接口：免 Token，仅返回已发布内容；auth/login 登录换 Token 同样免鉴权
        $root = self::$segments[0] ?? '';
        if ($root !== 'public' && $root !== 'auth') {
            self::requireAuth();
        }

        try {
            self::dispatch();
        } catch (InvalidArgumentException $e) {
            self::fail($e->getMessage(), 422);
        } catch (Throwable $e) {
            self::fail(DEBUG_MODE ? $e->getMessage() : '服务器内部错误', 500);
        }
    }

    // ==================== 基础设施 ====================

    /**
     * 响应隔离：任何 PHP 警告/插件输出都不能污染 JSON 响应，
     * 否则 JS、Python、Go 等客户端会解析失败。
     */
    private static function harden()
    {
        ini_set('display_errors', '0');
        if (!headers_sent()) header_remove('X-Powered-By');
        ob_start();
        register_shutdown_function([self::class, 'shutdown']);
    }

    /** 致命错误兜底：仍返回合法 JSON，而不是 HTML 错误页 */
    public static function shutdown()
    {
        $err = error_get_last();
        $fatal = $err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true);
        if ($fatal) {
            while (ob_get_level() > 0) ob_end_clean();
            if (!headers_sent()) {
                http_response_code(500);
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode([
                'ok'    => false,
                'error' => ['status' => 500, 'code' => 'server_error',
                            'message' => DEBUG_MODE ? $err['message'] : '服务器内部错误'],
            ], self::jsonFlags());
            return;
        }
        while (ob_get_level() > 0) ob_end_flush();
    }

    /** JSON 编码选项（容忍非 UTF-8 输入，避免返回空响应体） */
    private static function jsonFlags()
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
        if (defined('JSON_PARTIAL_OUTPUT_ON_ERROR')) $flags |= JSON_PARTIAL_OUTPUT_ON_ERROR;
        return $flags;
    }

    /** 输出 JSON 并结束请求（先丢弃缓冲区中的杂散输出） */
    private static function emit(array $payload, $status)
    {
        while (ob_get_level() > 0) ob_end_clean();
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
        }
        $json = json_encode($payload, self::jsonFlags());
        if ($json === false) {
            $json = '{"ok":false,"error":{"status":500,"code":"encode_error","message":"响应编码失败"}}';
        }
        echo $json;
        exit;
    }

    /** 跨域响应头（API 仅使用令牌认证，不依赖 Cookie，因此允许任意来源） */
    private static function cors()
    {
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Authorization, Content-Type, X-API-Token, X-Requested-With, X-HTTP-Method-Override');
        header('Access-Control-Max-Age: 86400');
        header('Vary: Origin, Access-Control-Request-Headers');
    }

    /** 预检请求：回显客户端要求的自定义头，避免任意前端语言的自定义头被拦截 */
    private static function preflight()
    {
        $requested = (string)($_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS'] ?? '');
        if ($requested !== '' && !headers_sent()) {
            header('Access-Control-Allow-Headers: ' . $requested);
        }
        http_response_code(204);
        exit;
    }

    /** 解析路由段 */
    private static function parseRoute()
    {
        $r = trim((string)($_GET['r'] ?? ''), '/');
        if ($r === '') {
            // 未使用 ?r= 时，从 PATH_INFO / REQUEST_URI 中提取 /api[/v1]/xxx
            $uri = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
            if (preg_match('#/api(?:/v1)?(/.*)?$#i', $uri, $m)) {
                $r = trim($m[1] ?? '', '/');
            }
        }
        // 直接访问入口脚本时视为根路由
        $r = preg_replace('#^index\.php/?$#i', '', $r);
        $seg = $r === '' ? [] : explode('/', $r);
        if (isset($seg[0]) && $seg[0] === 'v1') array_shift($seg);
        self::$segments = $seg;
    }

    /** 读取请求体：JSON 或表单，合并 $_POST（multipart 上传走 $_POST） */
    private static function parseBody()
    {
        $data = [];
        $raw  = file_get_contents('php://input');
        if ($raw !== '' && $raw !== false) {
            $json = json_decode($raw, true);
            if (is_array($json)) {
                $data = $json;
            } elseif (stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/x-www-form-urlencoded') === 0) {
                parse_str($raw, $tmp);
                if (is_array($tmp)) $data = $tmp;
            }
        }
        return self::assertUtf8(array_merge($_POST, $data));
    }

    /**
     * 请求体必须是合法 UTF-8：否则 PHP 的多字节正则返回 null，
     * 会在内部触发 500，且不同语言客户端难以排查。
     */
    private static function assertUtf8(array $data)
    {
        foreach ($data as $k => $v) {
            if (is_array($v)) {
                self::assertUtf8($v);
            } elseif (is_string($v) && $v !== '' && preg_match('//u', $v) !== 1) {
                self::fail('请求体必须为 UTF-8 编码（字段：' . $k . '）', 400, 'invalid_encoding');
            }
        }
        return $data;
    }

    /** 校验访问令牌 */
    private static function requireAuth()
    {
        $expected = (string)setting('api_token', '');
        if ($expected === '') {
            self::fail('API Token 未配置，请先在后台「系统设置 → API 访问」中生成', 401);
        }
        $token = '';
        $hdr   = self::headerValue('Authorization');
        if ($hdr !== '' && stripos($hdr, 'bearer ') === 0) {
            $token = trim(substr($hdr, 7));
        }
        if ($token === '') $token = self::headerValue('X-API-Token');
        if ($token === '') self::fail('缺少访问令牌（Authorization: Bearer <token>）', 401);
        if (!hash_equals($expected, $token)) self::fail('访问令牌无效', 403);
    }

    /**
     * 读取请求头，兼容 CGI/FastCGI 下 Authorization 未写入 $_SERVER 的服务器
     * （Apache 需在 .htaccess 中透传，nginx 默认透传）
     */
    private static function headerValue($name)
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        $val = (string)($_SERVER[$key] ?? '');
        if ($val === '' && $name === 'Authorization') {
            $val = (string)($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        }
        if ($val === '' && function_exists('getallheaders')) {
            foreach ((array)getallheaders() as $k => $v) {
                if (strcasecmp($k, $name) === 0) { $val = (string)$v; break; }
            }
        }
        return trim($val);
    }

    /** 成功响应：v1 输出 {code,message,data}，旧格式输出 {ok,data} */
    public static function ok($data = null, $status = 200)
    {
        if (self::$v1) {
            self::emit(['code' => 0, 'message' => 'ok', 'data' => $data], $status);
        }
        self::emit(['ok' => true, 'data' => $data], $status);
    }

    /** 错误响应 */
    public static function fail($message, $status = 400, $code = null)
    {
        if (self::$v1) {
            self::emit(['code' => $status, 'message' => $message, 'data' => null], $status);
        }
        $map = [400 => 'bad_request', 401 => 'unauthorized', 403 => 'forbidden', 404 => 'not_found',
                405 => 'method_not_allowed', 409 => 'conflict', 422 => 'validation_error', 500 => 'server_error'];
        self::emit([
            'ok'    => false,
            'error' => ['status' => $status, 'code' => $code ?: ($map[$status] ?? 'error'), 'message' => $message],
        ], $status);
    }

    /** 限制请求方法 */
    private static function allow(array $methods)
    {
        if (!in_array(self::$method, $methods, true)) {
            $allowed = array_values(array_unique(array_merge($methods, ['OPTIONS'])));
            if (!headers_sent()) header('Allow: ' . implode(', ', $allowed));
            self::fail('不支持的请求方法：' . self::$method, 405);
        }
    }

    /** 分页参数 */
    private static function paging()
    {
        $page    = max(1, (int)($_GET['page'] ?? 1));
        $perPage = (int)($_GET['per_page'] ?? 20);
        $perPage = max(1, min(100, $perPage));
        return ['page' => $page, 'per_page' => $perPage, 'offset' => ($page - 1) * $perPage];
    }

    /** 当前路由的资源 ID */
    private static function routeId()
    {
        return (int)(self::$segments[1] ?? ($_GET['id'] ?? 0));
    }

    // ==================== 路由分发 ====================

    private static function dispatch()
    {
        $resource = self::$segments[0] ?? '';
        switch ($resource) {
            case '':
                self::allow(['GET']);
                self::ok([
                    'name'    => 'X-admin API',
                    'version' => 'v1',
                    'auth'    => 'Authorization: Bearer <token>（或 X-API-Token 头）',
                    'endpoints' => [
                        'GET    /api?r=site',
                        'GET    /api?r=contents[&type=&status=&category_id=&tag_id=&q=&page=&per_page=]',
                        'GET    /api?r=contents/{id}',
                        'POST   /api?r=contents',
                        'PUT    /api?r=contents/{id}',
                        'DELETE /api?r=contents/{id}',
                        'GET|POST        /api?r=categories',
                        'GET|PUT|DELETE  /api?r=categories/{id}',
                        'GET|POST        /api?r=tags',
                        'PUT|DELETE      /api?r=tags/{id}',
                        'GET|POST        /api?r=menus',
                        'PUT|DELETE      /api?r=menus/{id}',
                        'GET|POST        /api?r=links',
                        'PUT|DELETE      /api?r=links/{id}',
                        'GET|POST        /api?r=uploads（POST 为 multipart，字段名 file）',
                        'DELETE          /api?r=uploads/{id}',
                        'GET|PUT         /api?r=settings',
                        'POST            /api?r=generate（全量重建静态页）',
                        'GET             /api?r=public/{site|contents|categories|tags|menus|links}（只读公开接口，免 Token）',
                    ],
                ]);
                break;
            case 'site':       self::handleSite();       break;
            case 'public':     self::handlePublic();     break;
            case 'auth':       self::handleAuth();       break;
            case 'media':      self::handleMedia();      break;
            case 'build':      self::handleBuild();      break;
            case 'themes':     self::handleThemes();     break;
            case 'plugins':    self::handlePlugins();    break;
            case 'contents':   self::handleContents();   break;
            case 'categories': self::handleCategories(); break;
            case 'tags':       self::handleTags();       break;
            case 'menus':      self::handleMenus();      break;
            case 'links':      self::handleLinks();      break;
            case 'uploads':    self::handleUploads();    break;
            case 'settings':   self::handleSettings();   break;
            case 'generate':   self::handleGenerate();   break;
            default:
                self::fail('未知接口：' . $resource, 404);
        }
    }

    // ==================== 只读公开接口（免 Token） ====================

    /**
     * public/* 仅提供 GET，只返回已发布内容与公开栏目数据。
     * 不返回草稿、Markdown 源文、作者、设置项，也不需要 Token，
     * 因此可以安全地直接放在 Vue / HTML 等公开前端中使用。
     */
    private static function handlePublic()
    {
        if (setting('api_public', '1') !== '1') {
            self::fail('只读公开接口未开启，可在后台「系统设置 → API 访问」中开启', 403);
        }
        self::allow(['GET']);

        $resource = self::$segments[1] ?? '';
        $id       = (int)(self::$segments[2] ?? 0);
        switch ($resource) {
            case 'site':
                self::ok([
                    'site' => [
                        'site_title'       => setting('site_title', ''),
                        'site_description' => setting('site_description', ''),
                        'site_keywords'    => setting('site_keywords', ''),
                        'site_url'         => setting('site_url', ''),
                        'site_icp'         => setting('site_icp', ''),
                    ],
                    'stats' => [
                        'articles'   => db()->count('contents', "type='article' AND status='published'"),
                        'pages'      => db()->count('contents', "type='page' AND status='published'"),
                        'categories' => db()->count('categories'),
                        'tags'       => db()->count('tags'),
                    ],
                ]);
                break;
            case 'contents':
                $id ? self::publicContentGet($id) : self::publicContentList();
                break;
            case 'categories':
                self::ok(['items' => db()->all(
                    "SELECT c.id, c.name, c.slug, c.description, c.parent_id, c.sort,
                            (SELECT COUNT(*) FROM contents WHERE category_id=c.id AND type='article' AND status='published') AS article_count
                     FROM categories c ORDER BY c.sort ASC, c.id ASC"
                )]);
                break;
            case 'tags':
                self::ok(['items' => db()->all(
                    "SELECT t.id, t.name, t.slug,
                            (SELECT COUNT(*) FROM content_tags ct JOIN contents c ON c.id=ct.content_id AND c.status='published' WHERE ct.tag_id=t.id) AS article_count
                     FROM tags t ORDER BY t.id ASC"
                )]);
                break;
            case 'menus':
                self::ok(['items' => db()->all('SELECT id, name, url, target, parent_id, sort FROM menus WHERE status=1 ORDER BY sort ASC, id ASC')]);
                break;
            case 'links':
                self::ok(['items' => db()->all('SELECT id, name, url, description, logo, sort FROM links WHERE status=1 ORDER BY sort ASC, id ASC')]);
                break;
            default:
                self::fail('未知公开接口：' . $resource, 404);
        }
    }

    /** 公开内容列表：强制 published，不支持查询草稿 */
    private static function publicContentList()
    {
        $p      = self::paging();
        $where  = ["c.status='published'"];
        $params = [];

        $type = (string)($_GET['type'] ?? '');
        if (in_array($type, ['article', 'page'], true)) { $where[] = 'c.type=:type'; $params[':type'] = $type; }
        $cat = (int)($_GET['category_id'] ?? 0);
        if ($cat) { $where[] = 'c.category_id=:cat'; $params[':cat'] = $cat; }
        $tag = (int)($_GET['tag_id'] ?? 0);
        if ($tag) { $where[] = 'EXISTS (SELECT 1 FROM content_tags ct WHERE ct.content_id=c.id AND ct.tag_id=:tag)'; $params[':tag'] = $tag; }
        $q = trim((string)($_GET['q'] ?? ''));
        if ($q !== '') { $where[] = '(c.title LIKE :q OR c.slug LIKE :q)'; $params[':q'] = '%' . $q . '%'; }
        $slug = trim((string)($_GET['slug'] ?? ''));
        if ($slug !== '') { $where[] = 'c.slug=:slug'; $params[':slug'] = $slug; }

        $whereSql = implode(' AND ', $where);
        $total = (int)db()->val('SELECT COUNT(*) FROM contents c WHERE ' . $whereSql, $params);
        $rows  = db()->all(
            'SELECT c.*, cat.name AS category_name, cat.slug AS category_slug
             FROM contents c LEFT JOIN categories cat ON cat.id=c.category_id
             WHERE ' . $whereSql . '
             ORDER BY c.id DESC LIMIT :lim OFFSET :off',
            array_merge($params, [':lim' => $p['per_page'], ':off' => $p['offset']])
        );
        $items = array_map([self::class, 'publicContentShape'], $rows);

        self::ok(['items' => $items, 'total' => $total, 'page' => $p['page'], 'per_page' => $p['per_page']]);
    }

    /** 公开内容详情：草稿一律视为不存在 */
    private static function publicContentGet($id)
    {
        $row = db()->one(
            "SELECT c.*, cat.name AS category_name, cat.slug AS category_slug
             FROM contents c LEFT JOIN categories cat ON cat.id=c.category_id
             WHERE c.id=:id AND c.status='published'",
            [':id' => (int)$id]
        );
        if (!$row) self::fail('内容不存在或未发布', 404);
        self::ok(self::publicContentShape($row));
    }

    /** 公开字段白名单：不含 content_md、status、author_id 等内部字段 */
    private static function publicContentShape(array $row)
    {
        return [
            'id'            => (int)$row['id'],
            'type'          => $row['type'],
            'title'         => $row['title'],
            'slug'          => $row['slug'],
            'url'           => ($row['type'] === 'page' ? 'page/' : 'article/') . $row['slug'] . '.html',
            'excerpt'       => $row['excerpt'],
            'content_html'  => $row['content_html'],
            'cover'         => $row['cover'],
            'category_id'   => (int)$row['category_id'],
            'category_name' => $row['category_name'] ?? null,
            'published_at'  => $row['published_at'],
            'views'         => (int)$row['views'],
            'tags'          => self::contentTags((int)$row['id']),
        ];
    }

    // ==================== v1：登录 / 媒体 / 构建 / 主题 / 插件 ====================

    /** POST /api/v1/auth/login：账号密码换取 API Token（与后台「API 访问」共用同一 Token） */
    private static function handleAuth()
    {
        if ((self::$segments[1] ?? '') !== 'login') self::fail('未知认证接口', 404);
        self::allow(['POST']);

        $username = trim((string)(self::$body['username'] ?? ''));
        $password = (string)(self::$body['password'] ?? '');
        if ($username === '' || $password === '') {
            throw new InvalidArgumentException('请输入用户名和密码');
        }
        $user = db()->one('SELECT * FROM users WHERE username=:u', [':u' => $username]);
        if (!$user || !password_verify($password, $user['password'])) {
            self::fail('用户名或密码错误', 401);
        }

        $token = (string)setting('api_token', '');
        if ($token === '') {
            $token = bin2hex(random_bytes(24));
            set_setting('api_token', $token);
        }
        self::ok([
            'token'     => $token,
            'nickname'  => $user['nickname'] ?: $user['username'],
            'expiresAt' => 0, // Token 长期有效；后台重置 Token 后全部客户端失效
        ]);
    }

    /** media 为 uploads 的别名，输出补充 url / is_image 字段 */
    private static function handleMedia()
    {
        $seg1 = self::$segments[1] ?? '';
        if (self::$method === 'POST') {
            // POST media/upload 或直接 POST media 均为上传
            self::uploadCreate();
        }
        $id = (int)$seg1;
        switch (self::$method) {
            case 'GET':
                if ($id) {
                    $row = db()->one('SELECT * FROM uploads WHERE id=:id', [':id' => $id]);
                    if (!$row) self::fail('文件不存在', 404);
                    self::ok(self::mediaShape($row));
                }
                $p = self::paging();
                $rows = db()->all('SELECT * FROM uploads ORDER BY id DESC LIMIT :lim OFFSET :off',
                    [':lim' => $p['per_page'], ':off' => $p['offset']]);
                self::ok([
                    'items'    => array_map([self::class, 'mediaShape'], $rows),
                    'total'    => (int)db()->val('SELECT COUNT(*) FROM uploads'),
                    'page'     => $p['page'],
                    'per_page' => $p['per_page'],
                ]);
                break;
            case 'DELETE':
                if (!$id) self::fail('缺少文件 ID', 400);
                $row = db()->one('SELECT * FROM uploads WHERE id=:id', [':id' => $id]);
                if (!$row) self::fail('文件不存在', 404);
                $path = UPLOADS_PATH . '/' . $row['path'];
                if (is_file($path)) @unlink($path);
                db()->delete('uploads', 'id=:id', [':id' => $id]);
                self::ok(null);
                break;
            default:
                self::fail('不支持的请求方法：' . self::$method, 405);
        }
    }

    private static function mediaShape(array $row)
    {
        $ext = strtolower(pathinfo($row['path'], PATHINFO_EXTENSION));
        return [
            'id'         => (int)$row['id'],
            'name'       => $row['name'],
            'url'        => 'uploads/' . $row['path'],
            'path'       => $row['path'],
            'size'       => (int)$row['size'],
            'mime'       => $row['mime'],
            'is_image'   => in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'ico', 'bmp'], true),
            'created_at' => $row['created_at'],
        ];
    }

    /** POST /api/v1/build/static：全量生成静态页，返回文件数、日志与耗时 */
    private static function handleBuild()
    {
        if ((self::$segments[1] ?? '') !== 'static') self::fail('未知构建接口', 404);
        self::allow(['POST']);
        $start = microtime(true);
        $log = (new StaticGenerator())->generateAll();
        self::ok([
            'files'      => count($log),
            'log'        => $log,
            'durationMs' => (int)round((microtime(true) - $start) * 1000),
        ]);
    }

    /** GET themes / PUT themes/active：读取 x-admin/themes 下的主题清单并切换 */
    private static function handleThemes()
    {
        if ((self::$segments[1] ?? '') === 'active') {
            self::allow(['PUT', 'PATCH', 'POST']);
            $name = basename((string)(self::$body['theme'] ?? ''));
            if ($name === '' || !is_dir(THEMES_PATH . '/' . $name)) self::fail('主题不存在', 404);
            set_setting('theme', $name);
            (new StaticGenerator())->generateAll(); // 主题影响所有页面，需全量重建
            self::ok(null);
        }
        self::allow(['GET']);
        $active = (string)setting('theme', 'default');
        $items  = [];
        foreach (glob(THEMES_PATH . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $slug = basename($dir);
            $manifest = is_file($dir . '/manifest.php') ? (array)include $dir . '/manifest.php' : [];
            $items[] = [
                'name'   => $slug,
                'label'  => $manifest['name'] ?? $slug,
                'active' => $slug === $active,
            ];
        }
        self::ok(['items' => $items]);
    }

    /** GET plugins / PUT plugins/{name}：读取插件清单并更新 enabled_plugins 设置 */
    private static function handlePlugins()
    {
        $enabled = json_decode((string)setting('enabled_plugins', '[]'), true) ?: [];
        $name = basename((string)(self::$segments[1] ?? ''));
        if ($name !== '') {
            self::allow(['PUT', 'PATCH', 'POST']);
            if (!is_dir(PLUGINS_PATH . '/' . $name)) self::fail('插件不存在', 404);
            $on = !empty(self::$body['enabled']);
            $enabled = array_values(array_unique(
                $on ? array_merge($enabled, [$name]) : array_diff($enabled, [$name])
            ));
            set_setting('enabled_plugins', json_encode($enabled));
            self::ok(null);
        }
        self::allow(['GET']);
        $items = [];
        foreach (glob(PLUGINS_PATH . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $slug = basename($dir);
            $manifest = is_file($dir . '/manifest.php') ? (array)include $dir . '/manifest.php' : [];
            $items[] = [
                'name'    => $slug,
                'label'   => $manifest['name'] ?? $slug,
                'version' => $manifest['version'] ?? '',
                'enabled' => in_array($slug, $enabled, true),
            ];
        }
        self::ok(['items' => $items]);
    }

    // ==================== 站点信息 ====================

    private static function handleSite()
    {
        self::allow(['GET']);
        self::ok([
            'site' => self::siteSettings(),
            'stats' => [
                'articles'       => db()->count('contents', "type='article'"),
                'published'      => db()->count('contents', "type='article' AND status='published'"),
                'drafts'         => db()->count('contents', "type='article' AND status='draft'"),
                'pages'          => db()->count('contents', "type='page'"),
                'categories'     => db()->count('categories'),
                'tags'           => db()->count('tags'),
                'links'          => db()->count('links'),
                'total_views'    => (int)db()->val("SELECT COALESCE(SUM(views),0) FROM contents WHERE type='article' AND status='published'"),
            ],
        ]);
    }

    private static function siteSettings()
    {
        $out = [];
        foreach (self::SETTING_KEYS as $k) $out[$k] = setting($k, '');
        return $out;
    }

    // ==================== 内容（文章/单页） ====================

    private static function handleContents()
    {
        $id = self::routeId();
        switch (self::$method) {
            case 'GET':
                $id ? self::contentGet($id) : self::contentList();
                break;
            case 'POST':
                if ($id) self::fail('创建内容不需要 ID', 400);
                self::contentCreate();
                break;
            case 'PUT':
            case 'PATCH':
                if (!$id) self::fail('缺少内容 ID', 400);
                self::contentUpdate($id);
                break;
            case 'DELETE':
                if (!$id) self::fail('缺少内容 ID', 400);
                self::contentDelete($id);
                break;
            default:
                self::fail('不支持的请求方法：' . self::$method, 405);
        }
    }

    private static function contentList()
    {
        $p      = self::paging();
        $where  = ['1=1'];
        $params = [];

        $type = (string)($_GET['type'] ?? '');
        if (in_array($type, ['article', 'page'], true)) { $where[] = 'c.type=:type'; $params[':type'] = $type; }
        $status = (string)($_GET['status'] ?? '');
        if (in_array($status, ['draft', 'published'], true)) { $where[] = 'c.status=:status'; $params[':status'] = $status; }
        $cat = (int)($_GET['category_id'] ?? 0);
        if ($cat) { $where[] = 'c.category_id=:cat'; $params[':cat'] = $cat; }
        $tag = (int)($_GET['tag_id'] ?? 0);
        if ($tag) { $where[] = 'EXISTS (SELECT 1 FROM content_tags ct WHERE ct.content_id=c.id AND ct.tag_id=:tag)'; $params[':tag'] = $tag; }
        $q = trim((string)($_GET['q'] ?? ''));
        if ($q !== '') { $where[] = '(c.title LIKE :q OR c.slug LIKE :q)'; $params[':q'] = '%' . $q . '%'; }

        $whereSql = implode(' AND ', $where);
        $total = (int)db()->val('SELECT COUNT(*) FROM contents c WHERE ' . $whereSql, $params);
        $rows  = db()->all(
            'SELECT c.*, cat.name AS category_name, cat.slug AS category_slug
             FROM contents c LEFT JOIN categories cat ON cat.id=c.category_id
             WHERE ' . $whereSql . '
             ORDER BY c.id DESC LIMIT :lim OFFSET :off',
            array_merge($params, [':lim' => $p['per_page'], ':off' => $p['offset']])
        );
        foreach ($rows as &$row) $row['tags'] = self::contentTags((int)$row['id']);
        unset($row);

        self::ok(['items' => $rows, 'total' => $total, 'page' => $p['page'], 'per_page' => $p['per_page']]);
    }

    private static function contentGet($id)
    {
        $row = self::contentRow($id);
        if (!$row) self::fail('内容不存在', 404);
        self::ok($row);
    }

    private static function contentCreate()
    {
        $in    = self::$body;
        $title = trim((string)($in['title'] ?? ''));
        if ($title === '') throw new InvalidArgumentException('缺少必填字段：title');

        $type   = in_array($in['type'] ?? '', ['article', 'page'], true) ? $in['type'] : 'article';
        $status = ($in['status'] ?? 'draft') === 'published' ? 'published' : 'draft';
        $md     = (string)($in['content_md'] ?? '');
        $html   = md_to_html($md);
        $excerpt = trim((string)($in['excerpt'] ?? '')) ?: excerpt($html);

        $slugInput = trim((string)($in['slug'] ?? ''));
        $base = make_slug($slugInput !== '' ? $slugInput : $title, $type);
        $base = hook()->filter('slug.make', $base, ['title' => $title, 'type' => $type, 'id' => 0, 'input' => $slugInput]);
        $slug = self::uniqueContentSlug($base, 0);

        $now  = date('Y-m-d H:i:s');
        $data = [
            'type'            => $type,
            'title'           => $title,
            'slug'            => $slug,
            'excerpt'         => $excerpt,
            'content_md'      => $md,
            'content_html'    => $html,
            'category_id'     => (int)($in['category_id'] ?? 0),
            'status'          => $status,
            'cover'           => trim((string)($in['cover'] ?? '')),
            'sort'            => (int)($in['sort'] ?? 0),
            'seo_title'       => trim((string)($in['seo_title'] ?? '')),
            'seo_keywords'    => trim((string)($in['seo_keywords'] ?? '')),
            'seo_description' => trim((string)($in['seo_description'] ?? '')),
            'published_at'    => trim((string)($in['published_at'] ?? '')) ?: $now,
            'updated_at'      => $now,
            'created_at'      => $now,
            'author_id'       => (int)($in['author_id'] ?? 1),
            'views'           => (int)($in['views'] ?? 0),
        ];
        hook()->fire('content.save', ['data' => &$data, 'id' => 0, 'type' => $type]);

        $id = (int)db()->insert('contents', $data);
        $tagIds = self::resolveTags($in);
        if ($tagIds !== null) self::applyTags($id, $tagIds);

        (new StaticGenerator())->generateContent($id, null, 0, []);
        self::ok(self::contentRow($id), 201);
    }

    private static function contentUpdate($id)
    {
        $row = self::contentRow($id);
        if (!$row) self::fail('内容不存在', 404);
        $in = self::$body;

        $oldTagIds = array_map('intval', array_column(db()->all('SELECT tag_id FROM content_tags WHERE content_id=:id', [':id' => $id]), 'tag_id'));

        $title = array_key_exists('title', $in) ? trim((string)$in['title']) : $row['title'];
        if ($title === '') throw new InvalidArgumentException('title 不能为空');

        $md   = array_key_exists('content_md', $in) ? (string)$in['content_md'] : $row['content_md'];
        $html = ($md === $row['content_md']) ? $row['content_html'] : md_to_html($md);

        $excerpt = array_key_exists('excerpt', $in) ? trim((string)$in['excerpt']) : $row['excerpt'];
        if ($excerpt === '') $excerpt = excerpt($html);

        $status = array_key_exists('status', $in)
            ? ($in['status'] === 'published' ? 'published' : 'draft')
            : $row['status'];

        // 仅在显式提供 slug 时重算，避免改标题导致已有 URL 变化
        $slug = $row['slug'];
        if (array_key_exists('slug', $in) && trim((string)$in['slug']) !== '') {
            $slug = self::uniqueContentSlug(make_slug(trim((string)$in['slug']), $row['type']), $id);
        }

        $data = [
            'title'           => $title,
            'slug'            => $slug,
            'excerpt'         => $excerpt,
            'content_md'      => $md,
            'content_html'    => $html,
            'category_id'     => array_key_exists('category_id', $in) ? (int)$in['category_id'] : (int)$row['category_id'],
            'status'          => $status,
            'cover'           => array_key_exists('cover', $in) ? trim((string)$in['cover']) : $row['cover'],
            'sort'            => array_key_exists('sort', $in) ? (int)$in['sort'] : (int)$row['sort'],
            'seo_title'       => array_key_exists('seo_title', $in) ? trim((string)$in['seo_title']) : $row['seo_title'],
            'seo_keywords'    => array_key_exists('seo_keywords', $in) ? trim((string)$in['seo_keywords']) : $row['seo_keywords'],
            'seo_description' => array_key_exists('seo_description', $in) ? trim((string)$in['seo_description']) : $row['seo_description'],
            'published_at'    => array_key_exists('published_at', $in) && trim((string)$in['published_at']) !== ''
                ? trim((string)$in['published_at']) : $row['published_at'],
            'updated_at'      => date('Y-m-d H:i:s'),
        ];
        hook()->fire('content.save', ['data' => &$data, 'id' => $id, 'type' => $row['type']]);

        db()->update('contents', $data, 'id=:id', [':id' => $id]);

        $tagIds = self::resolveTags($in);
        if ($tagIds !== null) self::applyTags($id, $tagIds);

        $oldSlug = ($row['slug'] !== $data['slug']) ? $row['slug'] : null;
        $oldCat  = (int)$row['category_id'];
        (new StaticGenerator())->generateContent($id, $oldSlug, $oldCat, $oldTagIds);

        self::ok(self::contentRow($id));
    }

    private static function contentDelete($id)
    {
        $row = self::contentRow($id);
        if (!$row) self::fail('内容不存在', 404);
        $row['tags'] = [];
        hook()->fire('content.delete', ['id' => $id, 'row' => $row]);
        db()->run('DELETE FROM content_tags WHERE content_id=:id', [':id' => $id]);
        db()->delete('contents', 'id=:id', [':id' => $id]);
        (new StaticGenerator())->deleteContent($row);
        self::ok(['deleted' => true, 'id' => $id]);
    }

    /** 单条内容（含标签与分类名） */
    private static function contentRow($id)
    {
        $row = db()->one(
            'SELECT c.*, cat.name AS category_name FROM contents c
             LEFT JOIN categories cat ON cat.id=c.category_id WHERE c.id=:id',
            [':id' => (int)$id]
        );
        if ($row) $row['tags'] = self::contentTags((int)$id);
        return $row;
    }

    /** 内容的标签列表 */
    private static function contentTags($id)
    {
        return db()->all(
            'SELECT t.id, t.name, t.slug FROM content_tags ct JOIN tags t ON t.id=ct.tag_id WHERE ct.content_id=:id ORDER BY t.id ASC',
            [':id' => (int)$id]
        );
    }

    /** 内容 slug 唯一化 */
    private static function uniqueContentSlug($base, $ignoreId = 0)
    {
        $slug = $base;
        $i = 2;
        while ((int)db()->val('SELECT id FROM contents WHERE slug=:s AND id<>:id', [':s' => $slug, ':id' => (int)$ignoreId])) {
            $slug = $base . '-' . ($i++);
        }
        return $slug;
    }

    /**
     * 解析请求中的标签：tag_ids 优先，其次 tags（标签名，不存在则创建）
     * @return int[]|null null 表示请求未提供标签，保持原关联不变
     */
    private static function resolveTags(array $in)
    {
        if (array_key_exists('tag_ids', $in)) {
            return array_values(array_unique(array_filter(array_map('intval', (array)$in['tag_ids']))));
        }
        if (array_key_exists('tags', $in)) {
            $ids = [];
            foreach ((array)$in['tags'] as $name) {
                $name = trim((string)$name);
                if ($name === '') continue;
                $slug = make_slug($name, 'tag');
                $ex = db()->one('SELECT id FROM tags WHERE slug=:s', [':s' => $slug]);
                if ($ex) { $ids[] = (int)$ex['id']; continue; }
                $ids[] = (int)db()->insert('tags', ['name' => $name, 'slug' => $slug, 'created_at' => date('Y-m-d H:i:s')]);
            }
            return array_values(array_unique($ids));
        }
        return null;
    }

    /** 覆盖内容标签关联 */
    private static function applyTags($contentId, array $tagIds)
    {
        db()->run('DELETE FROM content_tags WHERE content_id=:id', [':id' => (int)$contentId]);
        foreach ($tagIds as $tid) {
            db()->run('INSERT OR IGNORE INTO content_tags (content_id,tag_id) VALUES (:c,:t)', [':c' => (int)$contentId, ':t' => (int)$tid]);
        }
    }

    // ==================== 分类 ====================

    private static function handleCategories()
    {
        $id = self::routeId();
        switch (self::$method) {
            case 'GET':
                if ($id) {
                    $row = db()->one('SELECT * FROM categories WHERE id=:id', [':id' => $id]);
                    if (!$row) self::fail('分类不存在', 404);
                    self::ok($row);
                }
                self::ok(['items' => db()->all(
                    "SELECT c.*, (SELECT COUNT(*) FROM contents WHERE category_id=c.id AND type='article') AS article_count
                     FROM categories c ORDER BY c.sort ASC, c.id ASC"
                )]);
                break;
            case 'POST':
                self::categorySave(0);
                break;
            case 'PUT':
            case 'PATCH':
                if (!$id) self::fail('缺少分类 ID', 400);
                self::categorySave($id);
                break;
            case 'DELETE':
                if (!$id) self::fail('缺少分类 ID', 400);
                self::categoryDelete($id);
                break;
            default:
                self::fail('不支持的请求方法：' . self::$method, 405);
        }
    }

    private static function categorySave($id)
    {
        $in   = self::$body;
        $cur  = $id ? db()->one('SELECT * FROM categories WHERE id=:id', [':id' => $id]) : null;
        if ($id && !$cur) self::fail('分类不存在', 404);

        $name = trim((string)($in['name'] ?? ($cur['name'] ?? '')));
        if ($name === '') throw new InvalidArgumentException('缺少必填字段：name');

        $base = make_slug(trim((string)($in['slug'] ?? '')) !== '' ? trim((string)$in['slug']) : $name, 'category');
        $slug = $base;
        $i = 2;
        while ((int)db()->val('SELECT id FROM categories WHERE slug=:s AND id<>:id', [':s' => $slug, ':id' => $id])) {
            $slug = $base . '-' . ($i++);
        }

        $parent = array_key_exists('parent_id', $in) ? (int)$in['parent_id'] : (int)($cur['parent_id'] ?? 0);
        if ($id && $parent === $id) throw new InvalidArgumentException('父分类不能是自身');

        $data = [
            'name'        => $name,
            'slug'        => $slug,
            'description' => array_key_exists('description', $in) ? trim((string)$in['description']) : ($cur['description'] ?? ''),
            'parent_id'   => $parent,
            'sort'        => array_key_exists('sort', $in) ? (int)$in['sort'] : (int)($cur['sort'] ?? 0),
        ];

        $oldSlug = null;
        if ($id) {
            if ($cur['slug'] !== $slug) $oldSlug = $cur['slug'];
            db()->update('categories', $data, 'id=:id', [':id' => $id]);
        } else {
            $data['created_at'] = date('Y-m-d H:i:s');
            $id = (int)db()->insert('categories', $data);
        }

        // 旧 slug 的静态列表页需要清理
        if ($oldSlug) {
            foreach (glob(CONTENT_PATH . '/category/' . preg_quote($oldSlug, '/') . '*.html') as $f) @unlink($f);
        }

        $gen = new StaticGenerator();
        $gen->generateCategories($id ?: null);
        // 分类名/slug 变化会影响该分类下文章页中的分类链接与名称
        if ($cur) {
            foreach (db()->all("SELECT id FROM contents WHERE type='article' AND category_id=:c", [':c' => $id]) as $ar) {
                $gen->generateArticles((int)$ar['id']);
            }
        }
        $gen->generateIndex();
        $gen->generateSitemap();
        $gen->generateRss();
        $gen->generateSearchIndex();

        self::ok(db()->one('SELECT * FROM categories WHERE id=:id', [':id' => $id]), $cur ? 200 : 201);
    }

    private static function categoryDelete($id)
    {
        if ($id === 1) self::fail('默认分类不可删除', 409);
        $row = db()->one('SELECT * FROM categories WHERE id=:id', [':id' => $id]);
        if (!$row) self::fail('分类不存在', 404);
        $cnt = db()->count('contents', 'category_id=:id', [':id' => $id]);
        if ($cnt > 0) self::fail('该分类下仍有 ' . $cnt . ' 篇文章，请先转移', 409);

        db()->delete('categories', 'id=:id', [':id' => $id]);
        foreach (glob(CONTENT_PATH . '/category/' . preg_quote($row['slug'], '/') . '*.html') as $f) @unlink($f);

        $gen = new StaticGenerator();
        $gen->generateIndex();
        $gen->generateSitemap();
        $gen->generateRss();
        $gen->generateSearchIndex();

        self::ok(['deleted' => true, 'id' => $id]);
    }

    // ==================== 标签 ====================

    private static function handleTags()
    {
        $id = self::routeId();
        switch (self::$method) {
            case 'GET':
                if ($id) {
                    $row = db()->one('SELECT * FROM tags WHERE id=:id', [':id' => $id]);
                    if (!$row) self::fail('标签不存在', 404);
                    self::ok($row);
                }
                self::ok(['items' => db()->all(
                    'SELECT t.*, (SELECT COUNT(*) FROM content_tags WHERE tag_id=t.id) AS article_count
                     FROM tags t ORDER BY t.id ASC'
                )]);
                break;
            case 'POST':
                $name = trim((string)(self::$body['name'] ?? ''));
                if ($name === '') throw new InvalidArgumentException('缺少必填字段：name');
                $slug = make_slug($name, 'tag');
                if (db()->one('SELECT id FROM tags WHERE slug=:s', [':s' => $slug])) {
                    self::fail('标签已存在：' . $name, 409);
                }
                $id = (int)db()->insert('tags', ['name' => $name, 'slug' => $slug, 'created_at' => date('Y-m-d H:i:s')]);
                self::ok(db()->one('SELECT * FROM tags WHERE id=:id', [':id' => $id]), 201);
                break;
            case 'PUT':
            case 'PATCH':
                if (!$id) self::fail('缺少标签 ID', 400);
                $row = db()->one('SELECT * FROM tags WHERE id=:id', [':id' => $id]);
                if (!$row) self::fail('标签不存在', 404);
                $name = trim((string)(self::$body['name'] ?? ''));
                if ($name === '') throw new InvalidArgumentException('缺少必填字段：name');
                db()->update('tags', ['name' => $name], 'id=:id', [':id' => $id]);

                $gen = new StaticGenerator();
                $gen->generateTags($id);
                // 引用该标签的文章页需要重建，否则仍显示旧标签名
                foreach (db()->all('SELECT content_id FROM content_tags WHERE tag_id=:id', [':id' => $id]) as $cr) {
                    $gen->generateArticles((int)$cr['content_id']);
                }
                $gen->generateSearchIndex();
                self::ok(db()->one('SELECT * FROM tags WHERE id=:id', [':id' => $id]));
                break;
            case 'DELETE':
                if (!$id) self::fail('缺少标签 ID', 400);
                $row = db()->one('SELECT * FROM tags WHERE id=:id', [':id' => $id]);
                if (!$row) self::fail('标签不存在', 404);
                $affected = array_column(db()->all('SELECT content_id FROM content_tags WHERE tag_id=:id', [':id' => $id]), 'content_id');
                db()->run('DELETE FROM content_tags WHERE tag_id=:id', [':id' => $id]);
                db()->delete('tags', 'id=:id', [':id' => $id]);
                foreach (glob(CONTENT_PATH . '/tag/' . preg_quote($row['slug'], '/') . '*.html') as $f) @unlink($f);

                $gen = new StaticGenerator();
                foreach ($affected as $cid) $gen->generateArticles((int)$cid);
                $gen->generateIndex();
                $gen->generateSitemap();
                $gen->generateRss();
                $gen->generateSearchIndex();
                self::ok(['deleted' => true, 'id' => $id]);
                break;
            default:
                self::fail('不支持的请求方法：' . self::$method, 405);
        }
    }

    // ==================== 导航菜单 ====================

    private static function handleMenus()
    {
        $id = self::routeId();
        switch (self::$method) {
            case 'GET':
                if ($id) {
                    $row = db()->one('SELECT * FROM menus WHERE id=:id', [':id' => $id]);
                    if (!$row) self::fail('菜单不存在', 404);
                    self::ok($row);
                }
                self::ok(['items' => db()->all('SELECT * FROM menus ORDER BY sort ASC, id ASC')]);
                break;
            case 'POST':
                self::menuSave(0);
                break;
            case 'PUT':
            case 'PATCH':
                if (!$id) self::fail('缺少菜单 ID', 400);
                self::menuSave($id);
                break;
            case 'DELETE':
                if (!$id) self::fail('缺少菜单 ID', 400);
                if (!db()->one('SELECT id FROM menus WHERE id=:id', [':id' => $id])) self::fail('菜单不存在', 404);
                db()->run('DELETE FROM menus WHERE parent_id=:id', [':id' => $id]);
                db()->delete('menus', 'id=:id', [':id' => $id]);
                (new StaticGenerator())->generateAll();
                self::ok(['deleted' => true, 'id' => $id]);
                break;
            default:
                self::fail('不支持的请求方法：' . self::$method, 405);
        }
    }

    private static function menuSave($id)
    {
        $in  = self::$body;
        $cur = $id ? db()->one('SELECT * FROM menus WHERE id=:id', [':id' => $id]) : null;
        if ($id && !$cur) self::fail('菜单不存在', 404);

        $name = trim((string)($in['name'] ?? ($cur['name'] ?? '')));
        if ($name === '') throw new InvalidArgumentException('缺少必填字段：name');

        $url = trim((string)($in['url'] ?? ($cur['url'] ?? '')));
        if ($url !== '' && $url !== '/') {
            if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) {
                if (!preg_match('#^https?://#i', $url)) throw new InvalidArgumentException('外部链接仅支持 http/https');
            } else {
                $url = ltrim($url, '/');
                if (strpos($url, '..') !== false) throw new InvalidArgumentException('内部路径不能包含 ..');
            }
        }

        $parent = array_key_exists('parent_id', $in) ? (int)$in['parent_id'] : (int)($cur['parent_id'] ?? 0);
        if ($id && $parent === $id) throw new InvalidArgumentException('父级菜单不能选自身');

        $data = [
            'name'      => $name,
            'url'       => $url,
            'target'    => (($in['target'] ?? ($cur['target'] ?? '_self')) === '_blank') ? '_blank' : '_self',
            'parent_id' => $parent,
            'sort'      => array_key_exists('sort', $in) ? (int)$in['sort'] : (int)($cur['sort'] ?? 0),
            'status'    => array_key_exists('status', $in) ? ((int)$in['status'] ? 1 : 0) : (int)($cur['status'] ?? 1),
        ];

        if ($id) db()->update('menus', $data, 'id=:id', [':id' => $id]);
        else { $data['created_at'] = date('Y-m-d H:i:s'); $id = (int)db()->insert('menus', $data); }

        // 导航出现在所有页面，需全量重建
        (new StaticGenerator())->generateAll();
        self::ok(db()->one('SELECT * FROM menus WHERE id=:id', [':id' => $id]), $cur ? 200 : 201);
    }

    // ==================== 友情链接 ====================

    private static function handleLinks()
    {
        $id = self::routeId();
        switch (self::$method) {
            case 'GET':
                if ($id) {
                    $row = db()->one('SELECT * FROM links WHERE id=:id', [':id' => $id]);
                    if (!$row) self::fail('链接不存在', 404);
                    self::ok($row);
                }
                self::ok(['items' => db()->all('SELECT * FROM links ORDER BY sort ASC, id ASC')]);
                break;
            case 'POST':
                self::linkSave(0);
                break;
            case 'PUT':
            case 'PATCH':
                if (!$id) self::fail('缺少链接 ID', 400);
                self::linkSave($id);
                break;
            case 'DELETE':
                if (!$id) self::fail('缺少链接 ID', 400);
                if (!db()->one('SELECT id FROM links WHERE id=:id', [':id' => $id])) self::fail('链接不存在', 404);
                db()->delete('links', 'id=:id', [':id' => $id]);
                (new StaticGenerator())->generateAll();
                self::ok(['deleted' => true, 'id' => $id]);
                break;
            default:
                self::fail('不支持的请求方法：' . self::$method, 405);
        }
    }

    private static function linkSave($id)
    {
        $in  = self::$body;
        $cur = $id ? db()->one('SELECT * FROM links WHERE id=:id', [':id' => $id]) : null;
        if ($id && !$cur) self::fail('链接不存在', 404);

        $name = trim((string)($in['name'] ?? ($cur['name'] ?? '')));
        $url  = trim((string)($in['url'] ?? ($cur['url'] ?? '')));
        if ($name === '') throw new InvalidArgumentException('缺少必填字段：name');
        if (!preg_match('#^https?://#i', $url)) throw new InvalidArgumentException('url 必须以 http:// 或 https:// 开头');

        $data = [
            'name'        => $name,
            'url'         => $url,
            'description' => array_key_exists('description', $in) ? trim((string)$in['description']) : ($cur['description'] ?? ''),
            'sort'        => array_key_exists('sort', $in) ? (int)$in['sort'] : (int)($cur['sort'] ?? 0),
            'status'      => array_key_exists('status', $in) ? ((int)$in['status'] ? 1 : 0) : (int)($cur['status'] ?? 1),
            'logo'        => array_key_exists('logo', $in) ? trim((string)$in['logo']) : ($cur['logo'] ?? ''),
        ];

        if ($id) db()->update('links', $data, 'id=:id', [':id' => $id]);
        else { $data['created_at'] = date('Y-m-d H:i:s'); $id = (int)db()->insert('links', $data); }

        // 友链出现在所有页面页脚，需全量重建
        (new StaticGenerator())->generateAll();
        self::ok(db()->one('SELECT * FROM links WHERE id=:id', [':id' => $id]), $cur ? 200 : 201);
    }

    // ==================== 上传 ====================

    private static function handleUploads()
    {
        $id = self::routeId();
        switch (self::$method) {
            case 'GET':
                if ($id) {
                    $row = db()->one('SELECT * FROM uploads WHERE id=:id', [':id' => $id]);
                    if (!$row) self::fail('文件不存在', 404);
                    self::ok($row);
                }
                $p = self::paging();
                self::ok([
                    'items' => db()->all('SELECT * FROM uploads ORDER BY id DESC LIMIT :lim OFFSET :off', [':lim' => $p['per_page'], ':off' => $p['offset']]),
                    'total' => (int)db()->val('SELECT COUNT(*) FROM uploads'),
                    'page'  => $p['page'],
                    'per_page' => $p['per_page'],
                ]);
                break;
            case 'POST':
                self::uploadCreate();
                break;
            case 'DELETE':
                if (!$id) self::fail('缺少文件 ID', 400);
                $row = db()->one('SELECT * FROM uploads WHERE id=:id', [':id' => $id]);
                if (!$row) self::fail('文件不存在', 404);
                $path = UPLOADS_PATH . '/' . $row['path'];
                if (is_file($path)) @unlink($path);
                db()->delete('uploads', 'id=:id', [':id' => $id]);
                self::ok(['deleted' => true, 'id' => $id]);
                break;
            default:
                self::fail('不支持的请求方法：' . self::$method, 405);
        }
    }

    private static function uploadCreate()
    {
        if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('缺少上传文件（multipart 字段名 file）或上传失败');
        }
        $f    = $_FILES['file'];
        $orig = $f['name'];
        $ext  = strtolower(pathinfo($orig, PATHINFO_EXTENSION));

        $imgExt  = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'ico', 'bmp'];
        $fileExt = ['pdf', 'zip', 'rar', '7z', 'txt', 'md', 'doc', 'docx', 'xls', 'xlsx',
                    'ppt', 'pptx', 'mp4', 'mp3', 'wav', 'csv', 'json', 'xml', 'tar', 'gz'];
        if (!in_array($ext, array_merge($imgExt, $fileExt), true)) {
            self::fail('不支持的文件类型：' . $ext, 400);
        }
        if ($f['size'] > 20 * 1024 * 1024) {
            self::fail('文件过大，最大支持 20MB', 400);
        }

        $isImage = in_array($ext, $imgExt, true);
        $mime = function_exists('mime_content_type') ? mime_content_type($f['tmp_name']) : ($f['type'] ?: '');
        if ($isImage && $ext !== 'svg') {
            $imgMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml', 'image/x-icon', 'image/bmp'];
            if (!in_array($mime, $imgMimes, true)) self::fail('文件内容不是有效图片', 400);
        }

        $subDir = date('Y/m');
        $dir = UPLOADS_PATH . '/' . $subDir;
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $name = date('YmdHis') . '-' . rand_str(6) . '.' . $ext;
        $dest = $dir . '/' . $name;
        if (!move_uploaded_file($f['tmp_name'], $dest)) self::fail('文件保存失败', 500);

        $relPath = $subDir . '/' . $name;
        $uploadId = (int)db()->insert('uploads', [
            'name'       => $orig,
            'path'       => $relPath,
            'size'       => $f['size'],
            'mime'       => $mime,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        self::ok([
            'id'       => $uploadId,
            'url'      => 'uploads/' . $relPath,
            'path'     => $relPath,
            'name'     => $orig,
            'size'     => $f['size'],
            'mime'     => $mime,
            'is_image' => $isImage,
        ], 201);
    }

    // ==================== 设置 ====================

    private static function handleSettings()
    {
        self::allow(['GET', 'PUT', 'PATCH']);
        if (self::$method === 'GET') {
            self::ok(self::siteSettings());
        }
        $in = self::$body;
        if (!$in) throw new InvalidArgumentException('请求体为空');
        $updated = [];
        foreach ($in as $k => $v) {
            if (!in_array($k, self::SETTING_KEYS, true)) {
                throw new InvalidArgumentException('不支持的设置项：' . $k);
            }
            set_setting($k, is_scalar($v) ? (string)$v : '');
            $updated[$k] = setting($k, '');
        }
        self::ok($updated);
    }

    // ==================== 静态生成 ====================

    private static function handleGenerate()
    {
        self::allow(['POST']);
        $log = (new StaticGenerator())->generateAll();
        self::ok(['files' => count($log), 'log' => $log]);
    }
}
