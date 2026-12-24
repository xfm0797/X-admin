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
        // 先探测真实 API 根：站点可能部署在子目录（/x-admin/）或站点根
        val base = ApiClient.candidates(server).firstOrNull { ApiClient.probe(it) }
            ?: return ApiResult.Failure(
                404,
                "未找到 api/v1 接口，请确认服务器地址（如 https://域名 或 https://域名/x-admin）",
            )
        // 登录请求本身不带 token，401 也不应触发全局登出
        val api = ApiClient.createForBase(base, tokenProvider = { null }, onUnauthorized = {})
        val result = apiCall { api.login(LoginRequest(username, password)) }
        if (result is ApiResult.Success) {
            container.sessionManager.save(
                server = ApiClient.serverRoot(server),
                apiBase = base,
                token = result.data.token,
                nickname = result.data.nickname,
            )
            container.resetApi()
        }
        return result
    }

    suspend fun logout() {
        container.sessionManager.clear()
        container.resetApi()
    }
}
