package com.xadmin.android.data.repository

import com.xadmin.android.core.AppContainer
import com.xadmin.android.core.network.ApiResult
import com.xadmin.android.core.network.apiCall
import com.xadmin.android.core.network.apiCallUnit
import com.xadmin.android.data.dto.PluginDto
import com.xadmin.android.data.dto.PluginToggleRequest
import com.xadmin.android.data.dto.SiteSettingsDto
import com.xadmin.android.data.dto.ThemeDto
import com.xadmin.android.data.dto.ThemeRequest

class SettingsRepository(private val container: AppContainer) {

    suspend fun settings(): ApiResult<SiteSettingsDto> = apiCall { container.api().settings() }

    suspend fun save(settings: SiteSettingsDto): ApiResult<SiteSettingsDto> =
        apiCall { container.api().updateSettings(settings) }

    suspend fun themes(): ApiResult<List<ThemeDto>> =
        when (val r = apiCall { container.api().themes() }) {
            is ApiResult.Success -> ApiResult.Success(r.data.items)
            is ApiResult.Failure -> r
        }

    suspend fun activateTheme(name: String): ApiResult<Unit> =
        apiCallUnit { container.api().activateTheme(ThemeRequest(name)) }

    suspend fun plugins(): ApiResult<List<PluginDto>> =
        when (val r = apiCall { container.api().plugins() }) {
            is ApiResult.Success -> ApiResult.Success(r.data.items)
            is ApiResult.Failure -> r
        }

    suspend fun togglePlugin(name: String, enabled: Boolean): ApiResult<Unit> =
        apiCallUnit { container.api().togglePlugin(name, PluginToggleRequest(enabled)) }
}
