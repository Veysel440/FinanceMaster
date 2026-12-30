import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { useState } from "react";
import { Pressable, View } from "react-native";
import { useTranslations } from "use-intl";
import { fromMinor, minorOf } from "@shared/utils/money.ts";
import { getData, request } from "@/api/client";
import type { Account, Movement, Reconciliation, ReconciliationState, ReconciliationSuggestion } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Button, CheckMark, Empty, Line, LinkButton, Loaded, Notice, Select, Sheet, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { Method } from "@/ui/Method";
import { Page } from "@/ui/Page";
import { useWrite } from "@/ui/useWrite";
import { markedMinor } from "@/utils/reconcile";

/** Sunucu en çok bu kadar hareket döndürür (Reconciliations::MAX_MOVEMENTS). */
const MAX_MOVEMENTS = 300;
/** İlk açılışta çizilen hareket sayısı; gerisi düğmeyle açılır. */
const SHOWN_FIRST = 50;

/** Transfer düzenlenmez: hesaplar sayfasından silinip yeniden yazılır. */
const openMovement = (m: Movement) => (m.type === "transfer" ? router.push("/hesaplar") : router.push({ pathname: "/kayit", params: { id: m.ref_id } }));

/** Mutabakat (ADR 0037): bankadaki bakiye, kayıtlarla farkı ve farkı açıklayan hareketler. */
export default function Reconcile() {
    const t = useTranslations("reconcile");
    const tAccounts = useTranslations("accounts");
    const tEntry = useTranslations("transactions.form");
    const [chosen, setChosen] = useState<number | null>(null);
    const accounts = useQuery({ queryKey: ["ledger", "accounts", "active"], queryFn: ({ signal }) => getData<Account[]>("/accounts", undefined, signal) });
    const account = accounts.data?.find((a) => a.id === chosen) ?? accounts.data?.[0];
    const state = useQuery({
        queryKey: ["ledger", "reconciliation", account?.id],
        enabled: account !== undefined,
        queryFn: async ({ signal }) => {
            const [current, history] = await Promise.all([
                getData<ReconciliationState>(`/accounts/${account?.id}/reconciliation`, undefined, signal),
                getData<Reconciliation[]>(`/accounts/${account?.id}/reconciliations`, undefined, signal),
            ]);
            return { current, history };
        },
    });

    return (
        <Page back title={t("title")} onRefresh={() => Promise.all([accounts.refetch(), account && state.refetch()])}>
            <Loaded query={accounts}>
                {(list) =>
                    account === undefined ? (
                        <Sheet><Empty title={tAccounts("balances.emptyTitle")} hint={tAccounts("balances.emptyHint")} /></Sheet>
                    ) : (
                        <>
                            <Text tone="ink2">{t(account.type === "cash" ? "noteCash" : "note")}</Text>
                            {list.length > 1 && <Select label={tEntry("account")} options={list.map((a) => ({ value: a.id, label: a.name, detail: a.currency }))} value={account.id} onChange={setChosen} />}
                            <Loaded query={state}>{(data) => <AccountState key={account.id} account={account} {...data} refresh={state.refetch} />}</Loaded>
                        </>
                    )
                }
            </Loaded>
            <Method paragraphs={[t("method.book"), t("method.suggest"), t("method.watch")]} />
        </Page>
    );
}

type StateProps = { account: Account; current: ReconciliationState; history: Reconciliation[]; refresh: () => Promise<unknown> };

function AccountState({ account, current, history, refresh }: StateProps) {
    const t = useTranslations("reconcile");
    const tMobile = useTranslations("mobile");
    const { date, signed, shortDay } = useFormat();
    const { hidden } = usePreferences();
    const { open, last, waiting } = current;
    const start = () => router.push({ pathname: "/mutabakat-bakiye", params: { id: account.id } });

    return (
        <>
            {minorOf(current.drift) !== 0 && last !== null ? (
                <Drift state={current} />
            ) : (
                open === null && (
                    <Sheet>
                        <Text style={{ padding: 16 }}>{last ? t("last.ok", { date: date(last.statement_on) }) : t("last.never")}</Text>
                        {waiting.length > 0 && (
                            <>
                                <Text size="small" tone="ink2" style={{ paddingHorizontal: 16, paddingBottom: 6 }}>{t("last.waiting", { count: waiting.length })}</Text>
                                {waiting.map((m, i) => <Line key={m.key} label={m.name} hint={shortDay(m.date)} last={i === waiting.length - 1}><Text>{signed(m.amount, account.currency, true)}</Text></Line>)}
                            </>
                        )}
                    </Sheet>
                )
            )}
            {open === null && <Button label={t("open")} onPress={start} />}
            {open !== null && (hidden ? <Notice tone="accent">{tMobile("reconcile.masked")}</Notice> : <Comparison key={open.reconciliation?.id} account={account} open={open} drifted={minorOf(current.drift) !== 0} change={start} refresh={refresh} />)}
            {history.length > 0 && <History account={account} rows={history} />}
        </>
    );
}

