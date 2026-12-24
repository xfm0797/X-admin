package com.xadmin.android.data.dto

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

@Serializable
data class MediaDto(
    val id: Long = 0,
    val name: String = "",
    val url: String = "",
    val path: String = "",
    val size: Long = 0,
    val mime: String = "",
    @SerialName("is_image") val isImage: Boolean = false,
    @SerialName("created_at") val createdAt: String = "",
)
