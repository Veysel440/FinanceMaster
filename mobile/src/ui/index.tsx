import React, { useState } from "react";
import {
    ActivityIndicator,
    FlatList,
    Modal,
    Pressable,
    Switch,
    Text as NativeText,
    TextInput,
    View,
    type StyleProp,
    type TextInputProps,
    type TextProps,
    type TextStyle,
    type ViewStyle,
} from "react-native";
import { Check, ChevronDown, X } from "@/ui/icons";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import { useTranslations } from "use-intl";
import { minorOf } from "@shared/utils/money.ts";
import { errorMessage } from "@/api/client";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { FONTS, useColors } from "@/theme";

type Tone = "ink" | "ink2" | "ink3" | "danger" | "income" | "accent" | "warn";

const SIZES = { small: 13, body: 16, title: 19, heading: 25, page: 32, hero: 44 } as const;

export function Text({
    size = "body",
    tone = "ink",
    font = "text",
    style,
    ...props
}: TextProps & { size?: keyof typeof SIZES; tone?: Tone; font?: keyof typeof FONTS }) {
    const colors = useColors();
    return <NativeText {...props} style={[{ color: colors[tone], fontFamily: FONTS[font], fontSize: SIZES[size] }, style]} />;
}

export function Button({
    label,
    onPress,
    variant = "primary",
    disabled = false,
    busy = false,
    style,
}: {
    label: string;
    onPress: () => void;
    variant?: "primary" | "quiet" | "danger";
    disabled?: boolean;
    busy?: boolean;
    style?: StyleProp<ViewStyle>;
}) {
    const colors = useColors();
    const color = { primary: colors.accentInk, quiet: colors.ink, danger: colors.danger }[variant];
    return (
        <Pressable
            accessibilityRole="button"
            accessibilityState={{ disabled: disabled || busy, busy }}
            disabled={disabled || busy}
            onPress={onPress}
            style={({ pressed }) => [
                {
                    minHeight: 48,
                    paddingHorizontal: 18,
                    borderRadius: 4,
                    borderWidth: variant === "primary" ? 0 : 1,
                    borderColor: variant === "danger" ? colors.danger : colors.ruleStrong,
                    backgroundColor: variant === "primary" ? (pressed ? colors.accentHover : colors.accent) : pressed ? colors.paper2 : "transparent",
                    opacity: disabled || busy ? 0.6 : 1,
                    flexDirection: "row",
                    alignItems: "center",
                    justifyContent: "center",
                    gap: 8,
                },
                style,
            ]}
        >
            {busy && <ActivityIndicator size="small" color={color} />}
            <NativeText style={{ color, fontFamily: FONTS.strong, fontSize: 16, textAlign: "center", flexShrink: 1 }}>{label}</NativeText>
        </Pressable>
    );
}

/** Alt çizgisiz metin düğmesi yerine geçen bağlantı; dokunma alanı 44 puandır. */
export function LinkButton({ label, spoken, onPress, tone = "ink2", expanded }: { label: string; /** Ekran okuyucunun söylediği; listede hangi satır olduğu anlaşılsın. */ spoken?: string; onPress: () => void; tone?: Tone; /** Altındaki bölümü açıp kapatan düğmede. */ expanded?: boolean }) {
    return (
        <Pressable accessibilityRole="button" accessibilityLabel={spoken} accessibilityState={{ expanded }} onPress={onPress} hitSlop={6} style={{ minHeight: 44, justifyContent: "center" }}>
            <Text size="body" tone={tone} style={{ textDecorationLine: "underline" }}>{label}</Text>
        </Pressable>
    );
}

const useFieldStyle = (): TextStyle => {
    const colors = useColors();
    return {
        minHeight: 48,
        borderWidth: 1,
        borderColor: colors.ruleStrong,
        borderRadius: 4,
        backgroundColor: colors.sheet,
        color: colors.ink,
        paddingHorizontal: 12,
        paddingVertical: 10,
        fontFamily: FONTS.text,
        fontSize: 16,
    };
};

