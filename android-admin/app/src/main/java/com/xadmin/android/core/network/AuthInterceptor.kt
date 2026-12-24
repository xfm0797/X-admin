package com.xadmin.android.core.network

import okhttp3.Interceptor
import okhttp3.Response

/** 统一注入 Bearer Token；未登录（token 为空）时不加头，由服务端返回 401 */
class AuthInterceptor(private val tokenProvider: () -> String?) : Interceptor {

    override fun intercept(chain: Interceptor.Chain): Response {
        val request = chain.request()
        val token = tokenProvider().orEmpty()
        if (token.isBlank() || request.header("Authorization") != null) {
            return chain.proceed(request)
        }
        return chain.proceed(
            request.newBuilder().header("Authorization", "Bearer $token").build()
        )
    }
}
