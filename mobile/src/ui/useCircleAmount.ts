import { useTranslations } from "use-intl";
import type { SavingsCircle } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";

/** Günde toplanan miktar, işaretsiz: "₺5.000,00", "2,5 gr altın", "3 çeyrek" (App\View\CircleText). */
export function useCircleAmount({ asset, currency }: Pick<SavingsCircle, "asset" | "currency">) {
    const t = useTranslations("circle.unit");
    const { money, quantity } = useFormat();
    return (value: string) => {
        const amount = value.replace("-", "");
        return currency !== null ? money(amount, currency) : t(asset as "gold", { count: quantity(amount) });
    };
}