/** Onaylanmış kayıtlar sonradan değişmiş: ne kadar ve hangileri. */
function Drift({ state }: { state: ReconciliationState }) {
    const t = useTranslations("reconcile.drift");
    const { date, signed, shortDay } = useFormat();
    const { last, changed, drift, currency } = state;
    return (
        <Notice>
            <Text font="strong">{t("title")}{"\n"}</Text>
            {t("body", { date: date(last?.statement_on ?? ""), amount: signed(drift, currency, true) })}{"\n\n"}
            {changed.length > 0 && (
                <>
                    <Text font="strong">{t("changed")}{"\n"}</Text>
                    {changed.map((c, i) => {
                        const name = c.name || t("unnamed");
                        return (
                            <Text key={i}>
                                {c.action === "transaction_updated" ? (
                                    <Text accessibilityRole="link" onPress={() => router.push({ pathname: "/kayit", params: { id: c.id } })} style={{ textDecorationLine: "underline" }}>{name}</Text>
                                ) : (
                                    c.type !== "account" && name
                                )}
                                <Text tone="ink2"> {t(c.action)} · {shortDay(c.at.slice(0, 10))}{"\n"}</Text>
                            </Text>
                        );
                    })}
                    {"\n"}
                </>
            )}
            <Text tone="ink2">{t("hint")}</Text>
        </Notice>
    );
}

type Open = NonNullable<ReconciliationState["open"]>;

