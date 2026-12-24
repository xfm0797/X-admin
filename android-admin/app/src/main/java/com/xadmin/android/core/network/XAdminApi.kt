package com.xadmin.android.core.network

import com.xadmin.android.data.dto.*
import kotlinx.serialization.json.JsonElement
import okhttp3.MultipartBody
import retrofit2.http.*

/**
 * 后端契约：/x-admin/api/v1/（已全部实现）。响应统一为 {code,message,data}。
 */
interface XAdminApi {

    @POST("auth/login")
    suspend fun login(@Body request: LoginRequest): ApiResponse<LoginResult>

    @GET("site")
    suspend fun site(): ApiResponse<SiteInfoDto>

    // ---------- 内容 ----------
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
    suspend fun deleteContent(@Path("id") id: Long): ApiResponse<JsonElement?>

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
    suspend fun deleteCategory(@Path("id") id: Int): ApiResponse<JsonElement?>

    @GET("tags")
    suspend fun tags(): ApiResponse<TagListDto>

    @POST("tags")
    suspend fun createTag(@Body request: TagRequest): ApiResponse<TagDto>

    @PUT("tags/{id}")
    suspend fun updateTag(@Path("id") id: Int, @Body request: TagRequest): ApiResponse<TagDto>

    @DELETE("tags/{id}")
    suspend fun deleteTag(@Path("id") id: Int): ApiResponse<JsonElement?>

    // ---------- 媒体 ----------
    @GET("media")
    suspend fun media(
        @Query("page") page: Int = 1,
        @Query("per_page") perPage: Int = 30,
    ): ApiResponse<PageData<MediaDto>>

    @Multipart
    @POST("media/upload")
    suspend fun uploadMedia(@Part file: MultipartBody.Part): ApiResponse<MediaDto>

    @DELETE("media/{id}")
    suspend fun deleteMedia(@Path("id") id: Long): ApiResponse<JsonElement?>

    // ---------- 设置 / 主题 / 插件 ----------
    @GET("settings")
    suspend fun settings(): ApiResponse<SiteSettingsDto>

    @PUT("settings")
    suspend fun updateSettings(@Body settings: SiteSettingsDto): ApiResponse<SiteSettingsDto>

    @GET("themes")
    suspend fun themes(): ApiResponse<ThemeListDto>

    @PUT("themes/active")
    suspend fun activateTheme(@Body body: ThemeRequest): ApiResponse<JsonElement?>

    @GET("plugins")
    suspend fun plugins(): ApiResponse<PluginListDto>

    @PUT("plugins/{name}")
    suspend fun togglePlugin(
        @Path("name") name: String,
        @Body body: PluginToggleRequest,
    ): ApiResponse<JsonElement?>

    // ---------- 静态生成 ----------
    @POST("build/static")
    suspend fun buildStatic(): ApiResponse<BuildResultDto>
}