export function Field({ label, hint, style, ...props }: TextInputProps & { label: string; hint?: string }) {
    const colors = useColors();
    const field = useFieldStyle();
    return (
        <View style={{ gap: 6 }}>
            <Text size="small" tone="ink2" font="strong">{label}</Text>
            <TextInput accessibilityLabel={label} accessibilityHint={hint} placeholderTextColor={colors.ink3} selectionColor={colors.accent} {...props} style={[field, style]} />
            {hint && <Text size="small" tone="ink3">{hint}</Text>}
        </View>
    );
}

/** Görünüşü alan, davranışı düğme olan satır (seçim ve tarih alanları). */
export function FieldButton({ label, value, placeholder, onPress, aside }: { label: string; value?: string; placeholder?: string; onPress: () => void; aside?: React.ReactNode }) {
    const colors = useColors();
    const field = useFieldStyle();
    return (
        <View style={{ gap: 6 }}>
            <Text size="small" tone="ink2" font="strong">{label}</Text>
            <View style={{ flexDirection: "row", alignItems: "center" }}>
                <Pressable
                    accessibilityRole="button"
                    accessibilityLabel={label}
                    accessibilityValue={{ text: value ?? placeholder }}
                    onPress={onPress}
                    style={[field, { flex: 1, flexDirection: "row", alignItems: "center", justifyContent: "space-between", gap: 8 }]}
                >
                    <Text tone={value ? "ink" : "ink3"} numberOfLines={1} style={{ flexShrink: 1 }}>{value ?? placeholder ?? "—"}</Text>
                    <ChevronDown size={18} color={colors.ink3} />
                </Pressable>
                {aside}
            </View>
        </View>
    );
}

/** İsteğe bağlı alanı boşaltır. */
export function ClearButton({ label, onPress }: { label: string; onPress: () => void }) {
    const colors = useColors();
    const t = useTranslations("mobile.form");
    return <IconButton label={t("clear", { field: label })} onPress={onPress}><X size={18} color={colors.ink3} /></IconButton>;
}

export type Option<T extends string | number = number> = { value: T; label: string; detail?: string };

export function Select<T extends string | number>({
    label,
    placeholder,
    options,
    value,
    onChange,
}: {
    label: string;
    placeholder?: string;
    options: Option<T>[];
    value: T | null;
    onChange: (value: T) => void;
}) {
    const [open, setOpen] = useState(false);
    const colors = useColors();
    const insets = useSafeAreaInsets();
    const t = useTranslations("common.nav");
    const close = () => setOpen(false);
    return (
        <>
            <FieldButton label={label} value={options.find((o) => o.value === value)?.label} placeholder={placeholder} onPress={() => setOpen(true)} />
            <Modal visible={open} transparent animationType="slide" onRequestClose={close} statusBarTranslucent navigationBarTranslucent>
                <Pressable accessible={false} onPress={close} style={{ flex: 1, backgroundColor: "rgba(0,0,0,0.45)" }} />
                <View accessibilityViewIsModal style={{ maxHeight: "75%", backgroundColor: colors.paper, paddingBottom: insets.bottom }}>
                    <View style={{ flexDirection: "row", alignItems: "center", justifyContent: "space-between", paddingLeft: 20, borderBottomWidth: 1, borderColor: colors.ink }}>
                        <Text size="title" font="serif" accessibilityRole="header">{label}</Text>
                        <IconButton label={t("close")} onPress={close}><X size={22} color={colors.ink} /></IconButton>
                    </View>
                    <FlatList
                        data={options}
                        keyExtractor={(o) => String(o.value)}
                        renderItem={({ item }) => (
                            <Pressable
                                accessibilityRole="radio"
                                accessibilityState={{ checked: item.value === value }}
                                onPress={() => {
                                    onChange(item.value);
                                    close();
                                }}
                                style={({ pressed }) => ({
                                    minHeight: 52,
                                    paddingHorizontal: 20,
                                    flexDirection: "row",
                                    alignItems: "center",
                                    justifyContent: "space-between",
                                    gap: 12,
                                    borderBottomWidth: 1,
                                    borderColor: colors.rule,
                                    backgroundColor: pressed ? colors.paper2 : "transparent",
                                })}
                            >
                                <Text font={item.value === value ? "strong" : "text"} style={{ flexShrink: 1 }}>{item.label}</Text>
                                {item.value === value ? <Check size={18} color={colors.accent} /> : item.detail ? <Text size="small" tone="ink3">{item.detail}</Text> : null}
                            </Pressable>
                        )}
                    />
                </View>
            </Modal>
        </>
    );
}

