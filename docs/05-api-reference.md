# API 与钩子参考

## HTTP API（外部调用）

后台提供 Bearer Token 认证的 JSON API，供外部系统读写内容、分类、标签、导航、友链、文件与站点设置。

### 基础信息

| 项 | 值 |
| --- | --- |
| 入口 | `https://<域名>/x-admin/api/index.php` |
| 路由 | 查询参数 `?r=<资源>[/<id>]`，也支持 `/x-admin/api/v1/...` 路径形式 |
| 认证 | `Authorization: Bearer <token>` 或 `X-API-Token: <token>` |
| Token 获取 | 后台「系统设置 → API 访问」，首次打开自动生成，可重置（旧 Token 立即失效） |
| 跨域 | `Access-Control-Allow-Origin: *`，`OPTIONS` 预检返回 204，不使用 Cookie 凭证 |
| 请求体 | JSON（`Content-Type: application/json`）或表单；表单可用 `_method=PUT|DELETE` 模拟 |

```bash
curl -H "Authorization: Bearer <token>" \
  "https://example.com/x-admin/api/index.php?r=contents&status=published&per_page=5"
```

### 部署要点

- 响应始终为 `application/json; charset=utf-8`，且已开启 `ob_start` 隔离，PHP 警告不会混入响应体
- 致命错误也返回 JSON：`{"ok":false,"error":{"status":500,...}}`
- Apache：`x-admin/api/.htaccess` 已内置 Authorization 透传与路径式路由，无需额外配置
- Nginx：需为 `/x-admin/api/` 增加 PHP 解析块（见 `x-admin/nginx.conf.example`），否则请求会被 `deny all` 拦截
- 自定义请求头：`OPTIONS` 预检会回显 `Access-Control-Request-Headers`，任意前端框架的自定义头均可通过
- 非 2xx 响应同样带 CORS 头，浏览器可直接读取错误信息
- 请求体必须为 UTF-8 编码，否则返回 `400 invalid_encoding` 并指出字段名

### 多语言调用示例

JavaScript（浏览器 / Node，任意框架通用）：

```js
const res = await fetch('https://example.com/x-admin/api/index.php?r=contents&per_page=5', {
  headers: { Authorization: 'Bearer ' + token },
});
const { ok, data, error } = await res.json();
if (!ok) throw new Error(error.message);
console.log(data.items);
```

Python（requests）：

```python
import requests
r = requests.get("https://example.com/x-admin/api/index.php",
                 params={"r": "contents", "per_page": 5},
                 headers={"Authorization": f"Bearer {token}"}, timeout=10)
r.raise_for_status()
print(r.json()["data"]["items"])
```

Go：

```go
req, _ := http.NewRequest("GET", "https://example.com/x-admin/api/index.php?r=site", nil)
req.Header.Set("Authorization", "Bearer "+token)
resp, err := http.DefaultClient.Do(req)
if err != nil { log.Fatal(err) }
defer resp.Body.Close()
var out struct {
    OK   bool                   `json:"ok"`
    Data map[string]interface{} `json:"data"`
}
if err := json.NewDecoder(resp.Body).Decode(&out); err != nil { log.Fatal(err) }
```

Java（JDK 11+ HttpClient）：

```java
HttpRequest req = HttpRequest.newBuilder()
    .uri(URI.create("https://example.com/x-admin/api/index.php?r=site"))
    .header("Authorization", "Bearer " + token)
    .GET().build();
String body = HttpClient.newHttpClient()
    .send(req, HttpResponse.BodyHandlers.ofString()).body();
```

PHP（cURL）：

```php
$ch = curl_init('https://example.com/x-admin/api/index.php?r=contents&per_page=5');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $token],
]);
$json = json_decode(curl_exec($ch), true);
```

### 响应格式

```json
{"ok": true, "data": {}}
```

```json
{"ok": false, "error": {"status": 422, "code": "validation_error", "message": "缺少必填字段：title"}}
```

状态码：`400 参数错误`、`401 未配置/缺少 Token`、`403 Token 无效`、`404 资源不存在`、`405 方法不支持`、`409 冲突`、`422 校验失败`、`500 服务器错误`。

### 接口清单

