# 真机联调与构建说明

## 构建

- Android Studio（Ladybug 及以上）+ JDK 17，直接打开 `android-admin/` 目录同步即可
- 首次同步会自动生成 Gradle Wrapper；命令行等价操作：`gradle wrapper --gradle-version 8.9`
- `minSdk 26` / `targetSdk 35` / `compileSdk 35`，Compose BOM 2024.12.01

## 真机连接局域网后端

1. 后端监听所有网卡：`php -S 0.0.0.0:8000 -t /path/to/site`（或配置 Nginx/Apache）
2. 手机与电脑连接同一 Wi-Fi，关闭电脑防火墙或放行对应端口
3. **使用 debug 构建**：`app/src/debug/AndroidManifest.xml` 已引用 `network_security_config.xml`，
   允许明文 HTTP；release 构建不引用该配置，必须使用 HTTPS
4. 登录页「服务器地址」填写 `http://192.168.x.x:8000`（电脑局域网 IP）。
   App 会自动补全协议并拼接 `x-admin/api/v1/`
5. 若连接失败：先在同网络的手机浏览器访问 `http://192.168.x.x:8000/` 确认可达，
   再检查路由器是否开启了 AP 隔离

## Mock 与真实后端切换

`AppContainer.USE_MOCK`（默认 `false`，后端契约已全部实现）：

- `false`：走 Retrofit 真实后端，登录页输入服务器地址 + 后台账号密码（`auth/login` 换取 token）
- `true`：全部数据来自内存 Mock，登录账号 `admin` + 任意 6 位以上密码，可离线体验全部页面

## 后端契约实现情况（`/x-admin/api/v1/`）

| 项 | 说明 | 状态 |
| --- | --- | --- |
| 响应信封 | `{code,message,data}`，`code=0` 成功，与旧 `{ok,data}` 并存 | 已实现 |
| `auth/login` | 账号密码换取 token（与后台 API Token 共用） | 已实现 |
| `build/static` | 静态生成，返回 `files/log/durationMs`（无进度流） | 已实现 |
| `media/*` | 媒体列表/上传/删除，含 `url`、`is_image` | 已实现 |
| `themes` / `plugins` | 主题切换（全量重建）、插件启停（写 `enabled_plugins`） | 已实现 |

## 已知限制

- 静态生成无进度流，界面进度条为不定式，结果一次性返回
- Markdown 预览为轻量自绘（标题/加粗/列表/代码块），最终排版以后端 `content_html` 为准
- 上传大小受后端 20MB 限制；封面通过 Photo Picker / 拍照（FileProvider 缓存）获取，免存储权限
- 离线草稿仅存本地 Room，需在文章列表「离线草稿」页手动同步，不做自动冲突合并

## Compose 预览

- 登录页：`LoginContentPreview` / `LoginErrorPreview`（`ui/login/LoginScreen.kt`）
- 仪表盘：`DashboardContentPreview`（统计 + 最近更新 + 生成成功态，`ui/dashboard/DashboardScreen.kt`）
- Markdown 预览：`MarkdownPreviewPreview`（`ui/article/MarkdownPreview.kt`）

关键页面均拆分为「有状态 Screen（接 ViewModel）+ 无状态 Content（可预览）」，新增页面沿用该模式即可直接写 `@Preview`。
