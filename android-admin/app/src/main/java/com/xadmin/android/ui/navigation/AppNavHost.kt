package com.xadmin.android.ui.navigation

import androidx.compose.runtime.Composable
import androidx.navigation.NavHostController
import androidx.navigation.NavType
import androidx.navigation.compose.NavHost
import androidx.navigation.compose.composable
import androidx.navigation.compose.rememberNavController
import androidx.navigation.navArgument
import com.xadmin.android.ui.components.PlaceholderScreen

/**
 * 导航图。
 * 起始页暂定为登录页；第 3 步实现自动登录后，根据 DataStore 中的 token 决定 startDestination。
 * 401 全局跳登录：第 2 步在拦截器中回调 navController 跳转到 Route.Login 并清空返回栈。
 */
@Composable
fun AppNavHost(
    navController: NavHostController = rememberNavController(),
    startDestination: String = Route.Login.route,
) {
    NavHost(navController = navController, startDestination = startDestination) {
        composable(Route.Login.route) {
            PlaceholderScreen("登录", "服务器地址 + 账号密码，第 3 步实现")
        }
        composable(Route.Dashboard.route) {
            PlaceholderScreen("仪表盘", "文章统计 / 最近更新 / 一键生成静态站，第 6 步实现")
        }
        composable(Route.Articles.route) {
            PlaceholderScreen("文章列表", "分页、状态筛选、下拉刷新、搜索，第 4 步实现")
        }
        composable(
            route = Route.ArticleEdit.route,
            arguments = listOf(
                navArgument(Route.ArticleEdit.ARG_ID) {
                    type = NavType.LongType
                    defaultValue = Route.ArticleEdit.NEW_ID
                },
            ),
        ) { entry ->
            val id = entry.arguments?.getLong(Route.ArticleEdit.ARG_ID) ?: Route.ArticleEdit.NEW_ID
            PlaceholderScreen(
                if (id == Route.ArticleEdit.NEW_ID) "新建文章" else "编辑文章 #$id",
                "Markdown 编辑与预览、封面上传、分类标签、草稿/发布，第 4 步实现",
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
