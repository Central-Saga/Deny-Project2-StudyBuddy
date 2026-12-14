import type { NextConfig } from "next";
import { buildContentSecurityPolicy } from "./lib/security/csp";

const backendInternalUrl = (
  process.env.BACKEND_INTERNAL_URL || "http://backend:8000"
).replace(/\/$/, "");

// Origin backend yang dilihat browser (sama dengan APP_URL di backend).
const backendOrigin = new URL(
  process.env.NEXT_PUBLIC_BACKEND_ORIGIN || "http://localhost:8000"
);

const nextConfig: NextConfig = {
  poweredByHeader: false,
  experimental: {
    optimizePackageImports: ["lucide-react"],
  },
  images: {
    formats: ["image/avif", "image/webp"],
    // Avatar/foto dari storage backend; hanya path /storage yang diizinkan.
    remotePatterns: [
      {
        protocol: backendOrigin.protocol.replace(":", "") as "http" | "https",
        hostname: backendOrigin.hostname,
        port: backendOrigin.port,
        pathname: "/storage/**",
      },
    ],
    // Origin backend dipetakan ke path same-origin /storage (lihat lib/images.ts).
    localPatterns: [{ pathname: "/storage/**" }],
  },
  async headers() {
    return [
      {
        source: "/:path*",
        headers: [
          {
            key: "X-Content-Type-Options",
            value: "nosniff",
          },
          {
            key: "Strict-Transport-Security",
            value: "max-age=31536000; includeSubDomains",
          },
          {
            key: "X-Frame-Options",
            value: "DENY",
          },
          {
            key: "Referrer-Policy",
            value: "strict-origin-when-cross-origin",
          },
          {
            key: "Permissions-Policy",
            value:
              "camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()",
          },
          {
            key: "Content-Security-Policy",
            value: buildContentSecurityPolicy(),
          },
        ],
      },
    ];
  },
  async rewrites() {
    return [
      {
        source: "/api/:path*",
        destination: `${backendInternalUrl}/api/:path*`,
      },
      {
        source: "/storage/:path*",
        destination: `${backendInternalUrl}/storage/:path*`,
      },
    ];
  },
};

export default nextConfig;
