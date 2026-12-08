import { ImageResponse } from "next/og";

export const dynamic = "force-static";

const SIZES = [192, 512] as const;

export function generateStaticParams() {
    return SIZES.map((size) => ({ size: String(size) }));
}

/**
 * Uygulama simgesi (ana ekran, paylaş menüsü). Derlemede üretilir; görüntü
 * dosyası depoya girmez. Maskelenebilir: içerik ortadaki güvenli alanda.
 */
export async function GET(_request: Request, { params }: { params: Promise<{ size: string }> }) {
    const size = Number((await params).size);
    if (!SIZES.includes(size as (typeof SIZES)[number])) {
        return new Response(null, { status: 404 });
    }
    return new ImageResponse(
        (
            <div
                style={{
                    width: "100%",
                    height: "100%",
                    display: "flex",
                    alignItems: "center",
                    justifyContent: "center",
                    background: "#1e3a2f",
                    color: "#f6f3ea",
                    fontSize: size * 0.36,
                    fontWeight: 700,
                    letterSpacing: -size * 0.01,
                }}
            >
                <div style={{ display: "flex", borderBottom: `${Math.round(size * 0.03)}px solid #c2410c`, paddingBottom: size * 0.02 }}>FM</div>
            </div>
        ),
        { width: size, height: size },
    );
}
