import { View } from "react-native";
import { useTranslations } from "use-intl";
import type { Vehicle } from "@/api/types";
import type { FuelInput } from "@/utils/entry";
import { Field, Select, Text, Toggle } from "./index";

/** Gider formunun yakıt bölümü (ADR 0090): araç seçilince kilometre ve litre sorulur. */
export function FuelFields({ fuel, onChange, vehicles, projectHint }: { fuel: FuelInput; onChange: (fuel: FuelInput) => void; vehicles: Vehicle[]; /** Yeni gider: proje seçilmezse aracın projesine yazılır. */ projectHint: boolean }) {
    const t = useTranslations("vehicle.fuel");
    return (
        <View style={{ gap: 14 }}>
            <Select label={t("formTitle")} options={[{ value: 0, label: t("none") }, ...vehicles.map((v) => ({ value: v.id, label: v.name }))]} value={fuel.vehicle} onChange={(vehicle) => onChange({ ...fuel, vehicle })} />
            {fuel.vehicle !== 0 && (
                <>
                    <Field label={t("fields.fuel_km")} value={fuel.km} onChangeText={(km) => onChange({ ...fuel, km })} keyboardType="number-pad" maxLength={12} />
                    <Field label={t("fields.fuel_litres")} value={fuel.litres} onChangeText={(litres) => onChange({ ...fuel, litres })} keyboardType="decimal-pad" maxLength={12} />
                    <Toggle label={t("fields.fuel_full")} hint={t("fullHint")} value={fuel.full} onChange={(full) => onChange({ ...fuel, full })} />
                    {projectHint && <Text size="small" tone="ink3">{t("projectHint")}</Text>}
                </>
            )}
        </View>
    );
}