export function IconButton({ label, onPress, children }: { label: string; onPress: () => void; children: React.ReactNode }) {
    return (
        <Pressable accessibilityRole="button" accessibilityLabel={label} onPress={onPress} style={{ width: 48, height: 48, alignItems: "center", justifyContent: "center" }}>
            {children}
        </Pressable>
    );
}

/** İki ile dört seçenekli anahtar (gider/gelir, dil, dönem). */
export function Segments<T extends string>({ label, options, value, onChange }: { label: string; options: { value: T; label: string }[]; value: T; onChange: (value: T) => void }) {
    const colors = useColors();
    return (
        <View accessibilityRole="radiogroup" accessibilityLabel={label} style={{ flexDirection: "row", borderWidth: 1, borderColor: colors.ruleStrong, borderRadius: 4, padding: 2 }}>
            {options.map((o) => {
                const active = o.value === value;
                return (
                    <Pressable
                        key={o.value}
                        accessibilityRole="radio"
                        accessibilityState={{ checked: active }}
                        onPress={() => onChange(o.value)}
                        // Dört seçenek eşit genişlikte sığmaz: her biri metni kadar yer alır.
                        style={{ flexGrow: 1, flexBasis: options.length > 3 ? "auto" : 0, paddingHorizontal: 4, minHeight: 44, borderRadius: 3, alignItems: "center", justifyContent: "center", backgroundColor: active ? colors.ink : "transparent" }}
                    >
                        <NativeText numberOfLines={1} style={{ color: active ? colors.paper : colors.ink2, fontFamily: active ? FONTS.strong : FONTS.text, fontSize: options.length > 3 ? 14 : 16 }}>{o.label}</NativeText>
                    </Pressable>
                );
            })}
        </View>
    );
}

/** Defter yaprağı: başlıklı bölüm. */
export function Sheet({ title, aside, children }: { title?: string; aside?: React.ReactNode; children: React.ReactNode }) {
    const colors = useColors();
    return (
        <View style={{ borderWidth: 1, borderColor: colors.rule, borderRadius: 4, backgroundColor: colors.sheet }}>
            {title && (
                <View style={{ flexDirection: "row", alignItems: "center", justifyContent: "space-between", gap: 12, paddingHorizontal: 16, paddingVertical: 8, minHeight: 48, borderBottomWidth: 1, borderColor: colors.rule }}>
                    <Text size="title" font="serif" accessibilityRole="header" style={{ flexShrink: 1 }}>{title}</Text>
                    {aside}
                </View>
            )}
            {children}
        </View>
    );
}

/** Etiket ve değer satırı. */
export function Line({ label, hint, last = false, children }: { label: string; hint?: string; last?: boolean; children: React.ReactNode }) {
    const colors = useColors();
    return (
        <View style={{ paddingHorizontal: 16, paddingVertical: 10, gap: 2, borderBottomWidth: last ? 0 : 1, borderColor: colors.rule }}>
            <View style={{ flexDirection: "row", justifyContent: "space-between", alignItems: "baseline", gap: 12 }}>
                <Text tone="ink2" style={{ flexShrink: 1 }}>{label}</Text>
                {children}
            </View>
            {hint && <Text size="small" tone="ink3">{hint}</Text>}
        </View>
    );
}

