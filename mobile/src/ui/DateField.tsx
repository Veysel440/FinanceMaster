import DateTimePicker, { DateTimePickerAndroid } from "@react-native-community/datetimepicker";
import { Platform, View } from "react-native";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { dayToDate, isoDate } from "@/utils/format";
import { ClearButton, FieldButton, Text } from "./index";

export type DateFieldProps = {
    label: string;
    /** YYYY-MM-DD; boş bırakılabilen alanda null. */
    value: string | null;
    onChange: (day: string) => void;
    /** Verilirse alan boşaltılabilir. */
    onClear?: () => void;
    min?: string;
    max?: string;
};

/** Telefonun kendi tarih seçicisi. */
export function DateField({ label, value, onChange, onClear, min, max }: DateFieldProps) {
    const { date } = useFormat();
    const { locale } = usePreferences();
    const colors = useColors();
    const picker = {
        value: dayToDate(value ?? min ?? isoDate(new Date())),
        minimumDate: min === undefined ? undefined : dayToDate(min),
        maximumDate: max === undefined ? undefined : dayToDate(max),
    };
    const clear = value !== null && onClear && <ClearButton label={label} onPress={onClear} />;

    if (Platform.OS === "android") {
        const pick = () => DateTimePickerAndroid.open({ ...picker, mode: "date", onValueChange: (_, picked) => onChange(isoDate(picked)) });
        return <FieldButton label={label} value={value === null ? undefined : date(value)} onPress={pick} aside={clear} />;
    }
    // iOS seçicisi değersiz duramaz: boş alan önce düğmedir, dokununca bugünün tarihiyle açılır.
    if (value === null) return <FieldButton label={label} onPress={() => onChange(isoDate(picker.value))} />;
    // iOS seçicisi kutusunun sağına yaslanır, soldaki boşluğu dile göre değişir: sağ kenara konur, ad solda durur.
    return (
        <View style={{ flexDirection: "row", alignItems: "center", justifyContent: "space-between", gap: 12 }}>
            <Text size="small" tone="ink2" font="strong" style={{ flexShrink: 1 }}>{label}</Text>
            <View style={{ flexDirection: "row", alignItems: "center" }}>
                <DateTimePicker
                    {...picker}
                    accessibilityLabel={label}
                    mode="date"
                    display="compact"
                    locale={locale}
                    accentColor={colors.accent}
                    onValueChange={(_, picked) => onChange(isoDate(picked))}
                />
                {clear}
            </View>
        </View>
    );
}
