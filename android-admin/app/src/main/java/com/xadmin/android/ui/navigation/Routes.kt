package com.xadmin.android.ui.navigation

/** 全部页面路由：单 Activity + Navigation Compose */
sealed class Route(val route: String) {

    /** 登录：服务器地址 + 账号密码（第 3 步） */
    data object Login : Route("login")

    /** 仪表盘：统计与一键生成静态站（第 6 步） */
    data object Dashboard : Route("dashboard")

    /** 文章列表：分页/筛选/搜索（第 4 步） */
    data object Articles : Route("articles")

    /**
     * 文章编辑：新建时不传 id，编辑时传文章 id；打开本地离线草稿时传 draft。
     * route 形如 article/edit?id=12 或 article/edit?draft=3
     */
    data object ArticleEdit : Route("article/edit?id={id}&draft={draft}") {
        const val ARG_ID = "id"
        const val ARG_DRAFT = "draft"
        const val NEW_ID = -1L
        fun create(id: Long? = null, draft: Long? = null): String = when {
            draft != null -> "article/edit?draft=$draft"
            id != null -> "article/edit?id=$id"
            else -> "article/edit"
        }
    }

    /** 分类管理（第 5 步） */
    data object Categories : Route("categories")

    /** 标签管理（第 5 步） */
    data object Tags : Route("tags")

    /** 媒体库（第 5 步） */
    data object Media : Route("media")

    /** 设置：站点信息/主题/插件/退出登录（第 5 步） */
    data object Settings : Route("settings")
}
