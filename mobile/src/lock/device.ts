import { authenticateAsync, getEnrolledLevelAsync, SecurityLevel } from "expo-local-authentication";

/** Telefonda yüz, parmak izi ya da en azından ekran şifresi kurulu mu? */
export async function hasScreenLock(): Promise<boolean> {
    return (await getEnrolledLevelAsync()) !== SecurityLevel.NONE;
}

/** Doğrulamayı telefon yapar; uygulama yalnızca sonucu öğrenir. Yüz ya da parmak izi tanınmazsa ekran şifresi sorulur. */
export async function verifyOwner(message: string, cancel: string): Promise<boolean> {
    return (await authenticateAsync({ promptMessage: message, cancelLabel: cancel })).success;
}
