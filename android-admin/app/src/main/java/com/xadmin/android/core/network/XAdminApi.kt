package com.xadmin.android.core.network

import com.xadmin.android.data.dto.*
import okhttp3.MultipartBody
import retrofit2.http.*

/**
 * 管理端 REST 契约（baseUrl = 服务器根 + x-admin/api/v1/）。
 *
 * 与现有 PHP 后端的对应关系：
 * - 已有能力：contents/categories/tags/settings 的 CRUD、uploads、generate、site
 * - 待后端补齐（已 Mock，标注 TODO）：auth/login、build/static、media/* 命名、themes、plugins
 * - 响应信封 {code,message,data} 需后端包装，见 ApiResponse 注释
 */
interface XAdminApi {

    // ---------- 认证 ----------
    /** TODO(后端)：账号密码登录换取 token，当前由 Mock 实现 */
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
    /** TODO(后端)：现路径为 uploads，media 别名待补；Mock 已按 media 契约实现 */
    @GET("media")
    suspend fun media(
        @Query("page") page: Int = 1,
        @Query("per_page") perPage: Int = 30,
    ): ApiResponse<PageData<MediaDto>>

    /** TODO(后端)：现路径为 uploads（字段名 file），media/upload 别名待补 */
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

    /** TODO(后端)：主题列表与切换未实现 */
    @GET("themes")
    suspend fun themes(): ApiResponse<ThemeListDto>

    @PUT("themes/active")
    suspend fun activateTheme(@Body body: Map<String, String>): ApiResponse<Unit>

    /** TODO(后端)：插件列表与启停未实现 */
    @GET("plugins")
    suspend fun plugins(): ApiResponse<PluginListDto>

    @PUT("plugins/{name}")
    suspend fun togglePlugin(
        @Path("name") name: String,
        @Body body: Map<String, Boolean>,
    ): ApiResponse<Unit>

    // ---------- 静态生成 ----------
    /** TODO(后端)：build/static（含进度）未实现，现行为 generate 一次性返回文件数与日志 */
    @POST("build/static")
    suspend fun buildStatic(): ApiResponse<BuildResultDto>
}
