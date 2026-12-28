import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { memo, useCallback, useEffect, useMemo, useRef, useState } from "react";
import { FlatList, Pressable, View } from "react-native";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import { useTranslations } from "use-intl";
import { initialPicks, keepPicks } from "@shared/utils/importPicks.ts";
import { minorOf } from "@shared/utils/money.ts";
import { ApiError, getData, request } from "@/api/client";
import type { Account, Category, ImportPreview, ImportRow, ImportTemplate } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Button, CheckMark, IconButton, Line, LinkButton, Loaded, Loading, Notice, Select, Sheet, Tag, Text, Toggle, useErrorText } from "@/ui";
import { confirm } from "@/ui/confirm";
import { Trash2 } from "@/ui/icons";
import { PageTitle } from "@/ui/Page";
import { pickFile, type PickedFile } from "@/ui/pickFile";
import { useWrite } from "@/ui/useWrite";
import { importBody, importPlan, type ImportChoices } from "@/utils/importBody";

type Mapping = ImportPreview["mapping"];
type Read = Omit<ImportChoices, "defaultCategory"> & { preview: ImportPreview };
type Options = { value: string; label: string }[];

/** Sunucunun okuduğu en çok satır (StatementParser::MAX_ROWS). */
const MAX_ROWS = 2000;
/** Eşlemede "yok" sütunu. */
const NO_COLUMN = -1;
const COLUMNS = [["date_column", "date"], ["description_column", "description"], ["amount_column", "amount"], ["debit_column", "debit"], ["credit_column", "credit"]] as const;
const ANSWERS = ["correct", "add", "skip"] as const;

/** Sunucunun PHP tarih biçimini ("d.m.Y") okunur kalıba çevirir ("GG.AA.YYYY"). */
const readableDate = (format: string, locale: string) => format.replace(/[dmYy]/g, (c) => ({ d: locale === "tr" ? "GG" : "DD", m: locale === "tr" ? "AA" : "MM", Y: "YYYY", y: "YY" })[c] ?? c);

/** Kullanıcının elle düzelttiği eşleme; tahmin ya da şablonsa sunucu onu yeniden bulur. */
const manualMapping = (read: Read | null) => (read?.preview.template.source === "manual" ? read.preview.mapping : undefined);

/** Banka dosyasından aktarma (ADR 0002, 0031). Dosya telefonda saklanmaz: bellekten gönderilir, sunucuda okunur. */
export default function ImportScreen() {
    const lists = useQuery({
        queryKey: ["ledger", "import-lists"],
        queryFn: async ({ signal }) => {
            const [accounts, categories] = await Promise.all([getData<Account[]>("/accounts", undefined, signal), getData<Category[]>("/categories", undefined, signal)]);
            return { accounts, categories };
        },
    });
    // Liste yenilenirken seçimler kaybolmasın: ekran ilk yanıttan sonra yerinde kalır; yalnızca ilk hesap açılınca baştan kurulur.
    if (lists.data) return <Importer key={String(lists.data.accounts.length > 0)} {...lists.data} />;
    return <Frame><Loaded query={lists}>{() => null}</Loaded></Frame>;
}

function Frame({ children }: { children: React.ReactNode }) {
    const t = useTranslations("import");
    const insets = useSafeAreaInsets();
    return <View style={{ paddingTop: insets.top + 4, paddingHorizontal: 20, gap: 20 }}><PageTitle back title={t("title")} />{children}</View>;
}

