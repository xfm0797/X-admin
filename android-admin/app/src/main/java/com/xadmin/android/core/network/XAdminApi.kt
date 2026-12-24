package com.xadmin.android.core.network

import com.xadmin.android.data.dto.*
import okhttp3.MultipartBody
import retrofit2.http.*

/**
 * 管理端 REST 契约（baseUrl = 服务器根 + x-admin/api/v1/）。
 *
 * 后端已在 `/x-admin/api/v1/` 实现全部契约（含登录、媒体、构建、主题、插件），
 * 信封统一为 {code,message,data}；MockXAdminApi 保留用于离线开发与 UI 联调。
 */
interface XAdminApi {

    // ---------- 认证 ----------
    /** 账号密码登录换取 token（与后台 API Token 共用） */
    @POST("auth/login")
    suspend fun login(@Body request: LoginRequest): ApiResponse<LoginResult>

    // ---------- 仪表盘 ----------
    @GET("site")
    suspend fun site(): ApiResponse<SiteInfoDto>

    @GET("contents")
    suspend fun contents(
        @Query("page") page: Int = 1,
        @Query("per_page") perPage: Int = 20,
        @Query("type") type: String? = "article",
        @Query("status") status: String? = null,
        @Query("category_id") categoryId: Int? = null,
        @Query("tag_id") tagId: Int? = null,
        @Query("q") keyword: String? = null,
    ): ApiResponse<PageData<ContentDto>>

    @GET("contents/{id}")
    suspend fun content(@Path("id") id: Long): ApiResponse<ContentDto>

    @POST("contents")
    suspend fun createContent(@Body request: ContentRequest): ApiResponse<ContentDto>

    @PUT("contents/{id}")
    suspend fun updateContent(
        @Path("id") id: Long,
        @Body request: ContentRequest,
    ): ApiResponse<ContentDto>

    @DELETE("contents/{id}")
    suspend fun deleteContent(@Path("id") id: Long): ApiResponse<Unit>

    // ---------- 分类 / 标签 ----------
    @GET("categories")
    suspend fun categories(): ApiResponse<CategoryListDto>

    @POST("categories")
    suspend fun createCategory(@Body request: CategoryRequest): ApiResponse<CategoryDto>

    @PUT("categories/{id}")
    suspend fun updateCategory(
        @Path("id") id: Int,
        @Body request: CategoryRequest,
    ): ApiResponse<CategoryDto>

    @DELETE("categories/{id}")
    suspend fun deleteCategory(@Path("id") id: Int): ApiResponse<Unit>

    @GET("tags")
    suspend fun tags(): ApiResponse<TagListDto>

    @POST("tags")
    suspend fun createTag(@Body request: TagRequest): ApiResponse<TagDto>

    @PUT("tags/{id}")
    suspend fun updateTag(@Path("id") id: Int, @Body request: TagRequest): ApiResponse<TagDto>

    @DELETE("tags/{id}")
    suspend fun deleteTag(@Path("id") id: Int): ApiResponse<Unit>

    // ---------- 媒体库 ----------
    /** 媒体列表（v1 media 为 uploads 别名，含 url/is_image） */
    @GET("media")
    suspend fun media(
        @Query("page") page: Int = 1,
        @Query("per_page") perPage: Int = 30,
    ): ApiResponse<PageData<MediaDto>>

    /** multipart 上传，字段名 file */
    @Multipart
    @POST("media/upload")
    suspend fun uploadMedia(@Part file: MultipartBody.Part): ApiResponse<MediaDto>

    @DELETE("media/{id}")
    suspend fun deleteMedia(@Path("id") id: Long): ApiResponse<Unit>

    // ---------- 站点设置 / 主题 / 插件 ----------
    @GET("settings")
    suspend fun settings(): ApiResponse<SiteSettingsDto>

    @PUT("settings")
    suspend fun updateSettings(@Body settings: SiteSettingsDto): ApiResponse<SiteSettingsDto>

    /** 主题清单（含 active），PUT themes/active 切换并全量重建 */
    @GET("themes")
    suspend fun themes(): ApiResponse<ThemeListDto>

    @PUT("themes/active")
    suspend fun activateTheme(@Body body: Map<String, String>): ApiResponse<Unit>

    /** 插件清单（含 enabled），PUT plugins/{name} 启停 */
    @GET("plugins")
    suspend fun plugins(): ApiResponse<PluginListDto>

    @PUT("plugins/{name}")
    suspend fun togglePlugin(
        @Path("name") name: String,
        @Body body: Map<String, Boolean>,
    ): ApiResponse<Unit>

    // ---------- 静态生成 ----------
    /** 全量静态生成，返回 files/log/durationMs；无进度流，前端用不定式进度 */
    @POST("build/static")
    suspend fun buildStatic(): ApiResponse<BuildResultDto>
}
