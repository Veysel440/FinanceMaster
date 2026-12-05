import type { Metadata } from "next";

// Adres çubuğunda belirteç bulunur: başka sitelere Referer ile sızmasın.
export const metadata: Metadata = { referrer: "no-referrer", robots: { index: false, follow: false } };

export default function EmailVerifyLayout({ children }: { children: React.ReactNode }) {
    return children;
}
