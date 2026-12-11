import { readdirSync, readFileSync, statSync } from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { afterEach, describe, expect, it } from "vitest";
import { apiFetch, apiFetchJson } from "@/lib/api-fetch";
import { studyGroupEnvelopeSchema } from "@/lib/schemas";
import nextConfig from "@/next.config";

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const frontendDir = path.resolve(__dirname, "..");
const originalFetch = globalThis.fetch;

function collectSourceFiles(dir: string): string[] {
  const results: string[] = [];
  if (!statSync(dir, { throwIfNoEntry: false })) {
    return results;
  }

  for (const entry of readdirSync(dir, { withFileTypes: true })) {
    const fullPath = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      results.push(...collectSourceFiles(fullPath));
    } else if (entry.isFile() && /\.(ts|tsx)$/.test(entry.name)) {
      results.push(fullPath);
    }
  }

  return results;
}

afterEach(() => {
  globalThis.fetch = originalFetch;
});

describe("HttpOnly cookie auth and security headers audit (Issue #203)", () => {
  it("static audit: 0 frontend production files store or read auth tokens in localStorage or sessionStorage", () => {
    const sourceRoots = ["app", "components", "hooks", "lib", "types"].map(
      (dir) => path.join(frontendDir, dir)
    );
    const allFiles = sourceRoots.flatMap(collectSourceFiles);

    const violations: string[] = [];

    for (const filePath of allFiles) {
      const relativePath = path
        .relative(frontendDir, filePath)
        .replace(/\\/g, "/");
      const content = readFileSync(filePath, "utf8");

      if (
        /\b(localStorage|sessionStorage)\b/.test(content) ||
        /access_token|meetspace_auth_token/.test(content)
      ) {
        violations.push(relativePath);
      }
    }

    expect(allFiles.length).toBeGreaterThan(20);
    expect(violations).toEqual([]);
  });

  it("apiFetch and apiFetchJson always send credentials: include without Authorization Bearer header", async () => {
    let capturedInit: RequestInit | undefined;

    globalThis.fetch = async (_input, init) => {
      capturedInit = init;
      return new Response(
        JSON.stringify({
          data: {
            id: 7,
            name: "Grup Cookie",
            max_members: 10,
          },
        }),
        {
          status: 200,
          headers: { "Content-Type": "application/json" },
        }
      );
    };

    const rawResponse = await apiFetch("http://localhost/api/v1/groups/7");
    expect(rawResponse.status).toBe(200);
    expect(capturedInit?.credentials).toBe("include");
    const rawHeaders = new Headers(capturedInit?.headers);
    expect(rawHeaders.get("Authorization")).toBeNull();

    const parsed = await apiFetchJson(
      "http://localhost/api/v1/groups/7",
      studyGroupEnvelopeSchema
    );
    expect(parsed.data.data.id).toBe(7);
    expect(capturedInit?.credentials).toBe("include");
  });

  it("next.config.ts defines HSTS and X-Content-Type-Options security headers", async () => {
    expect(typeof nextConfig.headers).toBe("function");

    const rules = await nextConfig.headers!();
    expect(rules.length).toBeGreaterThan(0);

    const allHeaders = rules.flatMap((rule) => rule.headers);
    const headerMap = new Map(
      allHeaders.map((header) => [header.key.toLowerCase(), header.value])
    );

    expect(headerMap.get("x-content-type-options")).toBe("nosniff");
    expect(headerMap.get("strict-transport-security")).toContain(
      "max-age=31536000"
    );
    expect(headerMap.get("x-frame-options")).toBe("DENY");
  });
});
