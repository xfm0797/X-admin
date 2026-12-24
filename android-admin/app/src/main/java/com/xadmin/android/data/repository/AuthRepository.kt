package com.xadmin.android.data.repository

import com.xadmin.android.core.AppContainer
import com.xadmin.android.core.network.ApiClient
import com.xadmin.android.core.network.ApiResult
import com.xadmin.android.core.network.apiCall
import com.xadmin.android.core.storage.Session
import com.xadmin.android.data.dto.LoginRequest
import com.xadmin.android.data.dto.LoginResult
import kotlinx.coroutines.flow.Flow

class AuthRepository(private val container: AppContainer) {

    val session: Flow<Session?> = container.sessionManager.session

    /** 上次填写的服务器地址，用于登录页回填 */
    fun suggestedServer(): String = container.sessionManager.server()

    suspend fun login(server: String, username: String, password: String): ApiResult<LoginResult> {
        // 登录请求本身不带 token，401 也不需要触发全局登出
        val api = if (AppContainer.USE_MOCK) {
            container.api()
        } else {
            ApiClient.create(server, tokenProvider = { null }, onUnauthorized = {})
        }
        val result = apiCall { api.login(LoginRequest(server, username, password)) }
        if (result is ApiResult.Success) {
            container.sessionManager.save(server, result.data.token, result.data.nickname)
            container.resetApi()
        }
        return result
    }

    suspend fun logout() {
        container.sessionManager.clear()
        container.resetApi()
    }
}
