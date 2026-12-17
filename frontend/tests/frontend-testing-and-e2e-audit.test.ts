import { describe, expect, it } from 'vitest';
import fs from 'node:fs';
import path from 'node:path';

const FRONTEND_ROOT = path.resolve(__dirname, '..');
const REPO_ROOT = path.resolve(FRONTEND_ROOT, '..');

describe('Issue #228 — Frontend MSW, Code Coverage Thresholds & Playwright E2E Audit', () => {
  it('installs msw, @vitest/coverage-v8, Testing Library, jsdom, and @playwright/test in devDependencies only', () => {
    const fePkg = JSON.parse(
      fs.readFileSync(path.join(FRONTEND_ROOT, 'package.json'), 'utf8')
    ) as {
      dependencies?: Record<string, string>;
      devDependencies?: Record<string, string>;
      scripts?: Record<string, string>;
    };

    const requiredDevDeps = [
      'msw',
      '@vitest/coverage-v8',
      '@testing-library/react',
      '@testing-library/user-event',
      '@testing-library/jest-dom',
      'jsdom',
      '@playwright/test',
    ];

    for (const pkg of requiredDevDeps) {
      expect(fePkg.devDependencies?.[pkg], `Missing devDependency: ${pkg}`).toBeDefined();
      expect(fePkg.dependencies?.[pkg], `${pkg} must not be in runtime dependencies`).toBeUndefined();
    }

    expect(fePkg.scripts?.['test:coverage']).toContain('vitest');
    expect(fePkg.scripts?.['test:coverage']).toContain('--coverage');
    expect(fePkg.scripts?.['test:e2e']).toContain('playwright test');

    const rootPkg = JSON.parse(
      fs.readFileSync(path.join(REPO_ROOT, 'package.json'), 'utf8')
    ) as { scripts?: Record<string, string> };
    expect(rootPkg.scripts?.['test:coverage']).toContain('test:coverage');
    expect(rootPkg.scripts?.['test:e2e']).toContain('test:e2e');
  });

  it('provides MSW mock handlers/server, Playwright config + E2E specs, and enforces coverage + E2E in CI', () => {
    const handlersPath = path.join(FRONTEND_ROOT, 'tests', 'mocks', 'handlers.ts');
    const serverPath = path.join(FRONTEND_ROOT, 'tests', 'mocks', 'server.ts');
    const playwrightConfigPath = path.join(FRONTEND_ROOT, 'playwright.config.ts');
    const e2eDir = path.join(FRONTEND_ROOT, 'e2e');

    expect(fs.existsSync(handlersPath)).toBe(true);
    expect(fs.existsSync(serverPath)).toBe(true);
    expect(fs.existsSync(playwrightConfigPath)).toBe(true);
    expect(fs.existsSync(e2eDir)).toBe(true);

    const serverSource = fs.readFileSync(serverPath, 'utf8');
    expect(serverSource).toContain('setupServer');
    expect(serverSource).toContain('msw/node');

    const e2eSpecs = fs
      .readdirSync(e2eDir)
      .filter((file) => file.endsWith('.spec.ts') || file.endsWith('.spec.tsx'));
    expect(e2eSpecs.length).toBeGreaterThanOrEqual(1);

    const vitestConfig = fs.readFileSync(
      path.join(FRONTEND_ROOT, 'vitest.config.ts'),
      'utf8'
    );
    expect(vitestConfig).toContain('provider: "v8"');
    expect(vitestConfig).toContain('lines: 60');
    expect(vitestConfig).toContain('lines: 80');

    const ciWorkflow = fs.readFileSync(
      path.join(REPO_ROOT, '.github', 'workflows', 'ci.yml'),
      'utf8'
    );
    expect(ciWorkflow).toContain('test:coverage');
    expect(ciWorkflow).toContain('test:e2e');
    expect(ciWorkflow).toContain('playwright install');
  });
});