function Importer({ accounts, categories }: { accounts: Account[]; categories: Category[] }) {
    const t = useTranslations("import");
    const tMobile = useTranslations("mobile.import");
    const tAccounts = useTranslations("accounts.accountForm");
    const tImport = useTranslations("web.import");
    const tSms = useTranslations("sms.summary");
    const insets = useSafeAreaInsets();
    const colors = useColors();
    const errorText = useErrorText();
    const { busy, act } = useWrite();
    const [accountId, setAccountId] = useState(accounts[0]?.id ?? null);
    const [file, setFile] = useState<PickedFile | null>(null);
    const [read, setRead] = useState<Read | null>(null);
    const [defaultCategory, setDefaultCategory] = useState("");
    const [reading, setReading] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [result, setResult] = useState<{ imported: number; updated: number } | null>(null);
    // Her önizlemenin sırası: hesap ya da eşleme hızlıca değişirse geç gelen eski yanıt yenisinin yerine geçmesin.
    const turn = useRef(0);
    useEffect(() => () => void turn.current++, []);

    /** Dosyayı sunucuda okutur; eşleme verilirse tahmin yerine o, `keep` verilirse ondaki seçimler kullanılır. */
    const preview = async (target: PickedFile, account: number, mapping?: Mapping, keep?: Read, retried = false) => {
        const mine = ++turn.current;
        setReading(true);
        setError(null);
        const body = new FormData();
        body.append("account_id", String(account));
        body.append("file", target.part as Blob);
        if (mapping) {
            for (const [key] of COLUMNS) body.append(key, mapping[key] === null ? "" : String(mapping[key]));
            body.append("invert", mapping.invert ? "1" : "0");
        }
        try {
            const { data } = await request<{ data: ImportPreview }>("POST", "/imports/preview", { body });
            if (mine !== turn.current) return;
            setRead({
                preview: data,
                picks: keep ? keepPicks(keep.preview.rows, keep.picks, data.rows) : initialPicks(data.rows),
                answers: keep?.answers ?? {},
                unlinked: keep?.unlinked ?? new Set(),
            });
        } catch (e) {
            if (mine !== turn.current) return;
            setRead(null);
            const wait = e instanceof ApiError ? e.retryAfter : null;
            if (wait !== null && !retried) {
                // Sunucu aynı anda sınırlı sayıda dosya okur: söylediği süre sonra bir kez yeniden denenir.
                setError(t("upload.busy", { seconds: wait }));
                setTimeout(() => {
                    if (mine === turn.current) void preview(target, account, mapping, keep, true);
                }, wait * 1000);
                return;
            }
            setError(errorText(e, t("upload.failed")));
        } finally {
            if (mine === turn.current) setReading(false);
        }
    };

    const choose = async () => {
        let picked: Awaited<ReturnType<typeof pickFile>>;
        try {
            picked = await pickFile();
        } catch {
            return setError(tMobile("unreadable"));
        }
        if (picked === null) return;
        turn.current++;
        setResult(null);
        setRead(null);
        setReading(false);
        setFile(picked === "tooBig" ? null : picked);
        if (picked === "tooBig") return setError(tMobile("tooBig"));
        if (accountId !== null) void preview(picked, accountId);
    };
    const chooseAccount = (id: number) => {
        setAccountId(id);
        // Tekrar denetimi hesaba bağlıdır: önizleme yeni hesapla yenilenir, eşleme korunur.
        setRead(null);
        if (file) void preview(file, id, manualMapping(read));
    };

    const plan = read && importPlan(read.preview.rows, { ...read, defaultCategory });
    const skipped = read && plan ? read.preview.rows.length - plan.add.length - plan.correct.length : 0;
    const submit = () => {
        if (read === null || accountId === null) return;
        const body = importBody(accountId, read.preview, { ...read, defaultCategory });
        void act({
            // Yeniden okunan dosya yeni bir gönderimdir.
            name: `import-${turn.current}`,
            send: async (idempotencyKey) => {
                try {
                    const { data } = await request<{ data: { imported: number; updated: number } }>("POST", "/imports", { body, idempotencyKey });
                    setRead(null);
                    setFile(null);
                    setResult(data);
                    return data;
                } catch (e) {
                    // Bu arada aynı kayıtlar eklenmiş: satırlar yeniden işaretlenir, seçimi kullanıcı yeniden onaylar.
                    if (e instanceof ApiError && e.code === "import_stale" && file) void preview(file, accountId, manualMapping(read), read);
                    throw e;
                }
            },
            done: ({ imported }) => t("summary.done", { count: imported }),
            failed: t("summary.failed"),
        });
    };

    const patch = useCallback((change: (old: Read) => Partial<Read>) => setRead((old) => old && { ...old, ...change(old) }), []);
    const options = useMemo(() => categories.map((c) => ({ value: String(c.id), label: c.name })), [categories]);

    return (
        <FlatList
            data={read?.preview.rows ?? []}
            keyExtractor={(row) => String(row.line)}
            keyboardShouldPersistTaps="handled"
            style={{ marginTop: insets.top, backgroundColor: colors.paper }}
            contentContainerStyle={{ paddingTop: 4, paddingBottom: insets.bottom + 32, paddingHorizontal: 20, width: "100%", maxWidth: 720, alignSelf: "center" }}
            renderItem={({ item }) =>
                read && (
                    <Row
                        row={item}
                        currency={read.preview.currency}
                        include={read.picks[item.line]?.include ?? false}
                        category={read.picks[item.line]?.category ?? ""}
                        fallback={defaultCategory}
                        answer={read.answers[item.line] ?? null}
                        linked={!read.unlinked.has(item.line)}
                        options={options}
                        onChange={patch}
                    />
                )
            }
            ListHeaderComponent={
                <View style={{ gap: 20, paddingBottom: read ? 0 : 20 }}>
                    <PageTitle back title={t("title")} />
                    <Text tone="ink2">{t("note")}</Text>
                    {accounts.length === 0 ? (
                        <>
                            <Notice tone="accent">{tMobile("needAccount")}</Notice>
                            <Button label={tAccounts("createTitle")} onPress={() => router.push("/hesap-duzenle")} />
                        </>
                    ) : (
                        <>
                            <Select label={t("upload.account")} options={accounts.map((a) => ({ value: a.id, label: a.name, detail: a.currency }))} value={accountId} onChange={chooseAccount} />
                            <View style={{ gap: 8 }}>
                                <Text size="small" tone="ink2" font="strong">{t("upload.file")}</Text>
                                {file && <Text numberOfLines={1}>{file.name}</Text>}
                                <Button variant={read ? "quiet" : "primary"} label={tMobile(file ? "another" : "pick")} disabled={busy !== null} onPress={() => void choose()} />
                                <Text size="small" tone="ink3">{t("upload.fileHint")}</Text>
                            </View>
                        </>
                    )}
                    {reading && <Loading />}
                    {error !== null && <Notice>{error}</Notice>}
                    {result && (
                        <>
                            <Notice tone="accent">{t("summary.done", { count: result.imported })} {tSms("corrected", { count: result.updated })}</Notice>
                            <Button variant="quiet" label={t("summary.seeTransactions")} onPress={() => router.push("/islemler")} />
                        </>
                    )}
                    {read && file && accountId !== null && (
                        <>
                            <Columns preview={read.preview} disabled={reading} onChange={(mapping) => void preview(file, accountId, mapping)} />
                            <Statement preview={read.preview} />
                            <Select label={t("rows.defaultCategory")} options={[{ value: "", label: t("mapping.none") }, ...options]} value={defaultCategory} onChange={setDefaultCategory} />
                            <RowsHead read={read} onChange={patch} />
                        </>
                    )}
                </View>
            }
            ListFooterComponent={
                <View style={{ gap: 20, paddingTop: 20 }}>
                    {read && plan && (
                        <View accessibilityLiveRegion="polite" style={{ gap: 8 }}>
                            <Text font="strong">{t("summary.selected", { count: plan.add.length })}</Text>
                            {plan.correct.length > 0 && <Text size="small" tone="ink2">{tImport("recurring.correct")}: {plan.correct.length}</Text>}
                            {skipped > 0 && <Text size="small" tone="ink2">{t("summary.skipped", { count: skipped })}</Text>}
                            {plan.uncertainSkipped > 0 && <Text size="small" tone="danger">{t("summary.uncertainSkipped", { count: plan.uncertainSkipped })}</Text>}
                            {plan.missingCategory > 0 && <Text size="small" tone="danger">{t("summary.missingCategory", { count: plan.missingCategory })}</Text>}
                            {plan.unanswered > 0 && <Text size="small" tone="danger">{tImport("recurringUnanswered", { count: plan.unanswered })}</Text>}
                            <Button
                                label={t("summary.import")}
                                busy={busy !== null}
                                disabled={reading || plan.add.length + plan.correct.length === 0 || plan.missingCategory > 0 || plan.unanswered > 0}
                                onPress={submit}
                            />
                        </View>
                    )}
                    <Templates />
                </View>
            }
        />
    );
}

