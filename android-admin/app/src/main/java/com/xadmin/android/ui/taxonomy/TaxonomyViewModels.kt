package com.xadmin.android.ui.taxonomy

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import com.xadmin.android.core.AppContainer
import com.xadmin.android.core.network.ApiResult
import com.xadmin.android.core.ui.UiState
import com.xadmin.android.core.ui.toUiState
import com.xadmin.android.data.dto.CategoryDto
import com.xadmin.android.data.dto.CategoryRequest
import com.xadmin.android.data.dto.TagDto
import com.xadmin.android.data.dto.TagRequest
import com.xadmin.android.data.repository.TaxonomyRepository
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch

data class TaxonomyUiState<T>(
    val items: UiState<List<T>> = UiState.Loading,
    val busy: Boolean = false,
    val message: String? = null,
)

class CategoryViewModel(private val repository: TaxonomyRepository) : ViewModel() {

    private val _ui = MutableStateFlow(TaxonomyUiState<CategoryDto>())
    val ui = _ui.asStateFlow()

    init { load() }

    fun load() {
        viewModelScope.launch {
            _ui.update { it.copy(items = UiState.Loading) }
            when (val r = repository.categories()) {
                is ApiResult.Success -> _ui.update { it.copy(items = r.data.toUiState()) }
                is ApiResult.Failure -> _ui.update { it.copy(items = UiState.Error(r.message)) }
            }
        }
    }

    fun save(id: Int?, name: String, description: String) {
        if (name.isBlank()) {
            _ui.update { it.copy(message = "名称不能为空") }
            return
        }
        viewModelScope.launch {
            _ui.update { it.copy(busy = true) }
            val request = CategoryRequest(name = name, description = description)
            val result = if (id == null) repository.createCategory(request)
            else repository.updateCategory(id, request)
            _ui.update {
                it.copy(busy = false, message = (result as? ApiResult.Failure)?.message ?: "已保存")
            }
            if (result is ApiResult.Success) load()
        }
    }

    fun delete(id: Int) {
        viewModelScope.launch {
            when (val r = repository.deleteCategory(id)) {
                is ApiResult.Success -> load()
                is ApiResult.Failure -> _ui.update { it.copy(message = r.message) }
            }
        }
    }

    fun consumeMessage() = _ui.update { it.copy(message = null) }

    companion object {
        fun factory(container: AppContainer) = viewModelFactory {
            initializer { CategoryViewModel(container.taxonomyRepository) }
        }
    }
}

class TagViewModel(private val repository: TaxonomyRepository) : ViewModel() {

    private val _ui = MutableStateFlow(TaxonomyUiState<TagDto>())
    val ui = _ui.asStateFlow()

    init { load() }

    fun load() {
        viewModelScope.launch {
            _ui.update { it.copy(items = UiState.Loading) }
            when (val r = repository.tags()) {
                is ApiResult.Success -> _ui.update { it.copy(items = r.data.toUiState()) }
                is ApiResult.Failure -> _ui.update { it.copy(items = UiState.Error(r.message)) }
            }
        }
    }

    fun save(id: Int?, name: String) {
        if (name.isBlank()) {
            _ui.update { it.copy(message = "名称不能为空") }
            return
        }
        viewModelScope.launch {
            _ui.update { it.copy(busy = true) }
            val result = if (id == null) repository.createTag(TagRequest(name))
            else repository.updateTag(id, TagRequest(name))
            _ui.update {
                it.copy(busy = false, message = (result as? ApiResult.Failure)?.message ?: "已保存")
            }
            if (result is ApiResult.Success) load()
        }
    }

    fun delete(id: Int) {
        viewModelScope.launch {
            when (val r = repository.deleteTag(id)) {
                is ApiResult.Success -> load()
                is ApiResult.Failure -> _ui.update { it.copy(message = r.message) }
            }
        }
    }

    fun consumeMessage() = _ui.update { it.copy(message = null) }

    companion object {
        fun factory(container: AppContainer) = viewModelFactory {
            initializer { TagViewModel(container.taxonomyRepository) }
        }
    }
}
