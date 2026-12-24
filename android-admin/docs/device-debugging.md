# Android 管理端联调说明

## 构建

用 Android Studio 打开 `android-admin/` 目录，首次同步会自动生成 Gradle Wrapper 并下载依赖；或本地执行：

```bash
cd android-admin
gradle wrapper --gradle-version 8.9   # 仅首次
./gradlew :app:assembleDebug
```

产物：`app/build/outputs/apk/debug/app-debug.apk`。

## 连接自建后端

1. 部署 PHP 后端，确认 `https://你的域名/x-admin/api/v1/site`（或根部署时的 `https://你的域名/api/v1/site`）可访问，无 Token 应返回 `{"code":401,...}`
2. 在站点后台创建管理员账号（`users` 表），记下用户名与密码
3. debug 包登录页填写：
   - 服务器地址：`https://你的域名`（局域网调试可填 `http://192.168.x.x:8000`）；若站点部署在子目录，直接填子目录地址如 `https://你的域名/x-admin`
   - 账号 / 密码：后台管理员凭据
4. 登录时客户端会探测 `api/v1` 的真实位置（先试 `/x-admin/api/v1/`，再试根路径 `/api/v1/`），探测结果写入 DataStore；登录成功后 Token 也写入 DataStore，再次启动直接进入仪表盘

局域网调试启动后端示例：

```bash
php -S 0.0.0.0:8000 -t /path/to/x-admin
```

手机与电脑需同一网段；连不上时依次排查：电脑防火墙、路由器 AP 隔离、手机是否连到访客网络。

## 明文 HTTP

`src/debug/AndroidManifest.xml` 引用 `res/xml/network_security_config.xml`，仅 debug 构建允许明文 HTTP；
release 构建不引用该配置，默认拒绝明文，因此正式环境需使用 HTTPS。

## 接口契约

App 只调用 `api/v1/`（路径由登录时探测确定），响应统一 `{code,message,data}`，`code=0` 成功：

| 页面 | 接口 |
| --- | --- |
| 登录 | `POST auth/login` |
| 仪表盘 | `GET site`、`GET contents?per_page=5`、`POST build/static` |
| 文章列表 | `GET contents`（page/per_page/status/q） |
| 文章编辑 | `GET/POST/PUT/DELETE contents[/id]`、`GET categories`、`GET tags` |
| 封面/媒体 | `POST media/upload`、`GET media`、`DELETE media/{id}` |
| 分类标签 | `GET/POST/PUT/DELETE categories[/id]`、`tags[/id]` |
| 设置 | `GET/PUT settings`、`GET themes`、`PUT themes/active`、`GET plugins`、`PUT plugins/{name}` |

## 已知限制

- Token 与后台「API 访问」共用，后台重置 Token 后所有客户端需重新登录
- 主题切换与插件启停会让后端全量重建静态站，操作期间响应较慢（客户端超时已放宽到 60s）
- 静态生成无进度流，界面只能展示「生成中」与最终结果
- 离线草稿仅保存在本机 Room，需在列表页手动同步，不做自动重试
- Markdown 预览为简化实现，最终排版以后端生成的 `content_html` 为准
