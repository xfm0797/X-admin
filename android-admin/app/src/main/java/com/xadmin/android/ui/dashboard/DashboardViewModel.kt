package com.xadmin.android.ui.dashboard

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import com.xadmin.android.core.AppContainer
import com.xadmin.android.core.network.ApiResult
import com.xadmin.android.core.ui.UiState
import com.xadmin.android.core.ui.toUiState
import com.xadmin.android.data.dto.BuildResultDto
import com.xadmin.android.data.dto.ContentDto
import com.xadmin.android.data.dto.DashboardStatsDto
import com.xadmin.android.data.repository.DashboardRepository
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch

/** 静态生成状态：后端一次性返回结果，无进度流，Running 仅表示请求进行中 */
sealed interface BuildState {
    data object Idle : BuildState
    data object Running : BuildState
    data class Success(val result: BuildResultDto) : BuildState
    data class Error(val message: String) : BuildState
}

data class DashboardUiState(
    val siteTitle: String = "",
    val stats: DashboardStatsDto = DashboardStatsDto(),
    val recent: UiState<List<ContentDto>> = UiState.Loading,
    val build: BuildState = BuildState.Idle,
    val refreshing: Boolean = false,
)

class DashboardViewModel(private val repository: DashboardRepository) : ViewModel() {

    private val _ui = MutableStateFlow(DashboardUiState())
    val ui = _ui.asStateFlow()

    init { refresh() }

    fun refresh() {
        viewModelScope.launch {
            _ui.update { it.copy(refreshing = true) }
            when (val r = repository.site()) {
                is ApiResult.Success -> _ui.update {
                    it.copy(siteTitle = r.data.site.siteTitle, stats = r.data.stats)
                }
                is ApiResult.Failure -> _ui.update { it.copy(recent = UiState.Error(r.message)) }
            }
            when (val r = repository.recent()) {
                is ApiResult.Success -> _ui.update { it.copy(recent = r.data.toUiState()) }
                is ApiResult.Failure -> _ui.update { it.copy(recent = UiState.Error(r.message)) }
            }
            _ui.update { it.copy(refreshing = false) }
        }
    }

    fun buildStatic() {
        if (_ui.value.build is BuildState.Running) return
        viewModelScope.launch {
            _ui.update { it.copy(build = BuildState.Running) }
            when (val r = repository.build()) {
                is ApiResult.Success -> _ui.update { it.copy(build = BuildState.Success(r.data)) }
                is ApiResult.Failure -> _ui.update { it.copy(build = BuildState.Error(r.message)) }
            }
        }
    }

    companion object {
        fun factory(container: AppContainer) = viewModelFactory {
            initializer { DashboardViewModel(container.dashboardRepository) }
        }
    }
}
