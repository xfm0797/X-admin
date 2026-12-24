package com.xadmin.android.data.repository

import com.xadmin.android.core.AppContainer
import com.xadmin.android.core.network.ApiResult
import com.xadmin.android.core.network.apiCall
import com.xadmin.android.core.network.apiCallUnit
import com.xadmin.android.data.dto.ContentDto
import com.xadmin.android.data.dto.ContentRequest
import com.xadmin.android.data.dto.PageData
import com.xadmin.android.data.local.DraftEntity
import kotlinx.coroutines.flow.Flow

class ContentRepository(private val container: AppContainer) {

    private val draftDao get() = container.database.draftDao()

    suspend fun list(
        page: Int,
        perPage: Int = 20,
        status: String? = null,
        keyword: String? = null,
    ): ApiResult<PageData<ContentDto>> = apiCall {
        container.api().contents(
            page = page,
            perPage = perPage,
            type = "article",
            status = status,
            keyword = keyword?.takeIf { it.isNotBlank() },
        )
    }

    suspend fun detail(id: Long): ApiResult<ContentDto> = apiCall { container.api().content(id) }

    suspend fun create(request: ContentRequest): ApiResult<ContentDto> =
        apiCall { container.api().createContent(request) }

    suspend fun update(id: Long, request: ContentRequest): ApiResult<ContentDto> =
        apiCall { container.api().updateContent(id, request) }

    suspend fun delete(id: Long): ApiResult<Unit> = apiCallUnit { container.api().deleteContent(id) }

    // ---------- 离线草稿 ----------

    val drafts: Flow<List<DraftEntity>> get() = draftDao.observeAll()

    suspend fun saveDraft(entity: DraftEntity): Long =
        if (entity.localId == 0L) draftDao.insert(entity)
        else { draftDao.update(entity); entity.localId }

    suspend fun draft(localId: Long): DraftEntity? = draftDao.get(localId)

    suspend fun deleteDraft(localId: Long) = draftDao.deleteById(localId)

    /** 手动同步：推送成功后删除本地草稿 */
    suspend fun syncDraft(entity: DraftEntity): ApiResult<ContentDto> {
        val request = ContentRequest(
            title = entity.title,
            slug = entity.slug.ifBlank { null },
            contentMd = entity.contentMd,
            excerpt = entity.excerpt,
            cover = entity.cover,
            status = entity.status,
            categoryId = entity.categoryId,
            tagIds = entity.tagIdList(),
        )
        val result = if (entity.remoteId == null) create(request) else update(entity.remoteId, request)
        if (result is ApiResult.Success) draftDao.delete(entity)
        return result
    }
}
