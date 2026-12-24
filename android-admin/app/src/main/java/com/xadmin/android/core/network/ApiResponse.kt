package com.xadmin.android.core.network

import kotlinx.serialization.Serializable

/**
 * 统一响应信封：{ code, message, data }
 *
 * code == 0 表示成功，其余为业务/HTTP 错误码（401 未授权、403 禁止、422 参数错误等）。
 *
 * 后端 `/x-admin/api/v1/` 已实现该信封；旧 `?r=` 接口为 {ok,data}，本客户端仅使用 v1。
 */
@Serializable
data class ApiResponse<T>(
    val code: Int = CODE_OK,
    val message: String = "",
    val data: T? = null,
) {
    companion object {
        const val CODE_OK = 0
        const val CODE_UNAUTHORIZED = 401
    }
}
