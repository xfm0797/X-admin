package com.xadmin.android.ui.dashboard

import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.*
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontFamily
import androidx.compose.ui.tooling.preview.Preview
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import com.xadmin.android.core.ui.UiState
import com.xadmin.android.data.dto.BuildResultDto
import com.xadmin.android.data.dto.ContentDto
import com.xadmin.android.data.dto.DashboardStatsDto
import com.xadmin.android.ui.theme.XAdminTheme

@Composable
fun DashboardScreen(
    viewModel: DashboardViewModel,
    onNavigate: (String) -> Unit,
    onEditArticle: (Long) -> Unit,
) {
    val state by viewModel.ui.collectAsStateWithLifecycle()
    DashboardContent(
        state = state,
        onBuild = viewModel::buildStatic,
        onNavigate = onNavigate,
        onEditArticle = onEditArticle,
    )
}

/** 无状态内容：便于 @Preview 与 UI 测试 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun DashboardContent(
    state: DashboardUiState,
    onBuild: () -> Unit,
    onNavigate: (String) -> Unit,
    onEditArticle: (Long) -> Unit,
) {
    Scaffold(
        topBar = { TopAppBar(title = { Text(state.siteTitle.ifBlank { "X-admin 管理端" }) }) },
    ) { padding ->
        Column(
            modifier = Modifier.padding(padding).fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(16.dp),
        ) {
            // 统计卡片
            StatsGrid(state.stats)

            // 一键生成静态站
            BuildCard(build = state.build, onBuild = viewModel::buildStatic)

            // 最近更新
            Card {
                Column(modifier = Modifier.padding(16.dp)) {
                    Text("最近更新", style = MaterialTheme.typography.titleMedium)
                    when (val recent = state.recent) {
                        is UiState.Loading -> CircularProgressIndicator(modifier = Modifier.padding(top = 12.dp))
                        is UiState.Error -> Text(recent.message, modifier = Modifier.padding(top = 12.dp))
                        UiState.Empty -> Text("暂无文章", modifier = Modifier.padding(top = 12.dp))
                        is UiState.Success -> recent.data.forEach { article ->
                            ListItem(
                                headlineContent = { Text(article.title, maxLines = 1) },
                                supportingContent = {
                                    Text("${if (article.status == "published") "已发布" else "草稿"} · ${article.updatedAt}")
                                },
                                modifier = Modifier.clickable { onEditArticle(article.id) },
                            )
                        }
                    }
                }
            }

            // 模块入口
            Card {
                Column(modifier = Modifier.padding(16.dp)) {
                    Text("内容运营", style = MaterialTheme.typography.titleMedium)
                    Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                        TextButton(onClick = { onNavigate("articles") }) { Text("文章") }
                        TextButton(onClick = { onNavigate("categories") }) { Text("分类") }
                        TextButton(onClick = { onNavigate("tags") }) { Text("标签") }
                        TextButton(onClick = { onNavigate("media") }) { Text("媒体") }
                        TextButton(onClick = { onNavigate("settings") }) { Text("设置") }
                    }
                }
            }
        }
    }
}

@Composable
private fun StatsGrid(stats: DashboardStatsDto) {
    Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            StatCard("文章总数", stats.articles, Modifier.weight(1f))
            StatCard("已发布", stats.published, Modifier.weight(1f))
            StatCard("草稿", stats.drafts, Modifier.weight(1f))
        }
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            StatCard("单页", stats.pages, Modifier.weight(1f))
            StatCard("分类/标签", "${stats.categories}/${stats.tags}", Modifier.weight(1f))
            StatCard("总阅读量", stats.totalViews, Modifier.weight(1f))
        }
    }
}

@Composable
private fun StatCard(label: String, value: Any, modifier: Modifier = Modifier) {
    Card(modifier = modifier) {
        Column(modifier = Modifier.padding(12.dp)) {
            Text(value.toString(), style = MaterialTheme.typography.headlineSmall)
            Text(label, style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }
}

@Composable
private fun BuildCard(build: BuildState, onBuild: () -> Unit) {
    Card {
        Column(modifier = Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            Text("静态站点", style = MaterialTheme.typography.titleMedium)
            Button(
                onClick = onBuild,
                enabled = build !is BuildState.Running,
                modifier = Modifier.fillMaxWidth(),
            ) {
                Text(if (build is BuildState.Running) "正在生成…" else "一键生成静态站")
            }
            when (build) {
                is BuildState.Running -> LinearProgressIndicator(modifier = Modifier.fillMaxWidth())
                is BuildState.Success -> {
                    Text(
                        "生成完成：${build.result.files} 个文件，耗时 ${build.result.durationMs / 1000.0}s",
                        color = MaterialTheme.colorScheme.primary,
                    )
                    if (build.result.log.isNotEmpty()) {
                        Column(
                            modifier = Modifier.fillMaxWidth().heightIn(max = 140.dp)
                                .verticalScroll(rememberScrollState()),
                        ) {
                            build.result.log.forEach { line ->
                                Text(line, fontFamily = FontFamily.Monospace,
                                    style = MaterialTheme.typography.bodySmall)
                            }
                        }
                    }
                }
                is BuildState.Error -> Text(
                    "生成失败：${build.message}",
                    color = MaterialTheme.colorScheme.error,
                )
                BuildState.Idle -> Text(
                    "将重新生成全部静态页面，期间请勿关闭应用",
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
            }
        }
    }
}

@Preview(showBackground = true)
@Composable
private fun DashboardContentPreview() {
    XAdminTheme {
        DashboardContent(
            state = DashboardUiState(
                siteTitle = "示例站点",
                stats = DashboardStatsDto(articles = 42, published = 38, drafts = 4, pages = 3, categories = 5, tags = 12, totalViews = 2048),
                recent = UiState.Success(
                    listOf(
                        ContentDto(id = 1, title = "第一篇示例文章", status = "published", updatedAt = "2026-12-24 10:00:00"),
                        ContentDto(id = 2, title = "草稿：下周选题", status = "draft", updatedAt = "2026-12-23 18:00:00"),
                    ),
                ),
                build = BuildState.Success(BuildResultDto(files = 37, log = listOf("index.html", "sitemap.xml"), durationMs = 1500)),
            ),
            onBuild = {}, onNavigate = {}, onEditArticle = {},
        )
    }
}
