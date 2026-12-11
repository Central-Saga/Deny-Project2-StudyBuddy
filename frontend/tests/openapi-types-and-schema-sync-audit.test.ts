import { spawnSync } from 'node:child_process';
import { readdirSync, readFileSync } from 'node:fs';
import path from 'node:path';
import { describe, expect, it } from 'vitest';
import {
  groupFormSchema,
  quizFormSchema,
  reportMaterialFormSchema,
  requestTutorFormSchema,
  reviewTutorFormSchema,
  studySessionFormSchema,
} from '@/lib/schemas';

const FRONTEND_ROOT = process.cwd();
const OPENAPI_PATH = path.resolve(FRONTEND_ROOT, '..', 'docs', 'openapi.yaml');

interface OpenApiPropertyConstraint {
  minimum?: number;
  maximum?: number;
  minLength?: number;
  maxLength?: number;
}

interface ParsedOpenApiSpec {
  components: {
    schemas: Record<
      string,
      {
        properties?: Record<string, OpenApiPropertyConstraint>;
      }
    >;
  };
}

function loadOpenApiSpec(): ParsedOpenApiSpec {
  const result = spawnSync(
    process.execPath,
    [
      '-e',
      `const fs=require('fs'),yaml=require('js-yaml'); process.stdout.write(JSON.stringify(yaml.load(fs.readFileSync(${JSON.stringify(OPENAPI_PATH)},'utf8'))));`,
    ],
    {
      cwd: FRONTEND_ROOT,
      encoding: 'utf8',
    }
  );

  expect(result.status, `Failed to parse docs/openapi.yaml: ${result.stderr}`).toBe(0);

  return JSON.parse(result.stdout) as ParsedOpenApiSpec;
}

