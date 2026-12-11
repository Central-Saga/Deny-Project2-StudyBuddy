import { spawnSync } from 'node:child_process';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import path from 'node:path';
import { describe, expect, it } from 'vitest';

const FRONTEND_ROOT = process.cwd();

function collectSourceFiles(dir: string): string[] {
  const results: string[] = [];

  for (const entry of readdirSync(dir)) {
    const fullPath = path.join(dir, entry);
    const stat = statSync(fullPath);

    if (stat.isDirectory()) {
      results.push(...collectSourceFiles(fullPath));
    } else if (fullPath.endsWith('.ts') || fullPath.endsWith('.tsx')) {
      results.push(fullPath);
    }
  }

  return results;
}

describe('Issue #210 — ESLint Clean & Zero Explicit Any Audit', () => {
  it('contains zero explicit any usages or no-explicit-any suppressions across frontend source files', () => {
    const scanDirs = [
      path.join(FRONTEND_ROOT, 'app'),
      path.join(FRONTEND_ROOT, 'components'),
      path.join(FRONTEND_ROOT, 'hooks'),
      path.join(FRONTEND_ROOT, 'lib'),
      path.join(FRONTEND_ROOT, 'types'),
    ];

    const files = [
      ...scanDirs.flatMap((dir) => collectSourceFiles(dir)),
      path.join(FRONTEND_ROOT, 'proxy.ts'),
    ];

    const anyViolations: string[] = [];
    const pattern = /:\s*any\b|\bas\s+any\b|<any>|Array<any>|Record<[^,]+,\s*any>|eslint-disable[^\n]*no-explicit-any/;

    for (const filePath of files) {
      const content = readFileSync(filePath, 'utf8');
      if (pattern.test(content)) {
        anyViolations.push(path.relative(FRONTEND_ROOT, filePath).replaceAll('\\', '/'));
      }
    }

    expect(files.length).toBeGreaterThan(20);
    expect(anyViolations).toEqual([]);
  });

  it('passes eslint . with zero errors and zero warnings', () => {
    const eslintBin = path.join(FRONTEND_ROOT, 'node_modules', 'eslint', 'bin', 'eslint.js');

    const result = spawnSync(
      process.execPath,
      [eslintBin, '.', '--max-warnings=0', '--format', 'json'],
      {
        cwd: FRONTEND_ROOT,
        encoding: 'utf8',
      }
    );

    expect(
      result.status,
      `Expected eslint . --max-warnings=0 to exit 0, got ${result.status}.\nSTDERR:\n${result.stderr}`
    ).toBe(0);

    const parsed = JSON.parse(result.stdout || '[]') as Array<{
      errorCount: number;
      warningCount: number;
    }>;

    const totalErrors = parsed.reduce((sum, item) => sum + item.errorCount, 0);
    const totalWarnings = parsed.reduce((sum, item) => sum + item.warningCount, 0);

    expect(parsed.length).toBeGreaterThan(20);
    expect(totalErrors).toBe(0);
    expect(totalWarnings).toBe(0);
  }, 60_000);
});
