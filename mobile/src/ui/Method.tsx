import { View } from "react-native";
import { useTranslations } from "use-intl";
import { Sheet, Text } from "./index";

/** "Nasıl hesaplanır?" bölümü. */
export function Method({ paragraphs }: { paragraphs: string[] }) {
    const t = useTranslations("plan.method");
    return (
        <Sheet title={t("title")}>
            <View style={{ padding: 16, gap: 10 }}>
                {paragraphs.map((text) => <Text key={text} tone="ink2" style={{ lineHeight: 23 }}>{text}</Text>)}
            </View>
        </Sheet>
    );
}