| 方法 | 路径 | 说明 |
| --- | --- | --- |
| GET | `?r=site` | 站点设置与文章/单页/分类/标签/友链数量、总阅读量 |
| GET | `?r=contents` | 内容列表，支持 `type`、`status`、`category_id`、`tag_id`、`q`、`page`、`per_page`（≤100） |
| GET | `?r=contents/{id}` | 内容详情（含 `tags`） |
| POST | `?r=contents` | 新建内容，必填 `title` |
| PUT/PATCH | `?r=contents/{id}` | 部分更新，未提供字段保持原值；显式传 `slug` 才改 URL |
| DELETE | `?r=contents/{id}` | 删除内容并清理静态文件、重建受影响列表页 |
| GET/POST | `?r=categories` | 分类列表（含 `article_count`）/ 新建分类 |
| GET/PUT/DELETE | `?r=categories/{id}` | 分类详情 / 更新 / 删除（有文章返回 409） |
| GET/POST | `?r=tags` | 标签列表（含 `article_count`）/ 新建标签（重名 409） |
| GET/PUT/DELETE | `?r=tags/{id}` | 标签详情 / 改名 / 删除（自动重建引用它的文章页） |
| GET/POST | `?r=menus` | 导航菜单列表 / 新建（写操作触发全量重建） |
| GET/PUT/DELETE | `?r=menus/{id}` | 菜单详情 / 更新 / 删除 |
| GET/POST | `?r=links` | 友链列表 / 新建（`url` 必须 http/https） |
| GET/PUT/DELETE | `?r=links/{id}` | 友链详情 / 更新 / 删除 |
| GET/POST | `?r=uploads` | 文件列表 / `multipart` 上传（字段名 `file`，≤20MB） |
| GET/DELETE | `?r=uploads/{id}` | 文件详情 / 删除（同时删除磁盘文件） |
| GET/PUT | `?r=settings` | 站点设置读取 / 更新（白名单，不含 `api_token`） |
| POST | `?r=generate` | 全量重建静态页，返回文件数与日志 |

### 创建内容示例

```bash
curl -X POST "https://example.com/x-admin/api/index.php?r=contents" \
  -H "Authorization: Bearer <token>" \
  -H "Content-Type: application/json" \
  -d '{
        "title": "API 实战",
        "type": "article",
        "status": "published",
        "category_id": 1,
        "content_md": "## 小标题\n\n正文 **加粗**",
        "tags": ["api", "教程"]
      }'
```

- `tags` 传标签名（不存在自动创建），`tag_ids` 传已有 ID；两者都不传则保持原关联
- `GET` 列表默认按 `id DESC` 排序，返回 `items/total/page/per_page`

### 上传示例

```bash
curl -X POST "https://example.com/x-admin/api/index.php?r=uploads" \
  -H "Authorization: Bearer <token>" \
  -F "file=@cover.png"
```

返回 `{"id": 12, "url": "uploads/2026/12/20261223xxxx-abc123.png", "path": "...", "name": "cover.png", "size": 10240, "mime": "image/png", "is_image": true}`

### 可写的设置项

`site_title`、`site_description`、`site_keywords`、`site_url`、`site_icp`、`site_footer`、`admin_email`、`site_status`、`posts_per_page`、`theme`。其他键（含 `api_token`）返回 422。

### 行为约定

- 写内容后自动增量生成：详情页、所属分类与标签页、首页、上一篇/下一篇邻居页、sitemap、rss、搜索索引
- 仅 `published` 内容产出详情页，改回 `draft` 会删除对应静态文件
- `menus`、`links` 的写操作会全量重建（导航与页脚出现在所有页面）
- Token 即全权管理凭据，API 不区分角色权限；泄露后请在后台立即重置

## 只读公开接口（免 Token，供公开前端使用）

Vue / React / 纯 HTML 等公开网站应使用 `public/*` 接口取数，**不要把管理 Token 写进前端代码**。

- 开关：后台「系统设置 → API 访问 → 只读公开接口」，默认开启；关闭后返回 403
- 仅支持 `GET`，其他方法返回 405；无需任何认证头
- 只返回 `status=published` 的内容，草稿详情返回 404，列表中的 `status` 参数被忽略
- 字段白名单：不返回 `content_md`、`status`、`author_id`、站点设置与 Token
- 分类/标签的文章计数只统计已发布文章；菜单/友链只返回启用项

