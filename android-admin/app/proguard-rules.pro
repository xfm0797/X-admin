# X-admin Android 管理端

# Kotlinx Serialization：保留 DTO 的序列化器
-keepclassmembers class com.xadmin.android.data.dto.** {
    *** Companion;
}
-keepclasseswithmembers class com.xadmin.android.data.dto.** {
    kotlinx.serialization.KSerializer serializer(...);
}

# Room / Retrofit 使用反射的注解
-keepattributes *Annotation*, Signature, InnerClasses, EnclosingMethod
-dontwarn okhttp3.**
-dontwarn okio.**
