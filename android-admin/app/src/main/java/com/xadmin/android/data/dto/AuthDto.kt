package com.xadmin.android.data.dto

import kotlinx.serialization.Serializable

/**
 * TODO(后端)：账号密码换 token 的接口尚未实现（目前 token 在后台设置页手工生成），
 * 暂时由 MockXAdminApi 提供，契约固定为 POST auth/login。
 */
@Serializable
data class LoginRequest(
    val server: String,
    val username: String,
    val password: String,
)

@Serializable
data class LoginResult(
    val token: String,
    val nickname: String = "",
    val expiresAt: Long = 0L,
)
