package com.xadmin.android.ui.article

import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.Visibility
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import coil.compose.AsyncImage
import com.xadmin.android.core.util.absoluteUrl

/** 文章编辑：Markdown 正文、分类标签、封面上传与本地草稿 */
@OptIn(ExperimentalMaterial3Api::class, ExperimentalLayoutApi::class)
@Composable
fun ArticleEditScreen(viewModel: ArticleEditViewModel, server: String, onBack: () -> Unit) {
    val state by viewModel.ui.collectAsStateWithLifecycle()
    val context = LocalContext.current
    val snackbar = remember { SnackbarHostState() }

    val coverPicker = rememberLauncherForActivityResult(ActivityResultContracts.GetContent()) { uri ->
        uri?.let { viewModel.uploadCover(context, it) }
    }

    LaunchedEffect(state.message) {
        state.message?.let {
            snackbar.showSnackbar(it)
            viewModel.consumeMessage()
        }
    }
    LaunchedEffect(state.finished) {
        if (state.finished) onBack()
    }

    Scaffold(
        topBar = {
            TopAppBar(
                title = { Text(if (state.articleId == null) "新建文章" else "编辑文章") },
                navigationIcon = {
                    IconButton(onClick = onBack) {
                        Icon(Icons.AutoMirrored.Filled.ArrowBack, contentDescription = "返回")
                    }
                },
                actions = {
                    IconButton(onClick = viewModel::togglePreview) {
                        Icon(
                            Icons.Filled.Visibility,
                            contentDescription = if (state.preview) "退出预览" else "预览",
                            tint = if (state.preview) MaterialTheme.colorScheme.primary else LocalContentColor.current,
                        )
                    }
                    TextButton(onClick = viewModel::save, enabled = !state.saving) {
                        Text(if (state.saving) "保存中…" else "保存")
                    }
                },
            )
        },
        snackbarHost = { SnackbarHost(snackbar) },
    ) { padding ->
        if (state.loading) {
            Box(Modifier.padding(padding).fillMaxSize(), contentAlignment = Alignment.Center) {
                CircularProgressIndicator()
            }
            return@Scaffold
        }

        Column(
            modifier = Modifier
                .padding(padding)
                .fillMaxSize()
                .verticalScroll(rememberScrollState())
                .padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(12.dp),
        ) {
            OutlinedTextField(
                value = state.title,
                onValueChange = viewModel::onTitleChange,
                label = { Text("标题") },
                singleLine = true,
                modifier = Modifier.fillMaxWidth(),
            )
            OutlinedTextField(
                value = state.slug,
                onValueChange = viewModel::onSlugChange,
                label = { Text("Slug（留空由后端生成）") },
                singleLine = true,
                modifier = Modifier.fillMaxWidth(),
            )
            OutlinedTextField(
                value = state.excerpt,
                onValueChange = viewModel::onExcerptChange,
                label = { Text("摘要") },
                minLines = 2,
                modifier = Modifier.fillMaxWidth(),
            )

            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                FilterChip(
                    selected = state.status == "draft",
                    onClick = { viewModel.onStatusChange("draft") },
                    label = { Text("草稿") },
                )
                FilterChip(
                    selected = state.status == "published",
                    onClick = { viewModel.onStatusChange("published") },
                    label = { Text("已发布") },
                )
            }

            if (state.categories.isNotEmpty()) {
                Text("分类", style = MaterialTheme.typography.labelLarge)
                FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    FilterChip(
                        selected = state.categoryId == 0,
                        onClick = { viewModel.onCategoryChange(0) },
                        label = { Text("未分类") },
                    )
                    state.categories.forEach { category ->
                        FilterChip(
                            selected = state.categoryId == category.id,
                            onClick = { viewModel.onCategoryChange(category.id) },
                            label = { Text(category.name) },
                        )
                    }
                }
            }

            if (state.tags.isNotEmpty()) {
                Text("标签", style = MaterialTheme.typography.labelLarge)
                FlowRow(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    state.tags.forEach { tag ->
                        FilterChip(
                            selected = tag.id in state.selectedTagIds,
                            onClick = { viewModel.toggleTag(tag.id) },
                            label = { Text(tag.name) },
                        )
                    }
                }
            }

            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                Text("封面", style = MaterialTheme.typography.labelLarge)
                if (state.cover.isNotBlank()) {
                    AsyncImage(
                        model = absoluteUrl(server, state.cover),
                        contentDescription = "封面",
                        contentScale = ContentScale.Crop,
                        modifier = Modifier.size(64.dp),
                    )
                    TextButton(onClick = { viewModel.onCoverChange("") }) { Text("清除") }
                }
                TextButton(
                    onClick = { coverPicker.launch("image/*") },
                    enabled = !state.uploadingCover,
                ) {
                    Text(if (state.uploadingCover) "上传中…" else "选择图片")
                }
            }

            if (state.preview) {
                Text("预览", style = MaterialTheme.typography.labelLarge)
                MarkdownPreview(markdown = state.contentMd)
            } else {
                OutlinedTextField(
                    value = state.contentMd,
                    onValueChange = viewModel::onContentChange,
                    label = { Text("正文（Markdown）") },
                    minLines = 12,
                    modifier = Modifier.fillMaxWidth(),
                )
            }

            Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                Button(onClick = viewModel::save, enabled = !state.saving, modifier = Modifier.weight(1f)) {
                    Text("保存到服务器")
                }
                OutlinedButton(onClick = viewModel::saveAsDraft, modifier = Modifier.weight(1f)) {
                    Text("存为本地草稿")
                }
            }
        }
    }
}