| 路径 | 说明 |
| --- | --- |
| `?r=public/site` | 站点名称/描述/关键词/URL/备案号 + 已发布内容统计 |
| `?r=public/contents` | 已发布内容列表，支持 `type`、`category_id`、`tag_id`、`q`、`slug`、`page`、`per_page` |
| `?r=public/contents/{id}` | 已发布内容详情（草稿返回 404） |
| `?r=public/categories` | 分类列表（含已发布文章数） |
| `?r=public/tags` | 标签列表（含已发布文章数） |
| `?r=public/menus` | 启用的导航菜单 |
| `?r=public/links` | 启用的友情链接 |

内容条目字段：`id / type / title / slug / url / excerpt / content_html / cover / category_id / category_name / published_at / views / tags[]`。
`url` 为对应静态页路径（`article/{slug}.html` 或 `page/{slug}.html`），`cover` 为相对路径，需自行拼站点前缀。

纯 HTML 示例（无需 Token）：

```html
<ul id="list"></ul>
<script>
fetch('https://example.com/x-admin/api/index.php?r=public/contents&type=article&per_page=10')
  .then(r => r.json())
  .then(({ data }) => {
    document.getElementById('list').innerHTML = data.items.map(a =>
      `<li><a href="/${a.url}">${a.title}</a><p>${a.excerpt}</p></li>`).join('');
  });
</script>
```

Vue 3 示例：

```js
const { data } = await fetch(
  'https://example.com/x-admin/api/index.php?r=public/contents&type=article&per_page=10'
).then(r => r.json());
articles.value = data.items;   // 响应式渲染，字段同上
```

按 slug 取单篇：`?r=public/contents&slug=hello`，返回列表结构，取 `items[0]` 即可。

## v1 接口（`{code,message,data}` 信封）

`/x-admin/api/v1/` 与 `?r=` 共用路由与数据，仅信封不同，并额外提供登录、媒体、构建、主题、插件接口，供 Android 等客户端使用。

```json
{"code": 0, "message": "ok", "data": {}}
{"code": 401, "message": "缺少访问令牌", "data": null}
```

`code=0` 成功；失败时 `code` 等于 HTTP 状态码（400/401/403/404/405/409/422/500），HTTP 状态码同步设置。

| 方法 | 路径 | 说明 |
| --- | --- | --- |
| POST | `auth/login` | 账号密码换 Token：`{username,password}` → `{token,nickname,expiresAt}`；Token 与后台「API 访问」共用 |
| GET | `site` | 站点设置与统计 |
| GET/POST/PUT/DELETE | `contents[/id]` | 内容 CRUD，详情/列表含 `category_name`、`tags` |
| GET/POST/PUT/DELETE | `categories[/id]`、`tags[/id]` | 分类与标签 |
| GET/POST/DELETE | `media[/id]` | 媒体列表（含 `url`、`is_image`、`created_at`）与删除 |
| POST | `media/upload` | multipart 上传，字段名 `file`，≤20MB |
| GET/PUT | `settings` | 站点设置读写（白名单） |
| POST | `build/static` | 全量静态生成，返回 `{files,log,durationMs}` |
| GET | `themes` | 主题清单（扫描 `themes/*/manifest.php`），含 `active` |
| PUT | `themes/active` | `{"theme":"paper"}` 切换主题并全量重建 |
| GET | `plugins` | 插件清单（扫描 `plugins/*/manifest.php`），含 `enabled` |
| PUT | `plugins/{name}` | `{"enabled":true}` 启停插件，写入 `enabled_plugins` 设置 |

除 `auth/login` 与 `public/*` 外均需 `Authorization: Bearer <token>`；旧 `?r=` 客户端的 `{ok,data}` 格式保持不变。

```bash
# 登录 → 生成静态站
TOKEN=$(curl -s -X POST -H 'Content-Type: application/json' \
  -d '{"username":"admin","password":"你的密码"}' \
  https://example.com/x-admin/api/v1/auth/login | jq -r .data.token)

curl -X POST -H "Authorization: Bearer $TOKEN" \
  https://example.com/x-admin/api/v1/build/static
```

## Database 类

数据库操作封装，基于 PDO + SQLite3。通过 `db()` 全局函数获取单例。

### 方法签名

