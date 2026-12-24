package com.xadmin.android.core.network

import okhttp3.Interceptor
import okhttp3.Response

/**
 * 401 全局处理：清理本地会话并跳转登录页。
 * 回调由上层注入（第 3 步：SessionManager.logout() + 导航到 Route.Login 并清空返回栈），
 * 网络层不直接依赖导航，避免循环依赖。
 */
class UnauthorizedInterceptor(
    private val onUnauthorized: () -> Unit,
) : Interceptor {

    override fun intercept(chain: Interceptor.Chain): Response {
        val response = chain.proceed(chain.request())
        if (response.code == ApiResponse.CODE_UNAUTHORIZED) {
            onUnauthorized()
        }
        return response
    }
}
