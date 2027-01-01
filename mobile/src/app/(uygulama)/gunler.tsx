import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { getData, request } from "@/api/client";
import type { SavingsCircle } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Button, Empty, LinkButton, Loaded, Sheet, Text } from "@/ui";
import { Method } from "@/ui/Method";
import { Page } from "@/ui/Page";
import { useCircleAmount } from "@/ui/useCircleAmount";
import { usePerson } from "@/ui/usePerson";
import { useWrite } from "@/ui/useWrite";
import { SOON } from "@/utils/circle";

type Round = SavingsCircle["rounds"][number];

/** Gün takibi (ADR 0093, 0094): toplanması en yakın olan üstte. */
export default function CirclesScreen() {
    const t = useTranslations("circle");
    const [showFinished, setShowFinished] = useState(false);
    const circles = useQuery({ queryKey: ["ledger", "savings-circles"], queryFn: ({ signal }) => getData<SavingsCircle[]>("/savings-circles", undefined, signal) });
    return (
        <Page back title={t("title")} onRefresh={circles.refetch}>
            <Text tone="ink2">{t("note")}</Text>
            <Button variant="quiet" label={t("form.titleNew")} onPress={() => router.push("/gun")} />
            <Loaded query={circles}>
                {(items) => {
                    const finished = items.filter((c) => c.finished);
                    return (
                        <>
                            {finished.length === items.length && <Sheet><Empty title={t("empty")} hint={t("emptyText")} /></Sheet>}
                            {items.filter((c) => !c.finished).map((c) => <Circle key={c.id} item={c} />)}
                            {finished.length > 0 && <LinkButton label={t("finished", { count: finished.length })} expanded={showFinished} onPress={() => setShowFinished(!showFinished)} />}
                            {showFinished && finished.map((c) => <Circle key={c.id} item={c} />)}
                        </>
                    );
                }}
            </Loaded>
            <Method title={t("info.title")} paragraphs={[t("info.state"), t("info.own"), t("info.price"), t("info.record"), t("info.undo")]} />
        </Page>
    );
}

function Circle({ item }: { item: SavingsCircle }) {
    const t = useTranslations("circle");
    const tError = useTranslations("mobile.error");
    const { date, money } = useFormat();
    const amount = useCircleAmount(item);
    const { busy, act } = useWrite();
    const [open, setOpen] = useState(false);
    const mine = item.rounds.filter((r) => r.mine);
    const owed = Number(item.balance);
    const markMissed = () => {
        if (busy === null) void act({ name: "missed", send: () => request("PUT", `/savings-circles/${item.id}/missed`), done: t("toast.marked"), failed: tError("failed") });
    };
    return (
        <Sheet title={item.name}>
            <View style={{ padding: 16, gap: 14 }}>
                <Text size="small" tone="ink2">
                    {[t("summary", { frequency: t(`frequency.${item.frequency}`), amount: amount(item.quantity), count: item.rounds.length }), item.shares > 1 && t("myShares", { count: item.shares })].filter(Boolean).join(" · ")}
                </Text>
                <Next item={item} />
                <View>
                    <Text size="small" tone="ink3">{t("turn")}</Text>
                    {mine.map((r) => <Text key={r.number}>{[t("turnOf", { number: r.number }), date(r.due_on), r.done_on !== null && t("turnTaken")].filter(Boolean).join(" · ")}</Text>)}
                    {mine.length < item.shares && <Text tone="ink2">{t(mine.length === 0 ? "turnUnknown" : "turnRest")}</Text>}
                </View>
                <View>
                    <Text size="small" tone="ink3">{t("state")}</Text>
                    <Text font="strong">{owed === 0 ? t("even") : t(owed > 0 ? "owed" : "owing", { amount: amount(item.balance) })}</Text>
                    {item.worth !== null && (
                        <Text size="small" tone="ink3">{item.worth_date === null ? t("about", { amount: money(item.worth, "TRY") }) : t("aboutOld", { amount: money(item.worth, "TRY"), date: date(item.worth_date) })}</Text>
                    )}
                </View>
                {item.missed > 0 && (
                    <View>
                        <Text tone="ink2">{t("missed", { count: item.missed })}</Text>
                        <LinkButton label={t("markMissed")} spoken={`${t("markMissed")}: ${item.name}`} onPress={markMissed} />
                    </View>
                )}
                <View style={{ flexDirection: "row", flexWrap: "wrap", columnGap: 20 }}>
                    <LinkButton label={t("rounds", { done: item.rounds.filter((r) => r.done_on !== null).length, total: item.rounds.length })} spoken={`${t("rounds", { done: item.rounds.filter((r) => r.done_on !== null).length, total: item.rounds.length })}: ${item.name}`} expanded={open} onPress={() => setOpen(!open)} />
                    <LinkButton label={t("edit")} spoken={`${t("edit")}: ${item.name}`} onPress={() => router.push({ pathname: "/gun", params: { id: item.id } })} />
                </View>
            </View>
            {open && item.rounds.map((r) => <RoundRow key={r.number} item={item} round={r} />)}
        </Sheet>
    );
}