```php
// 获取数据库单例
db(): Database

// 连接
$conn->connect(): PDO

// 执行 SQL（无结果返回）
$conn->exec(string $sql): void
$conn->run(string $sql, array $params = []): PDOStatement

// 查询
$conn->one(string $sql, array $params = []): array|null     // 单行
$conn->all(string $sql, array $params = []): array          // 多行
$conn->val(string $sql, array $params = []): mixed          // 单值
$conn->count(string $table, string $where = '1=1'): int     // 计数

// CRUD
$conn->insert(string $table, array $data): int               // 返回 lastInsertId
$conn->update(string $table, array $data, string $where, array $params): int
$conn->delete(string $table, string $where, array $params): int
```

### 使用示例

```php
// 查询
$row = db()->one('SELECT * FROM contents WHERE id=:id', [':id' => 1]);
$items = db()->all('SELECT * FROM contents WHERE status=:s', [':s' => 'published']);
$count = db()->val('SELECT COUNT(*) FROM contents');
$cnt = db()->count('contents', "type='article' AND status='published'");

// 插入
$id = db()->insert('contents', [
    'title' => '标题',
    'slug'  => 'title',
    'content_md' => '内容',
    'created_at' => date('Y-m-d H:i:s'),
]);

// 更新
db()->update('contents', ['title' => '新标题'], 'id=:id', [':id' => 1]);

// 删除
db()->delete('contents', 'id=:id', [':id' => 1]);

// 执行原始 SQL
db()->exec('CREATE INDEX IF NOT EXISTS idx_slug ON contents(slug)');
```

## Auth 类

认证与 CSRF 防护。通过 `Auth::方法名()` 静态调用。

### 方法签名

```php
Auth::login(string $user, string $pass): bool        // 登录
Auth::logout(): void                                  // 退出
Auth::check(): bool                                   // 是否已登录
Auth::requireLogin(): void                            // 要求登录（未登录则重定向）
Auth::user(): array|null                              // 获取当前用户信息

Auth::csrfToken(): string                             // 生成/获取 CSRF Token
Auth::csrfField(): string                             // 输出隐藏域 HTML
Auth::csrfVerify(string $token): bool                 // 验证 Token
Auth::csrfGuard(): void                               // POST 请求自动校验（失败时 flash+redirect）
```

### CSRF 使用

```php
// 表单中输出隐藏域
<form method="POST">
    <?= Auth::csrfField() ?>
    <!-- <input type="hidden" name="_csrf" value="..."> -->
</form>

// AJAX 请求带 Token
fetch('api/upload.php', {
    method: 'POST',
    headers: {
        'Content-Type': 'application/x-www-form-urlencoded',
        'X-CSRF-Token': window.XA_CSRF
    },
    body: 'file=...'
});

// 前端获取 Token
var csrf = <?= json_encode(Auth::csrfToken()) ?>;
```

## StaticGenerator 类

静态 HTML 生成器。通过 `new StaticGenerator()` 实例化。

### 方法签名

```php
$gen = new StaticGenerator();

// 全量生成（所有静态页）
$gen->generateAll(): array  // 返回日志数组

// 增量生成（单篇内容变更）
$gen->generateContent(
    int $contentId,
    ?string $oldSlug = null,
    int $oldCategoryId = 0,
    array $oldTagIds = []
): array

// 删除内容时清理
$gen->deleteContent(int $contentId): array

// 单独生成
$gen->generateIndex(): array          // 首页（含分页）
$gen->generateCategories(?int $id = null): array    // 分类页
$gen->generateTags(?int $id = null): array           // 标签页
$gen->generateArticles(): array        // 所有文章页
$gen->generatePages(): array          // 所有单页
$gen->generateSitemap(): array        // sitemap.xml
$gen->generateRss(): array            // rss.xml
$gen->generateRobots(): array         // robots.txt
$gen->generateSearchIndex(): array    // search-index.json
$gen->generateSearch(): array         // search.html
```

### 使用示例

```php
// 全量生成
$gen = new StaticGenerator();
$log = $gen->generateAll();

// 增量生成（编辑文章，分类从旧分类3改为新分类5）
$gen->generateContent($articleId, $oldSlug, 3, $oldTagIds);
```

## Hook 类

钩子/插件系统。通过 `hook()` 全局函数获取实例。

### 方法签名

