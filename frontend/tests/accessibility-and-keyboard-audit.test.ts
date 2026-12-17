import { describe, expect, it } from 'vitest';
import fs from 'node:fs';
import path from 'node:path';

const FRONTEND_ROOT = path.resolve(__dirname, '..');

describe('Issue #229 — Accessibility (axe-core WCAG 2.1 AA) & Keyboard Navigation Audit', () => {
  it('installs @axe-core/playwright in devDependencies only and configures lang="id", skip link, and :focus-visible', () => {
    const fePkg = JSON.parse(
      fs.readFileSync(path.join(FRONTEND_ROOT, 'package.json'), 'utf8')
    ) as {
      dependencies?: Record<string, string>;
      devDependencies?: Record<string, string>;
    };

    expect(fePkg.devDependencies?.['@axe-core/playwright']).toBeDefined();
    expect(fePkg.dependencies?.['@axe-core/playwright']).toBeUndefined();

    const layoutSource = fs.readFileSync(
      path.join(FRONTEND_ROOT, 'app', 'layout.tsx'),
      'utf8'
    );
    expect(layoutSource).toContain('lang="id"');
    expect(layoutSource).toContain('href="#main-content"');
    expect(layoutSource).toContain('sr-only');
    expect(layoutSource).toContain('focus:not-sr-only');

    const globalsCss = fs.readFileSync(
      path.join(FRONTEND_ROOT, 'app', 'globals.css'),
      'utf8'
    );
    expect(globalsCss).toContain(':focus-visible');
    expect(globalsCss).toContain('outline:');
  });

  it('includes Playwright E2E axe-core WCAG 2.1 AA and keyboard-only login journey tests', () => {
    const e2ePath = path.join(
      FRONTEND_ROOT,
      'e2e',
      'accessibility-and-keyboard.spec.ts'
    );
    expect(fs.existsSync(e2ePath)).toBe(true);

    const e2eSource = fs.readFileSync(e2ePath, 'utf8');
    expect(e2eSource).toContain('@axe-core/playwright');
    expect(e2eSource).toContain('AxeBuilder');
    expect(e2eSource).toContain('wcag21aa');
    expect(e2eSource).toContain("violation.impact === 'critical'");
    expect(e2eSource).toContain("violation.impact === 'serious'");
    expect(e2eSource).toContain("page.keyboard.press('Tab')");
    expect(e2eSource).toContain("page.keyboard.press('Enter')");
    expect(e2eSource).toContain('/dashboard');
  });
});
