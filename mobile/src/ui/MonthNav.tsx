import { View } from "react-native";
import { useTranslations } from "use-intl";
import { shiftMonth } from "@shared/utils/calendar.ts";
import { useFormat } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { ChevronLeft, ChevronRight } from "@/ui/icons";
import { IconButton, Text } from "./index";

/** Ay seçici: değer "2026-12". */
export function MonthNav({ month, onChange }: { month: string; onChange: (month: string) => void }) {
    const t = useTranslations("calendar.nav");
    const colors = useColors();
    const { month: monthName } = useFormat();
    return (
        <View style={{ flexDirection: "row", alignItems: "center", justifyContent: "space-between", borderWidth: 1, borderColor: colors.ruleStrong, borderRadius: 4 }}>
            <IconButton label={t("previous")} onPress={() => onChange(shiftMonth(month, -1))}><ChevronLeft size={22} color={colors.ink} /></IconButton>
            <Text size="title" font="serif" accessibilityLiveRegion="polite">{monthName(month)}</Text>
            <IconButton label={t("next")} onPress={() => onChange(shiftMonth(month, 1))}><ChevronRight size={22} color={colors.ink} /></IconButton>
        </View>
    );
}
