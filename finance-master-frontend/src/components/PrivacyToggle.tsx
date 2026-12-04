"use client";

import { Eye, EyeOff } from "lucide-react";
import { useTranslations } from "next-intl";
import { setMoneyHidden, useMoneyHidden } from "@/utils/privacy";

/** Tutarları gizle / göster. Kapak (sol ray, mobil başlık) üzerinde durur. */
export default function PrivacyToggle({ withLabel = false }: { withLabel?: boolean }) {
    const t = useTranslations("common.privacy");
    const hidden = useMoneyHidden();
    const Icon = hidden ? EyeOff : Eye;

    return (
        <button
            type="button"
            aria-pressed={hidden}
            onClick={() => setMoneyHidden(!hidden)}
            title={hidden ? t("show") : t("hide")}
            className="inline-flex items-center gap-2 rounded-[3px] p-1.5 text-sm text-cloth-muted transition-colors hover:bg-cloth-2 hover:text-cloth-ink aria-pressed:text-cloth-ink"
        >
            <Icon size={17} aria-hidden />
            {withLabel ? <span>{t("label")}</span> : <span className="sr-only">{t("label")}</span>}
        </button>
    );
}