/** Dokununca sayfası açılan satır: solda ad ve ayrıntı, sağda tutar. */
export function LinkRow({ label, detail, below, onPress, children }: { label: string; detail?: string; /** Etiket ya da çubuk. */ below?: React.ReactNode; /** Yoksa satır yalnızca bilgi verir. */ onPress?: () => void; children?: React.ReactNode }) {
    const colors = useColors();
    return (
        <Pressable
            accessibilityRole={onPress ? "button" : undefined}
            disabled={!onPress}
            onPress={onPress}
            style={({ pressed }) => ({ minHeight: 56, paddingHorizontal: 16, paddingVertical: 10, gap: 4, justifyContent: "center", borderBottomWidth: 1, borderColor: colors.rule, backgroundColor: pressed ? colors.paper2 : "transparent" })}
        >
            <View style={{ flexDirection: "row", alignItems: "baseline", justifyContent: "space-between", gap: 12 }}>
                <Text numberOfLines={2} style={{ flex: 1 }}>{label}</Text>
                <View style={{ alignItems: "flex-end", flexShrink: 1 }}>{children}</View>
            </View>
            {detail && <Text size="small" tone="ink3">{detail}</Text>}
            {below}
        </Pressable>
    );
}

/** Onay kutusunun görüntüsü; dokunulan satır kendi `accessibilityState` değerini verir. */
export function CheckMark({ checked }: { checked: boolean }) {
    const colors = useColors();
    return (
        <View style={{ width: 24, height: 24, borderRadius: 3, borderWidth: 1, borderColor: checked ? colors.accent : colors.ruleStrong, backgroundColor: checked ? colors.accent : "transparent", alignItems: "center", justifyContent: "center" }}>
            {checked && <Check size={16} color={colors.accentInk} />}
        </View>
    );
}

/** Kısa durum etiketi ("Aşıldı", "Durduruldu"). */
export function Tag({ children, tone = "ink2" }: { children: string; tone?: Tone }) {
    const colors = useColors();
    return (
        <View style={{ alignSelf: "flex-start", borderWidth: 1, borderColor: tone === "ink2" ? colors.ruleStrong : colors[tone], borderRadius: 3, paddingHorizontal: 6, paddingVertical: 1 }}>
            <Text size="small" tone={tone} font="strong">{children}</Text>
        </View>
    );
}

/** Doluluk çubuğu. Gizlilik modunda çizilmez: oran da tutarı ele verir. */
export function Meter({ percent, label, text, color, elapsed }: { percent: number; label: string; text: string; color: string; /** Dönemin geçen kısmı (0–1), kesik çizgiyle. */ elapsed?: number }) {
    const colors = useColors();
    const { hidden } = usePreferences();
    if (hidden) return null;
    return (
        <View accessible accessibilityRole="progressbar" accessibilityLabel={label} accessibilityValue={{ text }} style={{ paddingVertical: 4 }}>
            <View style={{ height: 8, borderRadius: 2, backgroundColor: colors.paper2, overflow: "hidden" }}>
                <View style={{ height: 8, width: `${Math.min(Math.max(percent, 0), 100)}%`, backgroundColor: color }} />
            </View>
            {elapsed !== undefined && (
                <View style={{ position: "absolute", top: 0, bottom: 0, left: `${elapsed * 100}%`, justifyContent: "space-between" }}>
                    {[0, 1, 2].map((i) => <View key={i} style={{ width: 2, height: 4, backgroundColor: colors.accent }} />)}
                </View>
            )}
        </View>
    );
}

/** Aç/kapa satırı. */
export function Toggle({ label, hint, value, onChange }: { label: string; hint?: string; value: boolean; onChange: (value: boolean) => void }) {
    const colors = useColors();
    return (
        <View style={{ flexDirection: "row", alignItems: "center", justifyContent: "space-between", gap: 16 }}>
            <View style={{ flex: 1, gap: 2 }}>
                <Text>{label}</Text>
                {hint && <Text size="small" tone="ink3">{hint}</Text>}
            </View>
            <Switch accessibilityLabel={label} value={value} onValueChange={onChange} trackColor={{ true: colors.accent, false: colors.ruleStrong }} thumbColor={colors.sheet} />
        </View>
    );
}

