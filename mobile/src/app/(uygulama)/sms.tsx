import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { useState } from "react";
import { Pressable, View } from "react-native";
import { useTranslations } from "use-intl";
import { privateText } from "@shared/utils/privateText.ts";
import { splitMessages } from "@shared/utils/shareInbox.ts";
import { ApiError, getData, request } from "@/api/client";
import type { Account, Category, Project, SmsPattern, SmsPreviewItem } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Button, CheckMark, Field, IconButton, LinkButton, Loaded, Notice, Select, Sheet, Tag, Text, Toggle, useErrorText } from "@/ui";
import { confirm } from "@/ui/confirm";
import { DateField } from "@/ui/DateField";
import { Trash2 } from "@/ui/icons";
import { Page } from "@/ui/Page";
import { useWrite } from "@/ui/useWrite";
import { actionOf, isSelectable, missingOf, NONE, smsBody, startPick, type SmsPick } from "@/utils/sms";

/** Sunucudaki PreviewSmsRequest::MAX_MESSAGES ile aynı. */
const MAX_MESSAGES = 50;
/** Bu güvenin altındaki SMS "kontrol edin" diye işaretlenir. */
const LOW_CONFIDENCE = 0.7;
const REASONS = ["otp", "invalid_text", "too_long", "empty", "declined", "info", "card_payment", "cash_withdrawal", "reversal_unmatched", "reversal_installment", "recorded", "batch"] as const;
const STATUS_TONES = { ready: "income", needs_input: "accent", duplicate: "ink2", ignored: "ink2", rejected: "danger" } as const;

type Lists = { accounts: Account[]; categories: Category[]; projects: Project[] };
type Read = { asOf: number; messages: string[]; items: SmsPreviewItem[]; picks: Record<number, SmsPick> };
type Result = { recorded: number; installments: number; reversed: number; corrected: number };

/** Banka SMS'inden kayıt (ADR 0021). Metin yapıştırılır, sunucuda okunur ve saklanmaz; telefona da yazılmaz. */
export default function SmsScreen() {
    const t = useTranslations("sms");
    const tMobile = useTranslations("mobile.sms");
    const lists = useQuery({
        queryKey: ["ledger", "sms-lists"],
        queryFn: async ({ signal }): Promise<Lists> => {
            const [accounts, categories, projects] = await Promise.all([
                getData<Account[]>("/accounts", undefined, signal),
                getData<Category[]>("/categories", undefined, signal),
                getData<Project[]>("/projects", undefined, signal),
            ]);
            return { accounts, categories, projects };
        },
    });
    return (
        <Page back title={t("title")}>
            <Text tone="ink2">{tMobile("note")}</Text>
            <Loaded query={lists}>{(data) => <Reader lists={data} />}</Loaded>
            <Patterns />
        </Page>
    );
}

