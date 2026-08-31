# 更新记录

本文件记录 X-admin 的版本演进与变更，按时间倒序排列。

## v0.1.7 — 2026-08-31

### 修复（Bug）
- **文章保存多标签丢失**：`article-edit.php` 对逗号字符串形式的 `tag_ids` 误用 `(array)` 强转 + `intval`，导致无论选择几个标签都只保存第一个，改为 `explode` 拆分
- **sitemap.xml 单页 URL 404**：`generateSitemap()` 未按内容类型区分，`page` 类型被拼成 `/article/{slug}.html`；同时补输出 `<lastmod>`
- **build.php 输出目录校验可绕过**：`OUTPUT_DIR=.`、`OUTPUT_DIR=uploads` 等写法会绕过字符串相等校验导致 `rrmdir` 误删仓库/上传目录，改为 realpath 归一化 + 受保护路径黑名单
- **后台跳转依赖 output_buffering**：各后台页面均为「先输出 HTML 头、后处理 POST 并 redirect」的结构，`output_buffering=Off` 环境下提交表单会得到半页白屏；`_init.php` 统一开启输出缓冲兜底

### 安全
- **登录 open redirect**：登录页 `redirect` 参数新增同源校验（`Auth::safeRedirect()`）
- **登录限速持久化**：由 `$_SESSION` 计数（不带 cookie 即可绕过）改为按 IP+用户名写入 `data/throttle/` 文件
- **SVG 上传消毒**：含 `<script>`/事件属性/外部引用/foreignObject 的 SVG 直接拒绝；`xml` 移出上传白名单（`<?xml-stylesheet?>` 可执行脚本）
- **默认口令治理**：安装向导支持自定义管理员账密；登录页不再展示默认账密；使用默认密码登录后全后台顶部强提醒；改密最低长度提升为 8 位
- **安装锁**：安装成功写入 `data/install.lock`，安装表单增加 CSRF 校验
- **Session Cookie**：SameSite 不再仅限 HTTPS（HTTP 下设 Lax，HTTPS 下设 Strict）
- **数据库管理**：写操作 SQL 需显式勾选确认；备份删除由 GET+URL token 改为 POST 表单（token 不再泄入 Referer/日志）
- **SITE_URL / ADMIN_URL 自动推导**：Web 环境下未配置时按当前请求推导，减少部署必填项与断链

### 性能与功能
- 增量生成不再每次全量重拷主题资源（仅资源缺失时补拷）
- `writeSingle()` 分类/作者查询加请求内缓存，消除全量生成的 N+1
- 搜索索引默认改为全文索引（与文档「全文检索」一致），大站可用 `search_text_limit` 设置截断
- `HTML_MINIFY` 开启时保护 `<pre>/<textarea>/<script>/<style>` 区域，不再破坏代码块
- `Database::run()` 修正命名数组参数的 IN 展开（同步改写 SQL 占位符）
- 新增全量生成 `404.html`（主题需含 `404.php`，内置三套主题均支持）
- Markdown 图片输出自动带 `loading="lazy" decoding="async"`
- RSS 增加 `<guid>`、`<lastBuildDate>`、`atom:link` 自引用
- CI 工作流新增 `php -l` 全量语法检查，语法错误不再被部署上线
- 清理仓库根目录遗留的 `index-2.html`

---

## v0.1.6 — 2026-08-25

### 新增：GitHub Pages 自动部署
- 新增 `.github/workflows/deploy.yml`：推送到 main/master 自动构建并部署到 GitHub Pages
- 工作流自动识别站点类型（用户站点 `user.github.io` / 项目站点 `user.github.io/repo`），计算正确的 site_url
- 新增 `x-admin/build.php` CLI 构建脚本：将数据库内容渲染为纯静态文件，输出到独立 `dist/` 目录
  - 支持环境变量 `SITE_URL`（站点 URL，影响 RSS/Sitemap 绝对路径）
  - 支持环境变量 `OUTPUT_DIR`（输出目录，默认 `dist`）
  - 临时覆盖 site_url 后自动恢复，本地运行不污染数据库
  - 自动复制 `uploads/`、创建 `.nojekyll`
- `config.php` 的 `CONTENT_PATH`、`UPLOADS_PATH` 加 `if(!defined())` 保护，支持 CI 脚本提前覆盖输出目录
- 新增 `.gitignore`：忽略 `dist/`、数据库运行时文件、临时脚本

### 新增：两套精美可商用主题

