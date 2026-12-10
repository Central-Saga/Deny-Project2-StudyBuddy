import { existsSync, readFileSync } from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { describe, expect, it } from "vitest";
import { authHeaders } from "@/lib/auth";
import { parsePublicEnv } from "@/lib/env";
import { BACKEND_ORIGIN, normalizeImageSrc } from "@/lib/images";
import { createPageMetadata, SITE_NAME } from "@/lib/metadata";
import { getApiData, getApiPayload, isUserDto, parseUserDto } from "@/types/api";

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const frontendDir = path.resolve(__dirname, "..");
const repoRoot = path.resolve(frontendDir, "..");

describe("Test runner configuration and StudyBuddy core utilities (Issue #116)", () => {
  it("vitest is configured in frontend/package.json, vitest.config.ts, and root package.json", () => {
    const frontendPkg = JSON.parse(
      readFileSync(path.join(frontendDir, "package.json"), "utf8")
    ) as {
      scripts?: Record<string, string>;
      devDependencies?: Record<string, string>;
    };
    const rootPkg = JSON.parse(
      readFileSync(path.join(repoRoot, "package.json"), "utf8")
    ) as {
      scripts?: Record<string, string>;
    };

    expect(frontendPkg.devDependencies?.vitest).toBeTruthy();
    expect(frontendPkg.scripts?.test).toBe("vitest run");
    expect(rootPkg.scripts?.test).toContain("frontend");
    expect(existsSync(path.join(frontendDir, "vitest.config.ts"))).toBe(true);
  });

  it("parsePublicEnv falls back safely to defaults when environment variables are malformed", () => {
    const fallback = parsePublicEnv({
      NEXT_PUBLIC_API_URL: "invalid-relative-path",
      NEXT_PUBLIC_BACKEND_ORIGIN: "not-a-url",
      NEXT_PUBLIC_SITE_URL: "ftp://bad",
    });

    expect(fallback.NEXT_PUBLIC_API_URL).toBe("/api/v1");
    expect(fallback.NEXT_PUBLIC_BACKEND_ORIGIN).toBe("http://localhost:8000");
    expect(fallback.NEXT_PUBLIC_SITE_URL).toBe("http://localhost:3000");
  });

  it("normalizeImageSrc rewrites backend storage URLs to same-origin paths", () => {
    expect(normalizeImageSrc(`${BACKEND_ORIGIN}/storage/avatars/u1.png`)).toBe(
      "/storage/avatars/u1.png"
    );
    expect(normalizeImageSrc("https://cdn.example.com/photo.png")).toBe(
      "https://cdn.example.com/photo.png"
    );
  });

  it("createPageMetadata builds canonical OpenGraph metadata and private robots rules", () => {
    const meta = createPageMetadata({
      title: "Dashboard",
      description: "Ringkasan aktivitas belajar.",
      path: "/dashboard",
      isPrivate: true,
    });

    expect(meta.title).toBe("Dashboard");
    expect(meta.alternates?.canonical).toBe("/dashboard");
    expect(meta.openGraph?.siteName).toBe(SITE_NAME);
    expect(meta.robots).toEqual({ index: false, follow: false });
  });

  it("authHeaders and DTO parsers handle server-side execution and corrupted JSON safely", () => {
    const headers = authHeaders({ "X-Custom": "1" });
    expect(headers.Accept).toBe("application/json");
    expect(headers["X-Custom"]).toBe("1");

    const validJson = JSON.stringify({
      id: 9,
      name: "Budi",
      email: "budi@example.com",
      role: "user",
      account_status: "active",
    });
    const parsed = parseUserDto(validJson);
    expect(parsed?.id).toBe(9);
    expect(parseUserDto("{invalid-json")).toBeNull();
    expect(parseUserDto(JSON.stringify({ id: "bad" }))).toBeNull();

    const list = getApiPayload(
      { data: [{ id: 1, name: "A", email: "a@e.com", role: "user", account_status: "active" }, { id: "x" }] },
      isUserDto
    );
    expect(list).toHaveLength(1);
    expect(getApiData({ data: list[0] }, isUserDto)?.email).toBe("a@e.com");
  });
});
