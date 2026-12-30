import { keepPreviousData, useInfiniteQuery, useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { useState } from "react";
import { SectionList, View } from "react-native";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import { useTranslations } from "use-intl";
import { fromMinor } from "@shared/utils/money.ts";
import { getData, request } from "@/api/client";
import type { Account, Category, PageMeta, Project, Transaction } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Empty, Field, LinkButton, Loaded, Loading, LoadFailed, Segments, Select, Text } from "@/ui";
import { DateField } from "@/ui/DateField";
import { EntryRow } from "@/ui/EntryRow";
import { PAGE_BOTTOM, PageTitle, useRefresh } from "@/ui/Page";
import { activeFilters, withFilter, type EntryFilters } from "@/utils/entryFilters";
import { byDay, dayNet } from "@/utils/ledger";
import { useDebounced } from "@/utils/useDebounced";

type Kind = "all" | "income" | "expense";

export default function Ledger() {
    const t = useTranslations("transactions");
    const colors = useColors();
    const insets = useSafeAreaInsets();
    const tMobile = useTranslations("mobile.filters");
    const tWeb = useTranslations("web.transactions");
    const { date, signed } = useFormat();
    const [search, setSearch] = useState("");
    const [chosen, setChosen] = useState<EntryFilters>({});
    const [open, setOpen] = useState(false);
    const q = useDebounced(search.trim());
    const filters: EntryFilters = { ...chosen, q: q || undefined };
    const kind: Kind = chosen.type ?? "all";

    const list = useInfiniteQuery({
        queryKey: ["ledger", "transactions", filters],
        queryFn: ({ pageParam, signal }) => request<{ data: Transaction[]; meta: PageMeta }>("GET", "/transactions", { query: { page: pageParam, per_page: 50, ...filters }, signal }),
        initialPageParam: 1,
        getNextPageParam: ({ meta }) => (meta.current_page < meta.last_page ? meta.current_page + 1 : undefined),
        placeholderData: keepPreviousData,
    });
    const refresh = useRefresh(list.refetch);
    const extra = activeFilters(filters);
    const filtered = q !== "" || kind !== "all" || extra > 0;
    const clear = () => {
        setSearch("");
        setChosen({});
    };
    const total = list.data?.pages[0]?.meta.total;
    const sections = byDay(list.data?.pages.flatMap((p) => p.data) ?? []);
    // Son günün kalan kayıtları sonraki sayfada olabilir: neti ancak liste bitince yazılır.
    const unfinished = list.hasNextPage ? sections.at(-1)?.day : undefined;

    return (
        <SectionList
            sections={sections}
            keyExtractor={(entry) => String(entry.id)}
            renderItem={({ item }) => <EntryRow entry={item} />}
            renderSectionHeader={({ section }) => (
                <View style={{ backgroundColor: colors.paper, paddingHorizontal: 16, paddingTop: 14, paddingBottom: 6, borderBottomWidth: 1, borderColor: colors.ruleStrong, flexDirection: "row", justifyContent: "space-between", gap: 12 }}>
                    <Text size="small" font="strong" tone="ink2" accessibilityRole="header">{date(section.day)}</Text>
                    {section.day !== unfinished && (
                        <View accessible accessibilityLabel={`${tWeb("dayNet")}: ${dayNet(section.data).map(([code, minor]) => signed(fromMinor(minor), code, true)).join(", ")}`} style={{ flexDirection: "row", flexWrap: "wrap", justifyContent: "flex-end", flexShrink: 1, columnGap: 10 }}>
                            {dayNet(section.data).map(([code, minor]) => <Text key={code} size="small" tone="ink3" style={{ fontVariant: ["tabular-nums"] }}>{signed(fromMinor(minor), code, true)}</Text>)}
                        </View>
                    )}
                </View>
            )}
            stickySectionHeadersEnabled
            keyboardShouldPersistTaps="handled"
            keyboardDismissMode="on-drag"
            refreshControl={refresh}
            onEndReached={() => {
                if (list.hasNextPage && !list.isFetchingNextPage) void list.fetchNextPage();
            }}
            onEndReachedThreshold={0.5}
            style={{ marginTop: insets.top }}
            contentContainerStyle={{ paddingTop: 16, paddingBottom: PAGE_BOTTOM, paddingHorizontal: 4, width: "100%", maxWidth: 720, alignSelf: "center" }}
            ListHeaderComponent={
                <View style={{ paddingHorizontal: 16, paddingBottom: 8, gap: 14 }}>
                    <PageTitle title={t("title")} />
                    <Field label={t("filters.search")} value={search} onChangeText={setSearch} autoCorrect={false} returnKeyType="search" clearButtonMode="while-editing" />
                    <Segments<Kind>
                        label={t("filters.type")}
                        value={kind}
                        onChange={(value) => setChosen(withFilter(chosen, { type: value === "all" ? undefined : value }))}
                        options={[
                            { value: "all", label: t("filters.allTypes") },
                            { value: "expense", label: t("form.expense") },
                            { value: "income", label: t("form.income") },
                        ]}
                    />
                    <View style={{ flexDirection: "row", flexWrap: "wrap", columnGap: 22 }}>
                        <LinkButton label={extra > 0 ? tMobile("active", { count: extra }) : tMobile("more")} expanded={open} onPress={() => setOpen(!open)} />
                        {filtered && <LinkButton label={t("filters.clear")} onPress={clear} />}
                        {total !== undefined && total > 0 && <LinkButton label={t("export.button")} onPress={() => router.push({ pathname: "/disa-aktar", params: { ...filters, total } })} />}
                    </View>
                    {open && <MoreFilters value={chosen} onChange={setChosen} />}
                    {total !== undefined && total > 0 && <Text size="small" tone="ink3">{filtered ? t("filters.results", { total }) : t("note.total", { total })}</Text>}
                </View>
            }
            ListEmptyComponent={
                <View style={{ paddingHorizontal: 20 }}>
                    {list.isPending ? (
                        <Loading />
                    ) : list.isError ? (
                        <LoadFailed onRetry={() => void list.refetch()} />
                    ) : filtered ? (
                        <Empty title={t("filters.noResultsTitle")} hint={t("filters.noResultsHint")} />
                    ) : (
                        <Empty title={t("ledger.emptyTitle")} hint={t("ledger.emptyHint")} />
                    )}
                </View>
            }
            ListFooterComponent={
                list.isFetchingNextPage ? <Loading /> : list.isFetchNextPageError ? <View style={{ padding: 20 }}><LoadFailed onRetry={() => void list.fetchNextPage()} /></View> : undefined
            }
        />
    );
}