#### Paper（极简博客主题）
- 设计理念：专注阅读体验，灵感来自 Medium 和 BearBlog
- 配色：纯白背景 + 深灰文字 + 单一强调色，零装饰
- 字体：正文无衬线、标题 Georgia 衬线，最大化阅读舒适度
- 布局：680px 居中阅读栏、文章列表纵向流、文章详情大标题
- 完整模板：header/footer/index/article/page/single/category/tag/search/404 + style.css + manifest
- 适用：个人博客、技术写作、内容站

#### Sapphire（现代企业风主题）
- 设计理念：专业、可信、大气，灵感来自 Stripe、Notion、Linear
- 配色：蓝宝石蓝主色（#2563eb）+ 深空灰文本 + 白底 + 微阴影
- 布局：毛玻璃顶栏、1120px 宽度、卡片式文章网格、企业风分页
- 交互：卡片悬停上浮、渐变 logo、SVG 搜索图标、汉堡菜单动画
- 完整模板：同 Paper 全套模板 + style.css + manifest
- 适用：企业官网、产品展示、商业站点

### 修复
- **setting() 静态缓存无法同请求刷新**：将缓存从函数 static 变量改为全局变量 `$XA_SETTINGS_CACHE`，`set_setting()` 写入后同步刷新缓存。修复后台修改设置（如切换主题）后同请求内生成静态页仍使用旧设置的问题。

### 版本号
- `XA_VERSION` 更新为 `0.1.6`
- 全部核心文件头注释、install.php 默认 footer、已安装用户 site_footer 同步更新

---

## v0.1.5 — 2026-08-25

### 架构重构
- **静态输出迁移到站点根目录**：原 `content/` 子目录下的静态文件提升至项目根目录，前端直接由根目录直出，简化部署。
- **PHP 代码移入 `x-admin/` 子目录**：`config.php`、`system/`、`admin/`、`themes/`、`plugins/`、`data/` 统一收纳到 `x-admin/`，与静态内容物理分离。
- **上传目录调整到根目录**：`UPLOADS_PATH` 由 `CONTENT_PATH/uploads` 调整为 `WEB_ROOT/uploads`，上传文件保存到站点根目录下，URL 与实际路径一致。

### 新增配置常量
- 新增 `WEB_ROOT`（站点根目录，= 代码目录上一级）
- `CONTENT_PATH = WEB_ROOT`（静态输出根）
- `ROOT_PATH` 现指向 `x-admin/` 代码目录
- `ADMIN_URL` 调整为 `/x-admin/admin`

### 智能增量静态生成
- 新增 `StaticGenerator::generateContent($id, $oldSlug)`：发布/更新单篇内容时仅重建受影响页面（文章页 + 所属分类 + 关联标签 + 首页 + 上/下一篇邻居 + sitemap + rss + search-index）
- 新增 `StaticGenerator::deleteContent($row)`：删除内容时清理静态文件并重建受影响列表页
- 新增 `regenerateNeighbors()`：文章变更时重建上/下一篇邻居（其 prev/next 链接可能变化）
- slug 变更时自动删除旧静态文件
- 文章转草稿时自动删除已发布静态文件
- 后台 article-edit / page-edit / article-delete / categories / tags 全面接入增量生成

### 纯静态站内搜索
- 新增 `generateSearchIndex()`：生成 `search-index.json`（含 title/url/date/category/tags/excerpt/text 字段）
- 新增 `generateSearch()`：生成静态搜索页 `search.html`
- 新建主题模板 `search.php`：JS 运行时加载索引，多关键词 AND 匹配，标题/分类/标签/正文全文检索，关键词高亮
- 导航栏新增 🔍 搜索入口
- 支持 URL 参数 `?q=关键词` 预填搜索

### 安全与部署
- 重写根目录 `.htaccess`：默认首页、保护 `x-admin/data/`、`.db` 等敏感文件
- 重写 `x-admin/.htaccess`：保护代码目录敏感文件
- 重写 `nginx.conf.example`：根目录静态直出 + `/x-admin/admin/` 走 PHP-FPM + 禁止访问敏感目录
- install.php 增加站点根目录与 uploads 目录可写性检查

### 文档
- 新增 `README.md` 项目说明（根目录）
- 新增 `CHANGELOG.md` 更新记录（本文件）
- 更新后台【帮助】页面：目录结构、部署说明、快速开始全部按新架构重写
- 更新【生成静态】页面：说明增量生成机制与输出目录

### 修复
- 修正升级流程中 `site_url` 含 `/content` 后缀导致 RSS/Sitemap 链接错误的问题

---

