import { spawnSync } from "node:child_process";
import { readFileSync } from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { describe, expect, it } from "vitest";

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const frontendDir = path.resolve(__dirname, "..");

describe("TypeScript typecheck audit (Issue #109)", () => {
  it("app/layout.tsx defines explicit RootLayout props without relying on LayoutProps global", () => {
    const layoutPath = path.join(frontendDir, "app", "layout.tsx");
    const source = readFileSync(layoutPath, "utf8");

    expect(source).not.toMatch(/\bLayoutProps\b/);
    expect(source).toMatch(/Readonly<\{\s*children:\s*ReactNode;\s*\}>/);
  });

  it("tsc --noEmit exits with code 0 and zero TypeScript errors", () => {
    const tscBin = path.join(
      frontendDir,
      "node_modules",
      "typescript",
      "bin",
      "tsc"
    );

    const result = spawnSync(process.execPath, [tscBin, "--noEmit"], {
      cwd: frontendDir,
      encoding: "utf8",
    });

    expect(
      result.status,
      `Expected tsc --noEmit to exit with 0, got ${result.status}.\nSTDOUT:\n${result.stdout}\nSTDERR:\n${result.stderr}`
    ).toBe(0);
    expect(result.stdout.trim()).toBe("");
    expect(result.stderr.trim()).toBe("");
  }, 30_000);
});
