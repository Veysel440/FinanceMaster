import { useQuery } from "@tanstack/react-query";
import { useState } from "react";
import { useTranslations } from "use-intl";
import { getData } from "@/api/client";
import type { Account } from "@/api/types";
import { useAuth } from "@/auth/AuthContext";
import { Segments } from "./index";

/** Hesabı olan para birimleri, ana birim önce. Birimler birbirine çevrilmez; birden çoksa anahtarla seçilir. */
export function useCurrency() {
    const { user } = useAuth();
    const t = useTranslations("cashflow");
    const main = user?.currency ?? "TRY";
    const [picked, setPicked] = useState<string>(main);
    const accounts = useQuery({ queryKey: ["ledger", "accounts", "open"], queryFn: ({ signal }) => getData<Account[]>("/accounts", undefined, signal) });
    // Kart para değildir: yalnızca kartı olan birimin planı da fonu da olmaz.
    const money = (accounts.data ?? []).filter((a) => a.type !== "credit_card");
    const currencies = [...new Set([main, ...money.map((a) => a.currency).sort()])];
    return {
        currency: picked,
        main,
        /** Bu birimde banka, nakit ya da birikim hesabı var mı; henüz bilinmiyorsa null. */
        hasAccount: accounts.data === undefined ? null : money.some((a) => a.currency === picked),
        switcher: currencies.length > 1 && <Segments<string> label={t("currency")} value={picked} onChange={setPicked} options={currencies.map((c) => ({ value: c, label: c }))} />,
    };
}
