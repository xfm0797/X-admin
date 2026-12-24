package com.xadmin.android.ui.login

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import com.xadmin.android.core.network.ApiResult
import com.xadmin.android.data.repository.AuthRepository
import kotlinx.coroutines.flow.MutableSharedFlow
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.asSharedFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update
import kotlinx.coroutines.launch

data class LoginUiState(
    val server: String = "",
    val username: String = "",
    val password: String = "",
    val loading: Boolean = false,
    val error: String? = null,
) {
    val canSubmit: Boolean get() =
        server.isNotBlank() && username.isNotBlank() && password.isNotBlank() && !loading
}

class LoginViewModel(private val repository: AuthRepository) : ViewModel() {

    private val _ui = MutableStateFlow(LoginUiState(server = repository.suggestedServer()))
    val ui = _ui.asStateFlow()

    /** 登录成功事件，由页面收集后导航 */
    private val _success = MutableSharedFlow<Unit>()
    val success = _success.asSharedFlow()

    fun onServerChange(value: String) = _ui.update { it.copy(server = value, error = null) }
    fun onUsernameChange(value: String) = _ui.update { it.copy(username = value, error = null) }
    fun onPasswordChange(value: String) = _ui.update { it.copy(password = value, error = null) }

    fun login() {
        val state = _ui.value
        if (!state.canSubmit) return
        viewModelScope.launch {
            _ui.update { it.copy(loading = true, error = null) }
            when (val result = repository.login(state.server, state.username, state.password)) {
                is ApiResult.Success -> {
                    _ui.update { it.copy(loading = false) }
                    _success.emit(Unit)
                }
                is ApiResult.Failure ->
                    _ui.update { it.copy(loading = false, error = result.message) }
            }
        }
    }

    companion object {
        fun factory(repository: AuthRepository) = viewModelFactory {
            initializer { LoginViewModel(repository) }
        }
    }
}
