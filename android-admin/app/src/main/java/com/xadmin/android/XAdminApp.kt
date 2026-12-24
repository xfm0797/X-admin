package com.xadmin.android

import android.app.Application

/**
 * 应用入口。
 * 第 2～3 步将在这里初始化网络层、DataStore 与 Room（手动依赖注入，不引入 Hilt）。
 */
class XAdminApp : Application() {

    override fun onCreate() {
        super.onCreate()
        // TODO 第 2 步：初始化 ApiClient / SessionManager / AppDatabase 等单例
    }
}
