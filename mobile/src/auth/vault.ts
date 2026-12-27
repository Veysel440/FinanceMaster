import * as SecureStore from "expo-secure-store";

// iOS Anahtar Zinciri / Android Keystore. Bulut yedeğine ve başka cihaza taşınmaz.
const options: SecureStore.SecureStoreOptions = { keychainAccessible: SecureStore.WHEN_UNLOCKED_THIS_DEVICE_ONLY };

type Key = "token" | "privacy" | "lock";

export async function read(key: Key): Promise<string | null> {
    try {
        return await SecureStore.getItemAsync(key, options);
    } catch {
        // Cihazın anahtarı değiştiyse (ör. yedekten dönüş) eski değer çözülemez: yok sayılır, yeniden giriş istenir.
        await SecureStore.deleteItemAsync(key, options);
        return null;
    }
}

export async function write(key: Key, value: string | null): Promise<void> {
    if (value === null) await SecureStore.deleteItemAsync(key, options);
    else await SecureStore.setItemAsync(key, value, options);
}
