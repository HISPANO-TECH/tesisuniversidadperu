import type { NextConfig } from "next";

const nextConfig: NextConfig = {
  // Sitio 100 % estático (los formularios abren WhatsApp): `pnpm build` genera out/ y Cloudflare
  // lo sirve (ver wrangler.jsonc). El redirect de /entrada vive en public/_redirects.
  output: "export",
  // Conserva las URLs del sitio original (WordPress usa barra final).
  trailingSlash: true,
  // Sin servidor no hay optimizador de imágenes: public/images ya está en WebP.
  images: { unoptimized: true },
  turbopack: {
    rules: {
      "*.css": {
        loaders: ["@tailwindcss/turbopack"],
        as: "*.css",
      },
    },
  },
};

export default nextConfig;