describe('Issue #211 — OpenAPI Contract, Typed API Layer, Zero Response Casts & Schema Sync Audit', () => {
  it('contains zero non-const as casts in API layer and response handlers', () => {
    const apiDir = path.join(FRONTEND_ROOT, 'lib', 'api');
    const apiFiles = readdirSync(apiDir)
      .filter((name) => name.endsWith('.ts'))
      .map((name) => path.join(apiDir, name));

    const checkedFiles = [
      ...apiFiles,
      path.join(FRONTEND_ROOT, 'hooks', 'tutoring', 'useTutoringState.ts'),
      path.join(FRONTEND_ROOT, 'hooks', 'find-buddy', 'useFindBuddy.ts'),
      path.join(FRONTEND_ROOT, 'hooks', 'materials', 'useMaterialMutations.ts'),
      path.join(FRONTEND_ROOT, 'components', 'admin-home', 'utils.ts'),
      path.join(FRONTEND_ROOT, 'components', 'admin-quizzes', 'AdminQuizzesClient.tsx'),
      path.join(FRONTEND_ROOT, 'components', 'calendar', 'utils.ts'),
      path.join(FRONTEND_ROOT, 'components', 'login', 'LoginClient.tsx'),
      path.join(FRONTEND_ROOT, 'components', 'register', 'utils.ts'),
      path.join(FRONTEND_ROOT, 'types', 'api.ts'),
    ];

    const violations: string[] = [];

    for (const filePath of checkedFiles) {
      const lines = readFileSync(filePath, 'utf8').split(/\r?\n/);
      lines.forEach((line, index) => {
        if (/^\s*import\b/.test(line)) {
          return;
        }
        if (/\bas\s+(?!const\b)[A-Za-z_{([]/.test(line)) {
          const rel = path.relative(FRONTEND_ROOT, filePath).replaceAll('\\', '/');
          violations.push(`${rel}:${index + 1}: ${line.trim()}`);
        }
      });
    }

    expect(checkedFiles.length).toBeGreaterThanOrEqual(14);
    expect(violations).toEqual([]);
  });

  it('ensures 100% of frontend/lib/api modules declare explicit TypeScript types', () => {
    const apiDir = path.join(FRONTEND_ROOT, 'lib', 'api');
    const apiFiles = readdirSync(apiDir).filter((name) => name.endsWith('.ts'));

    expect(apiFiles.length).toBeGreaterThanOrEqual(5);

    const untypedModules: string[] = [];

    for (const fileName of apiFiles) {
      if (fileName === 'index.ts') {
        continue;
      }

      const content = readFileSync(path.join(apiDir, fileName), 'utf8');
      const hasExplicitTypes =
        /\bexport\s+(?:interface|type)\s+\w+/.test(content) ||
        /\bexport\s+(?:async\s+)?function\s+\w+[^{]*:\s*[A-Za-z0-9_<>|[\]\s{}]+/.test(content);

      if (!hasExplicitTypes) {
        untypedModules.push(fileName);
      }
    }

    expect(untypedModules).toEqual([]);
  });

  it('keeps frontend/lib/api/openapi.generated.ts 100% in sync with docs/openapi.yaml (0 drift)', () => {
    const generatedPath = path.join(FRONTEND_ROOT, 'lib', 'api', 'openapi.generated.ts');
    const actual = readFileSync(generatedPath, 'utf8').replaceAll('\r\n', '\n');

    const result = spawnSync(
      process.execPath,
      [path.join(FRONTEND_ROOT, 'scripts', 'generate-openapi-types.mjs'), '--stdout'],
      {
        cwd: FRONTEND_ROOT,
        encoding: 'utf8',
      }
    );

    expect(result.status, `OpenAPI generator failed: ${result.stderr}`).toBe(0);
    const expected = result.stdout.replaceAll('\r\n', '\n');

    expect(actual).toBe(expected);
    expect(actual).toContain('export interface OpenApiSchemas');
    expect(actual).toContain('export interface OpenApiPaths');
  });

  it('keeps frontend Zod form schemas synchronized with docs/openapi.yaml validation bounds', () => {
    const spec = loadOpenApiSpec();
    const schemas = spec.components.schemas;

    const groupMax = schemas.StoreGroupRequest.properties?.max_members;
    expect(
      groupFormSchema.safeParse({ name: 'Grup Valid', subject_id: '1', max_members: groupMax?.minimum }).success
    ).toBe(true);
    expect(
      groupFormSchema.safeParse({ name: 'Grup Valid', subject_id: '1', max_members: (groupMax?.maximum ?? 100) + 1 })
        .success
    ).toBe(false);

    const sessionDur = schemas.StoreStudySessionRequest.properties?.duration_minutes;
    expect(
      studySessionFormSchema.safeParse({
        title: 'Sesi Valid',
        date: '2026-12-20',
        time: '10:00',
        duration_minutes: sessionDur?.maximum,
        max_participants: 10,
      }).success
    ).toBe(true);
    expect(
      studySessionFormSchema.safeParse({
        title: 'Sesi Valid',
        date: '2026-12-20',
        time: '10:00',
        duration_minutes: (sessionDur?.maximum ?? 480) + 1,
        max_participants: 10,
      }).success
    ).toBe(false);

    const quizDur = schemas.StoreQuizRequest.properties?.duration_minutes;
    expect(
      quizFormSchema.safeParse({
        title: 'Quiz Valid',
        duration_minutes: quizDur?.maximum,
        pass_score: 70,
        questions_count: 1,
      }).success
    ).toBe(true);
    expect(
      quizFormSchema.safeParse({
        title: 'Quiz Valid',
        duration_minutes: (quizDur?.maximum ?? 600) + 1,
        pass_score: 70,
        questions_count: 1,
      }).success
    ).toBe(false);

    const tutorDur = schemas.StoreTutoringRequest.properties?.duration_minutes;
    expect(
      requestTutorFormSchema.safeParse({
        subject_id: '1',
        topic: 'Topik Valid',
        scheduled_at: '2026-12-20T10:00',
        duration_minutes: tutorDur?.minimum,
      }).success
    ).toBe(true);
    expect(
      requestTutorFormSchema.safeParse({
        subject_id: '1',
        topic: 'Topik Valid',
        scheduled_at: '2026-12-20T10:00',
        duration_minutes: (tutorDur?.minimum ?? 30) - 1,
      }).success
    ).toBe(false);

    const ratingBounds = schemas.StoreTutoringReviewRequest.properties?.rating;
    expect(reviewTutorFormSchema.safeParse({ rating: ratingBounds?.maximum }).success).toBe(true);
    expect(reviewTutorFormSchema.safeParse({ rating: (ratingBounds?.maximum ?? 5) + 1 }).success).toBe(false);

    const reasonBounds = schemas.StoreMaterialReportRequest.properties?.reason;
    expect(reportMaterialFormSchema.safeParse({ reason: 'a'.repeat(reasonBounds?.minLength ?? 10) }).success).toBe(
      true
    );
    expect(
      reportMaterialFormSchema.safeParse({ reason: 'a'.repeat((reasonBounds?.minLength ?? 10) - 1) }).success
    ).toBe(false);
  });
});
