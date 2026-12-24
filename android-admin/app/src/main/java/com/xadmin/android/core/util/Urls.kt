package com.xadmin.android.core.util

/** 后端返回的是相对路径（如 uploads/2026/12/a.jpg），需要拼上站点根地址 */
fun absoluteUrl(server: String, path: String): String = when {
    path.isBlank() -> ""
    path.startsWith("http://") || path.startsWith("https://") -> path
    else -> "${server.trimEnd('/')}/${path.trimStart('/')}"
}
