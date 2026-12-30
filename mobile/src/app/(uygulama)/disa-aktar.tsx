import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { useTranslations } from "use-intl";
import { request } from "@/api/client";
import { usePreferences } from "@/i18n/Preferences";
import { Button, Notice, Segments, Text } from "@/ui";
import { FormScreen } from "@/ui/FormScreen";
import { useDownload } from "@/ui/useDownload";
import { EXPORT_FORMATS, FILTER_KEYS } from "@/utils/entryFilters";

const TYPES = { xlsx: "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet", csv: "text/csv" } as const;

/** Listedeki süzgeçlere uyan işlemleri Excel ya da CSV dosyası olarak kaydeder (ADR 0029). */
export default function ExportScreen() {
    const params = useLocalSearchParams<Record<string, string>>();
    const t = useTranslations("transactions.export");
    const tMobile = useTranslations("mobile");
    const { locale } = usePreferences();
    const { waiting, busy, error, saved, download, save, discard } = useDownload();
    const [format, setFormat] = useState<(typeof EXPORT_FORMATS)[number]>("xlsx");

    const load = async () => {
        const query = { ...Object.fromEntries(FILTER_KEYS.map((key) => [key, params[key]])), format };
        return { name: locale === "en" ? "financemaster-transactions" : "financemaster-islemler", extension: format, type: TYPES[format], content: await request<Uint8Array>("GET", "/transactions/export", { query, file: "bytes" }) };
    };

    return (
        <FormScreen title={t("button")}>
            <Text tone="ink2">{t("scope", { total: Number(params.total) || 0 })}</Text>
            <Segments
                label={t("menuLabel")}
                options={EXPORT_FORMATS.map((value) => ({ value, label: t(`${value}.label`) }))}
                value={format}
                onChange={(value) => {
                    setFormat(value);
                    discard();
                }}
            />
            <Text size="small" tone="ink3">{t(`${format}.hint`)}</Text>
            {error !== null && <Notice>{error}</Notice>}
            {saved && <Notice tone="accent">{tMobile("filters.saved")}</Notice>}
            {waiting && <Text>{tMobile("data.pickFolder")}</Text>}
            <Button label={busy ? t("preparing") : waiting ? tMobile("data.save") : t("button")} busy={busy} onPress={() => void (waiting ? save() : download(load, t("failed")))} />
        </FormScreen>
    );
}
