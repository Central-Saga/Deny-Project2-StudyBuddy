import { describe, expect, it } from 'vitest';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, relative } from 'node:path';
import { NextRequest } from 'next/server';
import { isProtectedPathname, proxy } from '@/proxy';
import {
  adminUsersFilterFormSchema,
  groupFormSchema,
  loginFormSchema,
  quizFormSchema,
  registerFormSchema,
  requestTutorFormSchema,
  reviewTutorFormSchema,
  studySessionFormSchema,
  tutorProfileFormSchema,
} from '@/lib/schemas';

const FRONTEND_ROOT = process.cwd();

function collectTsxFiles(dir: string): string[] {
  const results: string[] = [];

  for (const entry of readdirSync(dir)) {
    const fullPath = join(dir, entry);
    const stat = statSync(fullPath);

    if (stat.isDirectory()) {
      results.push(...collectTsxFiles(fullPath));
    } else if (fullPath.endsWith('.tsx')) {
      results.push(fullPath);
    }
  }

  return results;
}

describe('Issue #205 — Server Auth Guard & 100% Form Zod Validation Audit', () => {
  it('enforces Zod schema validation on 100% of frontend forms (0 forms without schema)', () => {
    const dirs = [join(FRONTEND_ROOT, 'app'), join(FRONTEND_ROOT, 'components')];
    const formFiles: string[] = [];
    const missingSchemaFiles: string[] = [];

    for (const dir of dirs) {
      for (const filePath of collectTsxFiles(dir)) {
        const content = readFileSync(filePath, 'utf8');
        if (!/<form\b/.test(content)) {
          continue;
        }

        const relPath = relative(FRONTEND_ROOT, filePath).replaceAll('\\', '/');
        formFiles.push(relPath);

        const importsSchema =
          /from\s+['"]@\/lib\/schemas(?:\/forms)?['"]/.test(content) ||
          /from\s+['"]zod['"]/.test(content);
        const callsSafeParse = /\.safeParse\s*\(/.test(content);

        if (!importsSchema || !callsSafeParse) {
          missingSchemaFiles.push(relPath);
        }
      }
    }

    expect(formFiles.length).toBeGreaterThanOrEqual(17);
    expect(missingSchemaFiles).toEqual([]);
  });

  it('validates valid payloads and rejects illegal payloads across core form Zod schemas', () => {
    expect(
      adminUsersFilterFormSchema.safeParse({ search: 'alice', statusFilter: 'active' }).success
    ).toBe(true);
    expect(
      adminUsersFilterFormSchema.safeParse({ search: 'a'.repeat(300), statusFilter: 'active' }).success
    ).toBe(false);

    expect(reviewTutorFormSchema.safeParse({ rating: 5, comment: 'Sangat membantu' }).success).toBe(true);
    expect(reviewTutorFormSchema.safeParse({ rating: 0, comment: '' }).success).toBe(false);
    expect(reviewTutorFormSchema.safeParse({ rating: 6, comment: '' }).success).toBe(false);

    expect(
      requestTutorFormSchema.safeParse({
        subject_id: '1',
        topic: 'Normalisasi Basis Data',
        scheduled_at: '2026-12-20T10:00',
        duration_minutes: 60,
        notes: 'Fokus 3NF',
      }).success
    ).toBe(true);
    expect(
      requestTutorFormSchema.safeParse({
        subject_id: '1',
        topic: '',
        scheduled_at: '',
        duration_minutes: -30,
        notes: '',
      }).success
    ).toBe(false);

    expect(
      groupFormSchema.safeParse({ name: 'Grup Basis Data', subject_id: '2', max_members: 10 }).success
    ).toBe(true);
    expect(
      groupFormSchema.safeParse({ name: '', subject_id: '2', max_members: 0 }).success
    ).toBe(false);

    expect(
      studySessionFormSchema.safeParse({
        title: 'Sesi Laravel',
        date: '2026-12-20',
        time: '14:00',
        duration_minutes: 60,
        max_participants: 10,
        meeting_link: 'https://meet.google.com/abc-defg-hij',
      }).success
    ).toBe(true);
    expect(
      studySessionFormSchema.safeParse({
        title: 'Sesi Laravel',
        date: '2026-12-20',
        time: '14:00',
        duration_minutes: -10,
        max_participants: 1,
      }).success
    ).toBe(false);

    expect(
      quizFormSchema.safeParse({
        title: 'Kuis SQL',
        duration_minutes: 30,
        pass_score: 70,
        max_attempts: 3,
        questions_count: 2,
      }).success
    ).toBe(true);
    expect(
      quizFormSchema.safeParse({
        title: 'Kuis SQL',
        duration_minutes: 0,
        pass_score: -5,
        questions_count: 0,
      }).success
    ).toBe(false);

    expect(
      tutorProfileFormSchema.safeParse({
        bio: 'Tutor backend',
        hourly_rate: -10000,
        subject_ids: [1],
        format_online: true,
        format_offline: false,
        availability: [{ day_of_week: 1, start_time: '09:00', end_time: '11:00' }],
      }).success
    ).toBe(false);

    expect(loginFormSchema.safeParse({ email: 'not-an-email', password: '' }).success).toBe(false);
    expect(
      registerFormSchema.safeParse({
        name: 'Budi',
        email: 'budi@example.com',
        password: 'password123',
        password_confirmation: 'different123',
      }).success
    ).toBe(false);
  });

  it('redirects unauthenticated requests on /dashboard and /admin at server boundary instead of returning 200', () => {
    const protectedPaths = ['/dashboard', '/dashboard/groups', '/admin', '/admin/users'];

    for (const path of protectedPaths) {
      expect(isProtectedPathname(path)).toBe(true);

      const unauthRequest = new NextRequest(`http://localhost:3000${path}`);
      const unauthResponse = proxy(unauthRequest);

      expect(unauthResponse.status).toBe(307);
      expect(unauthResponse.headers.get('location')).toBe(
        `http://localhost:3000/login?redirect=${encodeURIComponent(path)}`
      );

      const authedRequest = new NextRequest(`http://localhost:3000${path}`, {
        headers: { cookie: 'studybuddy_auth_token=sample-session-token' },
      });
      const authedResponse = proxy(authedRequest);

      expect(authedResponse.status).toBe(200);
    }

    for (const publicPath of ['/', '/login', '/register']) {
      expect(isProtectedPathname(publicPath)).toBe(false);
      const publicResponse = proxy(new NextRequest(`http://localhost:3000${publicPath}`));
      expect(publicResponse.status).toBe(200);
    }

    const dashboardLayout = readFileSync(join(FRONTEND_ROOT, 'app', 'dashboard', 'layout.tsx'), 'utf8');
    const adminLayout = readFileSync(join(FRONTEND_ROOT, 'app', 'admin', 'layout.tsx'), 'utf8');

    expect(dashboardLayout).not.toContain("'use client'");
    expect(dashboardLayout).toContain("requireServerSession('user')");
    expect(adminLayout).not.toContain("'use client'");
    expect(adminLayout).toContain("requireServerSession('admin')");
  });
});
