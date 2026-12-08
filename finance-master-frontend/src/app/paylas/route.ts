import { NextResponse, type NextRequest } from "next/server";

/**
 * Paylaşım hedefi (ADR 0021). Normalde service worker bu isteği tarayıcıda
 * karşılar ve metin sunucuya hiç gelmez. Service worker henüz kurulmamışsa
 * istek buraya düşer: gövde okunmadan /sms'e yönlendirilir. Metin sunucuda
 * işlenmez, kaydedilmez; kullanıcı SMS'i yapıştırarak devam eder.
 */
export function POST(request: NextRequest) {
    return NextResponse.redirect(new URL("/sms", request.url), 303);
}
