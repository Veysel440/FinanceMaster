import { useQuery } from "@tanstack/react-query";
import { router, useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { Linking, View } from "react-native";
import { useTranslations } from "use-intl";
import { getData, request } from "@/api/client";
import type { RentTax } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Button, Empty, Line, LinkButton, Loaded, Notice, Segments, Select, Sheet, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { Method } from "@/ui/Method";
import { Page } from "@/ui/Page";
import { useWrite } from "@/ui/useWrite";
import { formatMoney } from "@/utils/format";
import { QUESTIONS, savedByReal } from "@/utils/rentTax";

const LINKS = {
    guide: "https://www.gib.gov.tr/vergi-konulari/1_bireysel/9_kira_geliri/9",
    law: "https://www.mevzuat.gov.tr/mevzuat?MevzuatNo=193&MevzuatTur=1&MevzuatTertip=4",
} as const;

/** Kira beyanı hazırlığı (ADR 0091, 0092). Beyanname göndermez; yazdırılabilir özet web'dedir. */
export default function RentTaxScreen() {
    const t = useTranslations("rentTax");
    const params = useLocalSearchParams<{ year?: string }>();
    const [year, setYear] = useState<number | null>(Number(params.year) || null);
    const report = useQuery({ queryKey: ["ledger", "rent-tax", year], queryFn: ({ signal }) => getData<RentTax>("/rent-tax", { year }, signal), placeholderData: (previous) => previous });
    return (
        <Page back title={t("title")} onRefresh={report.refetch}>
            <Text tone="ink2">{t("note")}</Text>
            <Loaded query={report}>
                {(data) => (
                    <>
                        {data.years.length > 1 && <Select label={t("year")} options={data.years.map((y) => ({ value: y, label: String(y) }))} value={data.year} onChange={setYear} />}
                        {data.homes.length === 0 ? <Sheet><Empty title={t("empty")} hint={t("emptyText")} /></Sheet> : <Result report={data} />}
                        {data.homes.map((home) => <Home key={home.id} home={home} year={data.year} />)}
                        <Button variant="quiet" label={t("form.titleNew")} onPress={() => router.push("/kiralik-ev")} />
                        {data.homes.length > 0 && <Expenses report={data} />}
                        {data.homes.length > 0 && data.income_limit !== null && <Answers key={data.year} report={data} limit={data.income_limit} />}
                    </>
                )}
            </Loaded>
            <Method title={t("rules.title")} paragraphs={[t("rules.exemption"), t("rules.timing"), t("rules.lump"), t("rules.real"), t("rules.late"), t("rules.scope"), t("rules.advice")]}>
                {(Object.keys(LINKS) as (keyof typeof LINKS)[]).map((key) => <LinkButton key={key} label={t(`rules.${key}`)} onPress={() => void Linking.openURL(LINKS[key])} />)}
            </Method>
        </Page>
    );
}

/** Yasal tutarlar kişisel değildir, gizlenmez. */
function usePublicMoney() {
    const { locale } = usePreferences();
    return (amount: string) => formatMoney(amount, "TRY", locale);
}

function Result({ report }: { report: RentTax }) {
    const t = useTranslations("rentTax");
    const { money } = useFormat();
    const open = report.open && <Text size="small" tone="ink3">{t("openYear")}</Text>;
    const { status } = report;
    if (status === "due" && report.lump !== null) return <Due report={report} lump={report.lump}>{open}</Due>;
    return (
        <Sheet title={t("result.title")}>
            <View style={{ padding: 16, gap: 10 }}>
                <View>
                    <Text size="small" tone="ink2">{t("gross")}</Text>
                    <Text size="page" font="serif">{money(report.gross, "TRY")}</Text>
                </View>
                <Verdict report={report} />
                {open}
            </View>
        </Sheet>
    );
}

/** Vergi hesaplanmayan yılda sonuç cümlesi. */
function Verdict({ report: { status, year, exemption } }: { report: RentTax }) {
    const t = useTranslations("rentTax.result");
    const legal = usePublicMoney();
    if (status === "none" || status === "business" || status === "other") {
        return (
            <View style={{ gap: 2 }}>
                <Text font="strong">{t(status)}</Text>
                <Text tone="ink2">{status === "none" ? t("noneText", { year: String(year), exemption: legal(exemption ?? "0") }) : t(`${status}Text`)}</Text>
            </View>
        );
    }
    return status === "due" ? null : <Text tone="ink2">{t(status, { year: String(year) })}</Text>;
}

/** Tahmini vergi: vergisi az çıkan yöntem öne alınır, eşitse belge istemeyen götürü gider. */
function Due({ report, lump, children }: { report: RentTax; lump: NonNullable<RentTax["lump"]>; children: React.ReactNode }) {
    const t = useTranslations("rentTax");
    const { money } = useFormat();
    const legal = usePublicMoney();
    const colors = useColors();
    const saved = savedByReal(report);
    const isReal = saved !== null && saved > 0;
    const shown = isReal && report.real !== null ? report.real : lump;
    const next = String(report.year + 1);
    const percent = String(report.lump_percent);
    const row = { flexDirection: "row", gap: 8, paddingVertical: 8, borderBottomWidth: 1, borderColor: colors.rule } as const;
    const cell = { flex: 1, textAlign: "right" } as const;
    return (
        <Sheet title={t("result.title")}>
            <View style={{ padding: 16, gap: 2 }}>
                <Text size="small" tone="ink2">{t("result.due")}</Text>
                <Text size="page" font="serif">{money(shown.tax, "TRY")}</Text>
                <Text size="small" tone="ink2">{t("result.dueText", { next })}</Text>
            </View>
            <View style={{ borderTopWidth: 1, borderColor: colors.rule }}>
                <Line label={t("result.gross")}><Text>{money(report.gross, "TRY")}</Text></Line>
                {report.exempt && <Line label={t("result.exemption")}><Text style={{ flexShrink: 0 }}>−{legal(shown.exemption)}</Text></Line>}
                <Line label={isReal ? t("result.realExpense") : t("result.expense", { percent })}><Text style={{ flexShrink: 0 }}>−{money(shown.expense, "TRY")}</Text></Line>
                <Line label={t("result.base")}><Text>{money(shown.base, "TRY")}</Text></Line>
                <Line label={t("result.tax")}><Text font="strong">{money(shown.tax, "TRY")}</Text></Line>
                <Line label={t("result.first", { next })}><Text>{money(shown.first, "TRY")}</Text></Line>
                <Line label={t("result.second", { next })}><Text>{money(shown.second, "TRY")}</Text></Line>
                {shown.stamp !== null && <Line label={t("result.stamp")}><Text>{legal(shown.stamp)}</Text></Line>}
            </View>
            <View style={{ padding: 16, gap: 10 }}>
                <Text font="strong" accessibilityRole="header">{t("compare.title")}</Text>
                {report.real !== null && saved !== null && (
                    <View>
                        <View style={row} accessibilityElementsHidden importantForAccessibility="no-hide-descendants">
                            <Text size="small" style={{ flex: 1 }}>{" "}</Text>
                            <Text size="small" tone="ink3" style={cell}>{t("compare.lump")}</Text>
                            <Text size="small" tone="ink3" style={cell}>{t("compare.real")}</Text>
                        </View>
                        {(["expense", "base", "tax"] as const).map((key) => {
                            const [a, b] = [money(lump[key], "TRY"), money(report.real![key], "TRY")];
                            return (
                                <View key={key} style={row} accessible accessibilityLabel={`${t(`compare.${key}`)}: ${t("compare.lump")} ${a}, ${t("compare.real")} ${b}`}>
                                    <Text size="small" tone="ink2" style={{ flex: 1 }}>{t(`compare.${key}`)}</Text>
                                    <Text size="small" style={cell}>{a}</Text>
                                    <Text size="small" style={cell}>{b}</Text>
                                </View>
                            );
                        })}
                        <Text tone="ink2" style={{ marginTop: 10 }}>{saved === 0 ? t("compare.same") : t(saved > 0 ? "compare.realWins" : "compare.lumpWins", { amount: money((Math.abs(saved) / 100).toFixed(2), "TRY") })}</Text>
                    </View>
                )}
                <Text size="small" tone="ink3">{t("compare.threshold", { percent, amount: money(report.real_threshold, "TRY") })} {t("compare.lock")}</Text>
                {!report.exempt && <Text tone="ink2">{t("result.noExemption")}</Text>}
                {shown.stamp === null && <Text tone="ink2">{t("result.stampLater", { next })}</Text>}
                <Text size="small" tone="ink3">{t("result.estimate")}</Text>
                {children}
            </View>
        </Sheet>
    );
}

function Home({ home, year }: { home: RentTax["homes"][number]; year: number }) {
    const t = useTranslations("rentTax");
    const { money } = useFormat();
    const source =
        home.typed !== null
            ? home.count > 0 && home.recorded !== home.typed ? t("home.typedOver", { amount: money(home.recorded, "TRY") }) : t("home.typed")
            : home.count > 0 ? t("home.records", { count: home.count }) : t(home.source === null ? "home.noSource" : "home.noRecords");
    return (
        <Sheet title={home.name} aside={<Text font="strong">{money(home.mine, "TRY")}</Text>}>
            <View style={{ paddingHorizontal: 16, paddingVertical: 10, gap: 4 }}>
                <Text size="small" tone="ink3">{t("yearHeading", { year: String(year) })}</Text>
                <Text tone="ink2">{source}</Text>
                {home.share_part !== home.share_whole && <Text tone="ink2">{t("home.share", { total: money(home.typed ?? home.recorded, "TRY"), share: `${home.share_part}/${home.share_whole}` })}</Text>}
                {home.foreign && <Notice tone="accent">{t("home.foreign")}</Notice>}
                <LinkButton label={t("total.summary")} spoken={`${t("total.summary")}: ${home.name}`} onPress={() => router.push({ pathname: "/kira-toplami", params: { id: home.id, year } })} />
                <LinkButton label={t("home.edit")} spoken={`${t("home.edit")}: ${home.name}`} onPress={() => router.push({ pathname: "/kiralik-ev", params: { id: home.id } })} />
            </View>
        </Sheet>
    );
}

function Expenses({ report: { expenses, expenses_total: total, year } }: { report: RentTax }) {
    const t = useTranslations("rentTax.expenses");
    const tHome = useTranslations("rentTax.home");
    const tForm = useTranslations("rentTax.form");
    const tToast = useTranslations("rentTax.toast");
    const tError = useTranslations("mobile.error");
    const colors = useColors();
    const { date, money } = useFormat();
    const { busy, act } = useWrite();
    const remove = async (id: number) => {
        if (busy === null && (await confirm(t("confirmDelete"), { yes: tHome("delete"), no: tForm("cancel") }))) {
            await act({ name: "delete", send: () => request("DELETE", `/rent-tax/expenses/${id}`), done: tToast("expenseDeleted"), failed: tError("failed") });
        }
    };
    return (
        <Sheet title={t("title")}>
            <Text tone="ink2" style={{ padding: 16 }}>{t("note")}</Text>
            {expenses.map((e) => (
                <View key={e.id} style={{ paddingHorizontal: 16, paddingTop: 10, borderTopWidth: 1, borderColor: colors.rule }}>
                    <View style={{ flexDirection: "row", justifyContent: "space-between", alignItems: "baseline", gap: 12 }}>
                        <Text style={{ flex: 1 }}>{[t(`kinds.${e.kind}`), e.note].filter(Boolean).join(" · ")}</Text>
                        <Text>{money(e.amount, "TRY")}</Text>
                    </View>
                    <View style={{ flexDirection: "row", justifyContent: "space-between", alignItems: "center", gap: 12 }}>
                        <Text size="small" tone="ink3" style={{ flexShrink: 1 }}>{date(e.spent_on)} · {e.home}</Text>
                        <LinkButton tone="danger" label={tHome("delete")} spoken={`${tHome("delete")}: ${t(`kinds.${e.kind}`)}, ${date(e.spent_on)}`} onPress={() => void remove(e.id)} />
                    </View>
                </View>
            ))}
            {expenses.length > 0 && <View style={{ borderTopWidth: 1, borderColor: colors.rule }}><Line last label={t("total")}><Text font="strong">{money(total, "TRY")}</Text></Line></View>}
            <View style={{ paddingHorizontal: 16, paddingBottom: 12 }}><LinkButton label={t("add")} onPress={() => router.push({ pathname: "/kira-gideri", params: { year } })} /></View>
        </Sheet>
    );
}

type Answer = "" | "yes" | "no";

/** İstisna hakkını belirleyen üç soru; yanıtlar yıl başına saklanır. */
function Answers({ report: { year, answers }, limit }: { report: RentTax; limit: string }) {
    const t = useTranslations("rentTax.answers");
    const tToast = useTranslations("rentTax.toast");
    const tError = useTranslations("mobile.error");
    const legal = usePublicMoney();
    const { busy, act } = useWrite();
    const [values, setValues] = useState(() => Object.fromEntries(QUESTIONS.map((q) => [q, answers === null ? "" : answers[q] ? "yes" : "no"])) as Record<(typeof QUESTIONS)[number], Answer>);
    const save = () => {
        const body = { year, ...Object.fromEntries(QUESTIONS.map((q) => [q, values[q] === "" ? null : values[q] === "yes"])) };
        void act({ name: "answers", send: () => request("PUT", "/rent-tax/answers", { body }), done: tToast("answered"), failed: tError("failed") });
    };
    return (
        <Sheet title={t("title")}>
            <View style={{ padding: 16, gap: 18 }}>
                <Text tone="ink2">{t("note")}</Text>
                {QUESTIONS.map((question) => {
                    const label = t(question, { year: String(year), limit: legal(limit) });
                    return (
                        <View key={question} style={{ gap: 6 }}>
                            <Text>{label}</Text>
                            <Segments<Answer> label={label} value={values[question]} onChange={(value) => setValues((v) => ({ ...v, [question]: value }))} options={[{ value: "no", label: t("no") }, { value: "yes", label: t("yes") }]} />
                            <Text size="small" tone="ink3">{t(`${question}Hint`)}</Text>
                        </View>
                    );
                })}
                <Button label={t("save")} busy={busy !== null} disabled={Object.values(values).includes("")} onPress={save} />
            </View>
        </Sheet>
    );
}
