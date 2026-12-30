import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { fromMinor } from "@shared/utils/money.ts";
import type { Category } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { X } from "@/ui/icons";
import { MAX_SPLITS, shareLeft, type Share } from "@/utils/entry";
import { Field, IconButton, LinkButton, Select, Text } from "./index";

type Props = { shares: Share[]; onChange: (shares: Share[]) => void; amount: string; currency: string; categories: Category[]; /** Kalanın yazıldığı ana kategori. */ main: number | null };

/** Kategorilere bölme (ADR 0038): yalnızca başka kategoriye ayrılan paylar yazılır, kalan ana kategoride durur. */
export function SplitFields({ shares, onChange, amount, currency, categories, main }: Props) {
    const t = useTranslations("split");
    const tForm = useTranslations("transactions.form");
    const colors = useColors();
    const { money } = useFormat();
    const [open, setOpen] = useState(shares.length > 0);
    const change = (index: number, part: Partial<Share>) => onChange(shares.map((s, i) => (i === index ? { ...s, ...part } : s)));
    const add = () => onChange([...shares, { category_id: null, amount: "" }]);
    const left = shareLeft(amount, shares);
    const name = categories.find((c) => c.id === main)?.name;

    return (
        <View style={{ gap: 12 }}>
            <LinkButton
                label={t("title")}
                expanded={open}
                onPress={() => {
                    if (!open && shares.length === 0) add();
                    setOpen(!open);
                }}
            />
            {open && (
                <>
                    <Text size="small" tone="ink3">{t("hint")}</Text>
                    {shares.map((share, i) => (
                        <View key={i} style={{ gap: 12, padding: 12, borderWidth: 1, borderColor: colors.rule, borderRadius: 4 }}>
                            <Select label={t("category", { n: i + 1 })} placeholder={tForm("categoryPlaceholder")} options={categories.filter((c) => c.id !== main).map((c) => ({ value: c.id, label: c.name }))} value={share.category_id} onChange={(category_id) => change(i, { category_id })} />
                            <View style={{ flexDirection: "row", alignItems: "flex-end" }}>
                                <View style={{ flex: 1 }}>
                                    <Field label={t("amount", { n: i + 1 })} value={share.amount} onChangeText={(text) => change(i, { amount: text })} placeholder={tForm("amountPlaceholder")} keyboardType="decimal-pad" />
                                </View>
                                <IconButton label={`${t("remove")}: ${i + 1}`} onPress={() => onChange(shares.filter((_, j) => j !== i))}><X size={18} color={colors.ink3} /></IconButton>
                            </View>
                        </View>
                    ))}
                    {shares.length < MAX_SPLITS && <LinkButton label={t("add")} onPress={add} />}
                    {left !== null && shares.length > 0 && (
                        <Text size="small" tone={left > 0 ? "ink2" : "danger"} accessibilityLiveRegion="polite">
                            {left > 0 ? name !== undefined && t("left", { category: name, amount: money(fromMinor(left), currency) }) : t("over")}
                        </Text>
                    )}
                </>
            )}
        </View>
    );
}
