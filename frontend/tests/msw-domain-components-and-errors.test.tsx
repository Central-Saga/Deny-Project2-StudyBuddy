// @vitest-environment jsdom
import '@testing-library/jest-dom/vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { NextRequest } from 'next/server';
import AvatarImage from '@/components/ui/AvatarImage';
import ErrorBoundary from '@/components/ui/ErrorBoundary';
import ErrorFallbackView from '@/components/ui/ErrorFallbackView';
import FieldError from '@/components/ui/FieldError';
import { authHeaders, clearAuthSession } from '@/lib/auth';
import { parsePublicEnv } from '@/lib/env';
import { BACKEND_ORIGIN, normalizeImageSrc } from '@/lib/images';
import { createPageMetadata } from '@/lib/metadata';
import {
  resolvePostLoginDestination,
  sanitizeRedirectPath,
} from '@/lib/navigation';
import {
  buildBoundaryErrorLog,
  logBoundaryError,
} from '@/lib/observability/error-logger';
import {
  adminGroupsFilterFormSchema,
  adminUsersFilterFormSchema,
  buddySearchFormSchema,
  firstZodErrorMessage,
  groupFormSchema,
  materialFormSchema,
  profileEditorFormSchema,
  quizFormSchema,
  reportMaterialFormSchema,
  requestTutorFormSchema,
  reviewTutorFormSchema,
  studySessionFormSchema,
  tutorProfileFormSchema,
  tutorSearchFilterFormSchema,
  tutoringSessionFormSchema,
} from '@/lib/schemas';
import {
  SECURITY_HEADERS,
  buildContentSecurityPolicy,
  generateCspNonce,
} from '@/lib/security/csp';
import { isProtectedPathname, proxy } from '@/proxy';

function CrashableComponent({ shouldCrash }: { shouldCrash: boolean }) {
  if (shouldCrash) {
    throw new Error('Render gagal dengan Bearer secretToken123');
  }
  return <p>Konten berhasil dimuat</p>;
}

