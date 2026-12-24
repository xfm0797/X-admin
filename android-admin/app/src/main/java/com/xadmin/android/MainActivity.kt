package com.xadmin.android

import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import com.xadmin.android.ui.navigation.AppNavHost
import com.xadmin.android.ui.theme.XAdminTheme

/** 单 Activity：所有页面由 Navigation Compose 承载 */
class MainActivity : ComponentActivity() {

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContent {
            XAdminTheme {
                AppNavHost(container = (application as XAdminApp).container)
            }
        }
    }
}
