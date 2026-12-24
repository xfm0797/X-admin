package com.xadmin.android.data.dto

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

/** 分页响应：与后端 items/total/page/per_page 对应 */
@Serializable
data class PageData<T>(
    val items: List<T> = emptyList(),
    val total: Int = 0,
    val page: Int = 1,
    @SerialName("per_page") val perPage: Int = 20,
) {
    val hasMore: Boolean get() = page * perPage < total
}
