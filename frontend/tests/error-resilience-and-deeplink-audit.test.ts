import { spawnSync } from "node:child_process";
import { existsSync, readFileSync } from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";
import React from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it } from "vitest";
import NotFound from "@/app/not-found";
import ErrorFallbackView from "@/components/ui/ErrorFallbackView";
import {
  resolvePostLoginDestination,
  sanitizeRedirectPath,
} from "@/lib/navigation";
import { buildBoundaryErrorLog } from "@/lib/observability/error-logger";

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const frontendDir = path.resolve(__dirname, "..");

describe("Issue #215 — Error Boundaries, Custom 404/500, & Deep Link Resilience Audit", () => {
  it("provides root, global, dashboard, and admin error boundaries plus custom not-found and shell guards", () => {
    const clientBoundaryFiles = [
      "app/error.tsx",
      "app/global-error.tsx",
      "app/dashboard/error.tsx",
      "app/admin/error.tsx",
      "components/ui/ErrorBoundary.tsx",
      "components/ui/ErrorFallbackView.tsx",
    ];

    for (const relPath of clientBoundaryFiles) {
      const fullPath = path.join(frontendDir, relPath);
      expect(existsSync(fullPath), `Missing ${relPath}`).toBe(true);
      const source = readFileSync(fullPath, "utf8");
      expect(source).toMatch(/^['"]use client['"];/m);
      expect(source).not.toMatch(/error\.stack/);
    }

    const notFoundPath = path.join(frontendDir, "app", "not-found.tsx");
    expect(existsSync(notFoundPath)).toBe(true);
    const notFoundSource = readFileSync(notFoundPath, "utf8");
    expect(notFoundSource).not.toContain("'use client'");
    expect(notFoundSource).toContain("Halaman Tidak Ditemukan");

    const dashboardShell = readFileSync(
      path.join(frontendDir, "app", "dashboard", "DashboardLayoutClient.tsx"),
      "utf8"
    );
    const adminShell = readFileSync(
      path.join(frontendDir, "app", "admin", "AdminLayoutClient.tsx"),
      "utf8"
    );
    expect(dashboardShell).toContain("<ErrorBoundary");
    expect(adminShell).toContain("<ErrorBoundary");
  });

  it("renders accessible non-empty ErrorFallbackView and NotFound markup and redacts secrets in error logs", () => {
    const errorMarkup = renderToStaticMarkup(
      React.createElement(ErrorFallbackView, {
        title: "Terjadi Kesalahan",
        description: "Silakan coba lagi.",
        digest: "ERR-496",
        onReset: () => undefined,
        homeHref: "/dashboard",
        homeLabel: "Kembali ke Dashboard",
      })
    );
    expect(errorMarkup).toContain('role="alert"');
    expect(errorMarkup).toContain("Coba Lagi");
    expect(errorMarkup).toContain("ERR-496");
    expect(errorMarkup).toContain('href="/dashboard"');

    const notFoundMarkup = renderToStaticMarkup(React.createElement(NotFound));
    expect(notFoundMarkup).toContain("Error 404");
    expect(notFoundMarkup).toContain("Halaman Tidak Ditemukan");
    expect(notFoundMarkup).toContain('href="/"');
    expect(notFoundMarkup).toContain('href="/dashboard"');
    expect(notFoundMarkup).toContain('href="/login"');

    const logEntry = buildBoundaryErrorLog(
      "dashboard-shell",
      new Error("Failed with Bearer secret123 and studybuddy_auth_token=tok999"),
      "DIGEST-1"
    );
    expect(logEntry.boundary).toBe("dashboard-shell");
    expect(logEntry.digest).toBe("DIGEST-1");
    expect(logEntry.message).not.toContain("secret123");
    expect(logEntry.message).not.toContain("tok999");
    expect(logEntry.message).toContain("[REDACTED]");
  });

  it("sanitizes post-login redirect paths and blocks open-redirect or cross-role targets", () => {
    expect(sanitizeRedirectPath("/dashboard/groups?tab=mine", "/dashboard")).toBe(
      "/dashboard/groups?tab=mine"
    );
    expect(sanitizeRedirectPath("https://evil.example/phish", "/dashboard")).toBe(
      "/dashboard"
    );
    expect(sanitizeRedirectPath("//evil.example/phish", "/dashboard")).toBe(
      "/dashboard"
    );
    expect(sanitizeRedirectPath("/\\evil.example", "/dashboard")).toBe("/dashboard");
    expect(sanitizeRedirectPath("javascript:alert(1)", "/dashboard")).toBe(
      "/dashboard"
    );

    expect(resolvePostLoginDestination("user", "/dashboard/materials")).toBe(
      "/dashboard/materials"
    );
    expect(resolvePostLoginDestination("user", "/admin/users")).toBe("/dashboard");
    expect(resolvePostLoginDestination("admin", "/admin/users?page=2")).toBe(
      "/admin/users?page=2"
    );
    expect(resolvePostLoginDestination("admin", "/dashboard/groups")).toBe("/admin");
  });

  it("verifies live deep link refresh (public 200, unauth 307->200, auth 200) and custom 404 via next start", () => {
    const buildIdPath = path.join(frontendDir, ".next", "BUILD_ID");
    const probeScript = path.join(
      frontendDir,
      "scripts",
      "probe-deeplink-and-errors.mjs"
    );
    expect(existsSync(probeScript)).toBe(true);

    if (!existsSync(buildIdPath)) {
      return;
    }

    const result = spawnSync(
      process.execPath,
      [probeScript, "--json", "--port=3217"],
      {
        cwd: frontendDir,
        encoding: "utf8",
      }
    );

    expect(
      result.status,
      `probe-deeplink-and-errors.mjs failed:\nSTDOUT:\n${result.stdout}\nSTDERR:\n${result.stderr}`
    ).toBe(0);

    const report = JSON.parse(result.stdout) as {
      publicRoutes: Record<string, { status: number; hasContent: boolean }>;
      unauthProtected: Record<
        string,
        { initialStatus: number; location: string | null; followedStatus: number }
      >;
      authDeepLinks: Record<string, { status: number; hasContent: boolean }>;
      notFound: { status: number; hasCustomMarkup: boolean };
    };

    for (const route of ["/", "/login", "/register"]) {
      expect(report.publicRoutes[route]?.status).toBe(200);
      expect(report.publicRoutes[route]?.hasContent).toBe(true);
    }

    for (const route of [
      "/dashboard",
      "/dashboard/groups",
      "/dashboard/materials",
      "/admin",
      "/admin/users",
    ]) {
      expect(report.unauthProtected[route]?.initialStatus).toBe(307);
      expect(report.unauthProtected[route]?.followedStatus).toBe(200);
      expect(report.authDeepLinks[route]?.status).toBe(200);
      expect(report.authDeepLinks[route]?.hasContent).toBe(true);
    }

    expect(report.notFound.status).toBe(404);
    expect(report.notFound.hasCustomMarkup).toBe(true);
  }, 45_000);
});
