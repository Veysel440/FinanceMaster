import DateTimePicker, { DateTimePickerAndroid } from "@react-native-community/datetimepicker";
import { Platform, View } from "react-native";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { dayToDate, isoDate } from "@/utils/format";
import { FieldButton, Text } from "./index";

type Props = { label: string; value: string; onChange: (day: string) => void };

/** Telefonun kendi tarih seçicisi. Değer YYYY-MM-DD metnidir. */
export function DateField({ label, value, onChange }: Props) {
    const { date } = useFormat();
    const { locale } = usePreferences();
    const colors = useColors();

    if (Platform.OS === "android") {
        const pick = () => DateTimePickerAndroid.open({ value: dayToDate(value), mode: "date", onValueChange: (_, picked) => onChange(isoDate(picked)) });
        return <FieldButton label={label} value={date(value)} onPress={pick} />;
    }
    return (
        <View style={{ gap: 6, alignItems: "flex-start" }}>
            <Text size="small" tone="ink2" font="strong">{label}</Text>
            <DateTimePicker
                accessibilityLabel={label}
                value={dayToDate(value)}
                mode="date"
                display="compact"
                locale={locale}
                accentColor={colors.accent}
                onValueChange={(_, picked) => onChange(isoDate(picked))}
            />
        </View>
    );
}
