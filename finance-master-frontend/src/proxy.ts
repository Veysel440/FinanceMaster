import { NextResponse, type NextRequest } from "next/server";
import { buildCsp, createNonce } from "@/security/csp";

/**
 * Her sayfa isteğine yeni bir CSP nonce'u verir. Next.js nonce'u istekteki
 * Content-Security-Policy başlığından okuyup kendi betiklerine ekler; kök
 * layout aynı değeri x-nonce'tan alıp tema betiğine verir.
 */
export function proxy(request: NextRequest) {
    const nonce = createNonce();
    const policy = buildCsp({
        nonce,
        dev: process.env.NODE_ENV === "development",
        apiOrigin: process.env.NEXT_PUBLIC_API_ORIGIN ?? "http://localhost:8000",
    });

    const requestHeaders = new Headers(request.headers);
    requestHeaders.set("x-nonce", nonce);
    requestHeaders.set("Content-Security-Policy", policy);

    const response = NextResponse.next({ request: { headers: requestHeaders } });
    response.headers.set("Content-Security-Policy", policy);
    return response;
}

export const config = {
    matcher: [
        {
            // Statik dosyalar ve önceden getirme (prefetch) istekleri belge
            // değildir; CSP gerekmez.
            source: "/((?!api|_next/static|_next/image|favicon.ico|robots.txt).*)",
            missing: [
                { type: "header", key: "next-router-prefetch" },
                { type: "header", key: "purpose", value: "prefetch" },
            ],
        },
    ],
};
