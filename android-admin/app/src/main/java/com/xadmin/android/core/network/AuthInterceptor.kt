package com.xadmin.android.core.network

import okhttp3.Interceptor
import okhttp3.Response

/** 统一注入 Bearer Token；token 为空（未登录）时不加头，由服务端返回 401 */
class AuthInterceptor(
    private val tokenProvider: () -> String?,
) : Interceptor {

    override fun intercept(chain: Interceptor.Chain): Response {
        val original = chain.request()
        val token = tokenProvider().orEmpty()
        if (token.isBlank() || original.header("Authorization") != null) {
            return chain.proceed(original)
        }
        val request = original.newBuilder()
            .header("Authorization", "Bearer $token")
            .build()
        return chain.proceed(request)
    }
}
