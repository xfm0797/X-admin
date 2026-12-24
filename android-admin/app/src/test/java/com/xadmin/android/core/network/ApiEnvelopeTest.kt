package com.xadmin.android.core.network

import com.xadmin.android.data.dto.ContentDto
import com.xadmin.android.data.dto.LoginResult
import com.xadmin.android.data.dto.PageData
import kotlinx.serialization.json.Json
import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Test

/** 与后端 {code,message,data} 信封及分页字段的解析契约 */
class ApiEnvelopeTest {

    // 与 ApiClient 中一致的解析配置：后端新增字段不崩客户端
    private val json = Json {
        ignoreUnknownKeys = true
        explicitNulls = false
        coerceInputValues = true
    }

    @Test
    fun `成功信封解析出 data`() {
        val raw = """{"code":0,"message":"ok","data":{"token":"abc123","nickname":"管理员","expiresAt":0}}"""
        val res = json.decodeFromString<ApiResponse<LoginResult>>(raw)
        assertEquals(ApiResponse.OK, res.code)
        assertEquals("abc123", res.data?.token)
        assertEquals("管理员", res.data?.nickname)
    }

    @Test
    fun `失败信封 data 为 null 且 code 等于状态码`() {
        val res = json.decodeFromString<ApiResponse<LoginResult>>("""{"code":401,"message":"用户名或密码错误","data":null}""")
        assertEquals(401, res.code)
        assertEquals("用户名或密码错误", res.message)
        assertNull(res.data)
    }

    @Test
    fun `未知字段被忽略`() {
        val raw = """{"code":0,"message":"ok","traceId":"x","data":{"token":"t","futureField":1}}"""
        val res = json.decodeFromString<ApiResponse<LoginResult>>(raw)
        assertEquals("t", res.data?.token)
    }

    @Test
    fun `分页字段 per_page 映射到 perPage 并计算 hasMore`() {
        val raw = """
            {"items":[{"id":1,"title":"A","category_name":"默认","tags":[]},
                      {"id":2,"title":"B","category_name":null,"tags":[{"id":3,"name":"php"}]}],
             "total":7,"page":1,"per_page":2}
        """.trimIndent()
        val page = json.decodeFromString<PageData<ContentDto>>(raw)
        assertEquals(2, page.items.size)
        assertEquals(2, page.perPage)
        assertEquals(7, page.total)
        assertTrue(page.hasMore)
        assertEquals("默认", page.items[0].categoryName)
        assertNull(page.items[1].categoryName)
        assertEquals("php", page.items[1].tags.single().name)
    }

    @Test
    fun `最后一页 hasMore 为 false`() {
        val page = json.decodeFromString<PageData<ContentDto>>("""{"items":[],"total":2,"page":1,"per_page":2}""")
        assertFalse(page.hasMore)
        assertTrue(page.items.isEmpty())
    }
}
