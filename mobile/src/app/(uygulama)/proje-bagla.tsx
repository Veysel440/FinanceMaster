import { keepPreviousData, useInfiniteQuery } from "@tanstack/react-query";
import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { Pressable, View } from "react-native";
import { useTranslations } from "use-intl";
import { getData, request } from "@/api/client";
import type { PageMeta, Project, Transaction } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Amount, Button, CheckMark, Empty, Field, LinkButton, Loaded, Notice, Segments, Sheet, Text } from "@/ui";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { useDebounced } from "@/utils/useDebounced";

/** Bir istekte bağlanabilecek işlem (Projects::LINK_LIMIT). */
const LIMIT = 200;

type Kind = "all" | "income" | "expense";

/** Geçmiş işlemleri projeye bağlama (ADR 0067). */
export default function LinkTransactionsScreen() {
    const { id = "" } = useLocalSearchParams<{ id: string }>();
    const t = useTranslations("projects.link");
    const form = useFormData(["project-link", id], (signal) => getData<Project>(`/projects/${encodeURIComponent(id)}`, undefined, signal));
    return (
        <FormScreen title={t("title")}>
            <Loaded query={form}>{(project) => <LinkForm project={project} />}</Loaded>
        </FormScreen>
    );
}

function LinkForm({ project }: { project: Project }) {
    const t = useTranslations("projects.link");
    const tLedger = useTranslations("transactions");
    const tMobile = useTranslations("mobile");
    const { busy, error, setError, save } = useWrite();
    const [search, setSearch] = useState("");
    const [kind, setKind] = useState<Kind>("all");
    // İlk açılışta projenin günleri.
    const [from, setFrom] = useState(project.starts_on);
    const [to, setTo] = useState(project.ends_on);
    const [chosen, setChosen] = useState<ReadonlySet<number>>(new Set());

    const query = { without_project: 1, per_page: 50, q: useDebounced(search.trim()), type: kind === "all" ? undefined : kind, from, to };
    const list = useInfiniteQuery({
        queryKey: ["ledger", "transactions", "without-project", query],
        queryFn: ({ pageParam, signal }) => request<{ data: Transaction[]; meta: PageMeta }>("GET", "/transactions", { query: { ...query, page: pageParam }, signal }),
        initialPageParam: 1,
        getNextPageParam: ({ meta }) => (meta.current_page < meta.last_page && meta.current_page * meta.per_page < LIMIT ? meta.current_page + 1 : undefined),
        placeholderData: keepPreviousData,
    });
    const entries = list.data?.pages.flatMap((p) => p.data) ?? [];
    // Süzgeç değişince görünmeyen seçim gönderilmez.
    const selected = entries.filter((e) => chosen.has(e.id));

    const toggle = (entryId: number) => setChosen((old) => new Set(old.has(entryId) ? [...old].filter((x) => x !== entryId) : [...old, entryId]));
    const submit = () => {
        if (selected.length === 0) return setError(t("nothing"));
        const body = { transaction_ids: selected.map((e) => e.id) };
        void save({
            name: "link",
            send: () => request<{ data: { linked: number } }>("POST", `/projects/${project.id}/transactions`, { body }),
            done: ({ data }) => t("done", { count: data.linked }),
            failed: tMobile("error.failed"),
        });
    };

    return (
        <>
            <Text tone="ink2">{t("note", { name: project.name })}</Text>
            <Field label={tLedger("filters.search")} value={search} onChangeText={setSearch} autoCorrect={false} returnKeyType="search" clearButtonMode="while-editing" />
            <Segments<Kind>
                label={tLedger("filters.type")}
                value={kind}
                onChange={setKind}
                options={[{ value: "all", label: tLedger("filters.allTypes") }, { value: "expense", label: tLedger("form.expense") }, { value: "income", label: tLedger("form.income") }]}
            />
            <DateField label={tLedger("filters.from")} value={from} onChange={setFrom} onClear={() => setFrom(null)} max={to ?? undefined} />
            <DateField label={tLedger("filters.to")} value={to} onChange={setTo} onClear={() => setTo(null)} min={from ?? undefined} />
            <Loaded query={list}>
                {() => (
                    <Sheet>
                        {entries.length === 0 ? (
                            <Empty title={tLedger("filters.noResultsTitle")} hint={t("empty")} />
                        ) : (
                            <View style={{ paddingHorizontal: 16 }}>
                                <LinkButton label={t("all")} onPress={() => setChosen(new Set(selected.length === entries.length ? [] : entries.map((e) => e.id)))} />
                            </View>
                        )}
                        {entries.map((entry) => <CheckRow key={entry.id} entry={entry} checked={chosen.has(entry.id)} onPress={() => toggle(entry.id)} />)}
                        {list.hasNextPage && <View style={{ paddingHorizontal: 16 }}><LinkButton label={tMobile("nav.older")} onPress={() => void list.fetchNextPage()} /></View>}
                    </Sheet>
                )}
            </Loaded>
            {error !== null && <Notice>{error}</Notice>}
            <Button label={`${t("submit")} (${selected.length})`} busy={busy !== null} onPress={submit} />
        </>
    );
}

function CheckRow({ entry, checked, onPress }: { entry: Transaction; checked: boolean; onPress: () => void }) {
    const colors = useColors();
    const { date } = useFormat();
    return (
        <Pressable
            accessibilityRole="checkbox"
            accessibilityState={{ checked }}
            onPress={onPress}
            style={({ pressed }) => ({ minHeight: 60, paddingHorizontal: 16, paddingVertical: 10, flexDirection: "row", alignItems: "center", gap: 12, borderTopWidth: 1, borderColor: colors.rule, backgroundColor: pressed ? colors.paper2 : "transparent" })}
        >
            <CheckMark checked={checked} />
            <View style={{ flex: 1, gap: 2 }}>
                <Text numberOfLines={1}>{entry.description || entry.category}</Text>
                <Text size="small" tone="ink3" numberOfLines={2}>{[date(entry.date), entry.description && entry.category, entry.account].filter(Boolean).join(" · ")}</Text>
            </View>
            <Amount value={entry.amount} currency={entry.currency} kind={entry.type === "income" ? "income" : "expense"} />
        </Pressable>
    );
}
