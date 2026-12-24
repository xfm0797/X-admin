package com.xadmin.android.ui.article

import android.content.Context
import android.net.Uri
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import com.xadmin.android.core.AppContainer
import com.xadmin.android.core.network.ApiResult
import com.xadmin.android.data.dto.CategoryDto
import com.xadmin.android.data.dto.ContentRequest
import com.xadmin.android.data.dto.TagDto
import com.xadmin.android.data.local.DraftEntity
import com.xadmin.android.data.repository.ContentRepository
import com.xadmin.android.data.repository.MediaRepository
import com.xadmin.android.data.repository.TaxonomyRepository
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch

data class ArticleEditUiState(
    val loading: Boolean = true,
    val saving: Boolean = false,
    val uploadingCover: Boolean = false,
    val articleId: Long? = null,
    val draftLocalId: Long? = null,
    val title: String = "",
    val slug: String = "",
    val excerpt: String = "",
    val contentMd: String = "",
    val status: String = "draft",
    val categoryId: Int = 0,
    val categories: List<CategoryDto> = emptyList(),
    val tags: List<TagDto> = emptyList(),
    val selectedTagIds: Set<Int> = emptySet(),
    val cover: String = "",
    val preview: Boolean = false,
    val message: String? = null,
    /** 保存成功后置为 true，界面据此返回列表 */
    val finished: Boolean = false,
)

/**
 * 文章编辑：支持从服务器加载（id）、从本地草稿加载（draft），
 * 保存到服务器或另存为本地草稿，封面上传走媒体库接口。
 */
class ArticleEditViewModel(
    private val contentRepository: ContentRepository,
    private val taxonomyRepository: TaxonomyRepository,
    private val mediaRepository: MediaRepository,
    private val articleId: Long?,
    private val draftLocalId: Long?,
) : ViewModel() {

    private val _ui = MutableStateFlow(ArticleEditUiState(articleId = articleId, draftLocalId = draftLocalId))
    val ui = _ui.asStateFlow()

    init { load() }

    fun load() {
        viewModelScope.launch {
            _ui.update { it.copy(loading = true) }
            (taxonomyRepository.categories() as? ApiResult.Success)?.let { r ->
                _ui.update { it.copy(categories = r.data) }
            }
            (taxonomyRepository.tags() as? ApiResult.Success)?.let { r ->
                _ui.update { it.copy(tags = r.data) }
            }
            if (articleId != null) {
                when (val r = contentRepository.detail(articleId)) {
                    is ApiResult.Success -> _ui.update {
                        it.copy(
                            loading = false,
                            articleId = r.data.id,
                            title = r.data.title,
                            slug = r.data.slug,
                            excerpt = r.data.excerpt,
                            contentMd = r.data.contentMd,
                            status = r.data.status,
                            categoryId = r.data.categoryId,
                            selectedTagIds = r.data.tags.map { tag -> tag.id }.toSet(),
                            cover = r.data.cover,
                        )
                    }
                    is ApiResult.Failure -> _ui.update { it.copy(loading = false, message = r.message) }
                }
                return@launch
            }
            if (draftLocalId != null) {
                val draft = contentRepository.draft(draftLocalId)
                if (draft != null) {
                    _ui.update {
                        it.copy(
                            loading = false,
                            title = draft.title,
                            slug = draft.slug,
                            excerpt = draft.excerpt,
                            contentMd = draft.contentMd,
                            status = draft.status,
                            categoryId = draft.categoryId,
                            selectedTagIds = draft.tagIdList().toSet(),
                            cover = draft.cover,
                        )
                    }
                    return@launch
                }
            }
            _ui.update { it.copy(loading = false) }
        }
    }

    fun onTitleChange(value: String) = _ui.update { it.copy(title = value) }
    fun onSlugChange(value: String) = _ui.update { it.copy(slug = value) }
    fun onExcerptChange(value: String) = _ui.update { it.copy(excerpt = value) }
    fun onContentChange(value: String) = _ui.update { it.copy(contentMd = value) }
    fun onCategoryChange(id: Int) = _ui.update { it.copy(categoryId = id) }
    fun onCoverChange(path: String) = _ui.update { it.copy(cover = path) }
    fun onStatusChange(status: String) = _ui.update { it.copy(status = status) }
    fun togglePreview() = _ui.update { it.copy(preview = !it.preview) }
    fun consumeMessage() = _ui.update { it.copy(message = null) }

    fun toggleTag(id: Int) = _ui.update {
        val next = if (id in it.selectedTagIds) it.selectedTagIds - id else it.selectedTagIds + id
        it.copy(selectedTagIds = next)
    }

    fun save() {
        val state = _ui.value
        if (state.title.isBlank()) {
            _ui.update { it.copy(message = "标题不能为空") }
            return
        }
        viewModelScope.launch {
            _ui.update { it.copy(saving = true) }
            val request = state.toRequest()
            val result = state.articleId
                ?.let { contentRepository.update(it, request) }
                ?: contentRepository.create(request)
            when (result) {
                is ApiResult.Success -> {
                    // 已同步到服务器的草稿可以从本机删除
                    state.draftLocalId?.let { contentRepository.deleteDraft(it) }
                    _ui.update { it.copy(saving = false, finished = true, message = "已保存") }
                }
                is ApiResult.Failure -> _ui.update { it.copy(saving = false, message = result.message) }
            }
        }
    }

    /** 离线草稿：只写本地 Room，联网后在列表页手动同步 */
    fun saveAsDraft() {
        val state = _ui.value
        if (state.title.isBlank() && state.contentMd.isBlank()) {
            _ui.update { it.copy(message = "标题和正文不能都为空") }
            return
        }
        viewModelScope.launch {
            val entity = DraftEntity(
                localId = state.draftLocalId ?: 0L,
                remoteId = state.articleId,
                title = state.title,
                slug = state.slug,
                contentMd = state.contentMd,
                excerpt = state.excerpt,
                cover = state.cover,
                status = state.status,
                categoryId = state.categoryId,
                tagIds = state.selectedTagIds.joinToString(","),
                updatedAt = System.currentTimeMillis(),
            )
            val localId = contentRepository.saveDraft(entity)
            _ui.update { it.copy(draftLocalId = localId, message = "已保存到本地草稿") }
        }
    }

    fun uploadCover(context: Context, uri: Uri) {
        viewModelScope.launch {
            _ui.update { it.copy(uploadingCover = true) }
            when (val r = mediaRepository.upload(context, uri)) {
                is ApiResult.Success -> _ui.update { it.copy(uploadingCover = false, cover = r.data.url, message = "封面上传成功") }
                is ApiResult.Failure -> _ui.update { it.copy(uploadingCover = false, message = r.message) }
            }
        }
    }

    private fun ArticleEditUiState.toRequest() = ContentRequest(
        title = title.trim(),
        slug = slug.trim().ifBlank { null },
        contentMd = contentMd,
        excerpt = excerpt,
        cover = cover,
        status = status,
        categoryId = categoryId,
        tagIds = selectedTagIds.sorted(),
    )

    companion object {
        fun factory(container: AppContainer, articleId: Long?, draftLocalId: Long?) = viewModelFactory {
            initializer {
                ArticleEditViewModel(
                    contentRepository = container.contentRepository,
                    taxonomyRepository = container.taxonomyRepository,
                    mediaRepository = container.mediaRepository,
                    articleId = articleId,
                    draftLocalId = draftLocalId,
                )
            }
        }
    }
}
