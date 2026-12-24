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
 * 会话持久化：服务器 BaseURL + Bearer Token + 昵称。
 * token/server 的同步读取走内存缓存（OkHttp 拦截器是同步调用），缓存未命中才回退 DataStore。
 */
class SessionManager(context: Context) {

    private val store = context.applicationContext.sessionStore

    private object Keys {
        val SERVER = stringPreferencesKey("server")
        val TOKEN = stringPreferencesKey("token")
        val NICKNAME = stringPreferencesKey("nickname")
    }

    @Volatile private var cachedToken: String? = null
    @Volatile private var cachedServer: String = ""

    /** 登录态流：null 表示未登录 */
    val session: Flow<Session?> = store.data.map { p ->
        val token = p[Keys.TOKEN].orEmpty()
        val server = p[Keys.SERVER].orEmpty()
        if (token.isBlank() || server.isBlank()) null
        else Session(server, token, p[Keys.NICKNAME].orEmpty())
    }

    suspend fun currentSession(): Session? = session.first()

    suspend fun hasValidSession(): Boolean = currentSession() != null

    /** 供拦截器同步调用 */
    fun token(): String? =
        cachedToken ?: runBlocking { currentSession()?.token }.also { cachedToken = it }

    fun server(): String =
        cachedServer.ifBlank { runBlocking { currentSession()?.server.orEmpty() }.also { cachedServer = it } }

    suspend fun save(server: String, token: String, nickname: String) {
        val normalized = server.trim().trimEnd('/')
        store.edit {
            it[Keys.SERVER] = normalized
            it[Keys.TOKEN] = token
            it[Keys.NICKNAME] = nickname
        }
        cachedServer = normalized
        cachedToken = token
    }

    suspend fun clear() {
        store.edit { it.clear() }
        cachedToken = null
        cachedServer = ""
    }

    /** 401 回调等非挂起场景使用 */
    fun clearAsync() {
        CoroutineScope(Dispatchers.IO).launch { clear() }
    }
}
