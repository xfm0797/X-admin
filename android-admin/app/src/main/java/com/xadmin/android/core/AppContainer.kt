package com.xadmin.android.core

import android.content.Context
import com.xadmin.android.core.network.ApiClient
import com.xadmin.android.core.network.XAdminApi
import com.xadmin.android.core.storage.SessionManager
import com.xadmin.android.data.local.AppDatabase
import com.xadmin.android.data.repository.AuthRepository
import com.xadmin.android.data.repository.ContentRepository
import com.xadmin.android.data.repository.DashboardRepository
import com.xadmin.android.data.repository.MediaRepository
import com.xadmin.android.data.repository.SettingsRepository
import com.xadmin.android.data.repository.TaxonomyRepository
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.flow.MutableSharedFlow
import kotlinx.coroutines.launch

/**
 * 手动依赖注入容器（不引入 Hilt）。
 * 服务器地址或 token 变化后调用 resetApi()，下次取用会重建 Retrofit。
 */
class AppContainer(context: Context) {

    private val appContext = context.applicationContext

    val sessionManager = SessionManager(appContext)

    /** 401 事件：AppNavHost 收集后清栈跳登录页 */
    val sessionExpired = MutableSharedFlow<Unit>(extraBufferCapacity = 1)

    @Volatile private var cachedApi: Pair<String, XAdminApi>? = null

    init {
        // 预热会话缓存：避免冷启动后首次 api() 在主线程用 runBlocking 读 DataStore
        CoroutineScope(Dispatchers.IO).launch {
            sessionManager.server()
            sessionManager.apiBase()
        }
    }

    fun api(): XAdminApi {
        val base = sessionManager.apiBase().ifBlank { ApiClient.baseUrl(sessionManager.server()) }
        cachedApi?.let { if (it.first == base) return it.second }
        val created = ApiClient.createForBase(
            base = base,
            tokenProvider = { sessionManager.token() },
            onUnauthorized = {
                sessionManager.clearAsync()
                sessionExpired.tryEmit(Unit)
            },
        )
        cachedApi = base to created
        return created
    }

    fun resetApi() {
        cachedApi = null
    }

    val database: AppDatabase by lazy { AppDatabase.get(appContext) }

    val authRepository: AuthRepository by lazy { AuthRepository(this) }
    val contentRepository: ContentRepository by lazy { ContentRepository(this) }
    val taxonomyRepository: TaxonomyRepository by lazy { TaxonomyRepository(this) }
    val mediaRepository: MediaRepository by lazy { MediaRepository(this) }
    val settingsRepository: SettingsRepository by lazy { SettingsRepository(this) }
    val dashboardRepository: DashboardRepository by lazy { DashboardRepository(this) }
}
