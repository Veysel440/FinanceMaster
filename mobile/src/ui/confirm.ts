import { Alert, Platform } from "react-native";

/** Geri alınamayan işlemden önce telefonun kendi onay penceresi. */
export function confirm(message: string, labels: { yes: string; no: string }): Promise<boolean> {
    // Alert tarayıcı önizlemesinde çalışmaz.
    if (Platform.OS === "web") return Promise.resolve(window.confirm(message));
    return new Promise((resolve) =>
        Alert.alert("", message, [
            { text: labels.no, style: "cancel", onPress: () => resolve(false) },
            { text: labels.yes, style: "destructive", onPress: () => resolve(true) },
        ], { cancelable: true, onDismiss: () => resolve(false) }),
    );
}
