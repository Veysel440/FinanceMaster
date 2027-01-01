import { useQuery } from "@tanstack/react-query";
import { router, type Href } from "expo-router";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { fromMinor, minorOf } from "@shared/utils/money.ts";
import { getData, request } from "@/api/client";
import type { Account, Transfer } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Amount, Button, Empty, IconButton, LinkButton, LinkRow, Loaded, Sheet, Tag, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { Trash2 } from "@/ui/icons";
import { Page } from "@/ui/Page";
import { useWrite } from "@/ui/useWrite";
import { ACCOUNT_TYPES, balancesByCurrency } from "@/utils/account";

export default function Accounts() {
    const t = useTranslations("accounts");
    const tReconcile = useTranslations("reconcile");
    const page = useQuery({
        queryKey: ["ledger", "accounts"],
        queryFn: async ({ signal }) => {
            const [accounts, transfers] = await Promise.all([getData<Account[]>("/accounts", { archived: 1 }, signal), getData<Transfer[]>("/transfers", undefined, signal)]);
            return { active: accounts.filter((a) => !a.archived), archived: accounts.filter((a) => a.archived), transfers };
        },
    });

    return (
        <Page title={t("title")} onRefresh={page.refetch}>
            <Loaded query={page}>
                {({ active, archived, transfers }) => (
                    <>
                        <View style={{ flexDirection: "row", gap: 10 }}>
                            <Button variant="quiet" label={t("accountForm.createTitle")} onPress={() => router.push("/hesap-duzenle")} style={{ flex: 1 }} />
                            {active.length > 0 && <Button variant="quiet" label={t("transferForm.title")} onPress={() => router.push("/transfer")} style={{ flex: 1 }} />}
                        </View>
                        <Balances accounts={active} />
                        {active.length > 0 && <Button variant="quiet" label={tReconcile("open")} onPress={() => router.push("/mutabakat")} />}
                        {archived.length > 0 && <Archived accounts={archived} />}
                        <Transfers transfers={transfers} />
                    </>
                )}
            </Loaded>
        </Page>
    );
}

/** Açık hesaplar; satıra dokununca hesap düzenlenir. */
function Balances({ accounts }: { accounts: Account[] }) {
    const t = useTranslations("accounts");
    const { signed } = useFormat();
    const totals = balancesByCurrency(accounts).map(([currency, minor]) => signed(fromMinor(minor), currency)).join(" · ");
    return (
        <Sheet title={t("balances.title")} aside={totals !== "" && <Text size="small" tone="ink2" style={{ flexShrink: 1, textAlign: "right" }}>{totals}</Text>}>
            {accounts.length === 0 && <Empty title={t("balances.emptyTitle")} hint={t("balances.emptyHint")} />}
            {accounts.map((account) => {
                const negative = minorOf(account.balance) < 0;
                const upcoming = minorOf(account.upcoming) !== 0 && t("balances.upcoming", { amount: signed(account.upcoming, account.currency) });
                return (
                    <LinkRow
                        key={account.id}
                        label={account.name}
                        detail={[t(`types.${ACCOUNT_TYPES[account.type]}`), account.currency, upcoming].filter(Boolean).join(" · ")}
                        below={account.type === "credit_card" && negative && <Tag tone="danger">{t("balances.debt")}</Tag>}
                        onPress={() => router.push({ pathname: "/hesap-duzenle", params: { id: account.id } })}
                    >
                        <Amount value={account.balance} currency={account.currency} font="strong" tone={negative ? "danger" : "ink"} />
                    </LinkRow>
                );
            })}
        </Sheet>
    );
}

function Archived({ accounts }: { accounts: Account[] }) {
    const t = useTranslations("accounts");
    const colors = useColors();
    const { busy, act } = useWrite();
    const restore = ({ id, name }: Account) =>
        act({ name: `restore-${id}`, send: () => request("POST", `/accounts/${id}/restore`), done: t("toast.accountRestored", { name }), failed: t("toast.accountRestoreFailed") });

    return (
        <Sheet title={t("archived.title")}>
            <Text size="small" tone="ink3" style={{ paddingHorizontal: 16, paddingTop: 12 }}>{t("archived.note")}</Text>
            {accounts.map((account) => (
                <View key={account.id} style={{ paddingHorizontal: 16, paddingVertical: 4, flexDirection: "row", alignItems: "center", gap: 12, borderBottomWidth: 1, borderColor: colors.rule }}>
                    <Text tone="ink2" numberOfLines={2} style={{ flex: 1 }}>{account.name}</Text>
                    <Amount value={account.balance} currency={account.currency} tone="ink2" />
                    <LinkButton label={t("archived.restore")} spoken={`${t("archived.restore")}: ${account.name}`} onPress={() => busy === null && void restore(account)} />
                </View>
            ))}
        </Sheet>
    );
}

