package com.xadmin.android.ui.settings

import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import com.xadmin.android.data.dto.SiteSettingsDto

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun SettingsScreen(viewModel: SettingsViewModel, onLogout: () -> Unit) {
    val state by viewModel.ui.collectAsStateWithLifecycle()
    val snackbar = remember { SnackbarHostState() }

    LaunchedEffect(state.message) {
        state.message?.let {
            snackbar.showSnackbar(it)
            viewModel.consumeMessage()
        }
    }
    LaunchedEffect(state.loggedOut) { if (state.loggedOut) onLogout() }

    Scaffold(
        topBar = { TopAppBar(title = { Text("设置") }) },
        snackbarHost = { SnackbarHost(snackbar) },
    ) { padding ->
        if (state.loading) {
            Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) { CircularProgressIndicator() }
            return@Scaffold
        }
        Column(
            modifier = Modifier.padding(padding).fillMaxSize()
                .verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(16.dp),
        ) {
            Card {
                Column(modifier = Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    Text("站点设置", style = MaterialTheme.typography.titleMedium)
                    SettingsField(state.settings.siteTitle, "站点名称") {
                        viewModel.onSettingsChange(state.settings.copy(siteTitle = it))
                    }
                    SettingsField(state.settings.siteDescription, "站点描述") {
                        viewModel.onSettingsChange(state.settings.copy(siteDescription = it))
                    }
                    SettingsField(state.settings.siteKeywords, "关键词") {
                        viewModel.onSettingsChange(state.settings.copy(siteKeywords = it))
                    }
                    SettingsField(state.settings.siteUrl, "站点 URL") {
                        viewModel.onSettingsChange(state.settings.copy(siteUrl = it))
                    }
                    SettingsField(state.settings.siteIcp, "备案号") {
                        viewModel.onSettingsChange(state.settings.copy(siteIcp = it))
                    }
                    SettingsField(state.settings.adminEmail, "管理员邮箱") {
                        viewModel.onSettingsChange(state.settings.copy(adminEmail = it))
                    }
                    SettingsField(state.settings.postsPerPage, "每页文章数") {
                        viewModel.onSettingsChange(state.settings.copy(postsPerPage = it))
                    }
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Text("开放访问")
                        Spacer(Modifier.width(8.dp))
                        Switch(
                            checked = state.settings.siteStatus == "1",
                            onCheckedChange = { checked ->
                                viewModel.onSettingsChange(
                                    state.settings.copy(siteStatus = if (checked) "1" else "0")
                                )
                            },
                        )
                    }
                    Button(
                        onClick = viewModel::save,
                        enabled = !state.saving,
                        modifier = Modifier.fillMaxWidth(),
                    ) { Text(if (state.saving) "保存中…" else "保存设置") }
                }
            }

            if (state.themes.isNotEmpty()) {
                Card {
                    Column(modifier = Modifier.padding(16.dp)) {
                        Text("主题", style = MaterialTheme.typography.titleMedium)
                        state.themes.forEach { theme ->
                            Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.fillMaxWidth()) {
                                RadioButton(
                                    selected = theme.active,
                                    onClick = { viewModel.activateTheme(theme.name) },
                                )
                                Text(theme.label.ifBlank { theme.name })
                            }
                        }
                    }
                }
            }

            if (state.plugins.isNotEmpty()) {
                Card {
                    Column(modifier = Modifier.padding(16.dp)) {
                        Text("插件", style = MaterialTheme.typography.titleMedium)
                        state.plugins.forEach { plugin ->
                            Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.fillMaxWidth()) {
                                Column(modifier = Modifier.weight(1f)) {
                                    Text(plugin.label.ifBlank { plugin.name })
                                    if (plugin.version.isNotBlank()) {
                                        Text(plugin.version, style = MaterialTheme.typography.bodySmall)
                                    }
                                }
                                Switch(
                                    checked = plugin.enabled,
                                    onCheckedChange = { viewModel.togglePlugin(plugin.name, it) },
                                )
                            }
                        }
                    }
                }
            }

            OutlinedButton(onClick = viewModel::logout, modifier = Modifier.fillMaxWidth()) {
                Text("退出登录", color = MaterialTheme.colorScheme.error)
            }
        }
    }
}

@Composable
private fun SettingsField(value: String, label: String, onChange: (String) -> Unit) {
    OutlinedTextField(
        value = value,
        onValueChange = onChange,
        label = { Text(label) },
        singleLine = true,
        modifier = Modifier.fillMaxWidth(),
    )
}
