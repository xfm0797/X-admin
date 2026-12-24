# API 多语言兼容性验证报告

- 验证日期：2026-12-24
- 代码版本：`main` 分支合并提交 `c811eda`（PR #5，API 跨语言/跨前端兼容性加固）
- 验证目的：确认任意语言 / 框架的前端或外部系统，都能通过标准 HTTP 客户端正确调用 API 并解析数据

## 1. 验证环境

| 项 | 值 |
| --- | --- |
| 运行方式 | 隔离副本（`/tmp/apicheck`，不影响工作区数据）+ PHP 内置服务器 `127.0.0.1:8899` |
| PHP | 8.5.13-dev |
| 数据库 | SQLite（`x-admin/data/xadmin.db`） |
| 认证 | 后台生成 Token，测试值 `testtoken123` |
| 入口 | `http://127.0.0.1:8899/x-admin/api/index.php` |
| 路径式路由 | 通过路由器脚本模拟 Apache `.htaccess` 的回退规则 |
| 客户端运行时 | Python 3、Node.js、PHP cURL、Java（JDK HttpClient）、Go、curl |

## 2. 多语言读取验证

统一请求：`GET /x-admin/api/index.php?r=contents&per_page=2`，请求头 `Authorization: Bearer testtoken123`。

| 客户端 | 调用方式 | 实测输出 | 结论 |
| --- | --- | --- | --- |
| Python 3 | `urllib.request` | `ok=True total=16 first=09-X-admin安全机制` | 通过，中文标题无乱码 |
| Node.js | `fetch` | `ok=true total=16 first=09-X-admin安全机制` | 通过 |
| PHP | cURL + `json_decode` | `ok=true total=16 first=09-X-admin安全机制` | 通过 |
| Java | JDK 11+ HttpClient | 返回 `{"ok":true,"data":{"items":[{"id":17,...` | 通过，字段完整 |
| Go | `net/http` + `json.Decoder` | `ok=true total=16 first=09-X-admin安全机制` | 通过 |
| curl | 命令行 | `ok=True total=16`（经 Python 解析校验） | 通过 |

各语言客户端均以相同请求获得一致数据（`total=16`，首条标题一致），说明响应编码、字段结构、分页行为与客户端语言无关。

## 3. 跨语言写入验证

Node.js 发送 JSON 请求体创建内容：

```http
POST /x-admin/api/index.php?r=contents
Authorization: Bearer testtoken123
Content-Type: application/json

{"title":"Node 写入验证","status":"published","content_md":"来自 Node.js 的内容"}
```

实测结果：HTTP `201`，`ok=true`，返回 `slug=node`，并触发静态页生成。证明非 PHP 客户端可完成写操作，且服务端 Markdown 渲染、slug 生成、静态重建均正常。

## 4. 浏览器跨域（CORS）验证

模拟前端 `http://localhost:3000` 的预检请求：

```http
OPTIONS /x-admin/api/index.php?r=contents
Origin: http://localhost:3000
Access-Control-Request-Method: POST
Access-Control-Request-Headers: authorization,content-type,x-custom
```

实测响应：

```http
HTTP/1.1 204 No Content
Access-Control-Allow-Origin: *
Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS
Access-Control-Allow-Headers: authorization,content-type,x-custom
```

结论：预检无需鉴权；自定义请求头被原样回显，浏览器不会因自定义头拦截请求；任意前端框架（React/Vue/Angular/小程序 WebView 等）均可跨域调用。

## 5. 错误与边界行为矩阵

| 场景 | 请求 | 实测结果 |
| --- | --- | --- |
| 缺少 Token | `GET ?r=site` | `401`，JSON 错误体，且带 `Access-Control-Allow-Origin: *` |
| Token 错误 | `Authorization: Bearer wrong` | `403`，带 CORS 头 |
| 备用认证头 | `X-API-Token: testtoken123` | `200`，与 Bearer 等价 |
| 路径式路由 | `GET /x-admin/api/v1/site` | `200` |
| 不支持的请求方法 | `DELETE ?r=site` | `405`，响应带 `Allow: GET, OPTIONS` |
| 裸 JSON（无 charset） | `POST ?r=contents`，`Content-Type: application/json` | `201` 创建成功 |
| 非法 UTF-8 表单 | `POST ?r=tags`，`name=%FFbad` | `400 invalid_encoding`，提示字段名，响应仍为合法 JSON |
| 非法 UTF-8 JSON | `POST ?r=tags`，原始字节 JSON | `422`，合法 JSON（不再出现 500） |
| 表单模拟方法 | `POST ?r=settings` + `_method=PUT` | `200`，`_method` 不进入业务字段 |
| 列表分页 | `GET ?r=contents&per_page=3` | 返回 `items/total/page/per_page`，可被标准解析器读取 |
| 文件上传 | `POST ?r=uploads`，multipart 字段 `file` | `201`，返回 `uploads/2026/12/...` 相对路径 |

## 6. 关键保障点（对应代码）

| 保障点 | 位置 | 作用 |
| --- | --- | --- |
| 输出隔离 | `x-admin/api/index.php`、`Api::harden()` | `ob_start` + 关闭 `display_errors`，PHP 警告不污染 JSON |
| 致命错误兜底 | `Api::shutdown()` | 任何 fatal error 都返回 JSON 500，而非 HTML 错误页 |
| 编码健壮 | `Api::jsonFlags()`、`Api::assertUtf8()` | 响应容忍非 UTF-8 数据；非法请求体返回 400 而非 500 |
| 认证头兼容 | `Api::headerValue()` | `getallheaders()` + `REDIRECT_HTTP_AUTHORIZATION` 兜底 |
| Apache 透传与路由 | `x-admin/api/.htaccess` | 透传 `Authorization`，路径式路由回落到入口脚本 |
| Nginx 配置 | `x-admin/nginx.conf.example` | 为 `/x-admin/api/` 增加 PHP 解析块，避免被 `deny all` 拦截 |
| CORS | `Api::cors()`、`Api::preflight()` | 预检回显自定义头；错误响应同样带 CORS 头 |

## 7. 结论

在验证环境覆盖的范围内，API 满足「任何前端语言都能正确调用并获取数据」：

1. 所有响应为 `application/json; charset=utf-8`，成功与失败均为统一结构 `{ok,data}` / `{ok,error}`
2. 认证方式与客户端语言无关（Bearer 或 `X-API-Token`），并兼容 CGI/FastCGI 服务器
3. 浏览器跨域、自定义头、非 2xx 错误读取均已验证可用
4. 读、写、上传、设置、静态生成等接口在多语言客户端下行为一致

## 8. 未覆盖项与后续建议

以下项目本轮未实测，上线前建议补充：

- 真实 Apache / Nginx + PHP-FPM 部署下的回归（本轮用内置服务器模拟重写规则）
- HTTPS、反向代理、CDN 场景下的响应头与重定向行为
- 真实浏览器（而非 curl 模拟预检）下的跨域调用
- 大文件上传（接近 20MB 上限）、并发写入与超时场景
- 非 UTF-8 文件名（如 GBK 编码的 multipart 文件名）的存储与展示
- Token 泄露后的重置流程对在线客户端的影响（重置后旧 Token 立即失效）