## v0.1.4 — 2026-08-24

### 修复
- **文章静态页无内容**：`header.php` 的导航 foreach 使用 `$item` 作循环变量，污染了 `article.php` 同名业务变量（文章数据），导致标题与正文为空。循环变量改名为 `$navItem` 隔离作用域。
- 复盘：PHP foreach 循环变量在循环结束后仍驻留当前作用域，在模板 include 链中需避免与业务变量重名。

---

## v0.1.3 — 2026-08-24

### 新增功能：导航菜单管理
- 新增 `menus` 数据表（id/name/url/target/parent_id/sort/status）
- 新增后台 `admin/menus.php` 导航菜单管理页面（增删改查、父子层级、排序、显隐）
- 侧栏新增「导航菜单」入口
- `StaticGenerator::buildNav()` 优先读取 menus 表，为空时回退到分类（兼容旧安装）
- `render()` 将菜单 url 渲染为相对路径（内部路径拼接相对基础，外部链接原样输出）
- 主题 `header.php` 改用 `$nav` 数据驱动，支持 `target="_blank"`
- install.php 写入默认菜单（首页 + 默认分类）

### 安全
- 外部链接仅允许 http/https 协议
- 内部路径禁止 `..` 防目录穿越
- CSRF 校验

---

## v0.1.2 — 2026-08-24

### 新增功能：Markdown 编辑器文件上传
- 新增 `admin/api/upload.php` AJAX 文件上传接口（图片 + 附件）
- 支持文件选择器、拖拽上传、粘贴上传
- 按年月目录归档（`uploads/YYYY/MM/`）
- 安全文件名生成（时间戳 + 随机串）
- MIME 类型校验 + 扩展名白名单
- 编辑器自动插入 Markdown 语法（图片 `![name](url)`、附件 `📎 [name (size)](url)`）
- 上传失败显示占位提示并自动清理

### 修复
- **文件上传访问地址不对**：`UPLOADS_PATH` 由 `ROOT_PATH/uploads` 改为 `CONTENT_PATH/uploads`，使上传文件保存到静态站点目录下，URL 与实际文件路径匹配。
- `admin/uploads.php` 目录大小统计改为递归遍历（支持年月子目录）。

---

## v0.1.1 — 2026-08-24

### 修复：静态文件无样式布局
- `Generator::render()` 新增 `$depth` 参数，根据页面深度生成相对路径
- 根页面（首页）用 `./`，子目录页面（分类/标签/文章/单页）用 `../`
- `$site['url']`、`$assets`、`XATplHelpers` 均基于相对基础生成
- 静态 HTML 不再依赖域名，可在任意路径下直接访问

---

## v0.1.0 — 2026-08-24

### 初版发布

X-admin v0.1 首个版本，基于 PHP + SQLite3 的轻量级动静分离内容管理系统。

### 核心架构
- 动静分离：后台 PHP 动态管理，前端纯静态 HTML 直出
- 单文件 SQLite 数据库：零配置，上传即用
- MIT 协议开源
- 原生 PHP 模板引擎，多主题切换
- 钩子系统，插件化扩展

### 功能模块
- 文章管理：Markdown 富文本编辑器，草稿/发布，SEO 元信息
- 单页管理：独立单页内容
- 分类管理：多级分类
- 标签管理：多标签关联
- 友情链接：链接名称、URL、描述
- 系统设置：站点信息、分页、主题
- 数据库管理：备份、优化、SQL 执行
- 主题管理：多主题切换
- 插件管理：钩子机制，示例插件
- 静态生成：首页、分类、标签、文章、单页、RSS、Sitemap、robots.txt
- 安全防护：PDO 预处理、bcrypt 密码、CSRF、htmlspecialchars、登录速率限制、危险协议过滤、目录保护

### 修复（开发过程中）
- 类名冲突：`Generator` 与 PHP 内置类冲突 → 重命名为 `StaticGenerator`
- INSERT 占位符不匹配：install.php 中 users（8→7）、contents（16→15）、links（7→6）
- PHP 8 引用参数错误：`Hook::fire()` 移除引用参数，改用直接调用
- mbstring 依赖：`helpers.php` 的 `excerpt()` 添加 `function_exists` 兼容回退

### 环境验证
- PHP 8.5.9 安装，启用 `pdo_sqlite`、`sqlite3`、`mbstring` 扩展
- 47 个 PHP 文件全部通过 `php -l` 语法检查
- 安装、静态生成、前端渲染、后台登录、仪表盘、安全防护全流程测试通过
