import { useTranslations } from "use-intl";
import { usePreferences } from "@/i18n/Preferences";

/** Kişi adı gizlilik modunda yazılmaz (ADR 0043). */
export function usePerson() {
    const t = useTranslations("debts.person");
    const { hidden } = usePreferences();
    return (name: string) => (hidden ? t("hidden") : name);
}
