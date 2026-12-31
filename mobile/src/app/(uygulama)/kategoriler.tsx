import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { useTranslations } from "use-intl";
import { getData } from "@/api/client";
import type { Category } from "@/api/types";
import { Button, LinkRow, Loaded, Sheet, Text } from "@/ui";
import { Page } from "@/ui/Page";

/** Kullanıcının kategorileri düzenlenir; hazır kategoriler yalnızca listelenir. */
export default function CategoriesScreen() {
    const t = useTranslations("categories");
    const tRules = useTranslations("rules");
    const tWeb = useTranslations("web.categories");
    const tExpenses = useTranslations("expenses");
    const categories = useQuery({ queryKey: ["ledger", "categories"], queryFn: ({ signal }) => getData<Category[]>("/categories", undefined, signal) });
    // Yan bilgidir: okunamazsa liste çalışmaya devam eder.
    const used = useQuery({ queryKey: ["ledger", "category-usage"], queryFn: ({ signal }) => getData<number[]>("/categories/usage", undefined, signal) });
    return (
        <Page back title={t("header.title")} onRefresh={() => Promise.all([categories.refetch(), used.refetch()])}>
            <Text tone="ink2">{t("header.note")}</Text>
            <Button label={t("form.newLabel")} onPress={() => router.push("/kategori")} />
            <Sheet>
                <LinkRow label={tRules("title")} detail={tRules("importHint")} onPress={() => router.push("/kurallar")} />
                <LinkRow label={tExpenses("link")} onPress={() => router.push("/gider-siniflari")} />
            </Sheet>
            <Loaded query={categories}>
                {(data) => {
                    const own = data.filter((c) => !c.is_default);
                    return (
                        <>
                            <Sheet title={t("list.ownTitle")}>
                                {own.length === 0 && <Text tone="ink2" style={{ padding: 16 }}>{t("list.ownEmpty")}</Text>}
                                {own.map((c) => <LinkRow key={c.id} label={c.name} detail={used.data?.includes(c.id) ? tWeb("inUseShort") : undefined} onPress={() => router.push({ pathname: "/kategori", params: { id: c.id } })} />)}
                            </Sheet>
                            <Sheet title={t("list.defaultsTitle")} aside={<Text size="small" tone="ink3">{t("list.locked")}</Text>}>
                                <Text tone="ink2" style={{ padding: 16, lineHeight: 24 }}>{data.filter((c) => c.is_default).map((c) => c.name).join(" · ")}</Text>
                            </Sheet>
                        </>
                    );
                }}
            </Loaded>
        </Page>
    );
}
