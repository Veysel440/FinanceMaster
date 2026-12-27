// app.json'un üstüne ortamdan gelenleri ekler. Mağaza sürümü adressiz ya da şifresiz bir sunucuyla derlenemez.
module.exports = ({ config }) => {
    const url = process.env.EXPO_PUBLIC_API_URL ?? "";
    if (process.env.EAS_BUILD_PROFILE === "production" && !url.startsWith("https://")) {
        throw new Error("Mağaza sürümü için EXPO_PUBLIC_API_URL https:// ile başlamalı.");
    }
    // Anlık bildirim (ADR 0083): Expo proje numarası yoksa uygulamada seçenek görünmez. Firebase dosyası yalnızca Android derlemesi içindir.
    const { EAS_PROJECT_ID: projectId, GOOGLE_SERVICES_JSON: googleServicesFile } = process.env;
    return {
        ...config,
        ...(projectId ? { extra: { ...config.extra, eas: { projectId } } } : {}),
        android: { ...config.android, ...(googleServicesFile ? { googleServicesFile } : {}) },
    };
};
