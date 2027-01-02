import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { Linking, View } from "react-native";
import { useTranslations } from "use-intl";
import { getData, request } from "@/api/client";
import type { Salary } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Button, Empty, Line, LinkButton, Loaded, Notice, Sheet, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { Method } from "@/ui/Method";
import { Page } from "@/ui/Page";
import { useWrite } from "@/ui/useWrite";
import { monthKey, salaryRows } from "@/utils/salary";

const SOURCE = "https://resmigazete.gov.tr/eskiler/2022/01/20220127-5.htm";

/** Maaş ve vergi dilimi (ADR 0100, 0101). Gizlilik modunda dilim de gizlenir: geçtiği ay maaşı ele verir. */
export default function SalaryScreen() {
    const t = useTranslations("salary");
    const salary = useQuery({ queryKey: ["ledger", "salary"], queryFn: ({ signal }) => getData<Salary>("/salary", undefined, signal) });
    return (
        <Page back title={t("title")} onRefresh={salary.refetch}>
            <Text tone="ink2">{t("note")}</Text>
            <Loaded query={salary}>
                {(data) => (
                    <>
                        {data.known ? (
                            <Button variant="quiet" label={t("form.title")} onPress={() => router.push("/maas-kaydi")} />
                        ) : (
                            <Notice tone="accent">{t("unknownYear", { year: String(data.year) })}</Notice>
                        )}
                        {data.known && data.months.length === 0 && <Sheet><Empty title={t("empty")} hint={t("emptyText")} /></Sheet>}
                        {data.months.length > 0 && <Year data={data} />}
                        {(data.link !== null || data.months.length > 0) && <IncomeLink data={data} />}
                        {data.entries.length > 0 && <Entries entries={data.entries} />}
                        <Method title={t("rules.title")} paragraphs={t.raw("rules.text") as string[]}>
                            <LinkButton label={t("rules.source")} onPress={() => void Linking.openURL(SOURCE)} />
                        </Method>
                    </>
                )}
            </Loaded>
        </Page>
    );
}

function Year({ data }: { data: Salary }) {
    const t = useTranslations("salary");
    const tChart = useTranslations("common.charts");
    const colors = useColors();
    const { hidden } = usePreferences();
    const { money, monthName } = useFormat();
    const year = String(data.year);
    const now = data.months.find((m) => m.month === data.month);
    const extra = data.return_extra;
    return (
        <>
            <Sheet>
                <Line label={t("thisMonth")} hint={monthName(monthKey(data.year, data.month))}><Text font="strong">{now ? money(now.net, "TRY") : "—"}</Text></Line>
                <Line label={t("yearNet", { year })} hint={t("yearGross", { amount: money(data.totals.gross, "TRY") })}><Text font="strong">{money(data.totals.net, "TRY")}</Text></Line>
                <Line label={t("yearTax")} hint={t("yearExempt", { amount: money(data.totals.exempt, "TRY") })} last><Text font="strong">{money(data.totals.tax, "TRY")}</Text></Line>
            </Sheet>
            <Sheet title={t("table", { year })}>
                {salaryRows(data.months).map((m) => {
                    const up = m.up && !hidden;
                    const rate = `${t("rate")} ${hidden ? "•••" : tChart("sharePercent", { value: String(m.rate) })}`;
                    return (
                        <View key={m.month} accessible style={{ paddingHorizontal: 16, paddingVertical: 10, gap: 2, borderBottomWidth: 1, borderColor: colors.rule, backgroundColor: m.month === data.month ? colors.paper2 : "transparent" }}>
                            <View style={{ flexDirection: "row", justifyContent: "space-between", alignItems: "baseline", gap: 12 }}>
                                <Text>{monthName(monthKey(data.year, m.month))}</Text>
                                <Text font="strong">{money(m.net, "TRY")}</Text>
                            </View>
                            <Text size="small" tone={up ? "accent" : "ink3"} font={up ? "strong" : "text"}>{up ? `${rate} ${t("up")}` : rate}</Text>
                            <Text size="small" tone="ink3">{t("yearGross", { amount: money(m.gross, "TRY") })} · {t("cuts", { amount: money(m.cuts, "TRY") })}</Text>
                        </View>
                    );
                })}
            </Sheet>
            <Text size="small" tone="ink2">{t("rateNote")}</Text>
            {extra !== null && <Notice tone="accent">{t(Number(extra) > 0 ? "returnExtra" : "return", { year: String(data.year + 1), extra: money(extra, "TRY") })}</Notice>}
        </>
    );
}

