import { useQuery } from "@tanstack/react-query";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { minorOf } from "@shared/utils/money.ts";
import { getData } from "@/api/client";
import type { Account } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Amount, Empty, Loading, LoadFailed, Sheet, Text } from "@/ui";
import { Page } from "@/ui/Page";

const TYPES = { bank: "bank", cash: "cash", credit_card: "creditCard", savings: "savings" } as const;

export default function Accounts() {
    const t = useTranslations("accounts");
    const colors = useColors();
    const { money } = useFormat();
    const { data, isPending, isError, refetch } = useQuery({ queryKey: ["ledger", "accounts"], queryFn: ({ signal }) => getData<Account[]>("/accounts", undefined, signal) });

    return (
        <Page title={t("title")} onRefresh={refetch}>
            {isPending && <Loading />}
            {isError && !data && <LoadFailed onRetry={() => void refetch()} />}
            {data && (
                <Sheet title={t("balances.title")}>
                    {data.length === 0 && <Empty title={t("balances.emptyTitle")} />}
                    {data.map((account) => {
                        const upcoming = minorOf(account.upcoming);
                        const type = TYPES[account.type as keyof typeof TYPES];
                        return (
                            <View key={account.id} style={{ minHeight: 60, paddingHorizontal: 16, paddingVertical: 10, flexDirection: "row", alignItems: "center", justifyContent: "space-between", gap: 12, borderBottomWidth: 1, borderColor: colors.rule }}>
                                <View style={{ flex: 1, gap: 2 }}>
                                    <Text numberOfLines={1}>{account.name}</Text>
                                    <Text size="small" tone="ink3">
                                        {[type && t(`types.${type}`), upcoming !== 0 && t("balances.upcoming", { amount: `${upcoming < 0 ? "−" : ""}${money(account.upcoming, account.currency)}` })].filter(Boolean).join(" · ")}
                                    </Text>
                                </View>
                                <Amount value={account.balance} currency={account.currency} font="strong" tone={minorOf(account.balance) < 0 ? "danger" : "ink"} />
                            </View>
                        );
                    })}
                </Sheet>
            )}
        </Page>
    );
}
