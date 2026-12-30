import { useState } from "react";
import { useTranslations } from "use-intl";
import { useErrorText } from "./index";
import { saveFile } from "./saveFile";

type Download = { /** Uzantısız ad. */ name: string; extension: string; type: string; content: string | Uint8Array };

/**
 * Dosyayı sunucudan alıp kullanıcının seçtiği klasöre yazar. İndirilip henüz yazılmayan dosya
 * `waiting` olarak durur: sunucu indirme sayısını sınırlar, vazgeçince yeniden istenmez.
 */
export function useDownload() {
    const t = useTranslations("mobile.data");
    const errorText = useErrorText();
    const [waiting, setWaiting] = useState<Download | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [saved, setSaved] = useState(false);

    const write = async (file: Download) => {
        // iOS aynı adlı dosyanın üstüne yazmaz: ada saat de girer.
        const stamp = new Date().toISOString().slice(0, 19).replace(/\D/g, "-");
        const done = await saveFile(`${file.name}-${stamp}.${file.extension}`, file.content, file.type);
        setWaiting(done ? null : file);
        setSaved(done);
    };
    const run = async (action: () => Promise<void>, failed: string) => {
        setBusy(true);
        setError(null);
        setSaved(false);
        try {
            await action();
        } catch (e) {
            setError(errorText(e, failed));
        } finally {
            setBusy(false);
        }
    };

    return {
        waiting: waiting !== null,
        busy,
        error,
        saved,
        download: (load: () => Promise<Download>, failed: string) =>
            run(async () => {
                const file = await load();
                setWaiting(file);
                await write(file).catch(() => setError(t("saveFailed")));
            }, failed),
        save: () => run(() => (waiting === null ? Promise.resolve() : write(waiting)), t("saveFailed")),
        /** Bekleyen dosyadan vazgeçer: başka biçim ya da süzgeç istenince. */
        discard: () => setWaiting(null),
    };
}
