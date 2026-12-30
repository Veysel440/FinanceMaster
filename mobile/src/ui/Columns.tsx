import { type ComponentRef, useRef } from "react";
import { Pressable, ScrollView, View } from "react-native";
import { useColors } from "@/theme";
import { Text } from "./index";

type Column = {
    key: string;
    label: string;
    /** Ekran okuyucunun söylediği: ay ve tutarlar. */
    spoken: string;
    bars: { minor: number; color: string }[];
};

/** Sütunun sığabildiği en dar genişlik; daha çok sütun sıkışmaz, yana kayar. */
const NARROWEST = 24;

/** Aylık sütunlar. Sütuna dokununca o ay seçilir; tutarı grafiğin üstünde sayfa yazar. */
export function Columns({ columns, selected, onSelect }: { columns: Column[]; selected: string; onSelect: (key: string) => void }) {
    const colors = useColors();
    const scroll = useRef<ComponentRef<typeof ScrollView>>(null);
    // Seçili sütun görünür açılır: geçmiş grafiğinde bugün en sağdadır.
    const reveal = (width: number) => scroll.current?.scrollTo({ x: (columns.findIndex((c) => c.key === selected) / columns.length) * width - 120, animated: false });
    const largest = Math.max(...columns.flatMap((c) => c.bars.map((b) => b.minor)), 1);
    return (
        <ScrollView ref={scroll} horizontal onContentSizeChange={reveal} contentContainerStyle={{ flexGrow: 1 }}>
            <View style={{ flexGrow: 1, minWidth: columns.length * NARROWEST, flexDirection: "row", paddingHorizontal: 10, paddingBottom: 8 }}>
                {columns.map((column) => {
                    const active = column.key === selected;
                    return (
                        <Pressable
                            key={column.key}
                            accessibilityRole="button"
                            accessibilityLabel={column.spoken}
                            accessibilityState={{ selected: active }}
                            onPress={() => onSelect(column.key)}
                            style={{ flex: 1, borderRadius: 3, paddingTop: 6, paddingBottom: 4, backgroundColor: active ? colors.paper2 : "transparent" }}
                        >
                            <View style={{ height: 130, flexDirection: "row", alignItems: "flex-end", justifyContent: "center", gap: 2, borderBottomWidth: 1, borderColor: colors.ruleStrong }}>
                                {column.bars.map((bar, i) => (
                                    <View key={i} style={{ width: 8, height: bar.minor > 0 ? Math.max(2, (bar.minor * 128) / largest) : 0, borderTopLeftRadius: 2, borderTopRightRadius: 2, backgroundColor: bar.color }} />
                                ))}
                            </View>
                            <Text numberOfLines={1} tone={active ? "ink" : "ink3"} font={active ? "strong" : "text"} style={{ fontSize: 11, textAlign: "center", paddingTop: 4 }}>{column.label}</Text>
                        </Pressable>
                    );
                })}
            </View>
        </ScrollView>
    );
}

/** Grafik anahtarı: renk ve adı; kesik çizgi kesik gösterilir. */
export function Legend({ items }: { items: { color: string; label: string; dashed?: boolean }[] }) {
    return (
        <View accessible={false} style={{ flexDirection: "row", flexWrap: "wrap", gap: 16, paddingHorizontal: 16, paddingBottom: 12 }}>
            {items.map(({ color, label, dashed }) => (
                <View key={label} style={{ flexDirection: "row", alignItems: "center", gap: 6 }}>
                    {dashed ? <View style={{ width: 16, borderTopWidth: 2, borderStyle: "dashed", borderColor: color }} /> : <View style={{ width: 10, height: 10, borderRadius: 2, backgroundColor: color }} />}
                    <Text size="small" tone="ink2">{label}</Text>
                </View>
            ))}
        </View>
    );
}
