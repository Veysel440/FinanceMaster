import { Field } from "./index";

/** Tarayıcı önizlemesinde yerel tarih seçici yoktur: YYYY-MM-DD yazılır. */
export function DateField({ label, value, onChange }: { label: string; value: string; onChange: (day: string) => void }) {
    return <Field label={label} value={value} onChangeText={onChange} />;
}
