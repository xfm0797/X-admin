package com.xadmin.android.data.local

import androidx.room.Entity
import androidx.room.PrimaryKey

/** 离线草稿：未提交到服务器的文章，联网后可手动同步 */
@Entity(tableName = "drafts")
data class DraftEntity(
    @PrimaryKey(autoGenerate = true) val localId: Long = 0,
    /** 已存在于服务器的文章 id；新建为 null */
    val remoteId: Long? = null,
    val title: String = "",
    val slug: String = "",
    val contentMd: String = "",
    val excerpt: String = "",
    val cover: String = "",
    val status: String = "draft",
    val categoryId: Int = 0,
    /** 逗号分隔的标签 id */
    val tagIds: String = "",
    val updatedAt: Long = System.currentTimeMillis(),
) {
    fun tagIdList(): List<Int> = tagIds.split(',').mapNotNull { it.trim().toIntOrNull() }
}