describe('Domain UI Components, Security, Proxy & Form Schemas', () => {
  afterEach(() => {
    cleanup();
    vi.restoreAllMocks();
  });

  it('catches rendering errors in ErrorBoundary, redacts secrets in logs, and recovers on reset', () => {
    const consoleSpy = vi.spyOn(console, 'error').mockImplementation(() => {});

    const { rerender } = render(
      <ErrorBoundary boundaryName="dashboard-widget">
        <CrashableComponent shouldCrash={true} />
      </ErrorBoundary>
    );

    expect(screen.getByRole('alert')).toBeInTheDocument();
    expect(screen.getByText('Bagian halaman gagal dimuat')).toBeInTheDocument();

    const redacted = buildBoundaryErrorLog(
      'test-boundary',
      new Error('Failed Bearer abc123.xyz studybuddy_auth_token=supersecret'),
      'digest-42'
    );
    expect(redacted.message).toContain('Bearer [REDACTED]');
    expect(redacted.message).toContain('studybuddy_auth_token=[REDACTED]');
    expect(redacted.digest).toBe('digest-42');

    const fallbackEntry = logBoundaryError('test-boundary', 'non-error-value');
    expect(fallbackEntry.message).toBe('Unexpected rendering error');
    expect(consoleSpy).toHaveBeenCalled();

    // Custom fallback path
    render(
      <ErrorBoundary
        boundaryName="custom-fallback"
        fallback={<div>Fallback Khusus</div>}
      >
        <CrashableComponent shouldCrash={true} />
      </ErrorBoundary>
    );
    expect(screen.getByText('Fallback Khusus')).toBeInTheDocument();

    // Clicking Coba Lagi resets ErrorBoundary state
    rerender(
      <ErrorBoundary boundaryName="dashboard-widget">
        <CrashableComponent shouldCrash={false} />
      </ErrorBoundary>
    );
    fireEvent.click(screen.getByRole('button', { name: /coba lagi/i }));
    expect(screen.getByText('Konten berhasil dimuat')).toBeInTheDocument();
  });

  it('renders ErrorFallbackView, FieldError, and AvatarImage with fallback on error', () => {
    const onReset = vi.fn();
    render(
      <ErrorFallbackView
        title="Gagal Memuat"
        description="Coba beberapa saat lagi."
        digest="ERR-500"
        onReset={onReset}
        homeHref="/dashboard"
        homeLabel="Ke Dashboard"
      />
    );

    expect(screen.getByText('Gagal Memuat')).toBeInTheDocument();
    expect(screen.getByText(/Kode referensi: ERR-500/i)).toBeInTheDocument();
    fireEvent.click(screen.getByRole('button', { name: /coba lagi/i }));
    expect(onReset).toHaveBeenCalledTimes(1);

    cleanup();
    const { rerender } = render(<FieldError field="email" message="Email wajib diisi." />);
    expect(screen.getByRole('alert')).toHaveTextContent('Email wajib diisi.');
    rerender(<FieldError field="email" />);
    expect(screen.queryByText('Email wajib diisi.')).not.toBeInTheDocument();

    render(
      <AvatarImage
        src={`${BACKEND_ORIGIN}/storage/avatars/budi.png`}
        alt="Avatar Budi"
        size={48}
        fallback={<span>BS</span>}
      />
    );
    const img = screen.getByAltText('Avatar Budi');
    expect(img).toBeInTheDocument();
    fireEvent.error(img);
    expect(screen.getByText('BS')).toBeInTheDocument();

    render(
      <AvatarImage
        src="/storage/avatars/siti.png"
        alt="Avatar Siti"
        fallback={<span>SR</span>}
      />
    );
    expect(screen.getByAltText('Avatar Siti')).toBeInTheDocument();
  });

  it('enforces proxy auth guards, security headers, CSP nonces, navigation sanitization, and env/metadata helpers', () => {
    expect(isProtectedPathname('/dashboard')).toBe(true);
    expect(isProtectedPathname('/dashboard/groups')).toBe(true);
    expect(isProtectedPathname('/admin')).toBe(true);
    expect(isProtectedPathname('/login')).toBe(false);

    // Unauthenticated request to /dashboard -> 307 redirect to /login?redirect=...
    const unauthReq = new NextRequest('http://127.0.0.1:3000/dashboard/groups?tab=mine');
    const unauthRes = proxy(unauthReq);
    expect(unauthRes.status).toBe(307);
    expect(unauthRes.headers.get('location')).toContain(
      '/login?redirect=%2Fdashboard%2Fgroups%3Ftab%3Dmine'
    );
    expect(unauthRes.headers.get('X-Frame-Options')).toBe('DENY');
    expect(unauthRes.headers.get('Content-Security-Policy')).toContain("frame-ancestors 'none'");

    // Authenticated request with session cookie -> passes through with CSP nonce
    const authReq = new NextRequest('http://127.0.0.1:3000/dashboard', {
      headers: { cookie: 'studybuddy_auth_token=valid-cookie-token' },
    });
    const authRes = proxy(authReq);
    expect(authRes.status).toBe(200);
    expect(authRes.headers.get('X-Content-Type-Options')).toBe('nosniff');

    // Public route passes through
    const publicRes = proxy(new NextRequest('http://127.0.0.1:3000/'));
    expect(publicRes.status).toBe(200);

    // CSP & security headers
    const nonce = generateCspNonce();
    expect(nonce.length).toBeGreaterThan(8);
    expect(buildContentSecurityPolicy(nonce)).toContain(`'nonce-${nonce}'`);
    expect(buildContentSecurityPolicy()).not.toContain('unsafe-inline');
    expect(SECURITY_HEADERS.length).toBe(5);

    // Navigation & redirect sanitization
    expect(sanitizeRedirectPath('/dashboard/materials', '/dashboard')).toBe('/dashboard/materials');
    expect(sanitizeRedirectPath('//evil.com', '/dashboard')).toBe('/dashboard');
    expect(sanitizeRedirectPath('/javascript:alert(1)', '/dashboard')).toBe('/dashboard');
    expect(sanitizeRedirectPath('https://evil.com', '/dashboard')).toBe('/dashboard');
    expect(sanitizeRedirectPath(null, '/dashboard')).toBe('/dashboard');
    expect(resolvePostLoginDestination('admin', '/admin/users')).toBe('/admin/users');
    expect(resolvePostLoginDestination('admin', '/dashboard')).toBe('/admin');
    expect(resolvePostLoginDestination('user', '/admin')).toBe('/dashboard');
    expect(resolvePostLoginDestination('user', '/dashboard/quizzes')).toBe('/dashboard/quizzes');

    // Auth, env, images, metadata utilities
    expect(authHeaders({ 'X-Test': '1' })).toEqual({ Accept: 'application/json', 'X-Test': '1' });
    clearAuthSession();
    expect(normalizeImageSrc(`${BACKEND_ORIGIN}/storage/a.png`)).toBe('/storage/a.png');
    expect(normalizeImageSrc('https://cdn.example.com/a.png')).toBe('https://cdn.example.com/a.png');

    const parsedValidEnv = parsePublicEnv({
      NEXT_PUBLIC_API_URL: 'https://api.studybuddy.test/api/v1',
      NEXT_PUBLIC_BACKEND_ORIGIN: 'https://api.studybuddy.test',
      NEXT_PUBLIC_SITE_URL: 'https://studybuddy.test',
    });
    expect(parsedValidEnv.NEXT_PUBLIC_API_URL).toBe('https://api.studybuddy.test/api/v1');

    const fallbackEnv = parsePublicEnv({
      NEXT_PUBLIC_API_URL: 'ftp://invalid',
      NEXT_PUBLIC_BACKEND_ORIGIN: 'not-a-url',
    });
    expect(fallbackEnv.NEXT_PUBLIC_API_URL).toBe('/api/v1');

    const privateMeta = createPageMetadata({
      title: 'Dashboard',
      description: 'Area belajar',
      path: '/dashboard',
      isPrivate: true,
    });
    expect(privateMeta.robots).toEqual({ index: false, follow: false });

    const publicMeta = createPageMetadata({
      title: 'Beranda',
      description: 'StudyBuddy',
      path: '/',
    });
    expect(publicMeta.robots).toBeUndefined();
  });

  it('validates all critical domain form schemas (valid and invalid branches)', () => {
    expect(adminUsersFilterFormSchema.safeParse({ search: 'budi', statusFilter: 'active' }).success).toBe(true);
    expect(adminGroupsFilterFormSchema.safeParse({ search: '', privacyFilter: 'public' }).success).toBe(true);

    const invalidBuddy = buddySearchFormSchema.safeParse({
      search: '',
      day: '1',
      startTime: '14:00',
      endTime: '12:00',
    });
    expect(invalidBuddy.success).toBe(false);
    if (!invalidBuddy.success) {
      expect(firstZodErrorMessage(invalidBuddy.error)).toContain('Jam selesai');
    }

    expect(
      groupFormSchema.safeParse({
        name: 'Grup Basis Data',
        subject_id: '1',
        max_members: 10,
      }).success
    ).toBe(true);

    expect(
      studySessionFormSchema.safeParse({
        title: 'Sesi Latihan SQL',
        date: '2026-12-20',
        time: '19:00',
        duration_minutes: 60,
        max_participants: 8,
        meeting_link: 'https://meet.google.com/abc-defg-hij',
      }).success
    ).toBe(true);
    expect(
      studySessionFormSchema.safeParse({
        title: 'Sesi',
        date: '2026-12-20',
        time: '19:00',
        duration_minutes: 60,
        max_participants: 8,
        meeting_link: 'not-a-url',
      }).success
    ).toBe(false);

    expect(
      materialFormSchema.safeParse({
        title: 'Slide Bab 1',
        subject: 'Basis Data',
        hasFile: false,
        isEditing: false,
      }).success
    ).toBe(false);
    expect(
      materialFormSchema.safeParse({
        title: 'Slide Bab 1',
        subject: 'Basis Data',
        hasFile: true,
        isEditing: false,
      }).success
    ).toBe(true);

    expect(
      reportMaterialFormSchema.safeParse({ reason: 'Materi melanggar hak cipta.' }).success
    ).toBe(true);
    expect(
      profileEditorFormSchema.safeParse({ name: 'Budi Santoso', email: 'budi@example.com' }).success
    ).toBe(true);
    expect(
      quizFormSchema.safeParse({
        title: 'Kuis 1',
        duration_minutes: 30,
        pass_score: 75,
        max_attempts: 2,
        questions_count: 5,
      }).success
    ).toBe(true);
    expect(
      requestTutorFormSchema.safeParse({
        subject_id: '1',
        topic: 'Normalisasi 3NF',
        scheduled_at: '2026-12-22T10:00',
        duration_minutes: 60,
      }).success
    ).toBe(true);
    expect(reviewTutorFormSchema.safeParse({ rating: 5, comment: 'Sangat jelas!' }).success).toBe(true);

    expect(
      tutoringSessionFormSchema.safeParse({
        scheduled_at: '2026-12-22T10:00',
        duration_minutes: 60,
        session_format: 'online',
        meeting_link: '',
      }).success
    ).toBe(false);
    expect(
      tutoringSessionFormSchema.safeParse({
        scheduled_at: '2026-12-22T10:00',
        duration_minutes: 60,
        session_format: 'online',
        meeting_link: 'https://zoom.us/j/123456',
      }).success
    ).toBe(true);

    expect(
      tutorProfileFormSchema.safeParse({
        hourly_rate: 50000,
        subject_ids: [1],
        format_online: false,
        format_offline: false,
        availability: [{ day_of_week: 1, start_time: '09:00', end_time: '11:00' }],
      }).success
    ).toBe(false);
    expect(
      tutorProfileFormSchema.safeParse({
        hourly_rate: 50000,
        subject_ids: [1],
        format_online: true,
        format_offline: false,
        availability: [{ day_of_week: 1, start_time: '09:00', end_time: '11:00' }],
      }).success
    ).toBe(true);

    expect(
      tutorSearchFilterFormSchema.safeParse({
        subjectFilter: '1',
        formatFilter: 'online',
        dayFilter: '1',
        timeFilter: '10:30',
      }).success
    ).toBe(true);
    expect(
      tutorSearchFilterFormSchema.safeParse({
        subjectFilter: '1',
        formatFilter: 'online',
        dayFilter: '1',
        timeFilter: 'invalid',
      }).success
    ).toBe(false);
  });
});