/** Süren karşılaştırma. İşaretlenen hareket bankada yok sayılır ve farktan düşer; kararı sunucu yeniden hesaplar. */
function Comparison({ account, open, drifted, change, refresh }: { account: Account; open: Open; drifted: boolean; change: () => void; refresh: () => Promise<unknown> }) {
    const t = useTranslations("reconcile");
    const tNav = useTranslations("common.nav");
    const tMobile = useTranslations("mobile.error");
    const colors = useColors();
    const { signed, date } = useFormat();
    const { busy, act } = useWrite();
    const [marked, setMarked] = useState<ReadonlySet<string>>(new Set());
    const [adjusting, setAdjusting] = useState(false);
    const { movements, suggestions, reconciliation } = open;
    const cash = account.type === "cash";
    const total = minorOf(open.difference);
    const absent = markedMinor(movements, marked);
    const gap = total - absent;
    const amount = (minor: number, plus = false) => signed(fromMinor(minor), account.currency, plus);
    const pending = movements.filter((m) => marked.has(m.key)).map((m) => m.key);

    const complete = async (action: "match" | "record" | "opening") => {
        if (busy !== null || (action !== "match" && !(await confirm(t("adjust.confirm"), { yes: t(`adjust.${action}`), no: tNav("close") })))) return;
        await act({
            name: action,
            send: (idempotencyKey) => request<{ message: string }>("POST", `/accounts/${account.id}/reconciliation/complete`, { body: { action, pending, difference: open.difference }, idempotencyKey }),
            done: ({ message }) => message,
            failed: tMobile("failed"),
        });
        // Kayıtlar bu arada değişmişse sunucu reddeder: güncel fark görünsün.
        await refresh();
    };
    const cancel = () => act({ name: "cancel", send: () => request("DELETE", `/accounts/${account.id}/reconciliations/${reconciliation?.id}`), done: t("toast.removed"), failed: tMobile("failed") });
    const toggle = (key: string) => {
        const next = new Set(marked);
        if (!next.delete(key)) next.add(key);
        setMarked(next);
    };

    return (
        <>
            <Sheet title={t("compare.title", { date: date(reconciliation?.statement_on ?? "") })}>
                <Line label={t(cash ? "compare.bankCash" : "compare.bank")}><Text font="strong">{signed(reconciliation?.bank_balance ?? "0", account.currency)}</Text></Line>
                <Line label={t("compare.book")}><Text font="strong">{signed(open.book_balance, account.currency)}</Text></Line>
                <Line label={t("compare.gap")} last>
                    <Text size="heading" font="serif" tone={gap === 0 ? "income" : "ink"} accessibilityLiveRegion="polite">{amount(gap, true)}</Text>
                </Line>
                <View style={{ padding: 16, paddingTop: 0, gap: 12 }}>
                    {pending.length > 0 && <Text size="small" tone="ink2">{t("compare.excluded", { marked: amount(absent, true), book: amount(minorOf(open.book_balance) - absent) })}</Text>}
                    {gap === 0 ? (
                        <>
                            <Text tone="income" font="strong">{t("compare.matched")}</Text>
                            <Button label={t("compare.finish")} busy={busy === "match"} disabled={busy !== null} onPress={() => void complete("match")} />
                        </>
                    ) : (
                        <>
                            {pending.length === 0 && <Text size="small" tone="ink2">{t(`compare.${gap > 0 ? "over" : "under"}${cash ? "Cash" : ""}`)}</Text>}
                            <Button label={t(gap > 0 ? "missing.expense" : "missing.income")} onPress={() => router.push({ pathname: "/kayit", params: { account: account.id, type: gap > 0 ? "expense" : "income" } })} />
                        </>
                    )}
                    <View style={{ flexDirection: "row", flexWrap: "wrap", columnGap: 22 }}>
                        <LinkButton label={t("form.change")} onPress={change} />
                        {reconciliation !== null && <LinkButton label={t("compare.cancel")} onPress={() => busy === null && void cancel()} />}
                    </View>
                </View>
            </Sheet>

            {total !== 0 && (
                <Sheet title={t("suggest.title")}>
                    {suggestions.length === 0 && <Text tone="ink2" style={{ padding: 16 }}>{t("suggest.none")}</Text>}
                    {suggestions.map((s, i) => <Suggestion key={i} suggestion={s} currency={account.currency} onApply={() => setMarked(new Set(s.movements.map((m) => m.key)))} />)}
                </Sheet>
            )}

            <Movements movements={movements} currency={account.currency} title={t(drifted ? "list.titleAll" : "list.title")} marked={cash ? null : marked} onToggle={toggle} />

            {gap !== 0 && (
                <View>
                    <LinkButton label={t("adjust.title")} expanded={adjusting} onPress={() => setAdjusting(!adjusting)} />
                    {adjusting && (
                        <View style={{ gap: 14, borderLeftWidth: 2, borderColor: colors.rule, paddingLeft: 14 }}>
                            <Text tone="ink2">{t("adjust.body")}</Text>
                            {(open.can_fix_opening ? (["opening", "record"] as const) : (["record"] as const)).map((fix) => (
                                <View key={fix} style={{ gap: 6 }}>
                                    <Button variant="quiet" label={t(`adjust.${fix}`)} busy={busy === fix} disabled={busy !== null} onPress={() => void complete(fix)} />
                                    <Text size="small" tone="ink3">{t(`adjust.${fix}Hint`)}</Text>
                                </View>
                            ))}
                        </View>
                    )}
                </View>
            )}
        </>
    );
}

/** Farkı kuruşu kuruşuna kapatan bir olasılık. */
function Suggestion({ suggestion, currency, onApply }: { suggestion: ReconciliationSuggestion; currency: Account["currency"]; onApply: () => void }) {
    const t = useTranslations("reconcile.suggest");
    const colors = useColors();
    const { money, signed, date, shortDay } = useFormat();
    const { kind, movements, correct_amount: correct, bank_until: until } = suggestion;
    const first = movements[0];
    const shown = movements.slice(0, 5);
    const text = () => {
        if (kind === "later") return t("later", { date: date(until ?? "") });
        if (kind === "sign") return t(first.type === "transfer" ? "signTransfer" : minorOf(first.amount) > 0 ? "signIncome" : "signExpense");
        if (kind === "digits") return t("digits", { wrong: money(first.amount, currency), right: money(correct ?? "0", currency) });
        return kind === "pending" ? t("pending", { count: movements.length }) : t(kind);
    };
    return (
        <View style={{ paddingHorizontal: 16, paddingVertical: 12, gap: 4, borderBottomWidth: 1, borderColor: colors.rule }}>
            <Text>{text()}</Text>
            {shown.map((m) => (
                <Pressable key={m.key} accessibilityRole="button" onPress={() => openMovement(m)} style={{ minHeight: 44, flexDirection: "row", alignItems: "center", justifyContent: "space-between", gap: 12 }}>
                    <Text style={{ flex: 1 }}><Text style={{ textDecorationLine: "underline" }}>{m.name}</Text><Text size="small" tone="ink3"> {shortDay(m.date)}</Text></Text>
                    <Text tone="ink2">{signed(m.amount, currency, true)}</Text>
                </Pressable>
            ))}
            {movements.length > shown.length && <Text size="small" tone="ink3">{t("more", { count: movements.length - shown.length })}</Text>}
            {suggestion.solved_by_pending && <Button variant="quiet" label={t("apply")} onPress={onApply} />}
        </View>
    );
}

