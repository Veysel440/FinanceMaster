import { useQueryClient } from "@tanstack/react-query";
import { randomUUID } from "expo-crypto";
import { router } from "expo-router";
import { useRef, useState } from "react";
import { AccessibilityInfo } from "react-native";
import { useTranslations } from "use-intl";
import { ApiError } from "@/api/client";
import { useErrorText } from "./index";
import { notify } from "./confirm";

type Write<T> = {
    /** Hangi düğmenin çalıştığı; tekrar anahtarı da buna bağlıdır. */
    name: string;
    send: (idempotencyKey: string) => Promise<T>;
    /** Ekran okuyucuya söylenir; gören kullanıcı sonucu listede görür. */
    done: string | ((result: T) => string);
    failed: string;
};

/** Sunucuya yazan düğmeler: meşgul durumu, hata iletisi, tekrar koruması ve listelerin tazelenmesi. */
export function useWrite() {
    const client = useQueryClient();
    const t = useTranslations("mobile.error");
    const errorText = useErrorText();
    const [busy, setBusy] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const keys = useRef<Record<string, string>>({});

    const attempt = async <T>({ name, send, done }: Write<T>) => {
        setBusy(name);
        setError(null);
        // Aynı gönderim ağ hatasından sonra yinelenirse sunucu ikinci kayıt açmaz (ADR 0004).
        const result = await send((keys.current[name] ??= randomUUID()));
        AccessibilityInfo.announceForAccessibility(typeof done === "function" ? done(result) : done);
        void client.invalidateQueries({ queryKey: ["ledger"] });
    };

    const explain = (e: unknown, { name, failed }: { name: string; failed: string }) => {
        if (!(e instanceof ApiError && e.code === "idempotency_key_reused")) return errorText(e, failed);
        // İlk gönderim kaydedilmiş, yanıtı telefona ulaşmamış; sonra form değiştirilmiş.
        delete keys.current[name];
        void client.invalidateQueries({ queryKey: ["ledger"], refetchType: "none" });
        return t("previousSaved");
    };

    return {
        busy,
        error,
        setError,
        /** Formu gönderir. Başarınca form kapanır; kapanana kadar düğmeler kapalı kalır. */
        save: async <T>(write: Write<T>, close: () => void = () => router.back()) => {
            try {
                await attempt(write);
                close();
            } catch (e) {
                setError(explain(e, write));
                setBusy(null);
            }
        },
        /** Listedeki düğme: sayfa açık kalır, hata telefonun penceresiyle söylenir. */
        act: async <T>(write: Write<T>) => {
            try {
                await attempt(write);
                delete keys.current[write.name];
            } catch (e) {
                notify(explain(e, write));
            } finally {
                setBusy(null);
            }
        },
    };
}
