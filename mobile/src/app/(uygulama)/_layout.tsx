import { Stack } from "expo-router";
import { PushBridge } from "@/push/PushBridge";
import { useColors } from "@/theme";

/** Formlar alttan açılır; geri kalan sayfalar üst üste biner. */
const FORMS = [
    "kayit", "hesap-duzenle", "transfer", "butce", "hedef-duzenle", "katki", "birikim", "kural", "fatura", "taksit",
    "kredi-duzenle", "kredi-odeme", "fazladan", "kisi-borcu-duzenle", "borc-odeme", "portfoy-kaydi", "varlik-duzenle", "varlik-degeri",
    "gun", "gun-isaret", "gun-donem", "vadeli-hesap", "vadeli-kapat", "maas-kaydi", "maas-bagla", "borsa-gunu", "takip-notu",
    "proje-duzenle", "proje-bagla", "senaryo-duzenle", "senaryo-degisiklik",
    "harcama-plani-ayar", "acil-fon-ayar", "kategori", "kategori-kurali", "abonelik", "butce-donemi", "butce-devir",
    "iade", "disa-aktar",
    "mutabakat-bakiye", "taksit-dene", "borctan-cikis", "kira-ekle", "kira-dene", "garanti", "arac", "kiralik-ev", "kira-toplami", "kira-gideri",
    "sifre", "iki-adim", "tercihler", "baslangic",
];

/** Oturum isteyen bütün ekranlar bu klasördedir: kök yerleşim oturum yokken klasörü tümden kapatır. */
export default function SignedIn() {
    const colors = useColors();
    return (
        <>
            <Stack screenOptions={{ headerShown: false, contentStyle: { backgroundColor: colors.paper } }}>
                <Stack.Screen name="(defter)" />
                {FORMS.map((name) => <Stack.Screen key={name} name={name} options={{ presentation: "modal" }} />)}
            </Stack>
            <PushBridge />
        </>
    );
}
