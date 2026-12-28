import Constants from "expo-constants";
import * as Notifications from "expo-notifications";
import { AndroidImportance, IosAuthorizationStatus } from "expo-notifications";
import { useEffect, useEffectEvent } from "react";
import { Platform } from "react-native";

const projectId: unknown = Constants.expoConfig?.extra?.eas?.projectId;

/** Bildirim adresi Expo proje numarasıyla alınır; numarasız derlemede seçenek görünmez. */
export const supported = typeof projectId === "string" && projectId !== "";

// Uygulama açıkken gelen bildirim sessizce, üstte görünür.
Notifications.setNotificationHandler({
    handleNotification: async () => ({ shouldShowBanner: true, shouldShowList: true, shouldPlaySound: false, shouldSetBadge: false }),
});

const granted = (p: Notifications.NotificationPermissionsStatus) => p.granted || p.ios?.status === IosAuthorizationStatus.PROVISIONAL;

export async function allowed(): Promise<boolean> {
    return granted(await Notifications.getPermissionsAsync());
}

/** Telefonun izin penceresini açar; daha önce reddedildiyse pencere açılmadan false döner. */
export async function askPermission(channel: string): Promise<boolean> {
    // Android 13 ve sonrasında izin penceresi, en az bir kanal varsa açılır.
    if (Platform.OS === "android") await Notifications.setNotificationChannelAsync("default", { name: channel, importance: AndroidImportance.DEFAULT });
    return (await allowed()) || granted(await Notifications.requestPermissionsAsync());
}

export async function address(): Promise<string> {
    return (await Notifications.getExpoPushTokenAsync({ projectId: projectId as string })).data;
}

type Listeners = { onReceived: () => void; onTapped: (data: Record<string, unknown>) => void };

/** Uygulama kapalıyken dokunulan bildirim de gelir. */
export function useNotifications({ onReceived, onTapped }: Listeners): void {
    const response = Notifications.useLastNotificationResponse();
    const received = useEffectEvent(onReceived);
    const tapped = useEffectEvent(onTapped);

    useEffect(() => {
        const subscription = Notifications.addNotificationReceivedListener(() => received());
        return () => subscription.remove();
    }, []);

    useEffect(() => {
        if (!response) return;
        Notifications.clearLastNotificationResponse();
        tapped(response.notification.request.content.data ?? {});
    }, [response]);
}
