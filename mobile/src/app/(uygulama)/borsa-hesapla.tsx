import { useMutation } from "@tanstack/react-query";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { request } from "@/api/client";
import type { StockMath } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { Button, Field, Line, Notice, Select, Sheet, Text, useErrorText } from "@/ui";
import { Page } from "@/ui/Page";
import { decimalInput } from "@/utils/assets";
import { CALCULATORS, percentOf } from "@/utils/stocks";

type Kind = StockMath["kind"];
type FieldName = { [K in Kind]: keyof (typeof CALCULATORS)[K] }[Kind];

const KINDS = Object.keys(CALCULATORS) as Kind[];

/** Borsa hesaplayıcıları (ADR 0097): yalnızca yazılan sayılarla hesaplar, hiçbir şey kaydetmez. */
export default function StockCalculators() {
    const t = useTranslations("stocks.calc");
    const [kind, setKind] = useState<Kind>("kaldirac");
    return (
        <Page back title={t("title")}>
            <Text tone="ink2">{t("note")}</Text>
            <Select label={t("choose")} options={KINDS.map((value) => ({ value, label: t(`${value}.title`) }))} value={kind} onChange={setKind} />
            {/* Anahtar: hesaplayıcı değişince alanlar ve eski sonuç kalmasın. */}
            <Calculator key={kind} kind={kind} />
        </Page>
    );
}

function Calculator({ kind }: { kind: Kind }) {
    const t = useTranslations("stocks.calc");
    const tError = useTranslations("mobile.error");
    const errorText = useErrorText();
    const { locale } = usePreferences();
    const [values, setValues] = useState<Partial<Record<FieldName, string>>>({});
    const fields = Object.entries(CALCULATORS[kind]) as [FieldName, readonly [string, boolean]][];
    const calc = useMutation({
        mutationFn: async () => {
            const numbers = Object.fromEntries(fields.map(([name]) => [name, decimalInput((values[name] ?? "").replace("%", ""), locale) || null]));
            return (await request<{ data: StockMath }>("POST", "/stocks/calc", { body: { kind, ...numbers } })).data;
        },
    });
    const change = (name: FieldName) => (text: string) => {
        setValues({ ...values, [name]: text });
        // Ekrandaki sonuç, yazılan sayılarınki olsun.
        calc.reset();
    };
    return (
        <>
            <Text tone="ink2">{t(`${kind}.text`)}</Text>
            {fields.map(([name, [, required]]) => (
                <Field key={name} label={required ? t(`fields.${name}`) : `${t(`fields.${name}`)} ${t("optional")}`} hint={t.has(`hints.${name}` as "hints.stop") ? t(`hints.${name}` as "hints.stop") : undefined} value={values[name] ?? ""} onChangeText={change(name)} keyboardType="decimal-pad" maxLength={20} autoComplete="off" />
            ))}
            {calc.isError && <Notice>{errorText(calc.error, tError("failed"))}</Notice>}
            <Button label={t("submit")} busy={calc.isPending} onPress={() => calc.mutate()} />
            {calc.data && (
                <View accessibilityLiveRegion="polite" style={{ gap: 12 }}>
                    <Result data={calc.data} />
                    <Text size="small" tone="ink3">{t(`${kind}.limits`)}</Text>
                </View>
            )}
        </>
    );
}

function Result({ data: { leverage, risk, ratios, split } }: { data: StockMath }) {
    const t = useTranslations("stocks.calc");
    const { locale } = usePreferences();
    const { money, signed, quantity, percent: plain } = useFormat();
    const tl = (amount: string) => money(amount, "TRY");
    const percent = (value: string, sign = false) => percentOf(value, locale, sign);
    if (leverage !== null) {
        const { call } = leverage;
        return (
            <>
                <Text style={{ lineHeight: 24 }}>{t("kaldirac.result", { total: tl(leverage.total), times: plain(leverage.times), drop: percent(leverage.wipeout_percent) })}</Text>
                {call !== null && <Text style={{ lineHeight: 24 }}>{call.drop_percent === null ? t("kaldirac.callNow") : t("kaldirac.call", { drop: percent(call.drop_percent), value: tl(call.value) })}</Text>}
                <Sheet title={t("kaldirac.caption")}>
                    {leverage.rows.map((row) => (
                        <Line key={row.change} label={`${t("kaldirac.change")} ${percent(row.change, true)}`} hint={`${t("kaldirac.left")}: ${signed(row.left, "TRY")}`}>
                            <Text font="strong" tone={row.percent.startsWith("-") ? "danger" : "income"}>{percent(row.percent, true)}</Text>
                        </Line>
                    ))}
                </Sheet>
                {leverage.debt && <Text size="small" tone="danger">{t("kaldirac.debt")}</Text>}
            </>
        );
    }
    if (risk !== null) {
        return (
            <>
                <Sheet>
                    <Line label={t("zarar-durdur.cost")}><Text font="strong">{tl(risk.cost)}</Text></Line>
                    <Line label={t("zarar-durdur.loss")} hint={percent(risk.loss_percent)} last={risk.gain === null}><Text font="strong" tone="danger">{tl(risk.loss)}</Text></Line>
                    {risk.gain !== null && <Line label={t("zarar-durdur.gain")} hint={percent(risk.gain_percent ?? "0", true)} last><Text font="strong" tone="income">{tl(risk.gain)}</Text></Line>}
                </Sheet>
                {risk.reward !== null && <Text tone="ink2">{t("zarar-durdur.reward", { reward: plain(risk.reward) })}</Text>}
            </>
        );
    }
    if (ratios !== null) {
        return (
            <Sheet>
                {ratios.pe !== null && <Line label={t("oranlar.pe")} hint={t("oranlar.peText")}><Text font="strong">{plain(ratios.pe)}</Text></Line>}
                {ratios.pb !== null && <Line label={t("oranlar.pb")} hint={t("oranlar.pbText")}><Text font="strong">{plain(ratios.pb)}</Text></Line>}
                {ratios.dividend_yield !== null && <Line label={t("oranlar.yield")} hint={t("oranlar.yieldText")} last><Text font="strong">{percent(ratios.dividend_yield)}</Text></Line>}
            </Sheet>
        );
    }
    if (split === null) return null;
    const parts = [Number(split.bonus_lots) > 0 && t("bedelli-bedelsiz.bonusLots", { lots: quantity(split.bonus_lots) }), Number(split.rights_lots) > 0 && t("bedelli-bedelsiz.rightsLots", { lots: quantity(split.rights_lots) })];
    return (
        <>
            <Sheet>
                <Line label={t("bedelli-bedelsiz.price")}><Text font="strong">{tl(split.price)}</Text></Line>
                <Line label={t("bedelli-bedelsiz.lots")} hint={parts.filter(Boolean).join(", ")}><Text font="strong">{quantity(split.lots)}</Text></Line>
                {Number(split.cost) > 0 && <Line label={t("bedelli-bedelsiz.cost")}><Text font="strong">{tl(split.cost)}</Text></Line>}
                <Line label={t("bedelli-bedelsiz.before")}><Text font="strong">{tl(split.before)}</Text></Line>
                <Line label={t("bedelli-bedelsiz.after")} last><Text font="strong">{tl(split.after)}</Text></Line>
            </Sheet>
            {Number(split.skipped_loss) > 0 && <Text size="small">{t("bedelli-bedelsiz.skipped", { loss: tl(split.skipped_loss) })}</Text>}
        </>
    );
}
