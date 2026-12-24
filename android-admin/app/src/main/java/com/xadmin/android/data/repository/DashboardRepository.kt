package com.xadmin.android.data.repository

import com.xadmin.android.core.AppContainer
import com.xadmin.android.core.network.ApiResult
import com.xadmin.android.core.network.apiCall
import com.xadmin.android.data.dto.BuildResultDto
import com.xadmin.android.data.dto.ContentDto
import com.xadmin.android.data.dto.SiteInfoDto

class DashboardRepository(private val container: AppContainer) {

    suspend fun site(): ApiResult<SiteInfoDto> = apiCall { container.api().site() }

    /** 最近更新：取最新 5 篇文章 */
    suspend fun recent(): ApiResult<List<ContentDto>> =
        when (val r = apiCall { container.api().contents(page = 1, perPage = 5, type = "article") }) {
            is ApiResult.Success -> ApiResult.Success(r.data.items)
            is ApiResult.Failure -> r
        }

    /** 一键生成静态站。TODO(后端)：build/static 未实现，现行为 generate 一次性返回，无进度流 */
    suspend fun build(): ApiResult<BuildResultDto> = apiCall { container.api().buildStatic() }
}