/** Hangi sütunun ne olduğu; dosya tanındıysa kapalı durur, düzeltilince önizleme yenilenir. */
function Columns({ preview, disabled, onChange }: { preview: ImportPreview; disabled: boolean; onChange: (mapping: Mapping) => void }) {
    const t = useTranslations("import.mapping");
    const { locale } = usePreferences();
    const { mapping, template } = preview;
    const [open, setOpen] = useState(preview.rows.every((r) => r.error !== null));
    const headers = [{ value: NO_COLUMN, label: t("none") }, ...preview.headers.map((h, value) => ({ value, label: h || `#${value + 1}` }))];
    return (
        <Sheet title={t("title")}>
            <View style={{ padding: 16, gap: 12, opacity: disabled ? 0.5 : 1 }}>
                {preview.source !== "csv" && <Tag>{t(preview.source)}</Tag>}
                <Text tone="ink2">{t(`source.${template.source}`, { name: template.name ?? "" })}</Text>
                {preview.date_format && <Text size="small" tone="ink3">{t("dateFormat", { format: readableDate(preview.date_format, locale) })}</Text>}
                {preview.truncated && <Text size="small" tone="danger">{t("truncated", { max: MAX_ROWS })}</Text>}
                {!open && <LinkButton label={t("title")} expanded={false} onPress={() => setOpen(true)} />}
                {open && (
                    <>
                        {COLUMNS.map(([key, label]) => (
                            <Select key={key} label={t(label)} options={headers} value={mapping[key] ?? NO_COLUMN} onChange={(value) => !disabled && onChange({ ...mapping, [key]: value === NO_COLUMN ? null : value })} />
                        ))}
                        <Toggle label={t("invert")} value={mapping.invert} onChange={(invert) => !disabled && onChange({ ...mapping, invert })} />
                        {mapping.date_column !== null && <Text size="small" tone="ink3">{t("remember")}</Text>}
                    </>
                )}
            </View>
        </Sheet>
    );
}

