package com.xadmin.android.core.network.mock

import com.xadmin.android.core.network.ApiResponse
import com.xadmin.android.core.network.XAdminApi
import com.xadmin.android.data.dto.*
import kotlinx.coroutines.delay
import okhttp3.MultipartBody

/**
 * 契约 Mock：用于后端接口未就绪时的 UI 联调。
 *
 * TODO(后端) 清单：
 * 1. auth/login 账号密码换 token
 * 2. build/static 静态生成（含进度）
 * 3. media / media/upload 命名别名（现为 uploads）
 * 4. themes / plugins 列表与启停
 * 5. 响应信封统一为 {code,message,data}
 *
 * 切换方式：Repository 依赖 XAdminApi 接口，注入本实现即走 Mock，注入 ApiClient.create() 即走真实后端。
 */
class MockXAdminApi : XAdminApi {

    private var token = "mock-token"
    private val contents = mutableListOf(
        ContentDto(
            id = 1, title = "欢迎使用 X-admin", slug = "welcome", status = "published",
            excerpt = "这是一篇已发布的示例文章", contentMd = "# 你好\n\nMock 数据",
            categoryId = 1, categoryName = "默认分类", publishedAt = "2026-12-20 10:00:00",
            updatedAt = "2026-12-20 10:00:00", views = 128,
            tags = listOf(TagDto(1, "教程", "tutorial")),
        ),
        ContentDto(
            id = 2, title = "离线草稿示例", slug = "offline-draft", status = "draft",
            excerpt = "草稿不会出现在公开接口", contentMd = "草稿正文",
            categoryId = 1, categoryName = "默认分类", updatedAt = "2026-12-23 18:30:00",
        ),
    )
    private val categories = mutableListOf(CategoryDto(1, "默认分类", "default", articleCount = 1))
    private val tags = mutableListOf(TagDto(1, "教程", "tutorial", 1))
    private val media = mutableListOf(
        MediaDto(1, "cover.png", "uploads/2026/12/cover.png", "2026/12/cover.png", 10240, "image/png", true),
    )
    private var settings = SiteSettingsDto(siteTitle = "Mock 站点", theme = "default")
    private var themes = listOf(
        ThemeDto("default", "默认", true), ThemeDto("paper", "Paper"), ThemeDto("sapphire", "Sapphire"),
    )
    private var plugins = listOf(PluginDto("hello", "示例插件", "1.0.0", false))

    private suspend fun <T> ok(data: T): ApiResponse<T> {
        delay(300) // 模拟网络延迟
        return ApiResponse(data = data)
    }

    override suspend fun login(request: LoginRequest): ApiResponse<LoginResult> =
        if (request.username == "admin" && request.password.length >= 6) {
            ok(LoginResult(token = token, nickname = "管理员"))
        } else {
            delay(300)
            ApiResponse(code = 422, message = "用户名或密码错误（Mock：admin / 任意 6 位以上密码）")
        }

    override suspend fun site(): ApiResponse<SiteInfoDto> = ok(
        SiteInfoDto(
            site = settings,
            stats = DashboardStatsDto(
                articles = contents.size,
                published = contents.count { it.status == "published" },
                drafts = contents.count { it.status == "draft" },
                categories = categories.size, tags = tags.size, totalViews = 128,
            ),
        ),
    )

    override suspend fun contents(
        page: Int, perPage: Int, type: String?, status: String?,
        categoryId: Int?, tagId: Int?, keyword: String?,
    ): ApiResponse<PageData<ContentDto>> {
        val filtered = contents.filter {
            (status == null || it.status == status) &&
                (categoryId == null || it.categoryId == categoryId) &&
                (tagId == null || it.tags.any { t -> t.id == tagId }) &&
                (keyword.isNullOrBlank() || it.title.contains(keyword))
        }
        return ok(PageData(filtered, filtered.size, page, perPage))
    }

    override suspend fun content(id: Long): ApiResponse<ContentDto> =
        contents.find { it.id == id }?.let { ok(it) }
            ?: ApiResponse(code = 404, message = "内容不存在")

    override suspend fun createContent(request: ContentRequest): ApiResponse<ContentDto> {
        val item = ContentDto(
            id = (contents.maxOfOrNull { it.id } ?: 0) + 1,
            title = request.title, slug = request.slug ?: "mock-${contents.size + 1}",
            contentMd = request.contentMd, excerpt = request.excerpt, cover = request.cover,
            status = request.status, categoryId = request.categoryId,
            tags = tags.filter { it.id in request.tagIds },
        )
        contents.add(0, item)
        return ok(item)
    }

