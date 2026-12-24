# Android 管理端联调说明

## 构建

仓库已内置 Gradle Wrapper（8.14.6），本地直接执行：

```bash
cd android-admin
./gradlew :app:testDebugUnitTest   # 单元测试
./gradlew :app:assembleDebug       # Debug 包
```

也可以用 Android Studio 直接打开 `android-admin/` 目录同步构建。

产物：`app/build/outputs/apk/debug/app-debug.apk`。

## CI 与正式包

| 工作流 | 触发 | 行为 |
| --- | --- | --- |
| `.github/workflows/android-ci.yml` | push `main`、PR、手动 | 跑 `testDebugUnitTest` + `assembleDebug`，上传测试报告与 Debug APK |
| `.github/workflows/android-release.yml` | push `v*` tag、手动 | 先跑 `testReleaseUnitTest`，再 `assembleRelease`，创建 GitHub Release 并上传 APK |

出正式包：

```bash
git tag v0.2.0 && git push origin v0.2.0
```

版本号由 tag 注入（`versionName` 取 tag 去掉前缀 `v`，`versionCode` 取 CI 运行序号），
本地等价命令：`./gradlew :app:assembleRelease -PversionName=0.2.0 -PversionCode=12`。

签名优先级：`android-admin/keystore.properties`（本地，不入库）→ 环境变量
`XADMIN_KEYSTORE_FILE` / `XADMIN_KEYSTORE_PASSWORD` / `XADMIN_KEY_ALIAS` / `XADMIN_KEY_PASSWORD` → 都缺失时回退 debug 签名（产物可安装但不适合正式分发）。
CI 中配置 secrets `ANDROID_KEYSTORE_BASE64`（keystore 的 base64）与上面三个密码/别名即可使用正式签名。


## 连接自建后端

1. 部署 PHP 后端，确认 `https://你的域名/x-admin/api/v1/site` 可访问（无 Token 应返回 `{"code":401,...}`）
2. 在站点后台创建管理员账号（`users` 表），记下用户名与密码
3. debug 包登录页填写：
   - 服务器地址：`https://你的域名`（局域网调试可填 `http://192.168.x.x:8000`）
   - 账号 / 密码：后台管理员凭据
4. 登录成功后 Token 写入 DataStore，再次启动直接进入仪表盘

局域网调试启动后端示例：

```bash
php -S 0.0.0.0:8000 -t /path/to/x-admin
```

手机与电脑需同一网段；连不上时依次排查：电脑防火墙、路由器 AP 隔离、手机是否连到访客网络。

## 明文 HTTP

`src/debug/AndroidManifest.xml` 引用 `res/xml/network_security_config.xml`，仅 debug 构建允许明文 HTTP；
release 构建不引用该配置，默认拒绝明文，因此正式环境需使用 HTTPS。

## 接口契约

App 只调用 `/x-admin/api/v1/`，响应统一 `{code,message,data}`，`code=0` 成功：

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
