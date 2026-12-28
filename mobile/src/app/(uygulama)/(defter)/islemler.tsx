import { keepPreviousData, useInfiniteQuery } from "@tanstack/react-query";
import { useState } from "react";
import { SectionList, View } from "react-native";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import { useTranslations } from "use-intl";
import { request } from "@/api/client";
import type { PageMeta, Transaction } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Empty, Field, Loading, LoadFailed, Segments, Text } from "@/ui";
import { EntryRow } from "@/ui/EntryRow";
import { PAGE_BOTTOM, PageTitle, useRefresh } from "@/ui/Page";
import { byDay } from "@/utils/ledger";
import { useDebounced } from "@/utils/useDebounced";

type Kind = "all" | "income" | "expense";

export default function Ledger() {
    const t = useTranslations("transactions");
    const colors = useColors();
    const insets = useSafeAreaInsets();
    const { date } = useFormat();
    const [search, setSearch] = useState("");
    const [kind, setKind] = useState<Kind>("all");
    const q = useDebounced(search.trim());
    const type = kind === "all" ? undefined : kind;

    const list = useInfiniteQuery({
        queryKey: ["ledger", "transactions", q, kind],
        queryFn: ({ pageParam, signal }) => request<{ data: Transaction[]; meta: PageMeta }>("GET", "/transactions", { query: { page: pageParam, per_page: 50, q, type }, signal }),
        initialPageParam: 1,
        getNextPageParam: ({ meta }) => (meta.current_page < meta.last_page ? meta.current_page + 1 : undefined),
        placeholderData: keepPreviousData,
    });
    const refresh = useRefresh(list.refetch);
    const filtered = q !== "" || kind !== "all";
    const total = list.data?.pages[0]?.meta.total;

    return (
        <SectionList
            sections={byDay(list.data?.pages.flatMap((p) => p.data) ?? [])}
            keyExtractor={(entry) => String(entry.id)}
            renderItem={({ item }) => <EntryRow entry={item} />}
            renderSectionHeader={({ section }) => (
                <View style={{ backgroundColor: colors.paper, paddingHorizontal: 16, paddingTop: 14, paddingBottom: 6, borderBottomWidth: 1, borderColor: colors.ruleStrong }}>
                    <Text size="small" font="strong" tone="ink2" accessibilityRole="header">{date(section.day)}</Text>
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
                        onChange={setKind}
                        options={[
                            { value: "all", label: t("filters.allTypes") },
                            { value: "expense", label: t("form.expense") },
                            { value: "income", label: t("form.income") },
                        ]}
                    />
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