function Reader({ lists }: { lists: Lists }) {
    const t = useTranslations("sms");
    const { hidden } = usePreferences();
    const errorText = useErrorText();
    const { busy, act } = useWrite();
    const [text, setText] = useState("");
    const [read, setRead] = useState<Read | null>(null);
    const [reading, setReading] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [result, setResult] = useState<Result | null>(null);
    const parts = splitMessages(text);

    const preview = async (messages: string[]) => {
        setReading(true);
        setError(null);
        setResult(null);
        try {
            const { data } = await request<{ data: { as_of: number; items: SmsPreviewItem[] } }>("POST", "/sms/preview", { body: { messages } });
            setRead({ asOf: data.as_of, messages, items: data.items, picks: Object.fromEntries(data.items.map((i) => [i.index, startPick(i)])) });
        } catch (e) {
            setRead(null);
            setError(errorText(e, t("input.failed")));
        } finally {
            setReading(false);
        }
    };
    const clear = () => {
        setText("");
        setRead(null);
        setError(null);
    };

    const currencyOf = (id: number | null) => lists.accounts.find((a) => a.id === id)?.currency;
    const selected = read?.items.filter((i) => actionOf(i, read.picks[i.index]) !== null) ?? [];
    const incomplete = read !== null && (selected.some((i) => missingOf(i, read.picks[i.index], currencyOf(read.picks[i.index].account)).length > 0) || read.items.some((i) => isSelectable(i) && i.recurring && read.picks[i.index].answer === null));

    const submit = () => {
        if (read === null) return;
        const items = selected.map((i) => smsBody(i, read.picks[i.index], read.messages[i.index], lists.projects.length > 0));
        void act({
            name: `sms-${read.asOf}`,
            send: async (idempotencyKey) => {
                try {
                    const { data } = await request<{ data: Result }>("POST", "/sms/commit", { body: { as_of: read.asOf, items }, idempotencyKey });
                    clear();
                    setResult(data);
                    return data;
                } catch (e) {
                    // Bu arada aynı kayıt eklenmiş: SMS'ler yeniden okunur, seçimi kullanıcı yeniden onaylar.
                    if (e instanceof ApiError && Object.keys(e.errors).some((key) => key.endsWith("as_of"))) void preview(read.messages);
                    throw e;
                }
            },
            done: (data) => t("summary.done", data),
            failed: t("summary.failed"),
        });
    };

    return (
        <>
            <View style={{ gap: 8 }}>
                <Field
                    label={t("input.label")}
                    // Okunan SMS gizlilik modunda tutarsız gösterilir; gizli metin düzenlenemez.
                    value={privateText(text, hidden && read !== null)}
                    editable={!(hidden && read !== null)}
                    onChangeText={setText}
                    placeholder={t("input.placeholder")}
                    multiline
                    maxLength={MAX_MESSAGES * 1100}
                    autoCorrect={false}
                    style={{ minHeight: 132, maxHeight: 260, textAlignVertical: "top" }}
                />
                <Text size="small" tone="ink3">{t("input.hint", { max: MAX_MESSAGES })}</Text>
                {parts.length > MAX_MESSAGES && <Text size="small" tone="danger">{t("input.tooMany", { count: parts.length, max: MAX_MESSAGES })}</Text>}
            </View>
            {error !== null && <Notice>{error}</Notice>}
            <Button variant={read ? "quiet" : "primary"} label={t("input.preview")} busy={reading} disabled={parts.length === 0 || busy !== null} onPress={() => void preview(parts.slice(0, MAX_MESSAGES))} />
            {text !== "" && <LinkButton label={t("input.clear")} onPress={clear} />}
            {result && (
                <Notice tone="accent">
                    {t("summary.done", result)} {t("summary.corrected", { count: result.corrected })}
                </Notice>
            )}
            {result && <Button variant="quiet" label={t("summary.seeTransactions")} onPress={() => router.push("/islemler")} />}
            {read && (
                <>
                    {read.items.map((item) => (
                        <SmsCard
                            key={`${read.asOf}-${item.index}`}
                            item={item}
                            message={read.messages[item.index]}
                            pick={read.picks[item.index]}
                            lists={lists}
                            onChange={(patch) => setRead((old) => old && { ...old, picks: { ...old.picks, [item.index]: { ...old.picks[item.index], ...patch } } })}
                        />
                    ))}
                    <Text font="strong" accessibilityLiveRegion="polite">{t("summary.selected", { count: selected.length })}</Text>
                    <Button label={t("summary.save")} busy={busy !== null} disabled={reading || selected.length === 0 || incomplete} onPress={submit} />
                </>
            )}
        </>
    );
}

type CardProps = { item: SmsPreviewItem; message: string; pick: SmsPick; lists: Lists; onChange: (patch: Partial<SmsPick>) => void };

