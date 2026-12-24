package com.xadmin.android.core.util

import org.junit.Assert.assertEquals
import org.junit.Test

/** 站点根地址与后端相对资源路径的拼接规则 */
class UrlsTest {

    @Test
    fun `空路径返回空串`() {
        assertEquals("", absoluteUrl("http://192.168.1.10:8000", ""))
        assertEquals("", absoluteUrl("http://192.168.1.10:8000", "   "))
    }

    @Test
    fun `已是绝对地址时原样返回`() {
        assertEquals("https://cdn.example.com/a.png", absoluteUrl("http://192.168.1.10:8000", "https://cdn.example.com/a.png"))
        assertEquals("http://cdn.example.com/a.png", absoluteUrl("http://192.168.1.10:8000", "http://cdn.example.com/a.png"))
    }

    @Test
    fun `相对路径拼接站点根`() {
        assertEquals(
            "http://192.168.1.10:8000/uploads/2026/12/a.png",
            absoluteUrl("http://192.168.1.10:8000", "uploads/2026/12/a.png"),
        )
    }

    @Test
    fun `站点根带子目录或尾部斜杠时不产生双斜杠`() {
        assertEquals(
            "https://example.com/x-admin/uploads/a.png",
            absoluteUrl("https://example.com/x-admin/", "/uploads/a.png"),
        )
        assertEquals(
            "https://example.com/uploads/a.png",
            absoluteUrl("https://example.com/", "uploads/a.png"),
        )
    }
}
