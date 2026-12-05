import type { Metadata } from "next";

// Adres çubuğunda sıfırlama belirteci bulunur: başka sitelere Referer ile sızmasın.
export const metadata: Metadata = { referrer: "no-referrer", robots: { index: false, follow: false } };

export default function ResetPasswordLayout({ children }: { children: React.ReactNode }) {
    return children;
}