function Next({ item }: { item: SavingsCircle }) {
    const t = useTranslations("circle");
    const { date } = useFormat();
    const amount = useCircleAmount(item);
    const person = usePerson();
    const round = item.rounds.find((r) => r.number === item.next?.number);
    return (
        <View>
            <Text size="small" tone="ink3">{t("next")}</Text>
            {item.next === null || round === undefined ? (
                <Text tone="ink2">{t("noNext")}</Text>
            ) : (
                <>
                    <Text font="strong" tone={item.next.left <= SOON ? "accent" : "ink"}>{t("left", { count: item.next.left })}</Text>
                    <Text size="small" tone="ink3">{date(round.due_on)}</Text>
                    <Text>{round.mine ? t("take", { amount: amount(round.amount) }) : round.person === null ? t("give", { amount: amount(round.amount) }) : t("giveTo", { person: person(round.person), amount: amount(round.amount) })}</Text>
                </>
            )}
        </View>
    );
}

function RoundRow({ item, round }: { item: SavingsCircle; round: Round }) {
    const t = useTranslations("circle.round");
    const tToast = useTranslations("circle.toast");
    const tError = useTranslations("mobile.error");
    const colors = useColors();
    const { date } = useFormat();
    const amount = useCircleAmount(item);
    const person = usePerson();
    const { busy, act } = useWrite();
    const { number, mine, done_on: done } = round;
    const label = t("label", { number });
    const params = { id: item.id, number };
    const undo = () => {
        if (busy === null) void act({ name: "undo", send: () => request("PUT", `/savings-circles/${item.id}/rounds/${number}/done`, { body: { done: false } }), done: tToast("unmarked"), failed: tError("failed") });
    };
    const mark = t(mine ? "markTaken" : "markGiven");
    return (
        <View style={{ paddingHorizontal: 16, paddingVertical: 10, borderTopWidth: 1, borderColor: colors.rule }}>
            <View style={{ flexDirection: "row", alignItems: "baseline", justifyContent: "space-between", gap: 12 }}>
                <Text font={mine ? "strong" : "text"} style={{ flex: 1 }}>{label}</Text>
                <Text font={mine ? "strong" : "text"}>{mine ? "+" : "−"}{amount(round.amount)}</Text>
            </View>
            <Text size="small" tone="ink3">
                {[
                    date(round.due_on),
                    mine ? t("mine") : round.person !== null && person(round.person),
                    done !== null && t(mine ? "taken" : "given"),
                    round.recorded_in !== null && t(round.recorded_in === "account" ? "inAccount" : "inPortfolio"),
                ].filter(Boolean).join(" · ")}
            </Text>
            <View style={{ flexDirection: "row", columnGap: 20 }}>
                {done === null ? (
                    <LinkButton label={mark} spoken={`${mark}: ${label}`} onPress={() => router.push({ pathname: "/gun-isaret", params })} />
                ) : (
                    <LinkButton label={t("undo")} spoken={`${t("undo")}: ${label}`} onPress={undo} />
                )}
                <LinkButton label={t("edit")} spoken={`${t("edit")}: ${label}`} onPress={() => router.push({ pathname: "/gun-donem", params })} />
            </View>
        </View>
    );
}
