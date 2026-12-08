import { SERVICE_WORKER_SOURCE } from "@/pwa/serviceWorker";

export const dynamic = "force-static";

/**
 * Service worker betiği (ADR 0021). Sitenin kökünden sunulur ki kapsamı bütün
 * site olsun; tarayıcı her açılışta yenisini sorar (önbelleğe alınmaz).
 */
export function GET() {
    return new Response(SERVICE_WORKER_SOURCE, {
        headers: {
            "Content-Type": "text/javascript; charset=utf-8",
            "Cache-Control": "no-cache, no-store, must-revalidate",
            "X-Content-Type-Options": "nosniff",
        },
    });
}
