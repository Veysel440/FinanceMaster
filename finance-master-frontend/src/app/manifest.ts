import type { MetadataRoute } from "next";
import { SHARE_ACTION } from "@/pwa/serviceWorker";

/**
 * Web uygulaması bildirimi. Ana ekrana eklenen uygulama Android'in paylaş
 * menüsünde görünür: banka SMS'i "Paylaş → Finance Master" ile /sms'e gelir
 * (ADR 0021). iPhone (Safari) paylaşım hedefini desteklemez; orada SMS
 * yapıştırılır.
 */
export default function manifest(): MetadataRoute.Manifest {
    return {
        name: "Finance Master",
        short_name: "Finance Master",
        description: "Kişisel finans defteri: gelir, gider, hesaplar, bütçeler ve hedefler.",
        lang: "tr",
        start_url: "/",
        scope: "/",
        display: "standalone",
        background_color: "#f6f3ea",
        theme_color: "#1e3a2f",
        icons: [
            { src: "/pwa-icon/192", sizes: "192x192", type: "image/png" },
            { src: "/pwa-icon/512", sizes: "512x512", type: "image/png" },
            { src: "/pwa-icon/512", sizes: "512x512", type: "image/png", purpose: "maskable" },
        ],
        share_target: {
            action: SHARE_ACTION,
            method: "POST",
            enctype: "multipart/form-data",
            params: { title: "title", text: "text" },
        },
    };
}
