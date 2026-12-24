package com.xadmin.android.core.network

import kotlinx.serialization.SerializationException
import retrofit2.HttpException
import java.io.IOException

/** Repository 层统一返回结果，ViewModel 再映射为 UiState */
sealed interface ApiResult<out T> {
    data class Success<T>(val data: T) : ApiResult<T>
    data class Failure(val code: Int, val message: String, val cause: Throwable? = null) : ApiResult<Nothing>
}

/** 有 data 的请求 */
suspend fun <T> apiCall(block: suspend () -> ApiResponse<T>): ApiResult<T> = try {
    val res = block()
    when {
        res.code == ApiResponse.CODE_OK && res.data != null -> ApiResult.Success(res.data)
        res.code == ApiResponse.CODE_OK -> ApiResult.Failure(res.code, "响应数据为空")
        else -> ApiResult.Failure(res.code, res.message.ifBlank { "请求失败（${res.code}）" })
    }
} catch (e: Throwable) {
    e.toFailure()
}

/** 无 data 的请求（删除、开关切换等），仅判断 code */
suspend fun apiCallUnit(block: suspend () -> ApiResponse<Unit>): ApiResult<Unit> = try {
    val res = block()
    if (res.code == ApiResponse.CODE_OK) ApiResult.Success(Unit)
    else ApiResult.Failure(res.code, res.message.ifBlank { "请求失败（${res.code}）" })
} catch (e: Throwable) {
    e.toFailure()
}

private fun Throwable.toFailure(): ApiResult.Failure = when (this) {
    is HttpException -> ApiResult.Failure(code(), "HTTP ${code()}：${message()}", this)
    is IOException -> ApiResult.Failure(-1, "网络连接失败，请检查服务器地址与网络", this)
    is SerializationException -> ApiResult.Failure(-2, "响应解析失败：${message}", this)
    else -> ApiResult.Failure(-3, message ?: "未知错误", this)
}
