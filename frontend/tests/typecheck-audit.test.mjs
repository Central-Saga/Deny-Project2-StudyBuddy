import assert from "node:assert/strict";
import { spawnSync } from "node:child_process";
import { readFileSync } from "node:fs";
import path from "node:path";
import test from "node:test";
import { fileURLToPath } from "node:url";

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const frontendDir = path.resolve(__dirname, "..");

test("app/layout.tsx defines explicit RootLayout props without relying on LayoutProps global", () => {
  const layoutPath = path.join(frontendDir, "app", "layout.tsx");
  const source = readFileSync(layoutPath, "utf8");

  assert.doesNotMatch(
    source,
    /\bLayoutProps\b/,
    "app/layout.tsx must not rely on the generated LayoutProps global type"
  );
  assert.match(
    source,
    /Readonly<\{\s*children:\s*ReactNode;\s*\}>/,
    "app/layout.tsx must explicitly type RootLayout props with Readonly<{ children: ReactNode }>"
  );
});

test("tsc --noEmit exits with code 0 and zero TypeScript errors", () => {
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

  assert.equal(
    result.status,
    0,
    `Expected tsc --noEmit to exit with 0, got ${result.status}.\nSTDOUT:\n${result.stdout}\nSTDERR:\n${result.stderr}`
  );
  assert.equal(result.stdout.trim(), "");
  assert.equal(result.stderr.trim(), "");
});
