package com.xadmin.android.ui.navigation

/** 全部页面路由：单 Activity + Navigation Compose */
sealed class Route(val route: String) {

    data object Login : Route("login")

    data object Dashboard : Route("dashboard")

    data object Articles : Route("articles")

    /**
     * 文章编辑：新建不传参，编辑传 id，打开离线草稿传 draft。
     * route 形如 article/edit?id=12 或 article/edit?draft=3
     */
    data object ArticleEdit : Route("article/edit?id={id}&draft={draft}") {
        const val ARG_ID = "id"
        const val ARG_DRAFT = "draft"
        const val NONE = -1L

        fun create(id: Long? = null, draft: Long? = null): String = when {
            draft != null -> "article/edit?draft=$draft"
            id != null -> "article/edit?id=$id"
            else -> "article/edit"
        }
    }

    data object Categories : Route("categories")

    data object Tags : Route("tags")

    data object Media : Route("media")

    data object Settings : Route("settings")
}