/** PDF ekstrenin kendi toplamıyla satırların mutabakatı. */
function Statement({ preview: { statement, currency } }: { preview: ImportPreview }) {
    const t = useTranslations("import.statement");
    const { signed } = useFormat();
    if (statement === null) return null;
    const gap = statement.difference;
    return (
        <Sheet title={t("title")}>
            {([["totalDue", statement.total_due], ["previous", statement.previous], ["rowsNet", statement.rows_net]] as const).map(([key, value]) => (
                <Line key={key} label={t(key)}><Text style={{ fontVariant: ["tabular-nums"] }}>{value === null ? "—" : signed(value, currency)}</Text></Line>
            ))}
            <Text tone={gap !== null && minorOf(gap) !== 0 ? "danger" : "ink2"} style={{ padding: 16 }}>
                {gap === null ? t("unknown") : minorOf(gap) === 0 ? t("matched") : t("difference", { amount: signed(gap, currency) })}
            </Text>
        </Sheet>
    );
}

function RowsHead({ read, onChange }: { read: Read; onChange: (change: (old: Read) => Partial<Read>) => void }) {
    const t = useTranslations("import.rows");
    const colors = useColors();
    // Düzenli kayıtla eşleşen satırın kendi sorusu vardır; toplu seçime girmez.
    const free = read.preview.rows.filter((r) => r.error === null && !r.recurring);
    const uncertain = free.filter((r) => r.uncertain).length;
    const all = free.length > 0 && free.every((r) => read.picks[r.line]?.include);
    const toggle = () => onChange(({ picks }) => ({ picks: { ...picks, ...Object.fromEntries(free.map((r) => [r.line, { ...picks[r.line], include: !all }])) } }));
    return (
        <View style={{ gap: 8, borderBottomWidth: 1, borderColor: colors.ink, paddingBottom: 8 }}>
            <Text size="title" font="serif" accessibilityRole="header">{t("title")}</Text>
            {uncertain > 0 && <Text size="small" tone="danger">{t("uncertainRows", { count: uncertain })}</Text>}
            {read.preview.rows.length === 0 && <Text tone="ink2">—</Text>}
            {free.length > 0 && (
                <Pressable accessibilityRole="checkbox" accessibilityState={{ checked: all }} onPress={toggle} style={{ flexDirection: "row", alignItems: "center", gap: 12, minHeight: 44 }}>
                    <CheckMark checked={all} />
                    <Text>{t("includeAll")}</Text>
                </Pressable>
            )}
        </View>
    );
}