    override suspend fun updateContent(id: Long, request: ContentRequest): ApiResponse<ContentDto> {
        val index = contents.indexOfFirst { it.id == id }
        if (index < 0) return ApiResponse(code = 404, message = "内容不存在")
        val updated = contents[index].copy(
            title = request.title, contentMd = request.contentMd, excerpt = request.excerpt,
            cover = request.cover, status = request.status, categoryId = request.categoryId,
            tags = tags.filter { it.id in request.tagIds },
        )
        contents[index] = updated
        return ok(updated)
    }

    override suspend fun deleteContent(id: Long): ApiResponse<Unit> {
        contents.removeAll { it.id == id }
        return ok(Unit)
    }

    override suspend fun categories(): ApiResponse<CategoryListDto> = ok(CategoryListDto(categories))

    override suspend fun createCategory(request: CategoryRequest): ApiResponse<CategoryDto> {
        val item = CategoryDto((categories.maxOfOrNull { it.id } ?: 0) + 1, request.name, request.name)
        categories.add(item)
        return ok(item)
    }

    override suspend fun updateCategory(id: Int, request: CategoryRequest): ApiResponse<CategoryDto> {
        val index = categories.indexOfFirst { it.id == id }
        if (index < 0) return ApiResponse(code = 404, message = "分类不存在")
        categories[index] = categories[index].copy(name = request.name, description = request.description)
        return ok(categories[index])
    }

    override suspend fun deleteCategory(id: Int): ApiResponse<Unit> {
        categories.removeAll { it.id == id }
        return ok(Unit)
    }

    override suspend fun tags(): ApiResponse<TagListDto> = ok(TagListDto(tags))

    override suspend fun createTag(request: TagRequest): ApiResponse<TagDto> {
        val item = TagDto((tags.maxOfOrNull { it.id } ?: 0) + 1, request.name, request.name)
        tags.add(item)
        return ok(item)
    }

    override suspend fun updateTag(id: Int, request: TagRequest): ApiResponse<TagDto> {
        val index = tags.indexOfFirst { it.id == id }
        if (index < 0) return ApiResponse(code = 404, message = "标签不存在")
        tags[index] = tags[index].copy(name = request.name)
        return ok(tags[index])
    }

    override suspend fun deleteTag(id: Int): ApiResponse<Unit> {
        tags.removeAll { it.id == id }
        return ok(Unit)
    }

    override suspend fun media(page: Int, perPage: Int): ApiResponse<PageData<MediaDto>> =
        ok(PageData(media, media.size, page, perPage))

    override suspend fun uploadMedia(file: MultipartBody.Part): ApiResponse<MediaDto> {
        val item = MediaDto(
            id = (media.maxOfOrNull { it.id } ?: 0) + 1,
            name = "mock-upload.jpg", url = "uploads/2026/12/mock-upload.jpg",
            mime = "image/jpeg", isImage = true,
        )
        media.add(0, item)
        return ok(item)
    }

    override suspend fun deleteMedia(id: Long): ApiResponse<Unit> {
        media.removeAll { it.id == id }
        return ok(Unit)
    }

    override suspend fun settings(): ApiResponse<SiteSettingsDto> = ok(settings)

    override suspend fun updateSettings(settings: SiteSettingsDto): ApiResponse<SiteSettingsDto> {
        this.settings = settings
        return ok(settings)
    }

    override suspend fun themes(): ApiResponse<ThemeListDto> = ok(ThemeListDto(themes))

    override suspend fun activateTheme(body: Map<String, String>): ApiResponse<Unit> {
        val name = body["theme"].orEmpty()
        themes = themes.map { it.copy(active = it.name == name) }
        settings = settings.copy(theme = name)
        return ok(Unit)
    }

    override suspend fun plugins(): ApiResponse<PluginListDto> = ok(PluginListDto(plugins))

    override suspend fun togglePlugin(name: String, body: Map<String, Boolean>): ApiResponse<Unit> {
        val enabled = body["enabled"] ?: false
        plugins = plugins.map { if (it.name == name) it.copy(enabled = enabled) else it }
        return ok(Unit)
    }

    override suspend fun buildStatic(): ApiResponse<BuildResultDto> {
        delay(1500) // 模拟生成耗时
        return ApiResponse(data = BuildResultDto(files = 37, log = listOf("index.html", "sitemap.xml"), durationMs = 1500))
    }
}
