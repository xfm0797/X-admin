package com.xadmin.android.data.dto

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

@Serializable
data class ContentDto(
    val id: Long = 0,
    val type: String = "article",
    val title: String = "",
    val slug: String = "",
    val excerpt: String = "",
    @SerialName("content_md") val contentMd: String = "",
    @SerialName("content_html") val contentHtml: String = "",
    val cover: String = "",
    val status: String = "draft",
    @SerialName("category_id") val categoryId: Int = 0,
    @SerialName("category_name") val categoryName: String? = null,
    @SerialName("published_at") val publishedAt: String = "",
    @SerialName("updated_at") val updatedAt: String = "",
    val views: Int = 0,
    val tags: List<TagDto> = emptyList(),
)

/** 新建/更新文章请求体：仅提交编辑页允许修改的字段 */
@Serializable
data class ContentRequest(
    val title: String,
    val slug: String? = null,
    @SerialName("content_md") val contentMd: String = "",
    val excerpt: String = "",
    val cover: String = "",
    val status: String = "draft",
    val type: String = "article",
    @SerialName("category_id") val categoryId: Int = 0,
    @SerialName("tag_ids") val tagIds: List<Int> = emptyList(),
)
