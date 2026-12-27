import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { useTranslations } from "use-intl";
import { getData } from "@/api/client";
import type { Project } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { Button, Empty, LinkRow, Loaded, Sheet, Tag, Text } from "@/ui";
import { Page } from "@/ui/Page";
import { ProjectBudget, useProjectDates } from "@/ui/ProjectBudget";

/** Projeler (ADR 0066): kategorilere dağılan harcamanın proje başına toplamı. */
export default function Projects() {
    const t = useTranslations("projects");
    const { signed } = useFormat();
    const dates = useProjectDates();
    const projects = useQuery({ queryKey: ["ledger", "projects"], queryFn: ({ signal }) => getData<Project[]>("/projects", undefined, signal) });

    return (
        <Page back title={t("title")} onRefresh={projects.refetch}>
            <Button label={t("form.titleNew")} onPress={() => router.push("/proje-duzenle")} />
            <Loaded query={projects}>
                {(list) => (
                    <Sheet>
                        {list.length === 0 && <Empty title={t("list.emptyTitle")} hint={t("list.emptyHint")} />}
                        {list.map((project) => (
                            <LinkRow
                                key={project.id}
                                label={project.name}
                                detail={dates(project)}
                                onPress={() => router.push({ pathname: "/proje", params: { id: project.id } })}
                                below={
                                    <>
                                        <ProjectBudget project={project} />
                                        {project.totals.length === 0 && <Text size="small" tone="ink3">{t("list.none")}</Text>}
                                        {project.totals.map((total) => (
                                            <Text key={total.currency} size="small" tone="ink2">
                                                {t("show.net")}: {signed(total.net, total.currency)} · {t("list.count", { count: total.transactions })}
                                            </Text>
                                        ))}
                                    </>
                                }
                            >
                                {project.status === "finished" && <Tag>{t("finished")}</Tag>}
                            </LinkRow>
                        ))}
                    </Sheet>
                )}
            </Loaded>
        </Page>
    );
}
