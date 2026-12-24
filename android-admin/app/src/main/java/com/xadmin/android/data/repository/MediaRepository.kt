package com.xadmin.android.data.repository

import android.content.Context
import android.net.Uri
import android.provider.OpenableColumns
import com.xadmin.android.core.AppContainer
import com.xadmin.android.core.network.ApiResult
import com.xadmin.android.core.network.apiCall
import com.xadmin.android.core.network.apiCallUnit
import com.xadmin.android.data.dto.MediaDto
import com.xadmin.android.data.dto.PageData
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.MultipartBody
import okhttp3.RequestBody.Companion.toRequestBody

class MediaRepository(private val container: AppContainer) {

    suspend fun list(page: Int = 1, perPage: Int = 60): ApiResult<PageData<MediaDto>> =
        apiCall { container.api().media(page, perPage) }

    /** 相册/拍照得到的 Uri → multipart（后端字段名 file，≤20MB） */
    suspend fun upload(context: Context, uri: Uri): ApiResult<MediaDto> {
        val resolver = context.contentResolver
        val bytes = resolver.openInputStream(uri)?.use { it.readBytes() }
            ?: return ApiResult.Failure(-1, "无法读取所选文件")
        val mime = resolver.getType(uri) ?: "image/jpeg"
        val name = resolver.query(uri, null, null, null, null)?.use { cursor ->
            val index = cursor.getColumnIndex(OpenableColumns.DISPLAY_NAME)
            if (index >= 0 && cursor.moveToFirst()) cursor.getString(index) else null
        } ?: "upload-${System.currentTimeMillis()}.jpg"

        val part = MultipartBody.Part.createFormData("file", name, bytes.toRequestBody(mime.toMediaType()))
        return apiCall { container.api().uploadMedia(part) }
    }

    suspend fun delete(id: Long): ApiResult<Unit> = apiCallUnit { container.api().deleteMedia(id) }
}
