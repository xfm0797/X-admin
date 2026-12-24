# X-admin Android 管理端

# kotlinx.serialization：保留 DTO 序列化器
-keepclassmembers class com.xadmin.android.data.dto.** {
    *** Companion;
}
-keepclasseswithmembers class com.xadmin.android.data.dto.** {
    kotlinx.serialization.KSerializer serializer(...);
}

-keepattributes *Annotation*, Signature, InnerClasses, EnclosingMethod
-dontwarn okhttp3.**
-dontwarn okio.**
