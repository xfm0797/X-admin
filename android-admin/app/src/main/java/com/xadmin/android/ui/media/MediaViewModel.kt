package com.xadmin.android.ui.media

import android.content.Context
import android.net.Uri
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import com.xadmin.android.core.AppContainer
import com.xadmin.android.core.network.ApiResult
import com.xadmin.android.core.ui.UiState
import com.xadmin.android.core.ui.toUiState
import com.xadmin.android.data.dto.MediaDto
import com.xadmin.android.data.repository.MediaRepository
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch

data class MediaUiState(
    val items: UiState<List<MediaDto>> = UiState.Loading,
    val uploading: Boolean = false,
    val message: String? = null,
)

class MediaViewModel(private val repository: MediaRepository) : ViewModel() {

    private val _ui = MutableStateFlow(MediaUiState())
    val ui = _ui.asStateFlow()

    init { load() }

    fun load() {
        viewModelScope.launch {
            _ui.update { it.copy(items = UiState.Loading) }
            when (val r = repository.list(perPage = 60)) {
                is ApiResult.Success -> _ui.update { it.copy(items = r.data.items.toUiState()) }
                is ApiResult.Failure -> _ui.update { it.copy(items = UiState.Error(r.message)) }
            }
        }
    }

    fun upload(context: Context, uri: Uri) {
        viewModelScope.launch {
            _ui.update { it.copy(uploading = true) }
            when (val r = repository.upload(context, uri)) {
                is ApiResult.Success -> {
                    _ui.update { it.copy(uploading = false, message = "上传成功") }
                    load()
                }
                is ApiResult.Failure -> _ui.update { it.copy(uploading = false, message = r.message) }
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

    fun consumeMessage() = _ui.update { it.copy(message = null) }

    companion object {
        fun factory(container: AppContainer) = viewModelFactory {
            initializer { MediaViewModel(container.mediaRepository) }
        }
    }
}