/** Düzenli gelirin tutarı yalnızca buradaki düğmeyle değişir; tutarlar gizliyken düğme görünmez. */
function IncomeLink({ data: { link, candidates } }: { data: Salary }) {
    const t = useTranslations("salary.link");
    const tForm = useTranslations("salary");
    const tError = useTranslations("mobile.error");
    const tNav = useTranslations("common.nav");
    const { hidden } = usePreferences();
    const { money, date } = useFormat();
    const { busy, act } = useWrite();
    const unlink = async () => {
        if (busy !== null || !(await confirm(t("unlinkConfirm"), { yes: t("unlink"), no: tNav("close") }))) return;
        await act({ name: "unlink", send: () => request("DELETE", "/salary/link"), done: t("unlinked"), failed: tError("failed") });
    };
    const apply = (on: string, amount: string) =>
        void act({ name: `apply-${on}-${amount}`, send: (idempotencyKey) => request("POST", "/salary/link/apply", { body: { on, amount }, idempotencyKey }), done: t("applied"), failed: tError("failed") });
    return (
        <Sheet title={t("title")}>
            <View style={{ padding: 16, gap: 12 }}>
                {link === null ? (
                    <>
                        <Text tone="ink2">{t(candidates.length === 0 ? "none" : "why")}</Text>
                        {candidates.length === 0 ? <LinkButton label={t("add")} onPress={() => router.push("/duzenli")} /> : <Button label={t("save")} onPress={() => router.push("/maas-bagla")} />}
                    </>
                ) : (
                    <>
                        <Text><Text font="strong">{link.name}</Text> · {t(link.previous_month ? "previous" : "same")}</Text>
                        <Text tone="ink2">{t(link.state, { date: link.next_on === null ? "" : date(link.next_on), amount: money(link.amount, "TRY"), old: money(link.amount, "TRY"), new: money(link.net ?? 0, "TRY") })}</Text>
                        {link.state === "next" && link.next_on !== null && link.net !== null && !hidden && (
                            <Button label={t("apply", { amount: money(link.net, "TRY") })} busy={busy?.startsWith("apply")} disabled={busy !== null} onPress={() => apply(link.next_on as string, link.net as string)} />
                        )}
                        <LinkButton label={t("unlink")} spoken={`${t("unlink")}: ${tForm("title")}`} onPress={() => void unlink()} />
                        <Text size="small" tone="ink3">{t("reminder")}</Text>
                    </>
                )}
            </View>
        </Sheet>
    );
}

function Entries({ entries }: { entries: Salary["entries"] }) {
    const t = useTranslations("salary");
    const tError = useTranslations("mobile.error");
    const tNav = useTranslations("common.nav");
    const colors = useColors();
    const { money, month } = useFormat();
    const { busy, act } = useWrite();
    const remove = async (id: number) => {
        if (busy !== null || !(await confirm(t("confirm"), { yes: t("delete"), no: tNav("close") }))) return;
        await act({ name: `delete-${id}`, send: () => request("DELETE", `/salary/entries/${id}`), done: t("deleted"), failed: tError("failed") });
    };
    return (
        <Sheet title={t("entries")}>
            {entries.map((e) => (
                <View key={e.id} style={{ paddingHorizontal: 16, paddingVertical: 6, flexDirection: "row", alignItems: "center", gap: 12, borderBottomWidth: 1, borderColor: colors.rule }}>
                    <View style={{ flex: 1, gap: 2 }}>
                        <Text font="strong">{e.kind === "salary" && Number(e.gross) === 0 ? t("stopped") : money(e.gross, "TRY")}</Text>
                        <Text size="small" tone="ink3">{t(`entry.${e.kind}`, { month: month(e.month) })}{e.new_job ? ` · ${t("newJob")}` : ""}</Text>
                    </View>
                    <LinkButton tone="danger" label={t("delete")} spoken={`${t("delete")}: ${month(e.month)}`} onPress={() => void remove(e.id)} />
                </View>
            ))}
        </Sheet>
    );
}
