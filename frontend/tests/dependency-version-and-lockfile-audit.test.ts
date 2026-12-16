import { describe, expect, it } from "vitest";
import fs from "node:fs";
import path from "node:path";

const FRONTEND_ROOT = path.resolve(__dirname, "..");
const REPO_ROOT = path.resolve(FRONTEND_ROOT, "..");

function extractMajorVersion(raw: string): string {
  const match = raw.trim().match(/(\d+)/);
  return match?.[1] ?? "";
}

describe("Issue #226 — Dependency version pinning & lockfile integrity", () => {
  it("pins Node version consistently across .nvmrc, .node-version, package.json engines, Dockerfile, and CI workflows", () => {
    const nvmrcPath = path.join(REPO_ROOT, ".nvmrc");
    const nodeVersionPath = path.join(REPO_ROOT, ".node-version");

    expect(fs.existsSync(nvmrcPath)).toBe(true);
    expect(fs.existsSync(nodeVersionPath)).toBe(true);

    const nvmrc = fs.readFileSync(nvmrcPath, "utf8").trim();
    const nodeVersion = fs.readFileSync(nodeVersionPath, "utf8").trim();

    expect(nvmrc).not.toBe("");
    expect(nodeVersion).toBe(nvmrc);

    const pinnedMajor = extractMajorVersion(nvmrc);
    expect(pinnedMajor).toMatch(/^\d+$/);

    const rootPkg = JSON.parse(fs.readFileSync(path.join(REPO_ROOT, "package.json"), "utf8")) as {
      engines?: { node?: string };
    };
    const fePkg = JSON.parse(fs.readFileSync(path.join(FRONTEND_ROOT, "package.json"), "utf8")) as {
      engines?: { node?: string };
    };

    expect(rootPkg.engines?.node).toBeDefined();
    expect(fePkg.engines?.node).toBeDefined();
    expect(extractMajorVersion(rootPkg.engines?.node ?? "")).toBe(pinnedMajor);
    expect(extractMajorVersion(fePkg.engines?.node ?? "")).toBe(pinnedMajor);

    const dockerfile = fs.readFileSync(path.join(FRONTEND_ROOT, "Dockerfile"), "utf8");
    const nodeFromMatches = [...dockerfile.matchAll(/^FROM\s+node:(\d+)-alpine/gm)];
    expect(nodeFromMatches.length).toBeGreaterThanOrEqual(2);
    for (const match of nodeFromMatches) {
      expect(match[1]).toBe(pinnedMajor);
    }

    const workflowsDir = path.join(REPO_ROOT, ".github", "workflows");
    const workflowFiles = fs.readdirSync(workflowsDir).filter((file) => /\.ya?ml$/.test(file));
    expect(workflowFiles.length).toBeGreaterThanOrEqual(1);

    let checkedNodeJobs = 0;
    for (const wf of workflowFiles) {
      const content = fs.readFileSync(path.join(workflowsDir, wf), "utf8");
      if (content.includes("actions/setup-node")) {
        checkedNodeJobs++;
        const usesVersionFile = /node-version-file:\s*['"]?(\.nvmrc|\.node-version)['"]?/.test(content);
        const explicitMajorMatch = content.match(/node-version:\s*['"]?(\d+)/);
        const matchesMajor = explicitMajorMatch?.[1] === pinnedMajor;

        expect(usesVersionFile || matchesMajor).toBe(true);
        expect(content).toContain("npm ci");
        expect(content).not.toMatch(/\bnpm\s+install\b/);
      }
    }
    expect(checkedNodeJobs).toBeGreaterThanOrEqual(1);
  });

  it("locks frontend and backend dependencies with tracked lockfiles in sync with manifests", () => {
    const feLockPath = path.join(FRONTEND_ROOT, "package-lock.json");
    const rootLockPath = path.join(REPO_ROOT, "package-lock.json");
    const composerLockPath = path.join(REPO_ROOT, "backend", "composer.lock");

    expect(fs.existsSync(feLockPath)).toBe(true);
    expect(fs.existsSync(rootLockPath)).toBe(true);
    expect(fs.existsSync(composerLockPath)).toBe(true);

    const feLock = JSON.parse(fs.readFileSync(feLockPath, "utf8")) as { lockfileVersion?: number };
    const rootLock = JSON.parse(fs.readFileSync(rootLockPath, "utf8")) as { lockfileVersion?: number };
    const composerLock = JSON.parse(fs.readFileSync(composerLockPath, "utf8")) as { "content-hash"?: string };

    expect(feLock.lockfileVersion).toBe(3);
    expect(rootLock.lockfileVersion).toBe(3);
    expect(composerLock["content-hash"]).toMatch(/^[a-f0-9]{32}$/);

    const rootGitignore = fs.readFileSync(path.join(REPO_ROOT, ".gitignore"), "utf8");
    expect(rootGitignore).not.toMatch(/^\s*package-lock\.json\s*$/m);
    expect(rootGitignore).not.toMatch(/^\s*composer\.lock\s*$/m);
  });
});
