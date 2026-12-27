import type { DateFieldProps } from "./DateField";
import { Field } from "./index";

/** Tarayıcı önizlemesinde yerel tarih seçici yoktur: YYYY-MM-DD yazılır. */
export function DateField({ label, value, onChange, onClear }: DateFieldProps) {
    return <Field label={label} value={value ?? ""} onChangeText={(text) => (text === "" && onClear ? onClear() : onChange(text))} />;
}
