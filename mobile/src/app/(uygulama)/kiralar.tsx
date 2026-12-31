import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { Linking, View } from "react-native";
import { useTranslations } from "use-intl";
import { getData, request } from "@/api/client";
import type { Rent } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { Button, Empty, LinkButton, Loaded, Sheet, Tag, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { Method } from "@/ui/Method";
import { Page } from "@/ui/Page";
import { RentAsked, RentCap } from "@/ui/Rent";
import { useWrite } from "@/ui/useWrite";

/** Kira artışı (ADR 0085): yenileme günü, yasal tavan ve istenen kira. */
export default function RentsScreen() {
    const t = useTranslations("rent");
    const rents = useQuery({ queryKey: ["ledger", "rents"], queryFn: ({ signal }) => getData<Rent[]>("/rents", undefined, signal) });
    return (
        <Page back title={t("title")} onRefresh={rents.refetch}>
            <Text tone="ink2">{t("note")}</Text>
            <Loaded query={rents}>
                {(items) => (items.length === 0 ? <Sheet><Empty title={t("empty")} hint={t("emptyText")} /></Sheet> : items.map((rent) => <RentSheet key={rent.id} rent={rent} />))}
            </Loaded>
            <Button variant="quiet" label={t("form.title")} onPress={() => router.push("/kira-ekle")} />
            <Method title={t("method.title")} paragraphs={[t("method.cap"), t("method.month"), t("method.deposit"), t("method.advice")]}>
                <LinkButton label={t("method.law")} onPress={() => void Linking.openURL("https://www.mevzuat.gov.tr/mevzuat?MevzuatNo=6098&MevzuatTur=1&MevzuatTertip=5")} />
            </Method>
        </Page>
    );
}

function RentSheet({ rent }: { rent: Rent }) {
    const t = useTranslations("rent");
    const tNav = useTranslations("common.nav");
    const tError = useTranslations("mobile.error");
    const { date } = useFormat();
    const { busy, act } = useWrite();
    const { renewal, asked } = rent;
    const remove = async () => {
        if (busy === null && (await confirm(t("confirmRemove"), { yes: t("remove"), no: tNav("close") }))) {
            await act({ name: "remove", send: () => request("DELETE", `/rents/${rent.id}`), done: t("removed"), failed: tError("failed") });
        }
    };
    return (
        <Sheet title={rent.name || "—"} aside={<Tag>{t(rent.tenant ? "tenant" : "landlord")}</Tag>}>
            <View style={{ padding: 16, gap: 10 }}>
                <Text size="small" tone="ink3">{t("since", { date: date(rent.started_on) })}</Text>
                {renewal === null ? (
                    <Text tone="ink2">{t("foreign")}</Text>
                ) : (
                    <>
                        <RentCap renewal={renewal} />
                        {asked && <RentAsked asked={asked} estimate={renewal.rate_kind === "estimate"} />}
                        {renewal.court && <Text tone="ink2">{t("court", { years: renewal.years })}</Text>}
                        {renewal.notice_by !== null && <Text tone="ink2">{t("notice", { date: date(renewal.notice_by) })}</Text>}
                        {renewal.next_on !== null && <Text tone="ink2">{t("next", { date: date(renewal.next_on) })}</Text>}
                        <Button variant="quiet" label={t("try.title")} onPress={() => router.push({ pathname: "/kira-dene", params: { id: rent.id } })} />
                    </>
                )}
                <LinkButton label={t("remove")} spoken={`${t("remove")}: ${rent.name}`} onPress={() => void remove()} />
            </View>
        </Sheet>
    );
}
