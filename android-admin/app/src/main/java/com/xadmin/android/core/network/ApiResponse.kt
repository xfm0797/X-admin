package com.xadmin.android.core.network

import kotlinx.serialization.Serializable

/**
 * 统一响应信封：{ code, message, data }
 *
 * code == 0 表示成功，其余为业务/HTTP 错误码（401 未授权、403 禁止、422 参数错误等）。
 *
 * TODO(后端契约)：现有 PHP 后端返回的是 {"ok":true,"data":...} / {"ok":false,"error":{status,code,message}}，
 * 需要在后端增加 code/message/data 包装，或在 App 网关层做信封转换；转换完成前以本契约为准。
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
