import { Pressable, View } from "react-native";
import { useColors } from "@/theme";
import { CheckMark, Text } from "./index";

type Item<T> = { value: T; label: string; detail?: string };

/** Birden çok seçilebilen satırlar (hesaplar, varlıklar, konular). */
export function Checklist<T extends string | number>({ label, hint, items, chosen, onChange }: { label?: string; hint?: string; items: Item<T>[]; chosen: T[]; onChange: (chosen: T[]) => void }) {
    const colors = useColors();
    return (
        <View style={{ gap: 6 }}>
            {label && <Text size="small" tone="ink2" font="strong">{label}</Text>}
            <View style={{ borderWidth: 1, borderColor: colors.ruleStrong, borderRadius: 4, backgroundColor: colors.sheet }}>
                {items.map(({ value, label: name, detail }, i) => {
                    const checked = chosen.includes(value);
                    return (
                        <Pressable
                            key={value}
                            accessibilityRole="checkbox"
                            accessibilityLabel={detail ? `${name}, ${detail}` : name}
                            accessibilityState={{ checked }}
                            onPress={() => onChange(checked ? chosen.filter((v) => v !== value) : [...chosen, value])}
                            style={({ pressed }) => ({ minHeight: 48, paddingHorizontal: 12, paddingVertical: 8, flexDirection: "row", alignItems: "center", gap: 12, borderTopWidth: i === 0 ? 0 : 1, borderColor: colors.rule, backgroundColor: pressed ? colors.paper2 : "transparent" })}
                        >
                            <CheckMark checked={checked} />
                            <Text style={{ flex: 1 }}>{name}</Text>
                            {detail && <Text size="small" tone="ink3" style={{ fontVariant: ["tabular-nums"] }}>{detail}</Text>}
                        </Pressable>
                    );
                })}
            </View>
            {hint && <Text size="small" tone="ink3">{hint}</Text>}
        </View>
    );
}
