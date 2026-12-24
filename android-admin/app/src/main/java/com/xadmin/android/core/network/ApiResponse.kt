package com.xadmin.android.core.network

import kotlinx.serialization.Serializable

/**
 * 后端 `/x-admin/api/v1/` 统一信封：{code, message, data}
 * code == 0 表示成功；失败时 code 等于 HTTP 状态码（401/403/404/422/500 等）。
 */
@Serializable
data class ApiResponse<T>(
    val code: Int = 0,
    val message: String = "",
    val data: T? = null,
) {
    companion object {
        const val OK = 0
    }
}