const DUPLICATES = { installment: "installmentDuplicate", transfer: "transferDuplicate", sms: "smsDuplicate", recurring: "recurringDuplicate", same_day: "duplicate" } as const;

type RowProps = {
    row: ImportRow;
    currency: string;
    include: boolean;
    category: string;
    fallback: string;
    answer: Read["answers"][number] | null;
    linked: boolean;
    options: Options;
    onChange: (change: (old: Read) => Partial<Read>) => void;
};

/** Tek satır. İki bin satırlık dosyada yalnızca değişen satır yeniden çizilsin diye saklanır. */
const Row = memo(function Row({ row, currency, include, category, fallback, answer, linked, options, onChange }: RowProps) {
    const t = useTranslations("import");
    const tChoice = useTranslations("web.import.recurring");
    const tRule = useTranslations("web.recurring");
    const colors = useColors();
    const { money, date } = useFormat();
    const { line, recurring, expected, installment } = row;
    const added = row.error === null && (recurring ? answer === "add" : include);
    const amount = row.amount ? `${row.type === "income" ? "+" : "−"}${money(row.amount, currency)}` : "—";
    const name = row.description ?? t("rows.noDescription");
    const pick = (change: Partial<Read["picks"][number]>) => onChange(({ picks }) => ({ picks: { ...picks, [line]: { ...picks[line], ...change } } }));
    const duplicate = row.duplicate && !recurring ? DUPLICATES[row.duplicate_reason ?? "same_day"] : null;
    const head = (
        <View style={{ flex: 1, gap: 2 }}>
            <View style={{ flexDirection: "row", justifyContent: "space-between", alignItems: "baseline", gap: 12 }}>
                <Text numberOfLines={2} tone={added ? "ink" : "ink3"} style={{ flexShrink: 1 }}>{name}</Text>
                <Text font="strong" tone={!added ? "ink3" : row.type === "income" ? "income" : "ink"} style={{ fontVariant: ["tabular-nums"] }}>{amount}</Text>
            </View>
            <Text size="small" tone="ink3">
                {[`${t("rows.line")} ${line}`, row.date && date(row.date), installment && t("rows.installment", { number: installment.number, count: installment.count })].filter(Boolean).join(" · ")}
            </Text>
        </View>
    );

    return (
        <View style={{ borderBottomWidth: 1, borderColor: colors.rule, paddingVertical: 10, gap: 8 }}>
            {row.error === null && !recurring ? (
                <Pressable accessibilityRole="checkbox" accessibilityLabel={`${t("rows.include")}: ${name}, ${amount}`} accessibilityState={{ checked: include }} onPress={() => pick({ include: !include })} style={{ flexDirection: "row", alignItems: "center", gap: 12, minHeight: 44 }}>
                    <CheckMark checked={include} />
                    {head}
                </Pressable>
            ) : (
                head
            )}
            {row.error !== null && <Tag tone="danger">{t(`rows.error.${row.error}`)}</Tag>}
            {row.uncertain && !recurring && <Note tag={t("rows.uncertain")} text={t("rows.uncertainHint")} tone="danger" />}
            {duplicate && <Note tag={t(`rows.${duplicate}`)} text={t(`rows.${duplicate}Hint`)} tone="accent" />}
            {row.rule_id !== null && <Note tag={t("rows.rule")} text={row.original_description ? t("rows.ruleHint", { original: row.original_description }) : ""} tone="ink2" />}
            {recurring && (
                <>
                    <Text size="small">{tChoice("found", { description: recurring.description ?? t("rows.noDescription"), date: date(recurring.date), amount: money(recurring.amount, currency) })}</Text>
                    <Select label={tChoice("choose")} placeholder="—" options={ANSWERS.map((value) => ({ value, label: tChoice(value) }))} value={answer} onChange={(value) => onChange(({ answers }) => ({ answers: { ...answers, [line]: value } }))} />
                </>
            )}
            {added && expected && (
                <Toggle
                    label={tRule("settles", { name: expected.description ?? t("rows.noDescription"), date: date(expected.date) })}
                    value={linked}
                    onChange={(value) => onChange(({ unlinked }) => ({ unlinked: new Set(value ? [...unlinked].filter((l) => l !== line) : [...unlinked, line]) }))}
                />
            )}
            {added && (
                <Select
                    label={t("rows.category")}
                    options={[{ value: "", label: options.find((o) => o.value === fallback)?.label ?? t("mapping.none") }, ...options]}
                    value={category}
                    onChange={(value) => pick({ category: value })}
                />
            )}
            {added && category === "" && fallback === "" && <Text size="small" tone="danger">{t("summary.missingCategory", { count: 1 })}</Text>}
        </View>
    );
});