function SmsCard({ item, message, pick, lists, onChange }: CardProps) {
    const t = useTranslations("sms.items");
    const tShared = useTranslations("sms.items.recurring");
    const tRows = useTranslations("import.rows");
    const tRule = useTranslations("web.recurring");
    const tMissing = useTranslations("sms.items.fields");
    const colors = useColors();
    const { hidden } = usePreferences();
    const { money, date } = useFormat();
    const selectable = isSelectable(item);
    const reason = REASONS.find((r) => r === item.reason);
    const low = item.confidence !== null && Math.min(...Object.values(item.confidence)) < LOW_CONFIDENCE;
    const currency = lists.accounts.find((a) => a.id === pick.account)?.currency;
    const { recurring, expected } = item;
    const active = actionOf(item, pick) !== null;
    const missing = active ? missingOf(item, pick, currency) : [];
    const kind = `#${item.index + 1} · ${t(`class.${item.class ?? "unknown"}`)}`;
    const title = (
        <View style={{ flex: 1, flexDirection: "row", flexWrap: "wrap", alignItems: "center", gap: 8 }}>
            <Text font="strong">{kind}</Text>
            <Tag tone={STATUS_TONES[item.status]}>{t(`status.${item.status}`)}</Tag>
        </View>
    );

    return (
        <Sheet>
            {selectable && !recurring ? (
                <Pressable accessibilityRole="checkbox" accessibilityLabel={`${t("include")}: ${kind}`} accessibilityState={{ checked: pick.include }} onPress={() => onChange({ include: !pick.include })} style={{ flexDirection: "row", alignItems: "center", gap: 12, minHeight: 52, paddingHorizontal: 16 }}>
                    <CheckMark checked={pick.include} />
                    {title}
                </Pressable>
            ) : (
                <View style={{ flexDirection: "row", minHeight: 52, alignItems: "center", paddingHorizontal: 16 }}>{title}</View>
            )}
            <View style={{ paddingHorizontal: 16, paddingBottom: 16, gap: 12 }}>
                {/* Doğrulama kodu ve okunamayan SMS ekranda yinelenmez. */}
                {item.status !== "rejected" && <Text size="small" tone="ink3" numberOfLines={3}>{privateText(message, hidden)}</Text>}
                {!selectable && reason && <Text size="small" tone="ink2">{t(`reason.${reason}`)}</Text>}
                {!selectable && reason === "reversal_installment" && <LinkButton label={t("openPlans")} onPress={() => router.push("/kartlar")} />}
                {selectable && item.from_pattern && <Text size="small" tone="ink3">{t("fromPattern")}</Text>}
                {selectable && low && <Text size="small" tone="danger">{t("lowConfidence")}</Text>}
                {selectable && item.possible_duplicate && !recurring && <Text size="small" tone="accent">{t("possibleDuplicate")}</Text>}
                {recurring && (
                    <View style={{ gap: 8 }}>
                        <Text>
                            {tShared("found", {
                                description: recurring.description ?? tRows("noDescription"),
                                date: date(recurring.date),
                                recorded: money(recurring.amount, currency ?? item.currency ?? "TRY"),
                                bank: item.amount === null ? "—" : money(item.amount, item.currency ?? "TRY"),
                            })}
                        </Text>
                        <Select label={t("include")} placeholder="—" options={(["correct", "record", "skip"] as const).map((value) => ({ value, label: tShared(value) }))} value={pick.answer} onChange={(answer) => onChange({ answer })} />
                    </View>
                )}
                {item.reversal_of && <Text size="small" tone="ink2">{t("reversal", { date: date(item.reversal_of.date), description: item.reversal_of.description ?? "—", amount: money(item.reversal_of.amount, currency ?? item.currency ?? "TRY") })}</Text>}
                {active && expected && (item.action ?? "record") === "record" && (
                    <Toggle label={tRule("settles", { name: expected.description ?? tRows("noDescription"), date: date(expected.date) })} value={pick.link} onChange={(link) => onChange({ link })} />
                )}
                {active && <SmsFields item={item} pick={pick} lists={lists} currency={currency} onChange={onChange} />}
                {missing.length > 0 && <Text size="small" tone="danger" style={{ borderTopWidth: 1, borderColor: colors.rule, paddingTop: 10 }}>{t("missing", { fields: missing.map((m) => tMissing(m)).join(", ") })}</Text>}
            </View>
        </Sheet>
    );
}

