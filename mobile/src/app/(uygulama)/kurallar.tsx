import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { useState } from "react";
import { Pressable, View } from "react-native";
import { useTranslations } from "use-intl";
import { getData, request } from "@/api/client";
import type { Category, CategoryRule, CategoryRulePage, CategorySuggestion } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Button, Empty, Field, LinkButton, Loaded, Sheet, Tag, Text, useErrorText } from "@/ui";
import { Page } from "@/ui/Page";
import { isoDate } from "@/utils/format";

/** Banka metnine göre kategori seçen kurallar (ADR 0019). */
export default function CategoryRulesScreen() {
    const t = useTranslations("rules");
    const page = useQuery({
        queryKey: ["ledger", "category-rules"],
        queryFn: async ({ signal }) => {
            const [rules, categories] = await Promise.all([request<CategoryRulePage>("GET", "/transaction-rules", { signal }), getData<Category[]>("/categories", undefined, signal)]);
            return { rules: rules.data, shadowed: rules.meta.shadowed, categories };
        },
    });
    return (
        <Page back title={t("title")} onRefresh={page.refetch}>
            <Text tone="ink2">{t("note")}</Text>
            <Button label={t("form.createTitle")} onPress={() => router.push("/kategori-kurali")} />
            <Loaded query={page}>
                {({ rules, shadowed, categories }) => (
                    <>
                        <Sheet title={t("list.title")}>
                            {rules.length === 0 ? (
                                <Empty title={t("list.emptyTitle")} hint={t("list.emptyHint")} />
                            ) : (
                                <Text size="small" tone="ink3" style={{ paddingHorizontal: 16, paddingTop: 10 }}>{t("list.order")}</Text>
                            )}
                            {rules.map((rule) => <Rule key={rule.id} rule={rule} hiddenBy={shadowed.find((s) => s.rule_id === rule.id)?.by} />)}
                        </Sheet>
                        <Probe rules={rules} categories={categories} />
                    </>
                )}
            </Loaded>
        </Page>
    );
}

function Rule({ rule, hiddenBy }: { rule: CategoryRule; hiddenBy?: string }) {
    const t = useTranslations("rules");
    const tWeb = useTranslations("web.rules");
    const colors = useColors();
    const { date, money } = useFormat();
    const min = rule.amount_min !== null && rule.currency !== null ? money(rule.amount_min, rule.currency) : null;
    const max = rule.amount_max !== null && rule.currency !== null ? money(rule.amount_max, rule.currency) : null;
    const amount = min !== null && max !== null ? t("sentence.between", { min, max }) : min !== null ? t("sentence.atLeast", { min }) : max !== null ? t("sentence.atMost", { max }) : null;
    const when = [
        `${t(`sentence.${rule.match_type}`)} “${rule.pattern}”`,
        rule.type && t(`sentence.${rule.type}`),
        rule.account_id !== null && t("sentence.account", { name: rule.account ?? "—" }),
        amount,
    ].filter(Boolean);
    return (
        <View style={{ borderBottomWidth: 1, borderColor: colors.rule, paddingBottom: 2 }}>
            <Pressable
                accessibilityRole="button"
                accessibilityHint={t("list.editItem", { name: rule.name })}
                onPress={() => router.push({ pathname: "/kategori-kurali", params: { id: rule.id } })}
                style={({ pressed }) => ({ paddingHorizontal: 16, paddingTop: 12, gap: 4, backgroundColor: pressed ? colors.paper2 : "transparent" })}
            >
                <View style={{ flexDirection: "row", alignItems: "baseline", justifyContent: "space-between", gap: 12 }}>
                    <Text font="strong" numberOfLines={1} style={{ flexShrink: 1 }}>{rule.name}</Text>
                    <Text size="small" tone="ink3">{tWeb("priority", { n: rule.priority })}</Text>
                </View>
                {!rule.is_active && <Tag>{t("list.inactive")}</Tag>}
                <Text size="small" tone="ink2" style={{ lineHeight: 19 }}>
                    {when.join(" · ")} → <Text size="small" font="strong">{rule.category}</Text>
                    {rule.rename_to !== null && ` ${t("sentence.rename", { name: rule.rename_to })}`}
                </Text>
                {hiddenBy !== undefined && <Text size="small" tone="danger">{tWeb("shadowed", { name: hiddenBy })}</Text>}
                {rule.last_applied_at !== null && <Text size="small" tone="ink3">{t("list.lastApplied", { date: date(isoDate(new Date(rule.last_applied_at))) })}</Text>}
            </Pressable>
            <View style={{ paddingHorizontal: 16, alignItems: "flex-start" }}>
                <LinkButton label={t("list.apply")} spoken={t("list.applyItem", { name: rule.name })} onPress={() => router.push({ pathname: "/kural-uygula", params: { id: rule.id } })} />
            </View>
        </View>
    );
}

/** Yazılan banka metnini hangi kuralın yakaladığını sunucuya sorar; hiçbir şey kaydetmez. */
function Probe({ rules, categories }: { rules: CategoryRule[]; categories: Category[] }) {
    const t = useTranslations("rules");
    const tWeb = useTranslations("web.rules");
    const tError = useTranslations("mobile.error");
    const errorText = useErrorText();
    const [text, setText] = useState("");
    const [busy, setBusy] = useState(false);
    const [answer, setAnswer] = useState<string | null>(null);

    const ask = async () => {
        if (text.trim() === "") return;
        setBusy(true);
        try {
            const hit = await getData<CategorySuggestion>("/categories/suggest", { description: text.trim() });
            const category = categories.find((c) => c.id === hit.category_id)?.name ?? "—";
            const name = rules.find((r) => r.id === hit.rule_id)?.name;
            const found = name === undefined ? t(hit.category_id === null ? "probe.none" : "probe.byHistory", { category }) : tWeb("probeHit", { name, category });
            setAnswer([found, hit.rename_to !== null && t("probe.renamed", { name: hit.rename_to })].filter(Boolean).join(" · "));
        } catch (e) {
            setAnswer(errorText(e, tError("failed")));
        } finally {
            setBusy(false);
        }
    };

    return (
        <Sheet title={t("probe.title")}>
            <View style={{ padding: 16, gap: 12 }}>
                <Field
                    label={t("form.pattern")}
                    value={text}
                    onChangeText={(next) => {
                        setText(next);
                        setAnswer(null);
                    }}
                    placeholder={t("probe.placeholder")}
                    maxLength={200}
                    autoCorrect={false}
                    returnKeyType="search"
                    onSubmitEditing={() => void ask()}
                />
                <Text size="small" tone={answer === null ? "ink3" : "ink"} accessibilityLiveRegion="polite" style={{ lineHeight: 19 }}>{answer ?? t("probe.hint")}</Text>
                <Button variant="quiet" label={tWeb("probeSubmit")} busy={busy} onPress={() => void ask()} />
            </View>
        </Sheet>
    );
}
