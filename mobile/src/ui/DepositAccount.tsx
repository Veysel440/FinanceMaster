import { View } from "react-native";
import { useTranslations } from "use-intl";
import type { Account } from "@/api/types";
import { Select, Text } from "./index";

/** Vadeli hesabın parasının geçtiği hesap (ADR 0096); 0 ise hiçbir bakiye değişmez. */
export function DepositAccount({ kind, accounts, value, onChange }: { kind: "from" | "to" | "through"; accounts: Account[]; value: number; onChange: (id: number) => void }) {
    const t = useTranslations("deposit.account");
    return (
        <View style={{ gap: 6 }}>
            <Select label={t(kind)} options={[{ value: 0, label: t("none") }, ...accounts.map((a) => ({ value: a.id, label: `${a.name} (${a.currency})` }))]} value={value} onChange={onChange} />
            <Text size="small" tone="ink3">{t(`${kind}Hint`)}</Text>
        </View>
    );
}
