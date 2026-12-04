import type { Locale, Messages } from "./messages";

// useTranslations anahtarları Türkçe dosyalardan tip denetimine girer;
// olmayan bir anahtar derlemede hata verir.
declare module "next-intl" {
    interface AppConfig {
        Locale: Locale;
        Messages: Messages;
    }
}
