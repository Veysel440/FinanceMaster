import { View } from "react-native";
import { useTranslations } from "use-intl";
import { Sheet, Text } from "./index";

/** "Nasıl hesaplanır?" bölümü. */
export function Method({ title, paragraphs, children }: { title?: string; paragraphs: string[]; /** Bağlantılar. */ children?: React.ReactNode }) {
    const t = useTranslations("plan.method");
    return (
        <Sheet title={title ?? t("title")}>
            <View style={{ padding: 16, gap: 10 }}>
                {paragraphs.map((text) => <Text key={text} tone="ink2" style={{ lineHeight: 23 }}>{text}</Text>)}
                {children}
            </View>
        </Sheet>
    );
}
