import path from "node:path";
import type { NextConfig } from "next";

const nextConfig: NextConfig = {
  // Depo kökünde ayrı bir package-lock.json olduğu için Next.js'e bu
  // klasörün kök olduğunu açıkça söylüyoruz.
  outputFileTracingRoot: path.join(__dirname),
  // `next dev` depoya yapay zeka ajanları için AGENTS.md/CLAUDE.md yazmasın.
  agentRules: false,
  experimental: {
    agentUpgrade: false,
    agentFeedback: false,
  },
};

export default nextConfig;
