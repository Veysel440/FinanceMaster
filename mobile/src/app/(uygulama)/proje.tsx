import { useInfiniteQuery, useQuery } from "@tanstack/react-query";
import { router, useLocalSearchParams } from "expo-router";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { fromMinor, minorOf, sumMinor } from "@shared/utils/money.ts";
import { request } from "@/api/client";
import type { PageMeta, Project, ProjectPage, Transaction } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Button, IconButton, Line, LinkButton, Loaded, Sheet, Tag, Text } from "@/ui";
import { Bars } from "@/ui/CategoryBars";
import { EntryRow } from "@/ui/EntryRow";
import { Pencil } from "@/ui/icons";
import { Page } from "@/ui/Page";
import { ProjectBudget, useProjectDates } from "@/ui/ProjectBudget";

type Report = ProjectPage["meta"]["report"][number];

export default function ProjectScreen() {
    const { id = "" } = useLocalSearchParams<{ id: string }>();
    const t = useTranslations("projects");
    const colors = useColors();
    const page = useQuery({ queryKey: ["ledger", "projects", id], queryFn: ({ signal }) => request<ProjectPage>("GET", `/projects/${encodeURIComponent(id)}`, { signal }) });
    const project = page.data?.data;

    return (
        <Page
            back
            title={project?.name ?? t("title")}
            onRefresh={page.refetch}
            action={
                project && (
                    <IconButton label={t("list.editSr", { name: project.name })} onPress={() => router.push({ pathname: "/proje-duzenle", params: { id } })}>
                        <Pencil size={20} color={colors.ink2} />
                    </IconButton>
                )
            }
        >
            <Loaded query={page}>
                {({ data, meta }) => (
                    <>
                        <Head project={data} />
                        <Budget project={data} currencies={meta.report.map((r) => r.currency)} />
                        {meta.report.length === 0 && <Sheet><Text tone="ink2" style={{ padding: 16 }}>{t("show.empty")}</Text></Sheet>}
                        {/* Para birimleri birbirine eklenmez: her birimin kendi maliyeti vardır. */}
                        {meta.report.map((report) => <Cost key={report.currency} project={data} report={report} />)}
                        <Entries projectId={data.id} />
                        <Text size="small" tone="ink3">{t("show.scope")}</Text>
                    </>
                )}
            </Loaded>
        </Page>
    );
}

function Head({ project }: { project: Project }) {
    const t = useTranslations("projects");
    const dates = useProjectDates();
    return (
        <View style={{ gap: 14 }}>
            <View style={{ gap: 6 }}>
                <Text size="small" tone="ink2">{dates(project)}</Text>
                {project.status === "finished" && <Tag>{t("finished")}</Tag>}
            </View>
            <View style={{ gap: 10 }}>
                <Button label={t("show.addTransaction")} onPress={() => router.push({ pathname: "/kayit", params: { project: project.id } })} />
                <Button variant="quiet" label={t("link.title")} onPress={() => router.push({ pathname: "/proje-bagla", params: { id: project.id } })} />
            </View>
        </View>
    );
}

function Budget({ project, currencies }: { project: Project; currencies: string[] }) {
    const t = useTranslations("projects.budget");
    const { money } = useFormat();
    const { budget, budget_status: status } = project;
    if (budget === null || status === null) return null;
    const daily = status.daily_allowance;
    return (
        <Sheet title={t("title")}>
            <View style={{ padding: 16, gap: 8 }}>
                <ProjectBudget project={project} />
                {minorOf(status.upcoming) > 0 && <Text tone="ink2">{t("upcoming", { amount: money(status.upcoming, budget.currency) })}</Text>}
                {daily !== null && minorOf(daily) > 0 && <Text>{t("daily", { count: status.days_left ?? 1, amount: money(daily, budget.currency) })}</Text>}
                {daily !== null && minorOf(daily) === 0 && minorOf(status.remaining) >= 0 && <Text>{t("nothingLeft")}</Text>}
                {currencies.some((c) => c !== budget.currency) && <Text size="small" tone="ink3">{t("otherCurrencies", { currency: budget.currency })}</Text>}
            </View>
        </Sheet>
    );
}

function Cost({ project, report }: { project: Project; report: Report }) {
    const t = useTranslations("projects");
    const { signed, month } = useFormat();
    const { currency } = report;
    const total = project.totals.find((x) => x.currency === currency);
    const amount = (value: string | number) => signed(value, currency);
    const strong = (value: string | number | null) => <Text font="strong" style={{ fontVariant: ["tabular-nums"] }}>{value === null ? "—" : amount(value)}</Text>;
    const shown = { count: report.months.length };

    return (
        <>
            <Sheet title={project.totals.length > 1 ? currency : undefined}>
                {total && (
                    <Line label={t("show.net")} hint={minorOf(total.refunded) > 0 ? t("show.refunds", { spent: amount(total.spent), refunded: amount(total.refunded) }) : t("list.count", { count: total.transactions })}>
                        {strong(total.net)}
                    </Line>
                )}
                {report.daily_average !== null && <Line label={t("show.daily")} hint={t("show.days", { count: report.days ?? 0 })}>{strong(report.daily_average)}</Line>}
                {project.kind === "ongoing" && (
                    <>
                        <Line label={t("show.monthly")} hint={report.monthly_average === null ? t("show.noFullMonth") : t("show.averaged", { count: report.averaged_months })}>{strong(report.monthly_average)}</Line>
                        <Line last label={t("show.lastYear")} hint={project.status === "finished" ? t("show.monthCountFinished", shown) : t("show.monthCount", shown)}>
                            {strong(fromMinor(sumMinor(report.months.map((m) => m.amount))))}
                        </Line>
                    </>
                )}
            </Sheet>
            {report.categories.length > 0 && (
                <Sheet title={t("show.categories")}><Bars currency={currency} rows={report.categories.map((c) => ({ name: c.category, minor: minorOf(c.amount) }))} /></Sheet>
            )}
            {project.kind === "ongoing" && report.months.length > 0 && (
                <Sheet title={t("show.months")}><Bars currency={currency} rows={[...report.months].reverse().map((m) => ({ name: month(m.month), minor: minorOf(m.amount) }))} /></Sheet>
            )}
        </>
    );
}

function Entries({ projectId }: { projectId: number }) {
    const t = useTranslations("projects.show");
    const tMobile = useTranslations("mobile.nav");
    const list = useInfiniteQuery({
        queryKey: ["ledger", "transactions", "project", projectId],
        queryFn: ({ pageParam, signal }) => request<{ data: Transaction[]; meta: PageMeta }>("GET", "/transactions", { query: { project_id: projectId, page: pageParam }, signal }),
        initialPageParam: 1,
        getNextPageParam: ({ meta }) => (meta.current_page < meta.last_page ? meta.current_page + 1 : undefined),
    });
    const entries = list.data?.pages.flatMap((p) => p.data) ?? [];
    if (list.isSuccess && entries.length === 0) return null;
    return (
        <Sheet title={t("recent")}>
            <Loaded query={list}>{() => entries.map((entry) => <EntryRow key={entry.id} entry={entry} showDate />)}</Loaded>
            {list.hasNextPage && <View style={{ paddingHorizontal: 16 }}><LinkButton label={tMobile("older")} onPress={() => void list.fetchNextPage()} /></View>}
        </Sheet>
    );
}
