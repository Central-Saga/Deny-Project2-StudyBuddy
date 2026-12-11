import { spawnSync } from "node:child_process";
import { existsSync, readdirSync, readFileSync, statSync } from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { describe, expect, it } from "vitest";

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const frontendDir = path.resolve(__dirname, "..");

function collectTsxFiles(dir: string): string[] {
  const results: string[] = [];
  if (!existsSync(dir)) {
    return results;
  }
  for (const entry of readdirSync(dir)) {
    const fullPath = path.join(dir, entry);
    const stat = statSync(fullPath);
    if (stat.isDirectory()) {
      results.push(...collectTsxFiles(fullPath));
    } else if (fullPath.endsWith(".tsx")) {
      results.push(fullPath);
    }
  }
  return results;
}

describe("Issue #212 — Frontend Performance, Initial Bundle Budget, & Anti-CLS Audit", () => {
  it("enables optimizePackageImports, AVIF/WebP image formats, security headers, and anti-CLS next/font config", () => {
    const nextConfig = readFileSync(path.join(frontendDir, "next.config.ts"), "utf8");
    expect(nextConfig).toContain("optimizePackageImports");
    expect(nextConfig).toContain("lucide-react");
    expect(nextConfig).toContain("image/avif");
    expect(nextConfig).toContain("image/webp");
    expect(nextConfig).toContain("Strict-Transport-Security");
    expect(nextConfig).toContain("X-Content-Type-Options");

    const layoutSource = readFileSync(path.join(frontendDir, "app", "layout.tsx"), "utf8");
    expect(layoutSource).toContain('from "next/font/google"');
    expect(layoutSource).toContain('display: "swap"');
    expect(layoutSource).toContain("adjustFontFallback: true");
    expect(layoutSource).not.toMatch(/<link[^>]+fonts\.googleapis\.com/i);

    const globalsCss = readFileSync(path.join(frontendDir, "app", "globals.css"), "utf8");
    expect(globalsCss).not.toMatch(/@import\s+url\(/i);
    expect(globalsCss).toContain("var(--font-geist-sans)");
  });

  it("enforces explicit dimensions on 100% of <img> and <Image> elements (0 unsized images)", () => {
    const files = [
      ...collectTsxFiles(path.join(frontendDir, "app")),
      ...collectTsxFiles(path.join(frontendDir, "components")),
    ];

    let totalImages = 0;
    const unsizedViolations: string[] = [];

    for (const filePath of files) {
      const content = readFileSync(filePath, "utf8");
      const relPath = path.relative(frontendDir, filePath).replaceAll("\\", "/");
      const tagRegex = /<(img|Image)\b[\s\S]*?\/>/g;

      for (const match of content.matchAll(tagRegex)) {
        totalImages += 1;
        const snippet = match[0];
        const hasWidth = /\bwidth\s*=/.test(snippet);
        const hasHeight = /\bheight\s*=/.test(snippet);
        const hasFillWithSizes = /\bfill\b/.test(snippet) && /\bsizes\s*=/.test(snippet);

        if (!(hasWidth && hasHeight) && !hasFillWithSizes) {
          unsizedViolations.push(`${relPath}: ${snippet.replace(/\s+/g, " ").slice(0, 100)}`);
        }
      }
    }

    expect(totalImages).toBeGreaterThanOrEqual(4);
    expect(unsizedViolations).toEqual([]);

    const homePage = readFileSync(path.join(frontendDir, "app", "page.tsx"), "utf8");
    expect(homePage).toContain("priority");
    expect(homePage).toContain('loading="lazy"');
  });

  it("code-splits auth forms and heavy dashboard modals via next/dynamic", () => {
    const dynamicConsumers = [
      "components/login/LoginClientLoader.tsx",
      "components/register/RegisterClientLoader.tsx",
      "components/groups/GroupsClient.tsx",
      "components/materials/MaterialsClient.tsx",
      "components/quizzes/QuizzesClient.tsx",
      "components/tutoring/TutoringClient.tsx",
    ];

    for (const relPath of dynamicConsumers) {
      const source = readFileSync(path.join(frontendDir, relPath), "utf8");
      expect(source, `${relPath} must use next/dynamic`).toContain("next/dynamic");
      expect(source, `${relPath} must call dynamic(...)`).toMatch(/\bdynamic\s*\(/);
    }
  });

  it("keeps initial JS bundle gzipped under 200 KB on /, /login, and /register and preserves 307 guards", () => {
    const buildIdPath = path.join(frontendDir, ".next", "BUILD_ID");
    const measureScript = path.join(frontendDir, "scripts", "measure-initial-bundle.mjs");
    expect(existsSync(measureScript)).toBe(true);

    if (!existsSync(buildIdPath)) {
      return;
    }

    const result = spawnSync(
      process.execPath,
      [measureScript, "--json", "--port=3215"],
      {
        cwd: frontendDir,
        encoding: "utf8",
      }
    );

    expect(
      result.status,
      `measure-initial-bundle.mjs failed:\nSTDOUT:\n${result.stdout}\nSTDERR:\n${result.stderr}`
    ).toBe(0);

    const report = JSON.parse(result.stdout) as {
      routes: Record<string, { status: number; totalGzipKB: number; chunkCount: number }>;
      protectedRedirects: Record<string, { status: number; location: string | null }>;
    };

    for (const route of ["/", "/login", "/register"]) {
      const entry = report.routes[route];
      expect(entry, `Missing route metrics for ${route}`).toBeDefined();
      expect(entry.status).toBe(200);
      expect(entry.chunkCount).toBeGreaterThan(0);
      expect(
        entry.totalGzipKB,
        `Initial JS gzip on ${route} was ${entry.totalGzipKB} KB (must be < 200 KB)`
      ).toBeLessThan(200);
    }

    expect(report.protectedRedirects["/dashboard"]?.status).toBe(307);
    expect(report.protectedRedirects["/admin"]?.status).toBe(307);
  }, 45_000);
});
