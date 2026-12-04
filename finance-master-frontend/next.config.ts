import path from "node:path";
import type { NextConfig } from "next";

const nextConfig: NextConfig = {
  // Depo kökünde ayrı bir package-lock.json olduğu için Next.js'e bu
  // klasörün kök olduğunu açıkça söylüyoruz.
  outputFileTracingRoot: path.join(__dirname),
};

export default nextConfig;
