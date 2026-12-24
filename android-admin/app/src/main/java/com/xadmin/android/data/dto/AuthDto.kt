package com.xadmin.android.data.dto

import kotlinx.serialization.Serializable

/** POST auth/login 请求体；server 仅用于本地记录，服务端忽略该字段 */
@Serializable
data class LoginRequest(
    val username: String,
    val password: String,
)

@Serializable
data class LoginResult(
    val token: String = "",
    val nickname: String = "",
    val expiresAt: Long = 0L,
)
