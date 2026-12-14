import { spawn } from "node:child_process";
import { existsSync } from "node:fs";
import http from "node:http";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { describe, expect, it } from "vitest";
import {
  buildContentSecurityPolicy,
  generateCspNonce,
  SECURITY_HEADERS,
} from "@/lib/security/csp";
import nextConfig from "@/next.config";

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const frontendDir = path.resolve(__dirname, "..");

function fetchHeaders(
  port: number,
  urlPath: string,
  method: "HEAD" | "GET" = "GET"
): Promise<{ status: number; headers: http.IncomingHttpHeaders }> {
  return new Promise((resolve, reject) => {
    const req = http.request(
      { host: "127.0.0.1", port, path: urlPath, method },
      (res) => {
        res.resume();
        res.on("end", () => {
          resolve({ status: res.statusCode ?? 0, headers: res.headers });
        });
      }
    );
    req.on("error", reject);
    req.end();
  });
}

async function waitForServer(port: number): Promise<void> {
  for (let i = 0; i < 60; i += 1) {
    try {
      const res = await fetchHeaders(port, "/", "HEAD");
      if (res.status >= 200 && res.status < 500) {
        return;
      }
    } catch {
      // Waiting for Next.js server
    }
    await new Promise((r) => setTimeout(r, 250));
  }
  throw new Error(`Next.js server on port ${port} did not become ready.`);
}

describe("Issue #218 — Security Headers, Strict CSP (no unsafe-inline), & X-Powered-By Removal", () => {
  it("disables poweredByHeader and declares all 6 security headers in next.config.ts", async () => {
    expect(nextConfig.poweredByHeader).toBe(false);
    expect(typeof nextConfig.headers).toBe("function");

    const rules = await nextConfig.headers!();
    const headerMap = new Map(
      rules
        .flatMap((rule) => rule.headers)
        .map((h) => [h.key.toLowerCase(), h.value])
    );

    expect(headerMap.get("strict-transport-security")).toContain("max-age=31536000");
    expect(headerMap.get("x-content-type-options")).toBe("nosniff");
    expect(headerMap.get("x-frame-options")).toBe("DENY");
    expect(headerMap.get("referrer-policy")).toBe("strict-origin-when-cross-origin");
    expect(headerMap.get("permissions-policy")).toContain("camera=()");

    const csp = headerMap.get("content-security-policy") ?? "";
    expect(csp).toContain("frame-ancestors 'none'");
    expect(csp).toContain("object-src 'none'");
    expect(csp).not.toContain("'unsafe-inline'");
    expect(csp).not.toContain("'unsafe-eval'");
  });

  it("builds unique cryptographic nonces and strict CSP without unsafe-inline or unsafe-eval", () => {
    const nonceA = generateCspNonce();
    const nonceB = generateCspNonce();
    expect(nonceA.length).toBeGreaterThanOrEqual(16);
    expect(nonceA).not.toBe(nonceB);

    const csp = buildContentSecurityPolicy(nonceA);
    expect(csp).toContain(`'nonce-${nonceA}'`);
    expect(csp).toContain("frame-ancestors 'none'");
    expect(csp).toContain("object-src 'none'");
    expect(csp).not.toContain("'unsafe-inline'");
    expect(csp).not.toContain("'unsafe-eval'");
    expect(SECURITY_HEADERS.length).toBe(5);
  });

  it("serves all 6 security headers without X-Powered-By on live next start routes (/, /login, /register, /dashboard, /admin)", async () => {
    const buildIdPath = path.join(frontendDir, ".next", "BUILD_ID");
    if (!existsSync(buildIdPath)) {
      return;
    }

    const port = 3219;
    const nextBin = path.join(frontendDir, "node_modules", "next", "dist", "bin", "next");
    const server = spawn(process.execPath, [nextBin, "start", "-p", String(port)], {
      cwd: frontendDir,
      stdio: ["ignore", "pipe", "pipe"],
    });

    try {
      await waitForServer(port);

      for (const route of ["/", "/login", "/register", "/dashboard", "/admin"]) {
        const res = await fetchHeaders(port, route, "HEAD");
        if (route === "/dashboard" || route === "/admin") {
          expect(res.status).toBe(307);
        } else {
          expect(res.status).toBe(200);
        }

        expect(res.headers["strict-transport-security"]).toContain("max-age=31536000");
        expect(res.headers["x-content-type-options"]).toBe("nosniff");
        expect(res.headers["x-frame-options"]).toBe("DENY");
        expect(res.headers["referrer-policy"]).toBe("strict-origin-when-cross-origin");
        expect(res.headers["permissions-policy"]).toContain("camera=()");
        expect(res.headers["x-powered-by"]).toBeUndefined();

        const csp = String(res.headers["content-security-policy"] ?? "");
        expect(csp).toContain("frame-ancestors 'none'");
        expect(csp).not.toContain("'unsafe-inline'");
        expect(csp).not.toContain("'unsafe-eval'");
      }
    } finally {
      server.kill();
    }
  }, 45_000);
});