function Note({ tag, text, tone }: { tag: string; text: string; tone: "danger" | "accent" | "ink2" }) {
    return (
        <View style={{ gap: 4 }}>
            <Tag tone={tone}>{tag}</Tag>
            {text !== "" && <Text size="small" tone="ink3">{text}</Text>}
        </View>
    );
}

/** Öğrenilmiş sütun eşlemeleri; silinince o bankanın dosyası yeniden tahminle açılır. */
function Templates() {
    const t = useTranslations("import.templates");
    const tCommon = useTranslations("scenarios.change");
    const colors = useColors();
    const { date } = useFormat();
    const { busy, act } = useWrite();
    const templates = useQuery({ queryKey: ["ledger", "import-templates"], queryFn: ({ signal }) => getData<ImportTemplate[]>("/import-templates", undefined, signal) });
    const remove = async ({ id, name }: ImportTemplate) => {
        if (!(await confirm(t("confirmDelete", { name }), { yes: t("delete"), no: tCommon("cancel") }))) return;
        await act({ name: `template-${id}`, send: () => request("DELETE", `/import-templates/${id}`), done: t("deleted"), failed: t("failed") });
    };
    return (
        <Sheet title={t("title")}>
            <Text size="small" tone="ink3" style={{ padding: 16 }}>{t("note")}</Text>
            <Loaded query={templates}>
                {(list) => (
                    <>
                        {list.length === 0 && <Text tone="ink2" style={{ paddingHorizontal: 16, paddingBottom: 16 }}>{t("empty")}</Text>}
                        {list.map((template) => (
                            <View key={template.id} style={{ flexDirection: "row", alignItems: "center", paddingLeft: 16, paddingVertical: 6, borderTopWidth: 1, borderColor: colors.rule }}>
                                <View style={{ flex: 1, gap: 2 }}>
                                    <Text numberOfLines={1}>{template.name}</Text>
                                    <Text size="small" tone="ink3">{[t("uses", { count: template.uses }), template.last_used_at && date(template.last_used_at.slice(0, 10))].filter(Boolean).join(" · ")}</Text>
                                </View>
                                <IconButton label={t("deleteItem", { name: template.name })} onPress={() => busy === null && void remove(template)}><Trash2 size={18} color={colors.ink3} /></IconButton>
                            </View>
                        ))}
                    </>
                )}
            </Loaded>
        </Sheet>
    );
}
