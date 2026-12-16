import { describe, expect, it } from "vitest";
import fs from "node:fs";
import path from "node:path";

const FRONTEND_ROOT = path.resolve(__dirname, "..");
const BUILTIN_ENV_VARS = new Set(["NODE_ENV", "CI", "NEXT_RUNTIME", "VITEST"]);

function collectFrontendProcessEnvVars(): string[] {
  const found = new Set<string>();
  const targets = [
    path.join(FRONTEND_ROOT, "app"),
    path.join(FRONTEND_ROOT, "components"),
    path.join(FRONTEND_ROOT, "lib"),
    path.join(FRONTEND_ROOT, "proxy.ts"),
    path.join(FRONTEND_ROOT, "next.config.ts"),
  ];

  const scan = (targetPath: string): void => {
    if (!fs.existsSync(targetPath)) {
      return;
    }

    const stat = fs.statSync(targetPath);
    if (stat.isDirectory()) {
      for (const entry of fs.readdirSync(targetPath)) {
        scan(path.join(targetPath, entry));
      }
      return;
    }

    if (!/\.(ts|tsx|js|mjs|cjs)$/.test(targetPath)) {
      return;
    }

    const content = fs.readFileSync(targetPath, "utf8");
    for (const match of content.matchAll(/process\.env\.([A-Z0-9_]+)/g)) {
      const key = match[1];
      if (key && !BUILTIN_ENV_VARS.has(key)) {
        found.add(key);
      }
    }
    for (const match of content.matchAll(/process\.env\[['"]([A-Z0-9_]+)['"]\]/g)) {
      const key = match[1];
      if (key && !BUILTIN_ENV_VARS.has(key)) {
        found.add(key);
      }
    }
  };

  for (const target of targets) {
    scan(target);
  }

  return [...found].sort();
}

function parseEnvFile(filePath: string): Record<string, string> {
  const raw = fs.readFileSync(filePath, "utf8");
  const result: Record<string, string> = {};

  for (const line of raw.split(/\r?\n/)) {
    const trimmed = line.trim();
    if (!trimmed || trimmed.startsWith("#")) {
      continue;
    }
    const match = trimmed.match(/^([A-Z0-9_]+)=(.*)$/);
    if (match && match[1]) {
      result[match[1]] = (match[2] ?? "").trim().replace(/^["']|["']$/g, "");
    }
  }

  return result;
}

describe("Issue #222 — Frontend environment templates & process.env parity", () => {
  it("documents 100% of frontend process.env application variables in frontend/.env.example", () => {
    const usedVars = collectFrontendProcessEnvVars();
    const envExamplePath = path.join(FRONTEND_ROOT, ".env.example");

    expect(fs.existsSync(envExamplePath)).toBe(true);
    expect(usedVars.length).toBeGreaterThanOrEqual(4);

    const documented = parseEnvFile(envExamplePath);
    const undocumented = usedVars.filter((key) => !(key in documented));

    expect(undocumented).toEqual([]);
    expect(documented).toHaveProperty("BACKEND_INTERNAL_URL");
    expect(documented).toHaveProperty("NEXT_PUBLIC_API_URL");
    expect(documented).toHaveProperty("NEXT_PUBLIC_BACKEND_ORIGIN");
    expect(documented).toHaveProperty("NEXT_PUBLIC_SITE_URL");
  });

  it("provides per-environment templates (development, staging, production) with HTTPS public origins in staging and production", () => {
    const usedVars = collectFrontendProcessEnvVars();
    const environments = ["development", "staging", "production"] as const;

    for (const envName of environments) {
      const templatePath = path.join(FRONTEND_ROOT, `.env.${envName}.example`);
      expect(fs.existsSync(templatePath)).toBe(true);

      const entries = parseEnvFile(templatePath);
      const missing = usedVars.filter((key) => !(key in entries));
      expect(missing).toEqual([]);

      if (envName === "staging" || envName === "production") {
        expect(entries.NEXT_PUBLIC_API_URL?.startsWith("https://")).toBe(true);
        expect(entries.NEXT_PUBLIC_BACKEND_ORIGIN?.startsWith("https://")).toBe(true);
        expect(entries.NEXT_PUBLIC_SITE_URL?.startsWith("https://")).toBe(true);
      }
    }
  });
});
