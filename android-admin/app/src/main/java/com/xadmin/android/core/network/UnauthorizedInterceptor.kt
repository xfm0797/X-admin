package com.xadmin.android.core.network

import okhttp3.Interceptor
import okhttp3.Response

/**
 * 401 全局处理：清理本地会话并跳转登录页。
 * 回调由 AppContainer 注入（清 DataStore + 发事件），网络层不依赖导航。
 */
class UnauthorizedInterceptor(private val onUnauthorized: () -> Unit) : Interceptor {

    override fun intercept(chain: Interceptor.Chain): Response {
        val response = chain.proceed(chain.request())
        if (response.code == 401) onUnauthorized()
        return response
    }
}
