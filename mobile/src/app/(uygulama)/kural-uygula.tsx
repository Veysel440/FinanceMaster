import { useQuery } from "@tanstack/react-query";
import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { getData, request } from "@/api/client";
import type { CategoryRule, Project, RuleApplyResult } from "@/api/types";
import { Button, Loaded, Notice, Sheet, Text } from "@/ui";
import { DatedRow } from "@/ui/DatedRow";
import { Page } from "@/ui/Page";
import { useWrite } from "@/ui/useWrite";
import { APPLY_LIMIT } from "@/utils/rules";

/** Kuralı var olan kayıtlara uygulama: önce kaç kaydın değişeceği görülür, sonra onaylanır. */
export default function ApplyRuleScreen() {
    const { id } = useLocalSearchParams<{ id: string }>();
    const t = useTranslations("web.rules");
    const url = `/transaction-rules/${encodeURIComponent(id)}`;
    const preview = useQuery({
        queryKey: ["ledger", "category-rules", id, "preview"],
        // Eski önizleme onaylanmasın: her açılışta yeniden hesaplanır.
        gcTime: 0,
        queryFn: async ({ signal }) => {
            const [rule, result, projects] = await Promise.all([
                getData<CategoryRule>(url, undefined, signal),
                request<{ data: RuleApplyResult }>("POST", `${url}/apply`, { body: { dry_run: true }, signal }),
                getData<Project[]>("/projects", undefined, signal),
            ]);
            return { rule, result: result.data, project: projects.find((p) => p.id === rule.project_id)?.name };
        },
    });
    return (
        <Page back title={preview.data ? t("previewTitle", { name: preview.data.rule.name }) : t("back")} onRefresh={preview.refetch}>
            <Text tone="ink2">{t("previewNote")}</Text>
            <Loaded query={preview}>{(data) => <Preview {...data} url={url} stale={preview.isFetching} />}</Loaded>
        </Page>
    );
}

function Preview({ rule, result, project, url, stale }: { rule: CategoryRule; result: RuleApplyResult; project?: string; url: string; stale: boolean }) {
    const t = useTranslations("rules.apply");
    const tWeb = useTranslations("web.rules");
    const tProjects = useTranslations("projects.auto");
    const { busy, act } = useWrite();
    const [done, setDone] = useState<string | null>(null);
    const apply = () =>
        act({
            name: "apply",
            send: async () => {
                const { data } = await request<{ data: RuleApplyResult }>("POST", `${url}/apply`, { body: { dry_run: false } });
                const message = t(data.truncated ? "partial" : "done", { count: data.applied });
                setDone(message);
                return message;
            },
            done: (message) => message,
            failed: t("failed"),
        });

    return (
        <>
            {done !== null && <Notice tone="accent">{done}</Notice>}
            <View style={{ gap: 4 }}>
                <Text size="heading" font="serif">{tWeb("previewCount", { count: result.changed })}</Text>
                <Text tone="ink2">{tWeb("previewMatched", { count: result.matched })}</Text>
                {result.truncated && <Text tone="ink2">{tWeb("previewTruncated", { limit: APPLY_LIMIT })}</Text>}
            </View>
            {result.changed > 0 && (
                <>
                    <Sheet title={tWeb("previewSample")}>
                        {result.sample.map((s) => <DatedRow key={s.id} date={s.date} title={s.description || s.category || "—"} notes={s.category ? [s.category] : []} amount={s.amount} currency={s.currency} type={s.type} />)}
                    </Sheet>
                    <Text tone="ink2">{t("confirm", { name: rule.name, count: Math.min(result.changed, APPLY_LIMIT), category: rule.category ?? "—" })}</Text>
                    {project !== undefined && <Text tone="ink2">{tProjects("applyNote", { name: project })}</Text>}
                    <Button label={tWeb("confirm")} busy={busy !== null} disabled={stale} onPress={() => void apply()} />
                </>
            )}
        </>
    );
}