```php
hook(): Hook                                    // 获取 Hook 单例
$hook->register(string $name, callable $cb, int $priority = 10): void
$hook->fire(string $name, array $params = []): void          // 触发动作
$hook->filter(string $name, $value, ...$args): mixed         // 触发过滤
$hook->has(string $name): bool                                // 是否有监听
$hook->loadPlugins(): void                                   // 加载已启用插件
$hook->scanPlugins(): array                                  // 扫描所有插件
$hook->loaded(): array                                       // 已加载插件清单

// 插件内便捷函数
xa_hook(string $name, callable $cb, int $priority = 10): void
```

## 钩子点清单

### content.save

**类型**：fire（动作）  
**参数**：`['data' => &$data, 'id' => $id, 'type' => 'article'|'page']`  
**触发**：保存文章/单页时

```php
xa_hook('content.save', function (&$params) {
    // 修改保存数据
    $params['data']['title'] = trim($params['data']['title']);
}, 10);
```

### content.delete

**类型**：fire（动作）  
**参数**：`['id' => $id, 'row' => $row]`  
**触发**：删除内容时

### slug.make

**类型**：filter（过滤）  
**参数**：`($slug, ['title' => $title, 'type' => $type, 'id' => $id, 'input' => $input])`  
**触发**：生成 slug 时  
**返回**：修改后的 slug 字符串

```php
xa_hook('slug.make', function ($slug, $params) {
    // 自定义 slug 生成逻辑
    return my_slug_function($params['title']);
}, 10);
```

### static.before / static.after

**类型**：fire  
**参数**：`['scope' => 'all'|'content', 'log' => &$log]`（after 含 log）  
**触发**：静态生成前/后

### static.html

**类型**：filter  
**参数**：`($html, $tpl, $vars)`  
**触发**：HTML 生成后、写入文件前  
**返回**：修改后的 HTML

```php
xa_hook('static.html', function ($html, $tpl, $vars) {
    if ($tpl === 'article.php') {
        // 在文章页插入自定义内容
        $html = str_replace('</body>', '<script>...</script></body>', $html);
    }
    return $html;
}, 10);
```

### user.login / user.logout

**类型**：fire  
**参数**：`['user' => $user]`（login）  
**触发**：用户登录/退出时

### admin.sidebar

**类型**：fire  
**参数**：`[&$params]`  
**触发**：后台侧边栏渲染时

### theme.header / theme.footer

**类型**：fire  
**参数**：`[&$params]`  
**触发**：模板头部/底部输出时

## 辅助函数

### helpers.php

```php
e($string): string                           // HTML 转义
make_slug($str, $fallback = ''): string      // 生成 slug
fmt_date($time, $format = 'Y-m-d'): string   // 日期格式化
flash($key, $msg = null): void|string        // 闪存消息
post($key, $default = ''): mixed             // 获取 POST 参数
setting($key, $default = ''): string         // 读取系统设置
excerpt($html, $length = 200): string        // 提取摘要
md_to_html($markdown): string               // Markdown 转 HTML
rand_str($len = 16): string                  // 随机字符串
```

### 链接生成函数

```php
article_url($slug): string          // → /article/$slug.html
category_url($slug): string         // → /category/$slug.html
tag_url($slug): string              // → /tag/$slug.html
page_url($slug): string             // → /page/$slug.html
paginate_url($type, $slug, $page): string
pagination($page, $pages, $type, $slug = ''): void  // 输出分页 HTML
```

## 数据库表结构

| 表名 | 说明 | 主要字段 |
|------|------|---------|
| users | 用户 | id, username, password_hash, role, created_at |
| categories | 分类 | id, name, slug, description, sort, created_at |
| tags | 标签 | id, name, slug, created_at |
| contents | 内容 | id, type(article/page), title, slug, excerpt, content_md, content_html, category_id, status, cover, sort, views, seo_title, seo_keywords, seo_description, published_at, created_at, updated_at |
| content_tags | 内容-标签关联 | content_id, tag_id |
| links | 友情链接 | id, name, url, description, sort, status, created_at |
| menus | 导航菜单 | id, name, url, target, parent_id, sort, status, created_at |
| settings | 系统设置 | key_name, val |
| uploads | 上传记录 | id, filename, original_name, path, size, mime, created_at |
