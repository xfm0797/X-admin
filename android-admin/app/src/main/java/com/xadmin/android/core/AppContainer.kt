package com.xadmin.android.core

import android.content.Context
import com.xadmin.android.core.network.ApiClient
import com.xadmin.android.core.network.XAdminApi
import com.xadmin.android.core.network.mock.MockXAdminApi
import com.xadmin.android.core.storage.SessionManager
import com.xadmin.android.data.local.AppDatabase
import com.xadmin.android.data.repository.AuthRepository
import com.xadmin.android.data.repository.ContentRepository
import com.xadmin.android.data.repository.DashboardRepository
import com.xadmin.android.data.repository.MediaRepository
import com.xadmin.android.data.repository.SettingsRepository
import com.xadmin.android.data.repository.TaxonomyRepository
import kotlinx.coroutines.flow.MutableSharedFlow

/**
 * 手动依赖注入容器（不引入 Hilt）。
 * 服务器地址或 token 变化后调用 resetApi()，下次取用会重建 Retrofit。
 */
class AppContainer(context: Context) {

    companion object {
        /** 后端契约已实现（登录/信封/media/build/themes/plugins），默认走真实后端；UI 联调可改回 true 使用 Mock */
        const val USE_MOCK = false
    }

    val sessionManager = SessionManager(context)

    /** 401 事件：AppNavHost 收集后跳登录页并清空返回栈 */
    val sessionExpired = MutableSharedFlow<Unit>(extraBufferCapacity = 1)

    private val mockApi = MockXAdminApi()

    @Volatile private var realApi: Pair<String, XAdminApi>? = null

    fun api(): XAdminApi {
        if (USE_MOCK) return mockApi
        val server = sessionManager.server()
        realApi?.let { if (it.first == server) return it.second }
        val created = ApiClient.create(
            server = server,
            tokenProvider = { sessionManager.token() },
            onUnauthorized = {
                sessionManager.clearAsync()
                sessionExpired.tryEmit(Unit)
            },
        )
        realApi = server to created
        return created
    }

    fun resetApi() {
        realApi = null
    }

    val authRepository: AuthRepository by lazy { AuthRepository(this) }
    val contentRepository: ContentRepository by lazy { ContentRepository(this) }
    val taxonomyRepository: TaxonomyRepository by lazy { TaxonomyRepository(this) }
    val mediaRepository: MediaRepository by lazy { MediaRepository(this) }
    val settingsRepository: SettingsRepository by lazy { SettingsRepository(this) }
    val dashboardRepository: DashboardRepository by lazy { DashboardRepository(this) }

    val database: AppDatabase by lazy { AppDatabase.get(context) }
}