/** Listede "hepsi" seçeneğinin değeri. */
const ALL = 0;

/** Hesap, kategori, proje ve tarih aralığı. Kapatılmış hesabın kayıtları da süzülebilir. */
function MoreFilters({ value, onChange }: { value: EntryFilters; onChange: (value: EntryFilters) => void }) {
    const t = useTranslations("transactions");
    const tMobile = useTranslations("mobile.filters");
    const tProjects = useTranslations("projects");
    const options = useQuery({
        queryKey: ["ledger", "filter-options"],
        queryFn: async ({ signal }) => {
            const [accounts, categories, projects] = await Promise.all([
                getData<Account[]>("/accounts", { archived: 1 }, signal),
                getData<Category[]>("/categories", undefined, signal),
                getData<Project[]>("/projects", undefined, signal),
            ]);
            return { accounts, categories, projects };
        },
    });
    const set = (change: EntryFilters) => onChange(withFilter(value, change));
    const pick = (key: "account_id" | "category_id" | "project_id") => ({ value: value[key] ?? ALL, onChange: (id: number) => set({ [key]: id === ALL ? undefined : id }) });
    const list = (rows: { id: number; name: string }[]) => [{ value: ALL, label: tMobile("all") }, ...rows.map((row) => ({ value: row.id, label: row.name }))];

    return (
        <Loaded query={options}>
            {({ accounts, categories, projects }) => (
                <View style={{ gap: 14 }}>
                    <Select label={t("form.account")} options={list(accounts)} {...pick("account_id")} />
                    <Select label={t("form.category")} options={list(categories)} {...pick("category_id")} />
                    {projects.length > 0 && <Select label={tProjects("title")} options={list(projects)} {...pick("project_id")} />}
                    <DateField label={t("filters.from")} value={value.from ?? null} onChange={(from) => set({ from })} onClear={() => set({ from: undefined })} />
                    <DateField label={t("filters.to")} value={value.to ?? null} min={value.from} onChange={(to) => set({ to })} onClear={() => set({ to: undefined })} />
                </View>
            )}
        </Loaded>
    );
}