/** Hareket listesi. Nakitte işaret yoktur (`marked` null): para ya cüzdandadır ya değildir. */
function Movements({ movements, currency, title, marked, onToggle }: { movements: Movement[]; currency: Account["currency"]; title: string; marked: ReadonlySet<string> | null; onToggle: (key: string) => void }) {
    const t = useTranslations("reconcile.list");
    const colors = useColors();
    const { signed, date, shortDay } = useFormat();
    const [all, setAll] = useState(false);
    const note = [marked !== null && t("note"), movements.length >= MAX_MOVEMENTS && t("limited", { count: MAX_MOVEMENTS })].filter(Boolean).join(" ");
    return (
        <Sheet title={title}>
            {movements.length === 0 && <Text tone="ink2" style={{ padding: 16 }}>{t("empty")}</Text>}
            {movements.length > 0 && note !== "" && <Text size="small" tone="ink3" style={{ paddingHorizontal: 16, paddingTop: 12 }}>{note}</Text>}
            {(all ? movements : movements.slice(0, SHOWN_FIRST)).map((m) => (
                <View key={m.key} style={{ flexDirection: "row", alignItems: "center", gap: 12, paddingHorizontal: 16, borderBottomWidth: 1, borderColor: colors.rule }}>
                    <Pressable accessibilityRole="button" onPress={() => openMovement(m)} style={{ flex: 1, minHeight: 56, paddingVertical: 8, justifyContent: "center", gap: 2 }}>
                        <Text numberOfLines={2}>{m.name}</Text>
                        <Text size="small" tone="ink3">{shortDay(m.date)}</Text>
                    </Pressable>
                    <View style={{ alignItems: "flex-end", paddingTop: 8, paddingBottom: marked === null ? 8 : 2 }}>
                        <Text>{signed(m.amount, currency, true)}</Text>
                        {marked !== null && (
                            <Pressable
                                accessibilityRole="checkbox"
                                accessibilityState={{ checked: marked.has(m.key) }}
                                accessibilityLabel={t("notAtBankSr", { name: m.name, date: date(m.date) })}
                                onPress={() => onToggle(m.key)}
                                hitSlop={6}
                                style={{ minHeight: 36, flexDirection: "row", alignItems: "center", gap: 8 }}
                            >
                                <Text size="small" tone={marked.has(m.key) ? "ink" : "ink2"}>{t("notAtBank")}</Text>
                                <CheckMark checked={marked.has(m.key)} />
                            </Pressable>
                        )}
                    </View>
                </View>
            ))}
            {!all && movements.length > SHOWN_FIRST && (
                <View style={{ paddingHorizontal: 16 }}>
                    <LinkButton label={t("older", { count: movements.length - SHOWN_FIRST })} onPress={() => setAll(true)} />
                </View>
            )}
        </Sheet>
    );
}

/** Tamamlananlar; yalnızca en sonuncusu geri alınır. */
function History({ account, rows }: { account: Account; rows: Reconciliation[] }) {
    const t = useTranslations("reconcile.history");
    const tToast = useTranslations("reconcile.toast");
    const tNav = useTranslations("common.nav");
    const tMobile = useTranslations("mobile.error");
    const { date, signed } = useFormat();
    const { busy, act } = useWrite();
    const undo = async () => {
        if (busy !== null || !(await confirm(t("confirmUndo"), { yes: t("undo"), no: tNav("close") }))) return;
        await act({ name: "undo", send: () => request("DELETE", `/accounts/${account.id}/reconciliations/${rows[0].id}`), done: tToast("removed"), failed: tMobile("failed") });
    };
    return (
        <Sheet title={t("title")}>
            {rows.map((row) => (
                <Line key={row.id} label={date(row.statement_on)} hint={minorOf(row.adjustment) !== 0 ? t("adjusted", { amount: signed(row.adjustment, row.currency, true) }) : undefined}>
                    <Text>{signed(row.bank_balance, row.currency)}</Text>
                </Line>
            ))}
            <View style={{ paddingHorizontal: 16 }}><LinkButton label={t("undo")} onPress={() => void undo()} /></View>
        </Sheet>
    );
}
