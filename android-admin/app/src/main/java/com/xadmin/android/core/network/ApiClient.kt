package com.xadmin.android.core.network

import com.jakewharton.retrofit2.converter.kotlinx.serialization.asConverterFactory
import kotlinx.serialization.json.Json
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.OkHttpClient
import okhttp3.logging.HttpLoggingInterceptor
import retrofit2.Retrofit
import java.util.concurrent.TimeUnit

/**
 * Retrofit 工厂。服务器地址由用户在登录页填写（DataStore 持久化），
 * 地址变化时重新 create() 即可。
 */
object ApiClient {

    /** 后端 v1 接口在站点根下的固定路径 */
    const val API_PATH = "x-admin/api/v1/"

    private val json = Json {
        ignoreUnknownKeys = true   // 后端新增字段不崩客户端
        explicitNulls = false
        coerceInputValues = true
    }

    /** 归一化：补协议、去末尾斜杠、拼 API 路径 */
    fun baseUrl(server: String): String {
        var s = server.trim().trimEnd('/')
        if (s.isNotEmpty() && !s.startsWith("http://") && !s.startsWith("https://")) {
            s = "http://$s"
        }
        return "$s/$API_PATH"
    }

    fun create(
        server: String,
        tokenProvider: () -> String?,
        onUnauthorized: () -> Unit,
    ): XAdminApi {
        val client = OkHttpClient.Builder()
            .addInterceptor(AuthInterceptor(tokenProvider))
            .addInterceptor(UnauthorizedInterceptor(onUnauthorized))
            .addInterceptor(HttpLoggingInterceptor().apply {
                level = HttpLoggingInterceptor.Level.BASIC
            })
            .connectTimeout(15, TimeUnit.SECONDS)
            .readTimeout(60, TimeUnit.SECONDS)   // 静态生成可能较慢
            .writeTimeout(60, TimeUnit.SECONDS)  // 图片上传
            .build()

        return Retrofit.Builder()
            .baseUrl(baseUrl(server))
            .client(client)
            .addConverterFactory(json.asConverterFactory("application/json".toMediaType()))
            .build()
            .create(XAdminApi::class.java)
    }
}
