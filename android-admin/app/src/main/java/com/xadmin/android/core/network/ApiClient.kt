package com.xadmin.android.core.network

import com.jakewharton.retrofit2.converter.kotlinx.serialization.asConverterFactory
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import kotlinx.serialization.json.Json
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.logging.HttpLoggingInterceptor
import retrofit2.Retrofit
import java.io.IOException
import java.net.URI
import java.util.concurrent.TimeUnit

/**
 * Retrofit 工厂。服务器地址由用户在登录页填写（DataStore 持久化），
 * 地址变化时重新 create() 即可。
 */
object ApiClient {

    /** 子目录部署（https://host/x-admin/）与根部署（https://host/）两种常见形态 */
    private const val API_SEGMENT = "api/v1"
    private const val SUBDIR_PATH = "x-admin/$API_SEGMENT/"
    private const val ROOT_PATH = "$API_SEGMENT/"

    private val json = Json {
        ignoreUnknownKeys = true   // 后端新增字段不崩客户端
        explicitNulls = false
        coerceInputValues = true
    }

    /** 补协议、去末尾斜杠，得到站点根地址 */
    fun serverRoot(server: String): String {
        var s = server.trim().trimEnd('/')
        if (s.isNotEmpty() && !s.startsWith("http://") && !s.startsWith("https://")) {
            s = "http://$s"
        }
        return s
    }

    /**
     * 候选 API 根地址：
     * - 用户填的地址已带 api/v1（如 https://host/x-admin/api/v1）：直接复用，避免重复拼接
     * - 用户填的地址已带子目录（如 https://host/x-admin）：补 api/v1/
     * - 只填域名：先试子目录部署，再试站点根部署
     */
    fun candidates(server: String): List<String> {
        val root = serverRoot(server)
        val path = runCatching { URI(root).path.orEmpty() }.getOrDefault("").trim('/')
        return when {
            path == API_SEGMENT || path.endsWith("/$API_SEGMENT") -> listOf("$root/")
            path.isNotEmpty() -> listOf("$root/$ROOT_PATH")
            else -> listOf("$root/$SUBDIR_PATH", "$root/$ROOT_PATH")
        }
    }

    /** 未探测时的默认根：候选列表中的第一个 */
    fun baseUrl(server: String): String = candidates(server).first()

    /** 探测结果：命中 API / 明确不是 API（路径或响应不符）/ 网络异常（与“地址填错”区分） */
    enum class ProbeResult { FOUND, NOT_API, NETWORK_ERROR }

    private val probeClient by lazy {
        OkHttpClient.Builder()
            .connectTimeout(6, TimeUnit.SECONDS)
            .readTimeout(6, TimeUnit.SECONDS)
            .build()
    }

    /**
     * 探测某个候选根是否为真实 API：未带 Token 访问 site 应当返回 401 + code 信封。
     * 部署路径填错时后端通常返回 404 HTML，据此排除；连不上则单独报告，避免误导成地址错误。
     */
    suspend fun probe(base: String): ProbeResult = withContext(Dispatchers.IO) {
        val request = runCatching { Request.Builder().url(base + "site").get().build() }
            .getOrNull() ?: return@withContext ProbeResult.NOT_API
        try {
            probeClient.newCall(request).execute().use { resp ->
                val body = resp.body?.string().orEmpty()
                if (resp.code == 401 && body.contains("\"code\"")) ProbeResult.FOUND else ProbeResult.NOT_API
            }
        } catch (_: IOException) {
            ProbeResult.NETWORK_ERROR
        }
    }

    /** 已确定 API 根地址时直接构建（登录探测成功后保存的地址走这里） */
    fun createForBase(
        base: String,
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
            .baseUrl(base)
            .client(client)
            .addConverterFactory(json.asConverterFactory("application/json".toMediaType()))
            .build()
            .create(XAdminApi::class.java)
    }
}
