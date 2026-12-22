"use client";

import React, { useRef, useState } from "react";
import Link from "next/link";
import { FileUp, Trash2 } from "lucide-react";
import { useTranslations } from "next-intl";
import toast from "react-hot-toast";
import api, { errorCode, errorMessage, idempotent, newIdempotencyKey, retryAfterSeconds, unwrap } from "@/api/axios";
import type { Account, Category, ImportPreview, ImportRow, ImportTemplate } from "@/api/types";
import { ErrorState, LoadingState } from "@/components/StateViews";
import { Button, PageHeader, Sheet, Tag, fieldClass, labelClass } from "@/components/ui";
import { useAuth } from "@/context/AuthContext";
import { useApi, useInvalidate } from "@/hooks/useApi";
import { formatDate, formatMoney } from "@/utils/format";
import { initialPicks, keepPicks, type RowPick, type RowPicks } from "@/utils/importPicks";

type Mapping = ImportPreview["mapping"];
type ColumnKey = Exclude<keyof Mapping, "invert">;

const COLUMNS: { key: ColumnKey; label: "date" | "description" | "amount" | "debit" | "credit" }[] = [
    { key: "date_column", label: "date" },
    { key: "description_column", label: "description" },
    { key: "amount_column", label: "amount" },
    { key: "debit_column", label: "debit" },
    { key: "credit_column", label: "credit" },
];

type Loaded = { preview: ImportPreview; picks: RowPicks };

const MAX_ROWS = 2000;

/** Sunucunun PHP tarih biçimini ("d.m.Y") okunur kalıba çevirir ("GG.AA.YYYY"). */
function readableDateFormat(format: string, locale: string): string {
    const parts: Record<string, string> = locale === "tr" ? { d: "GG", m: "AA", Y: "YYYY", y: "YY" } : { d: "DD", m: "MM", Y: "YYYY", y: "YY" };
    return format.replace(/[dmYy]/g, (c) => parts[c]);
}

