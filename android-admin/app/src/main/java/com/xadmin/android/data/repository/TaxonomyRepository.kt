package com.xadmin.android.data.repository

import com.xadmin.android.core.AppContainer
import com.xadmin.android.core.network.ApiResult
import com.xadmin.android.core.network.apiCall
import com.xadmin.android.core.network.apiCallUnit
import com.xadmin.android.data.dto.CategoryDto
import com.xadmin.android.data.dto.CategoryRequest
import com.xadmin.android.data.dto.TagDto
import com.xadmin.android.data.dto.TagRequest

class TaxonomyRepository(private val container: AppContainer) {

    suspend fun categories(): ApiResult<List<CategoryDto>> =
        when (val r = apiCall { container.api().categories() }) {
            is ApiResult.Success -> ApiResult.Success(r.data.items)
            is ApiResult.Failure -> r
        }

    suspend fun createCategory(request: CategoryRequest) = apiCall { container.api().createCategory(request) }

    suspend fun updateCategory(id: Int, request: CategoryRequest) =
        apiCall { container.api().updateCategory(id, request) }

    suspend fun deleteCategory(id: Int): ApiResult<Unit> =
        apiCallUnit { container.api().deleteCategory(id) }

    suspend fun tags(): ApiResult<List<TagDto>> =
        when (val r = apiCall { container.api().tags() }) {
            is ApiResult.Success -> ApiResult.Success(r.data.items)
            is ApiResult.Failure -> r
        }

    suspend fun createTag(request: TagRequest) = apiCall { container.api().createTag(request) }

    suspend fun updateTag(id: Int, request: TagRequest) = apiCall { container.api().updateTag(id, request) }

    suspend fun deleteTag(id: Int): ApiResult<Unit> = apiCallUnit { container.api().deleteTag(id) }
}
