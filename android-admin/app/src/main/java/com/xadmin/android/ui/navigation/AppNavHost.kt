package com.xadmin.android.ui.navigation

import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.produceState
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.lifecycle.viewmodel.compose.viewModel
import androidx.navigation.NavHostController
import androidx.navigation.NavType
import androidx.navigation.compose.NavHost
import androidx.navigation.compose.composable
import androidx.navigation.compose.rememberNavController
import androidx.navigation.navArgument
import com.xadmin.android.core.AppContainer
import com.xadmin.android.ui.article.ArticleEditScreen
import com.xadmin.android.ui.article.ArticleEditViewModel
import com.xadmin.android.ui.article.ArticleListScreen
import com.xadmin.android.ui.article.ArticleListViewModel
import com.xadmin.android.ui.components.PlaceholderScreen
import com.xadmin.android.ui.dashboard.DashboardScreen
import com.xadmin.android.ui.login.LoginScreen
import com.xadmin.android.ui.login.LoginViewModel

/**
 * 导航图。
 * - 自动登录：启动时读取 DataStore，有会话直接进入仪表盘，否则进入登录页
 * - 401 跳登录：收集 AppContainer.sessionExpired，清栈后回到登录页
 */
@Composable
fun AppNavHost(
    container: AppContainer,
    navController: NavHostController = rememberNavController(),
) {
    val startDestination by produceState<String?>(initialValue = null) {
        value = if (container.sessionManager.hasValidSession()) {
            Route.Dashboard.route
        } else {
            Route.Login.route
        }
    }

    LaunchedEffect(navController) {
        container.sessionExpired.collect {
            navController.navigate(Route.Login.route) {
                popUpTo(0) { inclusive = true }
            }
        }
    }

    when (val start = startDestination) {
        null -> Box(modifier = Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
            CircularProgressIndicator()
        }
        else -> NavHost(navController = navController, startDestination = start) {
            composable(Route.Login.route) {
                val viewModel: LoginViewModel =
                    viewModel(factory = LoginViewModel.factory(container.authRepository))
                LoginScreen(
                    viewModel = viewModel,
                    onLoginSuccess = {
                        navController.navigate(Route.Dashboard.route) {
                            popUpTo(Route.Login.route) { inclusive = true }
                        }
                    },
                )
            }
            composable(Route.Dashboard.route) {
                DashboardScreen(onNavigate = { route -> navController.navigate(route) })
            }
            composable(Route.Articles.route) {
                val viewModel: ArticleListViewModel =
                    viewModel(factory = ArticleListViewModel.factory(container))
                ArticleListScreen(
                    viewModel = viewModel,
                    onEdit = { id -> navController.navigate(Route.ArticleEdit.create(id = id)) },
                    onCreate = { navController.navigate(Route.ArticleEdit.create()) },
                    onEditDraft = { draftId -> navController.navigate(Route.ArticleEdit.create(draft = draftId)) },
                )
            }
            composable(
                route = Route.ArticleEdit.route,
                arguments = listOf(
                    navArgument(Route.ArticleEdit.ARG_ID) {
                        type = NavType.LongType
                        defaultValue = Route.ArticleEdit.NEW_ID
                    },
                    navArgument(Route.ArticleEdit.ARG_DRAFT) {
                        type = NavType.LongType
                        defaultValue = Route.ArticleEdit.NEW_ID
                    },
                ),
            ) {
                val viewModel: ArticleEditViewModel =
                    viewModel(factory = ArticleEditViewModel.factory(container))
                ArticleEditScreen(
                    viewModel = viewModel,
                    server = container.sessionManager.server(),
                    onBack = { navController.popBackStack() },
                )
            }
            composable(Route.Categories.route) {
                PlaceholderScreen("分类管理", "增删改查，第 5 步实现")
            }
            composable(Route.Tags.route) {
                PlaceholderScreen("标签管理", "增删改查，第 5 步实现")
            }
            composable(Route.Media.route) {
                PlaceholderScreen("媒体库", "网格浏览 / 上传 / 复制 URL，第 5 步实现")
            }
            composable(Route.Settings.route) {
                PlaceholderScreen("设置", "站点设置 / 主题 / 插件 / 退出登录，第 5 步实现")
            }
        }
    }
}
