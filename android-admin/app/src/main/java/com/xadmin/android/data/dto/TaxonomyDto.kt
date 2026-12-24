package com.xadmin.android.data.dto

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

@Serializable
data class CategoryDto(
    val id: Int = 0,
    val name: String = "",
    val slug: String = "",
    val description: String = "",
    @SerialName("parent_id") val parentId: Int = 0,
    val sort: Int = 0,
    @SerialName("article_count") val articleCount: Int = 0,
)

@Serializable
data class CategoryRequest(
    val name: String,
    val slug: String? = null,
    val description: String = "",
    @SerialName("parent_id") val parentId: Int = 0,
    val sort: Int = 0,
)

@Serializable
data class TagDto(
    val id: Int = 0,
    val name: String = "",
    val slug: String = "",
    @SerialName("article_count") val articleCount: Int = 0,
)

@Serializable
data class TagRequest(
    val name: String,
)

@Serializable
data class CategoryListDto(val items: List<CategoryDto> = emptyList())

@Serializable
data class TagListDto(val items: List<TagDto> = emptyList())
