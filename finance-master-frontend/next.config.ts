import path from "node:path";
import type { NextConfig } from "next";

const nextConfig: NextConfig = {
  // Depo kökünde ayrı bir package-lock.json olduğu için Next.js'e bu
  // klasörün kök olduğunu açıkça söylüyoruz.
  outputFileTracingRoot: path.join(__dirname),
  // Docker imajı yalnızca çalışması gereken dosyaları taşır (node server.js).
  // Yerelde `next start` bu ayar olmadan çalışmaya devam eder.
  output: process.env.NEXT_OUTPUT === "standalone" ? "standalone" : undefined,
  // "X-Powered-By: Next.js" başlığı gönderilmez (yazılım bilgisi sızmasın).
  poweredByHeader: false,
  // `next dev` depoya yapay zeka ajanları için AGENTS.md/CLAUDE.md yazmasın.
  agentRules: false,
  // Tüm sayfalar için güvenlik başlıkları: başka sitede çerçeve içine alınamaz
  // (tıklama kaçırma), içerik türü tahmin edilmez, kamera/mikrofon/konum kapalı.
  async headers() {
    return [
      {
        source: "/:path*",
        headers: [
          { key: "X-Frame-Options", value: "DENY" },
          { key: "X-Content-Type-Options", value: "nosniff" },
          { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
          { key: "Permissions-Policy", value: "camera=(), microphone=(), geolocation=(), payment=()" },
        ],
      },
    ];
  },
  experimental: {
    agentUpgrade: false,
    agentFeedback: false,
  },
};

export default nextConfig;
