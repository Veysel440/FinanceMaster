// app.json'un üstüne tek kural ekler: mağaza sürümü adressiz ya da şifresiz bir sunucuyla derlenemez.
module.exports = ({ config }) => {
    const url = process.env.EXPO_PUBLIC_API_URL ?? "";
    if (process.env.EAS_BUILD_PROFILE === "production" && !url.startsWith("https://")) {
        throw new Error("Mağaza sürümü için EXPO_PUBLIC_API_URL https:// ile başlamalı.");
    }
    return config;
};
