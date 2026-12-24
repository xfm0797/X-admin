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
import com.xadmin.android.ui.components.PlaceholderScreen
import com.xadmin.android.ui.login.LoginScreen
import com.xadmin.android.ui.login.LoginViewModel

/**
 * 导航图。
 * - 自动登录：启动读 DataStore，有会话直接进仪表盘
 * - 401 跳登录：收集 AppContainer.sessionExpired，清栈回登录页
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
            navController.navigate(Route.Login.route) { popUpTo(0) { inclusive = true } }
        }
    }

    val start = startDestination
    if (start == null) {
        Box(modifier = Modifier.fillMaxSize(), contentAlignment = Alignment.Center) {
            CircularProgressIndicator()
        }
        return
    }

    NavHost(navController = navController, startDestination = start) {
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
            PlaceholderScreen("仪表盘", "统计 / 最近更新 / 一键生成静态站，下一步实现")
        }
        composable(Route.Articles.route) {
            PlaceholderScreen("文章列表", "分页 / 筛选 / 搜索 / 下拉刷新，下一步实现")
        }
        composable(
            route = Route.ArticleEdit.route,
            arguments = listOf(
                navArgument(Route.ArticleEdit.ARG_ID) {
                    type = NavType.LongType
                    defaultValue = Route.ArticleEdit.NONE
                },
                navArgument(Route.ArticleEdit.ARG_DRAFT) {
                    type = NavType.LongType
                    defaultValue = Route.ArticleEdit.NONE
                },
            ),
        ) {
            PlaceholderScreen("编辑文章", "Markdown 编辑与预览 / 封面上传 / 分类标签，下一步实现")
        }
        composable(Route.Categories.route) { PlaceholderScreen("分类管理") }
        composable(Route.Tags.route) { PlaceholderScreen("标签管理") }
        composable(Route.Media.route) { PlaceholderScreen("媒体库") }
        composable(Route.Settings.route) { PlaceholderScreen("设置") }
    }
}