/**
 * Tutar: gelir "+", gider "−" ile yazılır; renk yalnızca yardımcıdır. Eksi gider
 * geri alınan paradır (ADR 0071) ve "+" ile yazılır. Tür verilmezse işaret tutarındır.
 */
export function Amount({ value, currency, kind, style, ...props }: { value: string | number; currency: string; kind?: "income" | "expense" } & Omit<React.ComponentProps<typeof Text>, "children">) {
    const t = useTranslations("common.amount");
    const { money } = useFormat();
    const negative = minorOf(value) < 0;
    const refund = kind === "expense" && negative;
    const sign = kind === undefined ? (negative ? "−" : "") : kind === "income" || refund ? "+" : "−";
    const spoken = kind === undefined ? "" : refund ? t("refund") : t(kind);
    return (
        <Text
            tone={kind === "income" ? "income" : "ink"}
            {...props}
            accessibilityLabel={`${sign === "−" && kind === undefined ? "−" : ""}${money(value, currency)}${spoken}`}
            style={[{ fontVariant: ["tabular-nums", "lining-nums"], flexShrink: 0 }, style]}
        >
            {sign}{money(value, currency)}
        </Text>
    );
}

export function Notice({ children, tone = "danger" }: { children: React.ReactNode; tone?: "danger" | "accent" }) {
    const colors = useColors();
    return (
        <View
            accessibilityRole={tone === "danger" ? "alert" : undefined}
            accessibilityLiveRegion="polite"
            style={{ padding: 12, borderRadius: 4, borderWidth: 1, borderColor: tone === "danger" ? colors.danger : colors.accent, backgroundColor: tone === "danger" ? colors.dangerWash : colors.accentWash }}
        >
            <Text>{children}</Text>
        </View>
    );
}

export function Loading() {
    const colors = useColors();
    const t = useTranslations("common.state");
    return (
        <View accessible accessibilityRole="progressbar" accessibilityLabel={t("loading")} style={{ padding: 40, alignItems: "center" }}>
            <ActivityIndicator color={colors.accent} />
        </View>
    );
}

/** Veri alınamadı: 0 gösterilmez, hata söylenir. */
export function LoadFailed({ onRetry }: { onRetry: () => void }) {
    const t = useTranslations("common.state");
    return (
        <View style={{ gap: 12 }}>
            <Notice>{t("loadFailed")}</Notice>
            <Button variant="quiet" label={t("retry")} onPress={onRetry} />
        </View>
    );
}

type Query<T> = { data: T | undefined; isPending: boolean; isError: boolean; refetch: () => unknown };

/** Yükleniyor, alınamadı ya da veri. Yenileme başarısızsa eldeki veri kalır ama hata da söylenir: eski tutar güncel sanılmasın. */
export function Loaded<T>({ query, children }: { query: Query<T>; children: (data: T) => React.ReactNode }) {
    return (
        <>
            {query.isPending && <Loading />}
            {query.isError && <LoadFailed onRetry={() => void query.refetch()} />}
            {query.data !== undefined && children(query.data)}
        </>
    );
}

export function Empty({ title, hint }: { title: string; hint?: string }) {
    return (
        <View style={{ paddingVertical: 28, paddingHorizontal: 16, gap: 6 }}>
            <Text size="title" font="serif">{title}</Text>
            {hint && <Text tone="ink2">{hint}</Text>}
        </View>
    );
}

/** Hata iletisini seçili dilde üretir. */
export function useErrorText() {
    const t = useTranslations("mobile.error");
    return (error: unknown, fallback: string) => errorMessage(error, { fallback, network: t("network"), tooMany: t("tooMany") });
}
