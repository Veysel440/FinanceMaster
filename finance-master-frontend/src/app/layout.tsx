import type { Metadata, Viewport } from "next";
import { Public_Sans, Source_Serif_4 } from "next/font/google";
import "@/styles/globals.css";
import Script from "next/script";
import { headers } from "next/headers";
import Providers from "./providers";

// Arayüz yazısı: sade, Türkçe karakterleri tam bir iş yazı tipi.
const ui = Public_Sans({ subsets: ["latin", "latin-ext"], variable: "--font-ui", display: "swap" });
// Defter yazısı: başlıklar ve büyük rakamlar.
const ledger = Source_Serif_4({ subsets: ["latin", "latin-ext"], variable: "--font-ledger", display: "swap" });

export const metadata: Metadata = {
    title: { default: "Finance Master", template: "%s · Finance Master" },
    description: "Kişisel finans defteri: gelir, gider, hesaplar, bütçeler ve hedefler.",
};

export const viewport: Viewport = {
    width: "device-width",
    initialScale: 1,
    viewportFit: "cover",
    themeColor: [
        { media: "(prefers-color-scheme: light)", color: "#1e3a2f" },
        { media: "(prefers-color-scheme: dark)", color: "#0b0d13" },
    ],
};

/**
 * Tema, ilk boyamadan önce uygulanır; koyu temada açık sayfanın bir an
 * parlaması (flash) olmaz. Seçim ThemeSwitch ile localStorage'a yazılır.
 */
const themeScript = `(function(){try{var t=localStorage.getItem("theme");var d=t==="dark"||(t!=="light"&&matchMedia("(prefers-color-scheme: dark)").matches);if(d)document.documentElement.classList.add("dark");var l=localStorage.getItem("locale");if(l==="en"||l==="tr")document.documentElement.lang=l;}catch(e){}})();`;

/**
 * Kök layout istek başlığını okur; bu yüzden her sayfa istek anında üretilir.
 * CSP nonce'u (proxy.ts) ancak böyle her yanıta yeni değerle yazılabilir.
 */
export default async function RootLayout({ children }: { children: React.ReactNode }) {
    const nonce = (await headers()).get("x-nonce") ?? undefined;

    return (
        <html lang="tr" className={`${ui.variable} ${ledger.variable}`} suppressHydrationWarning>
            <body className="min-h-screen bg-paper font-sans text-ink">
                <Script id="tema" strategy="beforeInteractive" nonce={nonce}>{themeScript}</Script>
                <Providers>{children}</Providers>
            </body>
        </html>
    );
}
