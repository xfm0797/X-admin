package com.xadmin.android.ui.settings

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import com.xadmin.android.core.AppContainer
import com.xadmin.android.core.network.ApiResult
import com.xadmin.android.data.dto.PluginDto
import com.xadmin.android.data.dto.SiteSettingsDto
import com.xadmin.android.data.dto.ThemeDto
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch

data class SettingsUiState(
    val settings: SiteSettingsDto = SiteSettingsDto(),
    val themes: List<ThemeDto> = emptyList(),
    val plugins: List<PluginDto> = emptyList(),
    val loading: Boolean = true,
    val saving: Boolean = false,
    val message: String? = null,
    val loggedOut: Boolean = false,
)

class SettingsViewModel(private val container: AppContainer) : ViewModel() {

    private val repository = container.settingsRepository

    private val _ui = MutableStateFlow(SettingsUiState())
    val ui = _ui.asStateFlow()

    init { load() }

    fun load() {
        viewModelScope.launch {
            _ui.update { it.copy(loading = true) }
            when (val r = repository.settings()) {
                is ApiResult.Success -> _ui.update { it.copy(settings = r.data, loading = false) }
                is ApiResult.Failure -> _ui.update { it.copy(loading = false, message = r.message) }
            }
            // 主题/插件为可选能力，失败不阻塞设置页
            when (val r = repository.themes()) {
                is ApiResult.Success -> _ui.update { it.copy(themes = r.data) }
                is ApiResult.Failure -> Unit
            }
            when (val r = repository.plugins()) {
                is ApiResult.Success -> _ui.update { it.copy(plugins = r.data) }
                is ApiResult.Failure -> Unit
            }
        }
    }

    fun onSettingsChange(settings: SiteSettingsDto) = _ui.update { it.copy(settings = settings) }

    fun save() {
        viewModelScope.launch {
            _ui.update { it.copy(saving = true) }
            when (val r = repository.save(_ui.value.settings)) {
                is ApiResult.Success -> _ui.update { it.copy(saving = false, message = "设置已保存") }
                is ApiResult.Failure -> _ui.update { it.copy(saving = false, message = r.message) }
            }
        }
    }

    fun activateTheme(name: String) {
        viewModelScope.launch {
            when (val r = repository.activateTheme(name)) {
                is ApiResult.Success -> _ui.update {
                    it.copy(
                        settings = it.settings.copy(theme = name),
                        themes = it.themes.map { t -> t.copy(active = t.name == name) },
                        message = "主题已切换，静态页已重建",
                    )
                }
                is ApiResult.Failure -> _ui.update { it.copy(message = r.message) }
            }
        }
    }

    fun togglePlugin(name: String, enabled: Boolean) {
        viewModelScope.launch {
            when (val r = repository.togglePlugin(name, enabled)) {
                is ApiResult.Success -> _ui.update {
                    it.copy(
                        plugins = it.plugins.map { p -> if (p.name == name) p.copy(enabled = enabled) else p },
                        message = if (enabled) "插件已启用" else "插件已停用",
                    )
                }
                is ApiResult.Failure -> _ui.update { it.copy(message = r.message) }
            }
        }
    }

    fun logout() {
        viewModelScope.launch {
            container.authRepository.logout()
            _ui.update { it.copy(loggedOut = true) }
        }
    }

    fun consumeMessage() = _ui.update { it.copy(message = null) }

    companion object {
        fun factory(container: AppContainer) = viewModelFactory {
            initializer { SettingsViewModel(container) }
        }
    }
}
