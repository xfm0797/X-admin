package com.xadmin.android.ui.article

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import com.xadmin.android.core.AppContainer
import com.xadmin.android.core.network.ApiResult
import com.xadmin.android.core.ui.UiState
import com.xadmin.android.core.ui.toUiState
import com.xadmin.android.data.dto.ContentDto
import com.xadmin.android.data.local.DraftEntity
import com.xadmin.android.data.repository.ContentRepository
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch

data class ArticleListUiState(
    val items: UiState<List<ContentDto>> = UiState.Loading,
    /** 本地离线草稿，需手动同步 */
    val drafts: List<DraftEntity> = emptyList(),
    val keyword: String = "",
    /** null=全部，draft=草稿，published=已发布 */
    val status: String? = null,
    val hasMore: Boolean = false,
    val loadingMore: Boolean = false,
    val message: String? = null,
)

class ArticleListViewModel(private val repository: ContentRepository) : ViewModel() {

    private val _ui = MutableStateFlow(ArticleListUiState())
    val ui = _ui.asStateFlow()

    init {
        viewModelScope.launch {
            repository.drafts.collect { list -> _ui.update { it.copy(drafts = list) } }
        }
        load()
    }

    fun onKeywordChange(value: String) = _ui.update { it.copy(keyword = value) }

    fun onStatusChange(status: String?) {
        if (_ui.value.status == status) return
        _ui.update { it.copy(status = status) }
        load()
    }

    fun load() {
        viewModelScope.launch {
            _ui.update { it.copy(items = UiState.Loading, hasMore = false) }
            val state = _ui.value
            when (val r = repository.list(1, PAGE_SIZE, state.status, state.keyword)) {
                is ApiResult.Success -> _ui.update {
                    it.copy(items = r.data.items.toUiState(), hasMore = r.data.hasMore)
                }
                is ApiResult.Failure -> _ui.update { it.copy(items = UiState.Error(r.message)) }
            }
        }
    }

    fun loadMore() {
        val state = _ui.value
        val loaded = (state.items as? UiState.Success)?.data ?: return
        if (!state.hasMore || state.loadingMore) return
        val nextPage = loaded.size / PAGE_SIZE + 1
        viewModelScope.launch {
            _ui.update { it.copy(loadingMore = true) }
            when (val r = repository.list(nextPage, PAGE_SIZE, state.status, state.keyword)) {
                is ApiResult.Success -> _ui.update {
                    it.copy(
                        items = (loaded + r.data.items).toUiState(),
                        hasMore = r.data.hasMore,
                        loadingMore = false,
                    )
                }
                is ApiResult.Failure -> _ui.update { it.copy(loadingMore = false, message = r.message) }
            }
        }
    }

    fun delete(id: Long) {
        viewModelScope.launch {
            when (val r = repository.delete(id)) {
                is ApiResult.Success -> {
                    _ui.update { it.copy(message = "已删除") }
                    load()
                }
                is ApiResult.Failure -> _ui.update { it.copy(message = r.message) }
            }
        }
    }

    /** 手动同步离线草稿：成功后会从本地列表移除 */
    fun syncDraft(draft: DraftEntity) {
        viewModelScope.launch {
            when (val r = repository.syncDraft(draft)) {
                is ApiResult.Success -> {
                    _ui.update { it.copy(message = "草稿已同步") }
                    load()
                }
                is ApiResult.Failure -> _ui.update { it.copy(message = r.message) }
            }
        }
    }

    fun deleteDraft(draft: DraftEntity) {
        viewModelScope.launch { repository.deleteDraft(draft.localId) }
    }

    fun consumeMessage() = _ui.update { it.copy(message = null) }

    companion object {
        private const val PAGE_SIZE = 20

        fun factory(container: AppContainer) = viewModelFactory {
            initializer { ArticleListViewModel(container.contentRepository) }
        }
    }
}
