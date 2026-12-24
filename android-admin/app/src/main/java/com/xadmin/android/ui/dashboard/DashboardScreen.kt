package com.xadmin.android.ui.dashboard

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.material3.Button
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp

/**
 * 临时首页：提供各模块入口，第 6 步替换为真正的仪表盘（统计卡片 + 最近更新 + 静态生成）。
 */
@Composable
fun DashboardScreen(onNavigate: (String) -> Unit) {
    Surface(modifier = Modifier.fillMaxSize()) {
        Column(
            modifier = Modifier.fillMaxSize().padding(24.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            Text("X-admin 管理端", style = MaterialTheme.typography.headlineSmall)
            Text("仪表盘将在第 6 步实现，先从这里进入各模块。",
                style = MaterialTheme.typography.bodyMedium,
                color = MaterialTheme.colorScheme.onSurfaceVariant)
            listOf(
                "文章管理" to "articles",
                "分类管理" to "categories",
                "标签管理" to "tags",
                "媒体库" to "media",
                "设置" to "settings",
            ).forEach { (label, route) ->
                Button(onClick = { onNavigate(route) }, modifier = Modifier.fillMaxWidth()) {
                    Text(label)
                }
            }
        }
    }
}
