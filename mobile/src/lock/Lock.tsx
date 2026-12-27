import { StatusBar } from "expo-status-bar";
import React, { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from "react";
import { AppState, BackHandler, Keyboard, Modal, Platform, View } from "react-native";
import { FullWindowOverlay } from "react-native-screens";
import { useTranslations } from "use-intl";
import { useAuth } from "@/auth/AuthContext";
import { read, write } from "@/auth/vault";
import { useColors } from "@/theme";
import { Button, LinkButton, Notice, Text } from "@/ui";
import { hasScreenLock, verifyOwner } from "./device";
import { awayTooLong } from "./rule";

type Lock = {
    /** Kilit açık mı; ayar telefondan okunana kadar undefined. */
    enabled: boolean | undefined;
    /** Ayarı değiştirir; yapılamadıysa nedenini döndürür. */
    change: (next: boolean) => Promise<"changed" | "refused" | "noScreenLock">;
};

const LockContext = createContext<Lock | null>(null);

/** Uygulama kilidi (ADR 0083). Ayar telefona aittir: çıkış yapınca da kalır. */
export function LockProvider({ children }: { children: React.ReactNode }) {
    const t = useTranslations("mobile.lock");
    const tCommon = useTranslations("common.nav");
    const [enabled, setEnabled] = useState<boolean | undefined>(undefined);

    useEffect(() => {
        void read("lock").then((saved) => setEnabled(saved === "on"));
    }, []);

    const change = useCallback<Lock["change"]>(
        async (next) => {
            const possible = await hasScreenLock();
            if (next && !possible) return "noScreenLock";
            // Kapatırken de sorulur. Ekran kilidi kaldırılmış telefonda sorulamaz; oraya zaten şifreyle girilmiştir.
            if (possible && !(await verifyOwner(t(next ? "promptOn" : "promptOff"), tCommon("close")))) return "refused";
            await write("lock", next ? "on" : null);
            setEnabled(next);
            return "changed";
        },
        [t, tCommon],
    );

    const value = useMemo(() => ({ enabled, change }), [enabled, change]);
    return <LockContext.Provider value={value}>{children}</LockContext.Provider>;
}

export function useLock(): Lock {
    const value = useContext(LockContext);
    if (value === null) throw new Error("useLock, LockProvider içinde kullanılmalı");
    return value;
}

/** Kilitliyken ve uygulama arkadayken ekranı örter. Alttaki sayfa ve yarım form yerinde kalır. */
export function LockCover() {
    const { enabled } = useLock();
    const { restored } = useAuth();
    // Şifreyle yeni girilmişse bir de yüz ya da parmak izi sorulmaz.
    const [locked, setLocked] = useState(enabled === true && restored);
    const [away, setAway] = useState(false);
    const leftAt = useRef<number | null>(null);

    useEffect(() => {
        if (!enabled) return;
        const subscription = AppState.addEventListener("change", (state) => {
            setAway(state !== "active");
            if (state === "active") {
                if (awayTooLong(leftAt.current, Date.now())) setLocked(true);
                leftAt.current = null;
            } else {
                Keyboard.dismiss();
                if (state === "background" && !locked) leftAt.current ??= Date.now();
            }
        });
        return () => subscription.remove();
    }, [enabled, locked]);

    if (!enabled || !(locked || away)) return null;
    return <Cover>{locked && <Unlock onUnlocked={() => setLocked(false)} />}</Cover>;
}

// shortcut: Android son uygulamalar ekranının görüntüsünü örtü çizilmeden alabilir; kesin çözüm FLAG_SECURE'dur, ekran görüntüsü almayı da kapatır.
function Cover({ children }: { children: React.ReactNode }) {
    const colors = useColors();
    const page = (
        <View accessibilityViewIsModal style={{ position: "absolute", top: 0, right: 0, bottom: 0, left: 0, backgroundColor: colors.paper, justifyContent: "center", padding: 24 }}>
            <StatusBar style="auto" />
            <View style={{ width: "100%", maxWidth: 420, alignSelf: "center", gap: 18 }}>{children}</View>
        </View>
    );
    // iOS'ta açık bir form penceresinin de üstünde yalnızca bu katman durur; Android'de aynı işi Modal görür.
    if (Platform.OS === "ios") return <FullWindowOverlay>{page}</FullWindowOverlay>;
    return <Modal visible animationType="none" statusBarTranslucent navigationBarTranslucent onRequestClose={() => BackHandler.exitApp()}>{page}</Modal>;
}

function Unlock({ onUnlocked }: { onUnlocked: () => void }) {
    const t = useTranslations("mobile.lock");
    const tCommon = useTranslations("common");
    const { logout } = useAuth();
    const [busy, setBusy] = useState(false);
    const [stuck, setStuck] = useState(false);
    const asked = useRef(false);

    const ask = useCallback(async () => {
        setBusy(true);
        try {
            const possible = await hasScreenLock();
            setStuck(!possible);
            if (possible && (await verifyOwner(t("prompt"), tCommon("nav.close")))) onUnlocked();
        } finally {
            setBusy(false);
        }
    }, [t, tCommon, onUnlocked]);

    // Kilit ekranı açılınca düğmeye basmadan bir kez sorulur.
    useEffect(() => {
        if (asked.current) return;
        asked.current = true;
        void ask();
    }, [ask]);

    return (
        <>
            <Text size="page" font="serif" accessibilityRole="header">{tCommon("brand")}</Text>
            <Text tone="ink2">{t("locked")}</Text>
            {stuck && <Notice>{t("stuck")}</Notice>}
            <Button label={t("unlock")} busy={busy} onPress={() => void ask()} />
            <LinkButton label={tCommon("nav.logout")} onPress={() => void logout()} />
        </>
    );
}