/** Son transferler. Başka bir kayda bağlı olan silinmez; dokununca o kayıt açılır (ADR 0032, 0040, 0043). */
function Transfers({ transfers }: { transfers: Transfer[] }) {
    const t = useTranslations("accounts");
    const tPortfolio = useTranslations("portfolio");
    const tDebts = useTranslations("debts");
    const tNetWorth = useTranslations("networth");
    const colors = useColors();
    const { money, shortDay } = useFormat();
    const { busy, act } = useWrite();

    const remove = async (id: number) => {
        if (busy !== null || !(await confirm(t("toast.confirmDeleteTransfer"), { yes: t("transfers.delete"), no: t("accountForm.cancel") }))) return;
        await act({ name: `delete-${id}`, send: () => request("DELETE", `/transfers/${id}`), done: t("toast.transferDeleted"), failed: t("toast.transferDeleteFailed") });
    };

    const ownerOf = (transfer: Transfer): { label: string; href?: Href } | null => {
        const { portfolio_trade_id: trade, loan_id: loan, personal_debt_id: debt, autosave_goal_id: goal } = transfer;
        if (transfer.savings_circle_id !== null) return { label: tNetWorth("types.circle"), href: "/gunler" };
        // Vadeli hesabın telefonda henüz sayfası yoktur; transfer web'den yönetilir.
        if (transfer.term_deposit_id !== null) return { label: tNetWorth("types.deposit") };
        if (trade !== null) return { label: tPortfolio("title"), href: { pathname: "/portfoy-kaydi", params: { id: trade } } };
        if (loan !== null) return { label: tDebts("title"), href: { pathname: "/kredi", params: { id: loan } } };
        if (debt !== null) return { label: tDebts("title"), href: { pathname: "/kisi-borcu", params: { id: debt } } };
        if (goal !== null) return { label: t("transfers.autosave"), href: { pathname: "/hedef", params: { id: goal } } };
        return null;
    };

    return (
        <Sheet title={t("transfers.title")}>
            {transfers.length === 0 && <Text tone="ink2" style={{ padding: 16 }}>{t("transfers.empty")}</Text>}
            {transfers.map((transfer) => {
                const owner = ownerOf(transfer);
                // Paranın bir ucu hesap değilse yerine bağlı olduğu bölümün adı yazılır.
                const name = `${transfer.from_account ?? owner?.label ?? "—"} → ${transfer.to_account ?? owner?.label ?? "—"}`;
                const detail = [shortDay(transfer.date), transfer.description].filter(Boolean).join(" · ");
                const amounts = (
                    <>
                        <Text>{money(transfer.amount, transfer.currency)}</Text>
                        {transfer.to_currency !== transfer.currency && <Text>→ {money(transfer.to_amount, transfer.to_currency)}</Text>}
                    </>
                );
                const href = owner?.href;
                if (owner) return <LinkRow key={transfer.id} label={name} detail={detail} below={<Tag>{owner.label}</Tag>} onPress={href ? () => router.push(href) : undefined}>{amounts}</LinkRow>;
                return (
                    <View key={transfer.id} style={{ paddingLeft: 16, paddingRight: 4, paddingVertical: 6, flexDirection: "row", alignItems: "center", gap: 8, borderBottomWidth: 1, borderColor: colors.rule }}>
                        <View style={{ flex: 1, gap: 4 }}>
                            <Text>{name}</Text>
                            <Text size="small" tone="ink3" numberOfLines={2}>{detail}</Text>
                        </View>
                        <View style={{ alignItems: "flex-end", flexShrink: 1 }}>{amounts}</View>
                        <IconButton label={`${t("transfers.deleteItem")}: ${name}`} onPress={() => void remove(transfer.id)}><Trash2 size={18} color={colors.ink3} /></IconButton>
                    </View>
                );
            })}
        </Sheet>
    );
}
