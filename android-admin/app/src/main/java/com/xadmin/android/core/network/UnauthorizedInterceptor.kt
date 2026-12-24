package com.xadmin.android.core.network

import okhttp3.Interceptor
import okhttp3.Response

/**
 * 401/403 全局处理：后端约定 401=未带 Token、403=Token 无效，两者都清理本地会话并跳登录页。
 * 回调由 AppContainer 注入（清 DataStore + 发事件），网络层不依赖导航。
 */
class UnauthorizedInterceptor(private val onUnauthorized: () -> Unit) : Interceptor {

    override fun intercept(chain: Interceptor.Chain): Response {
        val response = chain.proceed(chain.request())
        if (response.code == 401 || response.code == 403) onUnauthorized()
        return response
    }
}
