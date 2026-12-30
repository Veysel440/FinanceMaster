import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { INSTALLMENT_COUNTS, splitInstallments } from "@shared/utils/installments.ts";
import { fromMinor, parseMinor } from "@shared/utils/money.ts";
import { getData, request } from "@/api/client";
import type { CardOverview, CardsData, Category } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { Button, Field, LinkButton, Loaded, Notice, Select, Text } from "@/ui";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { isoDate } from "@/utils/format";

type Preset = { account?: string; amount?: string; count?: string };

/** Yeni taksitli alışveriş; "Almadan önce dene"den gelindiyse kart, tutar ve taksit sayısı dolu gelir. */
export default function InstallmentScreen() {
    const preset = useLocalSearchParams<Preset>();
    const t = useTranslations("cards.form");
    const form = useFormData(["installment"], async (signal) => {
        const [{ cards }, categories] = await Promise.all([getData<CardsData>("/cards", undefined, signal), getData<Category[]>("/categories", undefined, signal)]);
        return { cards, categories };
    });
    return (
        <FormScreen title={t("title")}>
            <Loaded query={form}>{(data) => <InstallmentForm {...data} preset={preset} />}</Loaded>
        </FormScreen>
    );
}

function InstallmentForm({ cards, categories, preset }: { cards: CardOverview[]; categories: Category[]; preset: Preset }) {
    const t = useTranslations("cards.form");
    const tCards = useTranslations("cards.empty");
    const tMobile = useTranslations("mobile");
    const { money } = useFormat();
    const { busy, error, setError, save } = useWrite();
    const today = isoDate(new Date());
    const [cardId, setCardId] = useState<number | null>((cards.find((c) => c.account_id === Number(preset.account)) ?? cards[0])?.account_id ?? null);
    const [categoryId, setCategoryId] = useState<number | null>(null);
    const [description, setDescription] = useState("");
    const [amount, setAmount] = useState(preset.amount ?? "");
    const [count, setCount] = useState(INSTALLMENT_COUNTS.find((n) => n === Number(preset.count)) ?? 6);
    const [day, setDay] = useState(today);
    // null: alışveriş yeni; alan gösterilmez.
    const [charged, setCharged] = useState<string | null>(null);

    const card = cards.find((c) => c.account_id === cardId);
    if (!card) return <Text tone="ink2">{tCards("hint")}</Text>;
    const total = parseMinor(normalizeAmountInput(amount));
    const parts = total !== null && total >= count ? splitInstallments(total, count) : null;
    const unit = (minor: number) => money(fromMinor(minor), card.currency);

    const submit = () => {
        if (amount.trim() === "") return setError(tMobile("form.amountRequired"));
        if (categoryId === null) return setError(tMobile("form.categoryRequired"));
        const body = {
            account_id: card.account_id,
            category_id: categoryId,
            amount: normalizeAmountInput(amount),
            installment_count: count,
            purchase_date: day,
            description: description.trim() || null,
            already_charged: charged?.trim() ? Number(charged) : null,
        };
        void save({ name: "save", send: (idempotencyKey) => request("POST", "/installment-plans", { body, idempotencyKey }), done: t("created"), failed: t("failed") });
    };

    return (
        <>
            {cards.length > 1 && <Select label={t("card")} options={cards.map((c) => ({ value: c.account_id, label: c.name, detail: c.currency }))} value={cardId} onChange={setCardId} />}
            <Field label={t("amount", { currency: card.currency })} value={amount} onChangeText={setAmount} placeholder="0,00" keyboardType="decimal-pad" autoFocus />
            <View style={{ gap: 6 }}>
                <Select label={t("count")} options={INSTALLMENT_COUNTS.map((n) => ({ value: n, label: String(n) }))} value={count} onChange={setCount} />
                <Text size="small" tone="ink2" accessibilityLiveRegion="polite">
                    {parts === null
                        ? t("previewEmpty")
                        : parts.first === parts.rest
                          ? t("previewEven", { count, amount: unit(parts.rest) })
                          : t("previewUneven", { first: unit(parts.first), rest: count - 1, amount: unit(parts.rest) })}
                </Text>
            </View>
            <Select label={t("category")} placeholder={t("chooseCategory")} options={categories.map((c) => ({ value: c.id, label: c.name }))} value={categoryId} onChange={setCategoryId} />
            <Field label={`${t("description")} ${t("optional")}`} value={description} onChangeText={setDescription} placeholder={t("descriptionPlaceholder")} maxLength={200} />
            <DateField label={t("date")} value={day} onChange={setDay} max={today} />
            {charged === null ? (
                <LinkButton label={t("olderPurchase")} onPress={() => setCharged("")} />
            ) : (
                <View style={{ gap: 6 }}>
                    <Field label={t("alreadyCharged")} value={charged} onChangeText={setCharged} placeholder="0" keyboardType="number-pad" maxLength={2} />
                    <Text size="small" tone="ink3">{t("alreadyChargedHint")}</Text>
                </View>
            )}
            {card.statement_day === null && <Text size="small" tone="ink3">{t("noCycleHint")}</Text>}
            {error !== null && <Notice>{error}</Notice>}
            <Button label={busy ? t("saving") : t("submit")} busy={busy !== null} onPress={submit} />
        </>
    );
}