export default function ImportPage() {
    const t = useTranslations("import");
    const { user } = useAuth();
    const locale = user?.locale ?? "tr";
    const invalidate = useInvalidate();

    const accounts = useApi(["ledger", "accounts"], async () => unwrap<Account[]>(await api.get("/accounts")));
    const categories = useApi(["categories"], async () => unwrap<Category[]>(await api.get("/categories")));
    // İçe aktarma yeni şablon öğretir; "ledger" tazelenince liste de tazelenir.
    const templates = useApi(["ledger", "import-templates"], async () => unwrap<ImportTemplate[]>(await api.get("/import-templates")));

    const [accountChoice, setAccountChoice] = useState("");
    const [file, setFile] = useState<File | null>(null);
    const [loaded, setLoaded] = useState<Loaded | null>(null);
    const [defaultCategory, setDefaultCategory] = useState("");
    const [reading, setReading] = useState(false);
    const [importing, setImporting] = useState(false);
    const [done, setDone] = useState<number | null>(null);
    const fileInput = useRef<HTMLInputElement | null>(null);
    const submitKey = useRef(newIdempotencyKey());
    // Her önizleme isteğinin sırası: hesap ya da eşleme hızlıca değişirse geç
    // gelen eski yanıt yenisinin yerine geçmesin (başka hesabın tekrar denetimi).
    const previewSeq = useRef(0);

    const accountList = (accounts.data ?? []).filter((a) => !a.archived);
    const accountId = accountChoice || String(accountList[0]?.id ?? "");
    const categoryName = (id: string) => (categories.data ?? []).find((c) => String(c.id) === id)?.name;

    /** Dosyayı sunucuda çözdürür; eşleme verilirse tahmin yerine o, `keep` verilirse ondaki seçim kullanılır. */
    const runPreview = async (target: File, account: string, mapping?: Mapping, keep?: Loaded, retried = false) => {
        const seq = ++previewSeq.current;
        setReading(true);
        const body = new FormData();
        body.append("account_id", account);
        body.append("file", target);
        if (mapping) {
            COLUMNS.forEach(({ key }) => body.append(key, mapping[key] === null ? "" : String(mapping[key])));
            body.append("invert", mapping.invert ? "1" : "0");
        }
        try {
            const preview = unwrap<ImportPreview>(await api.post("/imports/preview", body));
            if (seq !== previewSeq.current) return;
            setLoaded({ preview, picks: keep ? keepPicks(keep.preview.rows, keep.picks, preview.rows) : initialPicks(preview.rows) });
            submitKey.current = newIdempotencyKey();
        } catch (err) {
            if (seq !== previewSeq.current) return;
            setLoaded(null);
            // Sunucu aynı anda sınırlı sayıda dosya okur (503 + Retry-After):
            // bir kez, söylenen süre sonra kendiliğinden yeniden denenir. Bu
            // arada dosya ya da hesap değişirse sıra numarası eski denemeyi düşürür.
            const wait = retried ? null : retryAfterSeconds(err);
            if (wait !== null) {
                toast(t("upload.busy", { seconds: wait }));
                window.setTimeout(() => {
                    if (seq === previewSeq.current) void runPreview(target, account, mapping, keep, true);
                }, wait * 1000);
                return;
            }
            toast.error(errorMessage(err, t("upload.failed")));
        } finally {
            if (seq === previewSeq.current) setReading(false);
        }
    };

    const chooseFile = (e: React.ChangeEvent<HTMLInputElement>) => {
        const next = e.target.files?.[0] ?? null;
        setFile(next);
        setDone(null);
        setLoaded(null);
        if (next && accountId) void runPreview(next, accountId);
        else previewSeq.current++; // dosya kaldırıldı: yoldaki yanıt gösterilmez
    };

    const chooseAccount = (e: React.ChangeEvent<HTMLSelectElement>) => {
        setAccountChoice(e.target.value);
        // Tekrar denetimi hesaba bağlı: önizleme yeni hesapla yenilenir, eşleme
        // korunur. Önceki önizleme gelmediyse (hata ya da yolda) baştan okunur.
        setLoaded(null);
        if (file) void runPreview(file, e.target.value, loaded?.preview.mapping);
    };

    const changeMapping = (patch: Partial<Mapping>) => {
        if (file && loaded) void runPreview(file, accountId, { ...loaded.preview.mapping, ...patch });
    };

    const setPick = (line: number, patch: Partial<RowPick>) =>
        setLoaded((l) => (l ? { ...l, picks: { ...l.picks, [line]: { ...l.picks[line], ...patch } } } : l));

    const rows = loaded?.preview.rows ?? [];
    const valid = rows.filter((r) => r.error === null);
    const selected = valid.filter((r) => loaded?.picks[r.line]?.include);
    const effectiveCategory = (r: ImportRow) => loaded?.picks[r.line]?.category || defaultCategory;
    const missingCategory = selected.filter((r) => !effectiveCategory(r)).length;
    const uncertain = valid.filter((r) => r.uncertain);
    const uncertainSkipped = uncertain.filter((r) => !loaded?.picks[r.line]?.include).length;
    const allSelected = valid.length > 0 && selected.length === valid.length;
    const currency = loaded?.preview.currency ?? "TRY";

    const toggleAll = () =>
        setLoaded((l) => l && {
            ...l,
            picks: Object.fromEntries(Object.entries(l.picks).map(([line, p]) => {
                const row = rows.find((r) => r.line === Number(line));
                return [line, { ...p, include: row?.error === null ? !allSelected : false }];
            })),
        });

    const submit = async () => {
        if (!loaded) return;
        setImporting(true);
        const { preview } = loaded;
        const payload = {
            account_id: Number(accountId),
            // Önizlemeden sonra eklenen aynı kayıtları sunucu bununla yakalar.
            as_of: preview.as_of,
            rows: selected.map((r) => ({
                date: r.date,
                type: r.type,
                amount: r.amount,
                description: r.description,
                category_id: Number(effectiveCategory(r)),
            })),
            // Kullanılan eşleme şablon olarak öğrenilir (dosyanın kendisi gönderilmez).
            ...(preview.mapping.date_column !== null && {
                template: {
                    headers: preview.headers,
                    mapping: preview.mapping,
                    name: preview.template.source === "guess" || preview.template.source === "manual" ? null : preview.template.name,
                },
            }),
        };
        try {
            const res = unwrap<{ imported: number }>(await api.post("/imports", payload, idempotent(submitKey.current)));
            submitKey.current = newIdempotencyKey();
            toast.success(t("summary.done", { count: res.imported }));
            setDone(res.imported);
            setLoaded(null);
            setFile(null);
            if (fileInput.current) fileInput.current.value = "";
            await invalidate("ledger");
        } catch (err) {
            toast.error(errorMessage(err, t("summary.failed")), errorCode(err) === "import_stale" ? { duration: 10_000 } : undefined);
            // Bu arada aynı kayıtlar eklenmiş: satırlar yeniden işaretlenir, seçimi kullanıcı yeniden onaylar.
            if (errorCode(err) === "import_stale" && file) {
                void runPreview(file, accountId, preview.template.source === "manual" ? preview.mapping : undefined, loaded);
            }
        } finally {
            setImporting(false);
        }
    };

    const removeTemplate = async (template: ImportTemplate) => {
        if (!window.confirm(t("templates.confirmDelete", { name: template.name }))) return;
        try {
            await api.delete(`/import-templates/${template.id}`);
            toast.success(t("templates.deleted"));
            await templates.reload();
        } catch (err) {
            toast.error(errorMessage(err, t("templates.failed")));
        }
    };

    if (accounts.loading) return <LoadingState rows={4} />;
    if (accounts.error) return <ErrorState message={accounts.error} onRetry={accounts.reload} />;

    const mapping = loaded?.preview.mapping;
    const source = loaded?.preview.template;
    const statement = loaded?.preview.statement;

    return (
        <div className="settle">
            <PageHeader title={t("title")} note={t("note")} />

            <div className="space-y-8">
                <Sheet title={t("upload.title")} id="dosya">
                    <div className="grid gap-4 p-4 sm:grid-cols-[minmax(0,14rem)_minmax(0,1fr)] sm:items-start">
                        <label className={labelClass}>{t("upload.account")}
                            <select value={accountId} onChange={chooseAccount} className={fieldClass}>
                                {accountList.map((a) => <option key={a.id} value={a.id}>{a.name} · {a.currency}</option>)}
                            </select>
                        </label>
                        <label className={labelClass}>{t("upload.file")}
                            <input
                                ref={fileInput}
                                type="file"
                                accept=".csv,.txt,.pdf,.xlsx,text/csv,text/plain,application/pdf,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                                onChange={chooseFile}
                                className={`${fieldClass} file:mr-3 file:rounded-[3px] file:border-0 file:bg-paper-2 file:px-3 file:py-1 file:text-sm file:text-ink`}
                            />
                            <span className="mt-1 block text-xs font-normal text-ink-3">{t("upload.fileHint")}</span>
                        </label>
                    </div>
                    {reading && <p className="px-4 pb-4 text-sm text-ink-2" role="status">{t("upload.previewing")}</p>}
                    {done !== null && !loaded && (
                        <div className="flex flex-wrap items-center gap-3 border-t border-rule px-4 py-3 text-sm" role="status">
                            <span className="font-medium text-ink">{t("summary.done", { count: done })}</span>
                            <Link href="/transactions" className="text-ink-2 underline decoration-rule-strong underline-offset-2 hover:text-ink">{t("summary.seeTransactions")}</Link>
                        </div>
                    )}
                </Sheet>

                {loaded && mapping && (
                    <>
                        <Sheet title={t("mapping.title")} id="sutunlar">
                            <div className="space-y-3 p-4">
                                <p className="flex flex-wrap items-center gap-2 text-sm text-ink-2">
                                    {loaded.preview.source === "pdf" && <Tag>{t("mapping.pdf")}</Tag>}
                                    {loaded.preview.source === "xlsx" && <Tag>{t("mapping.xlsx")}</Tag>}
                                    {source && <span>{t(`mapping.source.${source.source}`, { name: source.name ?? "" })}</span>}
                                </p>
                                <div className="grid gap-3 sm:grid-cols-3 lg:grid-cols-5">
                                    {COLUMNS.map(({ key, label }) => (
                                        <label key={key} className={labelClass}>{t(`mapping.${label}`)}
                                            <select
                                                value={mapping[key] === null ? "" : String(mapping[key])}
                                                onChange={(e) => changeMapping({ [key]: e.target.value === "" ? null : Number(e.target.value) })}
                                                disabled={reading}
                                                className={fieldClass}
                                            >
                                                <option value="">{t("mapping.none")}</option>
                                                {loaded.preview.headers.map((h, i) => <option key={i} value={i}>{h || `#${i + 1}`}</option>)}
                                            </select>
                                        </label>
                                    ))}
                                </div>
                                <label className="flex items-center gap-2 text-sm text-ink-2">
                                    <input type="checkbox" checked={mapping.invert} onChange={(e) => changeMapping({ invert: e.target.checked })} disabled={reading} className="accent-accent" />
                                    {t("mapping.invert")}
                                </label>
                                <p className="text-xs text-ink-3">
                                    {loaded.preview.date_format && t("mapping.dateFormat", { format: readableDateFormat(loaded.preview.date_format, locale) })}
                                    {loaded.preview.truncated && <> · {t("mapping.truncated", { max: MAX_ROWS })}</>}
                                    {mapping.date_column !== null && <> · {t("mapping.remember")}</>}
                                </p>
                            </div>
                        </Sheet>

                        {statement && (
                            <Sheet title={t("statement.title")} id="ozet">
                                <div className="space-y-3 p-4">
                                    <dl className="grid gap-3 text-sm sm:grid-cols-3">
                                        {([
                                            ["totalDue", statement.total_due],
                                            ["previous", statement.previous],
                                            ["rowsNet", statement.rows_net],
                                        ] as const).map(([key, value]) => (
                                            <div key={key}>
                                                <dt className="text-xs text-ink-3">{t(`statement.${key}`)}</dt>
                                                <dd className="figures text-ink">{value === null ? "—" : formatMoney(value, currency, locale)}</dd>
                                            </div>
                                        ))}
                                    </dl>
                                    <p className={`text-sm ${statement.difference !== null && Number(statement.difference) !== 0 ? "text-danger" : "text-ink-2"}`} role="status">
                                        {statement.difference === null
                                            ? t("statement.unknown")
                                            : Number(statement.difference) === 0
                                                ? t("statement.matched")
                                                : t("statement.difference", { amount: formatMoney(statement.difference, currency, locale) })}
                                    </p>
                                </div>
                            </Sheet>
                        )}

                        <Sheet
                            title={t("rows.title")}
                            id="satirlar"
                            aside={
                                <label className="flex items-center gap-2 text-sm font-normal text-ink-2">
                                    {t("rows.defaultCategory")}
                                    <select value={defaultCategory} onChange={(e) => setDefaultCategory(e.target.value)} className="rounded-[3px] border border-rule-strong bg-sheet px-2 py-1 text-sm text-ink">
                                        <option value="">{t("mapping.none")}</option>
                                        {(categories.data ?? []).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                                    </select>
                                </label>
                            }
                        >
                            {uncertain.length > 0 && (
                                <p className="border-b border-rule px-4 py-2.5 text-sm text-danger" role="status">{t("rows.uncertainRows", { count: uncertain.length })}</p>
                            )}
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[40rem] text-sm">
                                    <thead>
                                        <tr className="border-b border-rule text-left text-xs text-ink-3">
                                            <th className="w-10 px-4 py-2 font-medium">
                                                <input type="checkbox" checked={allSelected} onChange={toggleAll} aria-label={t("rows.includeAll")} className="accent-accent" />
                                            </th>
                                            <th className="w-12 py-2 font-medium">{t("rows.line")}</th>
                                            <th className="w-24 py-2 font-medium">{t("rows.date")}</th>
                                            <th className="py-2 font-medium">{t("rows.description")}</th>
                                            <th className="w-44 py-2 font-medium">{t("rows.category")}</th>
                                            <th className="w-32 py-2 pr-4 text-right font-medium">{t("rows.amount")}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {rows.map((r) => {
                                            const pick = loaded.picks[r.line];
                                            const off = r.error !== null || !pick?.include;
                                            const suggested = r.category_id !== null && pick?.category === String(r.category_id);
                                            return (
                                                <tr key={r.line} className={`border-b border-rule last:border-0 ${off ? "text-ink-3" : "text-ink"}`}>
                                                    <td className="px-4 py-2">
                                                        <input
                                                            type="checkbox"
                                                            checked={r.error === null && !!pick?.include}
                                                            disabled={r.error !== null}
                                                            onChange={(e) => setPick(r.line, { include: e.target.checked })}
                                                            aria-label={`${t("rows.include")}: ${t("rows.line")} ${r.line}`}
                                                            className="accent-accent"
                                                        />
                                                    </td>
                                                    <td className="figures py-2 text-xs">{r.line}</td>
                                                    <td className="figures py-2 text-xs whitespace-nowrap">{r.date ? formatDate(r.date, locale) : "—"}</td>
                                                    <td className="max-w-0 py-2 pr-3">
                                                        <span className="block truncate">{r.description ?? t("rows.noDescription")}</span>
                                                        {(r.duplicate || r.uncertain || r.installment) && (
                                                            <span className="mt-0.5 inline-flex flex-wrap items-center gap-1.5 text-xs">
                                                                {r.uncertain && <span title={t("rows.uncertainHint")}><Tag tone="bad">{t("rows.uncertain")}</Tag></span>}
                                                                {r.duplicate && (r.duplicate_reason === "installment" ? (
                                                                    <span title={t("rows.installmentDuplicateHint")}><Tag tone="accent">{t("rows.installmentDuplicate")}</Tag></span>
                                                                ) : r.duplicate_reason === "transfer" ? (
                                                                    <span title={t("rows.transferDuplicateHint")}><Tag tone="accent">{t("rows.transferDuplicate")}</Tag></span>
                                                                ) : r.duplicate_reason === "sms" ? (
                                                                    <span title={t("rows.smsDuplicateHint")}><Tag tone="accent">{t("rows.smsDuplicate")}</Tag></span>
                                                                ) : r.duplicate_reason === "recurring" ? (
                                                                    <span title={t("rows.recurringDuplicateHint")}><Tag tone="accent">{t("rows.recurringDuplicate")}</Tag></span>
                                                                ) : (
                                                                    <span title={t("rows.duplicateHint")}><Tag tone="accent">{t("rows.duplicate")}</Tag></span>
                                                                ))}
                                                                {r.installment && <span className="text-ink-3">{t("rows.installment", { number: r.installment.number, count: r.installment.count })}</span>}
                                                            </span>
                                                        )}
                                                        {r.rule_id !== null && (
                                                            <span className="mt-0.5 flex min-w-0 items-center gap-1.5 text-xs text-ink-3">
                                                                <Tag>{t("rows.rule")}</Tag>
                                                                {r.original_description && <span className="truncate">{t("rows.ruleHint", { original: r.original_description })}</span>}
                                                            </span>
                                                        )}
                                                    </td>
                                                    <td className="py-2 pr-3">
                                                        {r.error !== null ? (
                                                            <Tag tone="bad">{t(`rows.error.${r.error}`)}</Tag>
                                                        ) : (
                                                            <select
                                                                value={pick?.category ?? ""}
                                                                onChange={(e) => setPick(r.line, { category: e.target.value })}
                                                                aria-label={`${t("rows.category")}: ${t("rows.line")} ${r.line}`}
                                                                className={`w-full rounded-[3px] border bg-sheet px-2 py-1 text-sm ${
                                                                    pick?.include && !effectiveCategory(r) ? "border-danger" : "border-rule-strong"
                                                                } ${suggested ? "text-ink" : ""}`}
                                                            >
                                                                <option value="">{defaultCategory ? categoryName(defaultCategory) : t("mapping.none")}</option>
                                                                {(categories.data ?? []).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                                                            </select>
                                                        )}
                                                    </td>
                                                    <td className={`figures py-2 pr-4 text-right whitespace-nowrap ${!off && r.type === "income" ? "text-income" : ""}`}>
                                                        {r.amount ? `${r.type === "income" ? "+" : "−"}${formatMoney(r.amount, currency, locale)}` : "—"}
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                            <div className="flex flex-wrap items-center justify-between gap-3 border-t border-rule-strong px-4 py-3">
                                <p className="text-sm text-ink-2" aria-live="polite">
                                    <span className="font-medium text-ink">{t("summary.selected", { count: selected.length })}</span>
                                    {rows.length > selected.length && <> · {t("summary.skipped", { count: rows.length - selected.length })}</>}
                                    {uncertainSkipped > 0 && <> · <span className="text-danger">{t("summary.uncertainSkipped", { count: uncertainSkipped })}</span></>}
                                    {missingCategory > 0 && <> · <span className="text-danger">{t("summary.missingCategory", { count: missingCategory })}</span></>}
                                </p>
                                <Button onClick={submit} disabled={importing || reading || selected.length === 0 || missingCategory > 0}>
                                    <FileUp size={16} aria-hidden />
                                    {importing ? t("summary.importing") : t("summary.import")}
                                </Button>
                            </div>
                        </Sheet>
                    </>
                )}

                <Sheet title={t("templates.title")} id="sablonlar">
                    <p className="px-4 pt-3 text-xs text-ink-3">{t("templates.note")}</p>
                    {templates.error ? (
                        <div className="p-4"><ErrorState message={templates.error} onRetry={templates.reload} /></div>
                    ) : (templates.data ?? []).length === 0 ? (
                        <p className="p-4 text-sm text-ink-2">{templates.loading ? "…" : t("templates.empty")}</p>
                    ) : (
                        <ul className="divide-y divide-rule">
                            {(templates.data ?? []).map((tpl) => (
                                <li key={tpl.id} className="flex items-center gap-3 px-4 py-2.5 text-sm">
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate text-ink">{tpl.name}</p>
                                        <p className="truncate text-xs text-ink-3">
                                            {t("templates.uses", { count: tpl.uses })}
                                            {tpl.last_used_at && <> · {formatDate(tpl.last_used_at.slice(0, 10), locale)}</>}
                                        </p>
                                    </div>
                                    <button
                                        type="button"
                                        onClick={() => void removeTemplate(tpl)}
                                        className="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-danger"
                                    >
                                        <Trash2 size={15} aria-hidden /><span className="sr-only">{t("templates.deleteItem", { name: tpl.name })}</span>
                                    </button>
                                </li>
                            ))}
                        </ul>
                    )}
                </Sheet>
            </div>
        </div>
    );
}
