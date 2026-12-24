package com.xadmin.android.data.dto

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

/** 站点设置：字段与后端 settings 白名单一致 */
@Serializable
data class SiteSettingsDto(
    @SerialName("site_title") val siteTitle: String = "",
    @SerialName("site_description") val siteDescription: String = "",
    @SerialName("site_keywords") val siteKeywords: String = "",
    @SerialName("site_url") val siteUrl: String = "",
    @SerialName("site_icp") val siteIcp: String = "",
    @SerialName("site_footer") val siteFooter: String = "",
    @SerialName("admin_email") val adminEmail: String = "",
    @SerialName("site_status") val siteStatus: String = "1",
    @SerialName("posts_per_page") val postsPerPage: String = "10",
    val theme: String = "default",
)

@Serializable
data class DashboardStatsDto(
    val articles: Int = 0,
    val published: Int = 0,
    val drafts: Int = 0,
    val pages: Int = 0,
    val categories: Int = 0,
    val tags: Int = 0,
    val links: Int = 0,
    @SerialName("total_views") val totalViews: Int = 0,
)

/** GET site 响应 */
@Serializable
data class SiteInfoDto(
    val site: SiteSettingsDto = SiteSettingsDto(),
    val stats: DashboardStatsDto = DashboardStatsDto(),
)

/** POST build/static 响应 */
@Serializable
data class BuildResultDto(
    val files: Int = 0,
    val log: List<String> = emptyList(),
    val durationMs: Long = 0,
)

@Serializable
data class ThemeDto(
    val name: String = "",
    val label: String = "",
    val active: Boolean = false,
)

@Serializable
data class ThemeListDto(val items: List<ThemeDto> = emptyList())

@Serializable
data class PluginDto(
    val name: String = "",
    val label: String = "",
    val version: String = "",
    val enabled: Boolean = false,
)

@Serializable
data class PluginListDto(val items: List<PluginDto> = emptyList())

@Serializable
data class ThemeRequest(val theme: String)

@Serializable
data class PluginToggleRequest(val enabled: Boolean)
