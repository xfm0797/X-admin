package com.xadmin.android.ui.taxonomy

import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Add
import androidx.compose.material.icons.filled.Delete
import androidx.compose.material.icons.filled.Edit
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import com.xadmin.android.core.ui.UiState

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun CategoryScreen(viewModel: CategoryViewModel, onBack: () -> Unit) {
    val state by viewModel.ui.collectAsStateWithLifecycle()
    // 编辑中的分类：id 为 null 表示新建
    var editing by remember { mutableStateOf<Pair<Int?, String>?>(null) }
    var editingDesc by remember { mutableStateOf("") }

    TaxonomyScaffold(
        title = "分类管理",
        message = state.message,
        onConsumeMessage = viewModel::consumeMessage,
        onAdd = { editing = null to ""; editingDesc = "" },
    ) {
        when (val items = state.items) {
            is UiState.Loading -> CenterBox { CircularProgressIndicator() }
            is UiState.Error -> CenterBox {
                Column(horizontalAlignment = Alignment.CenterHorizontally) {
                    Text(items.message)
                    TextButton(onClick = viewModel::load) { Text("重试") }
                }
            }
            UiState.Empty -> CenterBox { Text("暂无分类") }
            is UiState.Success -> LazyColumn {
                items(items.data, key = { it.id }) { category ->
                    ListItem(
                        headlineContent = { Text(category.name) },
                        supportingContent = { Text("${category.slug} · ${category.articleCount} 篇文章") },
                        trailingContent = {
                            Row {
                                IconButton(onClick = {
                                    editing = category.id to category.name
                                    editingDesc = category.description
                                }) { Icon(Icons.Filled.Edit, contentDescription = "编辑") }
                                IconButton(onClick = { viewModel.delete(category.id) }) {
                                    Icon(Icons.Filled.Delete, contentDescription = "删除")
                                }
                            }
                        },
                    )
                    HorizontalDivider()
                }
            }
        }
    }

    editing?.let { (id, name) ->
        EditDialog(
            title = if (id == null) "新建分类" else "编辑分类",
            initialName = name,
            initialDescription = editingDesc,
            showDescription = true,
            onDismiss = { editing = null },
            onConfirm = { newName, newDesc ->
                viewModel.save(id, newName, newDesc)
                editing = null
            },
        )
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun TagScreen(viewModel: TagViewModel, onBack: () -> Unit) {
    val state by viewModel.ui.collectAsStateWithLifecycle()
    var editing by remember { mutableStateOf<Pair<Int?, String>?>(null) }

    TaxonomyScaffold(
        title = "标签管理",
        message = state.message,
        onConsumeMessage = viewModel::consumeMessage,
        onAdd = { editing = null to "" },
    ) {
        when (val items = state.items) {
            is UiState.Loading -> CenterBox { CircularProgressIndicator() }
            is UiState.Error -> CenterBox {
                Column(horizontalAlignment = Alignment.CenterHorizontally) {
                    Text(items.message)
                    TextButton(onClick = viewModel::load) { Text("重试") }
                }
            }
            UiState.Empty -> CenterBox { Text("暂无标签") }
            is UiState.Success -> LazyColumn {
                items(items.data, key = { it.id }) { tag ->
                    ListItem(
                        headlineContent = { Text(tag.name) },
                        supportingContent = { Text("${tag.articleCount} 篇文章") },
                        trailingContent = {
                            Row {
                                IconButton(onClick = { editing = tag.id to tag.name }) {
                                    Icon(Icons.Filled.Edit, contentDescription = "编辑")
                                }
                                IconButton(onClick = { viewModel.delete(tag.id) }) {
                                    Icon(Icons.Filled.Delete, contentDescription = "删除")
                                }
                            }
                        },
                    )
                    HorizontalDivider()
                }
            }
        }
    }

    editing?.let { (id, name) ->
        EditDialog(
            title = if (id == null) "新建标签" else "编辑标签",
            initialName = name,
            initialDescription = "",
            showDescription = false,
            onDismiss = { editing = null },
            onConfirm = { newName, _ ->
                viewModel.save(id, newName)
                editing = null
            },
        )
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun TaxonomyScaffold(
    title: String,
    message: String?,
    onConsumeMessage: () -> Unit,
    onAdd: () -> Unit,
    content: @Composable () -> Unit,
) {
    val snackbar = remember { SnackbarHostState() }
    LaunchedEffect(message) {
        message?.let {
            snackbar.showSnackbar(it)
            onConsumeMessage()
        }
    }
    Scaffold(
        topBar = { TopAppBar(title = { Text(title) }) },
        floatingActionButton = {
            FloatingActionButton(onClick = onAdd) {
                Icon(Icons.Filled.Add, contentDescription = "新增")
            }
        },
        snackbarHost = { SnackbarHost(snackbar) },
    ) { padding ->
        Box(modifier = Modifier.padding(padding).fillMaxSize()) { content() }
    }
}

@Composable
private fun CenterBox(content: @Composable () -> Unit) {
    Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) { content() }
}

@Composable
private fun EditDialog(
    title: String,
    initialName: String,
    initialDescription: String,
    showDescription: Boolean,
    onDismiss: () -> Unit,
    onConfirm: (String, String) -> Unit,
) {
    var name by remember { mutableStateOf(initialName) }
    var description by remember { mutableStateOf(initialDescription) }
    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(title) },
        text = {
            Column {
                OutlinedTextField(
                    value = name,
                    onValueChange = { name = it },
                    label = { Text("名称") },
                    singleLine = true,
                )
                if (showDescription) {
                    OutlinedTextField(
                        value = description,
                        onValueChange = { description = it },
                        label = { Text("描述") },
                        modifier = Modifier.padding(top = 8.dp),
                    )
                }
            }
        },
        confirmButton = { TextButton(onClick = { onConfirm(name, description) }) { Text("保存") } },
        dismissButton = { TextButton(onClick = onDismiss) { Text("取消") } },
    )
}