function SmsFields({ item, pick, lists, currency, onChange }: Omit<CardProps, "message"> & { currency: string | undefined }) {
    const t = useTranslations("sms.items");
    const tProjects = useTranslations("projects");
    const { money } = useFormat();
    const action = actionOf(item, pick);
    const chosen = item.amounts.find((a) => a.index === pick.amountIndex);
    const mismatch = currency !== undefined && chosen !== undefined && chosen.currency !== currency;
    const hint = (text: string, danger = false) => <Text size="small" tone={danger ? "danger" : "ink3"}>{text}</Text>;

    return (
        <>
            <View style={{ gap: 6 }}>
                <Select label={t("account")} placeholder={t("chooseAccount")} options={lists.accounts.map((a) => ({ value: a.id, label: a.name, detail: a.currency }))} value={pick.account} onChange={(account) => onChange({ account })} />
                {item.account_match && hint(t(`accountMatch.${item.account_match}`, { last4: item.card_last_four ?? "" }))}
            </View>
            <View style={{ gap: 6 }}>
                <DateField label={t("date")} value={pick.date || null} onChange={(day) => onChange({ date: day })} />
                {item.date_guessed && hint(t("dateGuessed"))}
            </View>
            {action !== "reverse" && (
                <>
                    {item.amounts.length > 0 && (
                        <Select label={t("amount")} placeholder="—" options={item.amounts.map((a) => ({ value: a.index, label: money(a.amount, a.currency), detail: a.excluded ? t("excluded") : undefined }))} value={pick.amountIndex} onChange={(amountIndex) => onChange({ amountIndex })} />
                    )}
                    {(mismatch || pick.manual !== "" || item.amounts.length === 0) && (
                        <View style={{ gap: 6 }}>
                            <Field label={t("amountManual")} value={pick.manual} onChangeText={(manual) => onChange({ manual })} placeholder="0,00" keyboardType="decimal-pad" maxLength={16} />
                            {mismatch && hint(t("currencyMismatch", { currency: chosen.currency, account: currency }), true)}
                        </View>
                    )}
                </>
            )}
            {(action === "record" || action === "installment") && (
                <>
                    {action === "record" && <Select label={t("type")} placeholder={t("chooseType")} options={(["expense", "income"] as const).map((value) => ({ value, label: t(value) }))} value={pick.type} onChange={(type) => onChange({ type })} />}
                    <View style={{ gap: 6 }}>
                        <Select label={t("category")} placeholder={t("chooseCategory")} options={lists.categories.map((c) => ({ value: c.id, label: c.name }))} value={pick.category} onChange={(category) => onChange({ category })} />
                        {item.category_source && item.category_id === pick.category && hint(t(`categorySource.${item.category_source}`))}
                    </View>
                    {item.merchants.length > 1 && (
                        <Select
                            label={t("merchant")}
                            placeholder="—"
                            options={item.merchants.map((m) => ({ value: m.index, label: m.text }))}
                            value={pick.merchant}
                            onChange={(merchant) => onChange({ merchant, description: item.merchants.find((m) => m.index === merchant)?.text ?? pick.description })}
                        />
                    )}
                    <Field label={t("description")} value={pick.description} onChangeText={(description) => onChange({ description })} maxLength={255} />
                    {action === "record" && lists.projects.length > 0 && (
                        <Select
                            label={tProjects("transaction.label")}
                            options={[{ value: NONE, label: tProjects("transaction.none") }, ...lists.projects.map((p) => ({ value: p.id, label: p.name, detail: p.status === "finished" ? tProjects("finished") : undefined }))]}
                            value={pick.project}
                            onChange={(project) => onChange({ project })}
                        />
                    )}
                    {action === "installment" && item.installment_count !== null && hint(t("installments", { count: item.installment_count }))}
                </>
            )}
        </>
    );
}

/** Öğrenilmiş SMS biçimleri; silinince o bankanın SMS'leri yeniden tahminle okunur. */
function Patterns() {
    const t = useTranslations("sms.patterns");
    const tClass = useTranslations("sms.items.class");
    const tCommon = useTranslations("scenarios.change");
    const colors = useColors();
    const { date } = useFormat();
    const { busy, act } = useWrite();
    const patterns = useQuery({ queryKey: ["ledger", "sms-patterns"], queryFn: ({ signal }) => getData<SmsPattern[]>("/sms-patterns", undefined, signal) });
    const remove = async (id: number) => {
        if (!(await confirm(t("confirmDelete"), { yes: t("delete"), no: tCommon("cancel") }))) return;
        await act({ name: `pattern-${id}`, send: () => request("DELETE", `/sms-patterns/${id}`), done: t("deleted"), failed: t("failed") });
    };
    return (
        <Sheet title={t("title")}>
            <Text size="small" tone="ink3" style={{ padding: 16 }}>{t("note")}</Text>
            <Loaded query={patterns}>
                {(list) => (
                    <>
                        {list.length === 0 && <Text tone="ink2" style={{ paddingHorizontal: 16, paddingBottom: 16 }}>{t("empty")}</Text>}
                        {list.map((p) => (
                            <View key={p.id} style={{ flexDirection: "row", alignItems: "center", paddingLeft: 16, paddingVertical: 6, borderTopWidth: 1, borderColor: colors.rule }}>
                                <View style={{ flex: 1, gap: 2 }}>
                                    <Text>{tClass(p.class)}</Text>
                                    <Text size="small" tone="ink3">{[t("uses", { count: p.uses }), p.last_used_at && date(p.last_used_at.slice(0, 10))].filter(Boolean).join(" · ")}</Text>
                                </View>
                                <IconButton label={`${t("delete")}: ${tClass(p.class)}`} onPress={() => busy === null && void remove(p.id)}><Trash2 size={18} color={colors.ink3} /></IconButton>
                            </View>
                        ))}
                    </>
                )}
            </Loaded>
        </Sheet>
    );
}
