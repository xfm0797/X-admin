package com.xadmin.android.ui.article

import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Add
import androidx.compose.material.icons.filled.Delete
import androidx.compose.material.icons.filled.Search
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import com.xadmin.android.core.ui.UiState
import com.xadmin.android.data.dto.ContentDto
import com.xadmin.android.data.local.DraftEntity

/** 文章列表：状态筛选 + 关键字搜索 + 离线草稿区 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ArticleListScreen(
    viewModel: ArticleListViewModel,
    onEdit: (Long) -> Unit,
    onCreate: () -> Unit,
    onEditDraft: (Long) -> Unit,
) {
    val state by viewModel.ui.collectAsStateWithLifecycle()
    val snackbar = remember { SnackbarHostState() }

    LaunchedEffect(state.message) {
        state.message?.let {
            snackbar.showSnackbar(it)
            viewModel.consumeMessage()
        }
    }

    Scaffold(
        topBar = { TopAppBar(title = { Text("文章") }) },
        snackbarHost = { SnackbarHost(snackbar) },
        floatingActionButton = {
            ExtendedFloatingActionButton(
                onClick = onCreate,
                icon = { Icon(Icons.Filled.Add, contentDescription = null) },
                text = { Text("新建") },
            )
        },
    ) { padding ->
        Column(modifier = Modifier.padding(padding).fillMaxSize()) {
            OutlinedTextField(
                value = state.keyword,
                onValueChange = viewModel::onKeywordChange,
                placeholder = { Text("搜索标题或摘要") },
                singleLine = true,
                trailingIcon = {
                    IconButton(onClick = viewModel::load) {
                        Icon(Icons.Filled.Search, contentDescription = "搜索")
                    }
                },
                modifier = Modifier.fillMaxWidth().padding(horizontal = 12.dp, vertical = 8.dp),
            )
            Row(modifier = Modifier.padding(horizontal = 12.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                FilterChip(selected = state.status == null, onClick = { viewModel.onStatusChange(null) }, label = { Text("全部") })
                FilterChip(selected = state.status == "draft", onClick = { viewModel.onStatusChange("draft") }, label = { Text("草稿") })
                FilterChip(selected = state.status == "published", onClick = { viewModel.onStatusChange("published") }, label = { Text("已发布") })
            }

            if (state.drafts.isNotEmpty()) {
                Text(
                    "本地草稿（${state.drafts.size}）",
                    style = MaterialTheme.typography.labelLarge,
                    modifier = Modifier.padding(start = 16.dp, top = 12.dp, bottom = 4.dp),
                )
                Column(modifier = Modifier.heightIn(max = 180.dp).verticalScroll(rememberScrollState())) {
                    state.drafts.forEach { draft ->
                        DraftRow(
                            draft = draft,
                            onEdit = { onEditDraft(draft.localId) },
                            onSync = { viewModel.syncDraft(draft) },
                            onDelete = { viewModel.deleteDraft(draft) },
                        )
                    }
                }
            }

            when (val items = state.items) {
                is UiState.Loading -> CenterBox { CircularProgressIndicator() }
                is UiState.Error -> CenterBox {
                    Column(horizontalAlignment = Alignment.CenterHorizontally) {
                        Text(items.message)
                        TextButton(onClick = viewModel::load) { Text("重试") }
                    }
                }
                UiState.Empty -> CenterBox { Text("还没有文章，点右下角新建") }
                is UiState.Success -> LazyColumn(modifier = Modifier.fillMaxSize()) {
                    items(items.data, key = { it.id }) { article ->
                        ArticleRow(
                            article = article,
                            onClick = { onEdit(article.id) },
                            onDelete = { viewModel.delete(article.id) },
                        )
                        HorizontalDivider()
                    }
                    if (state.hasMore) {
                        item {
                            Box(Modifier.fillMaxWidth().padding(16.dp), contentAlignment = Alignment.Center) {
                                if (state.loadingMore) CircularProgressIndicator(strokeWidth = 2.dp, modifier = Modifier.size(24.dp))
                                else TextButton(onClick = viewModel::loadMore) { Text("加载更多") }
                            }
                        }
                    }
                }
            }
        }
    }
}

@Composable
private fun ArticleRow(article: ContentDto, onClick: () -> Unit, onDelete: () -> Unit) {
    ListItem(
        headlineContent = {
            Text(article.title.ifBlank { "（无标题）" }, maxLines = 2, overflow = TextOverflow.Ellipsis)
        },
        supportingContent = {
            Text(
                listOfNotNull(
                    if (article.status == "published") "已发布" else "草稿",
                    article.categoryName.takeIf { !it.isNullOrBlank() },
                    article.updatedAt.takeIf { it.isNotBlank() },
                ).joinToString(" · "),
                style = MaterialTheme.typography.bodySmall,
            )
        },
        trailingContent = {
            IconButton(onClick = onDelete) {
                Icon(Icons.Filled.Delete, contentDescription = "删除")
            }
        },
        modifier = Modifier.clickable(onClick = onClick),
    )
}

@Composable
private fun DraftRow(draft: DraftEntity, onEdit: () -> Unit, onSync: () -> Unit, onDelete: () -> Unit) {
    Card(modifier = Modifier.fillMaxWidth().padding(horizontal = 12.dp, vertical = 4.dp)) {
        Column(modifier = Modifier.padding(12.dp)) {
            Text(draft.title.ifBlank { "（无标题草稿）" }, maxLines = 1, overflow = TextOverflow.Ellipsis)
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                TextButton(onClick = onEdit) { Text("继续编辑") }
                TextButton(onClick = onSync) { Text("同步到服务器") }
                TextButton(onClick = onDelete) { Text("删除", color = MaterialTheme.colorScheme.error) }
            }
        }
    }
}

@Composable
private fun CenterBox(content: @Composable () -> Unit) {
    Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) { content() }
}
