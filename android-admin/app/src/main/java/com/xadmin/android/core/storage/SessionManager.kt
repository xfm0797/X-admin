package com.xadmin.android.core.storage

import android.content.Context
import androidx.datastore.preferences.core.edit
import androidx.datastore.preferences.core.stringPreferencesKey
import androidx.datastore.preferences.preferencesDataStore
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.flow.map
import kotlinx.coroutines.launch
import kotlinx.coroutines.runBlocking

private val Context.sessionStore by preferencesDataStore(name = "session")

data class Session(
    val server: String,
    val token: String,
    val nickname: String,
)

/**
 * 登录态持久化：服务器地址 + Bearer Token + 昵称。
 * OkHttp 拦截器是同步调用，因此 token/server 走内存缓存，未命中才读 DataStore。
 */
class SessionManager(context: Context) {

    private val store = context.applicationContext.sessionStore

    private object Keys {
        val SERVER = stringPreferencesKey("server")
        val API_BASE = stringPreferencesKey("api_base")
        val TOKEN = stringPreferencesKey("token")
        val NICKNAME = stringPreferencesKey("nickname")
    }

    @Volatile private var cachedToken: String? = null
    @Volatile private var cachedServer: String = ""
    @Volatile private var cachedApiBase: String = ""

    val session: Flow<Session?> = store.data.map { p ->
        val token = p[Keys.TOKEN].orEmpty()
        val server = p[Keys.SERVER].orEmpty()
        if (token.isBlank() || server.isBlank()) null
        else Session(server, token, p[Keys.NICKNAME].orEmpty())
    }

    suspend fun currentSession(): Session? = session.first()

    suspend fun hasValidSession(): Boolean = currentSession() != null

    fun token(): String? = cachedToken ?: runBlocking { currentSession()?.token }.also { cachedToken = it }

    fun server(): String =
        cachedServer.ifBlank { runBlocking { currentSession()?.server.orEmpty() }.also { cachedServer = it } }

    /** 登录时探测出的真实 API 根（子目录部署 / 根部署不同），空表示尚未登录 */
    fun apiBase(): String = cachedApiBase.ifBlank {
        runBlocking { store.data.first()[Keys.API_BASE].orEmpty() }.also { cachedApiBase = it }
    }

    suspend fun save(server: String, apiBase: String, token: String, nickname: String) {
        val normalized = server.trim().trimEnd('/')
        store.edit {
            it[Keys.SERVER] = normalized
            it[Keys.API_BASE] = apiBase
            it[Keys.TOKEN] = token
            it[Keys.NICKNAME] = nickname
        }
        cachedServer = normalized
        cachedApiBase = apiBase
        cachedToken = token
    }

    suspend fun clear() {
        store.edit { it.clear() }
        cachedToken = null
        cachedServer = ""
        cachedApiBase = ""
    }

    /** 401 回调等非挂起场景使用 */
    fun clearAsync() {
        CoroutineScope(Dispatchers.IO).launch { clear() }
    }
}
