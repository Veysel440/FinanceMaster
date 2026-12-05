import type { Metadata } from "next";

export const metadata: Metadata = { title: "Gizlilik bildirimi" };

export default function PrivacyLayout({ children }: { children: React.ReactNode }) {
    return <main id="icerik">{children}</main>;
}
