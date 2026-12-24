package com.xadmin.android

import android.app.Application
import com.xadmin.android.core.AppContainer

/** 应用入口：初始化手动依赖注入容器（网络层 / DataStore / Repository） */
class XAdminApp : Application() {

    lateinit var container: AppContainer
        private set

    override fun onCreate() {
        super.onCreate()
        container = AppContainer(this)
    }
}
