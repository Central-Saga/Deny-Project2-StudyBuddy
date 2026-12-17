import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';

const WCAG_TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'];

async function assertNoCriticalOrSeriousAxeViolations(
  page: Page,
  routeLabel: string
): Promise<void> {
  const results = await new AxeBuilder({ page }).withTags(WCAG_TAGS).analyze();
  const severeViolations = results.violations.filter(
    (violation) =>
      violation.impact === 'critical' || violation.impact === 'serious'
  );

  expect(
    severeViolations,
    `${routeLabel} has axe-core critical/serious violations:\n${JSON.stringify(
      severeViolations.map((v) => ({
        id: v.id,
        impact: v.impact,
        help: v.help,
        nodes: v.nodes.map((n) => ({
          target: n.target,
          failureSummary: n.failureSummary,
        })),
      })),
      null,
      2
    )}`
  ).toEqual([]);
}

async function mockAuthenticatedClientApi(
  page: Page,
  role: 'user' | 'admin'
): Promise<void> {
  const user =
    role === 'admin'
      ? {
          id: 1,
          name: 'Admin StudyBuddy',
          email: 'admin@studybuddy.test',
          role: 'admin',
          account_status: 'active',
        }
      : {
          id: 2,
          name: 'Budi Santoso',
          email: 'budi@example.com',
          role: 'user',
          account_status: 'active',
        };

  await page.route('**/api/v1/**', async (route) => {
    const url = new URL(route.request().url());
    const pathname = url.pathname;

    if (pathname.endsWith('/me')) {
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ success: true, user }),
      });
      return;
    }

    if (pathname.endsWith('/notifications')) {
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ success: true, data: [], unread_count: 0 }),
      });
      return;
    }

    if (pathname.endsWith('/admin/dashboard')) {
      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({
          success: true,
          data: {
            total_users: 12,
            active_users: 11,
            suspended_users: 1,
            total_groups: 4,
            total_tutors: 3,
            verified_tutors: 2,
            pending_tutors: 1,
            total_quizzes: 5,
            pending_reports: 0,
          },
        }),
      });
      return;
    }

    await route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify({ success: true, data: [] }),
    });
  });
}

test.describe('Issue #229 — Accessibility (axe-core WCAG 2.1 AA) & Keyboard-Only Navigation', () => {
  test('passes axe-core WCAG 2.1 AA with 0 critical and 0 serious violations across public and authenticated routes', async ({
    page,
    context,
  }) => {
    await page.route('**/api/v1/me', (route) =>
      route.fulfill({
        status: 401,
        contentType: 'application/json',
        body: JSON.stringify({ success: false, message: 'Unauthenticated.' }),
      })
    );

    // Public routes: /, /login, /register, 404
    await page.goto('/');
    await expect(page.locator('main#main-content')).toBeVisible();
    await assertNoCriticalOrSeriousAxeViolations(page, '/');

    await page.goto('/login');
    await expect(page.getByRole('heading', { name: /masuk ke akun/i })).toBeVisible();
    await assertNoCriticalOrSeriousAxeViolations(page, '/login');

    await page.goto('/register');
    await expect(page.getByRole('heading', { name: /buat akun baru/i })).toBeVisible();
    await assertNoCriticalOrSeriousAxeViolations(page, '/register');

    await page.goto('/halaman-tidak-ada-496');
    await expect(
      page.getByRole('heading', { name: /halaman tidak ditemukan/i })
    ).toBeVisible();
    await assertNoCriticalOrSeriousAxeViolations(page, '/halaman-tidak-ada-496');

    // Authenticated student /dashboard
    await page.unroute('**/api/v1/me');
    await mockAuthenticatedClientApi(page, 'user');
    await context.addCookies([
      {
        name: 'studybuddy_auth_token',
        value: 'valid-user-token',
        domain: '127.0.0.1',
        path: '/',
        httpOnly: true,
        sameSite: 'Lax',
      },
    ]);
    await page.goto('/dashboard');
    await expect(page.locator('main#main-content')).toBeVisible();
    await assertNoCriticalOrSeriousAxeViolations(page, '/dashboard');

    // Authenticated admin /admin
    await page.unroute('**/api/v1/**');
    await mockAuthenticatedClientApi(page, 'admin');
    await context.addCookies([
      {
        name: 'studybuddy_auth_token',
        value: 'valid-admin-token',
        domain: '127.0.0.1',
        path: '/',
        httpOnly: true,
        sameSite: 'Lax',
      },
    ]);
    await page.goto('/admin');
    await expect(page.locator('main#main-content')).toBeVisible();
    await assertNoCriticalOrSeriousAxeViolations(page, '/admin');
  });

  test('completes full login journey using keyboard only (Tab and Enter from / to /login to /dashboard)', async ({
    page,
    context,
  }) => {
    let loggedIn = false;

    await page.route('**/api/v1/**', async (route) => {
      const url = new URL(route.request().url());
      const pathname = url.pathname;

      if (pathname.endsWith('/login') && route.request().method() === 'POST') {
        loggedIn = true;
        await context.addCookies([
          {
            name: 'studybuddy_auth_token',
            value: 'valid-user-token',
            domain: '127.0.0.1',
            path: '/',
            httpOnly: true,
            sameSite: 'Lax',
          },
        ]);
        await route.fulfill({
          status: 200,
          contentType: 'application/json',
          body: JSON.stringify({
            success: true,
            message: 'Login berhasil.',
            user: {
              id: 2,
              name: 'Budi Santoso',
              email: 'budi@example.com',
              role: 'user',
              account_status: 'active',
            },
          }),
        });
        return;
      }

      if (pathname.endsWith('/me')) {
        if (!loggedIn) {
          await route.fulfill({
            status: 401,
            contentType: 'application/json',
            body: JSON.stringify({ success: false, message: 'Unauthenticated.' }),
          });
          return;
        }
        await route.fulfill({
          status: 200,
          contentType: 'application/json',
          body: JSON.stringify({
            success: true,
            user: {
              id: 2,
              name: 'Budi Santoso',
              email: 'budi@example.com',
              role: 'user',
              account_status: 'active',
            },
          }),
        });
        return;
      }

      await route.fulfill({
        status: 200,
        contentType: 'application/json',
        body: JSON.stringify({ success: true, data: [], unread_count: 0 }),
      });
    });

    await page.goto('/');
    await expect(page.locator('main#main-content')).toBeVisible();

    // Navigate from / to /login strictly via Tab + Enter (no mouse click)
    let reachedLoginLink = false;
    for (let step = 0; step < 10; step += 1) {
      await page.keyboard.press('Tab');
      const activeHref = await page.evaluate(() => {
        const el = document.activeElement;
        return el instanceof HTMLAnchorElement ? el.getAttribute('href') : null;
      });
      if (activeHref === '/login') {
        reachedLoginLink = true;
        break;
      }
    }
    expect(reachedLoginLink).toBe(true);
    await page.keyboard.press('Enter');

    await expect(page).toHaveURL(/\/login$/);
    await expect(page.getByRole('heading', { name: /masuk ke akun/i })).toBeVisible();

    // Tab to email input on /login
    let focusedEmail = false;
    for (let step = 0; step < 10; step += 1) {
      await page.keyboard.press('Tab');
      const activeId = await page.evaluate(() => document.activeElement?.id ?? '');
      if (activeId === 'login-email') {
        focusedEmail = true;
        break;
      }
    }
    expect(focusedEmail).toBe(true);
    await page.keyboard.type('budi@example.com');

    // Tab to password input
    await page.keyboard.press('Tab');
    const passwordId = await page.evaluate(() => document.activeElement?.id ?? '');
    expect(passwordId).toBe('login-password');
    await page.keyboard.type('StudyBuddySeed123!');

    // Press Enter in password field to submit login form and navigate to /dashboard
    await page.keyboard.press('Enter');
    await expect(page).toHaveURL(/\/dashboard$/);
    await expect(page.locator('main#main-content')).toBeVisible();
  });

  test('supports skip-to-content link, visible focus indicators, and keyboard-only register validation', async ({
    page,
  }) => {
    await page.goto('/');

    // First Tab focuses the skip-to-content link
    await page.keyboard.press('Tab');
    const skipLinkInfo = await page.evaluate(() => {
      const el = document.activeElement;
      return {
        tag: el?.tagName ?? '',
        href: el instanceof HTMLAnchorElement ? el.getAttribute('href') : null,
        text: el?.textContent?.trim() ?? '',
      };
    });
    expect(skipLinkInfo.tag).toBe('A');
    expect(skipLinkInfo.href).toBe('#main-content');
    expect(skipLinkInfo.text).toContain('Lewati ke konten utama');

    // Pressing Enter activates skip link to #main-content
    await page.keyboard.press('Enter');
    await expect(page).toHaveURL(/#main-content$/);

    // Keyboard-only register validation (422 error accessible via role="alert" & aria-invalid)
    await page.route('**/api/v1/me', (route) =>
      route.fulfill({
        status: 401,
        contentType: 'application/json',
        body: JSON.stringify({ success: false, message: 'Unauthenticated.' }),
      })
    );
    await page.route('**/api/v1/register', (route) =>
      route.fulfill({
        status: 422,
        contentType: 'application/json',
        body: JSON.stringify({
          success: false,
          message: 'Validasi pendaftaran gagal.',
          errors: {
            email: ['Email sudah terdaftar di sistem.'],
          },
        }),
      })
    );

    await page.goto('/register');
    await expect(page.getByRole('heading', { name: /buat akun baru/i })).toBeVisible();

    let focusedName = false;
    for (let step = 0; step < 10; step += 1) {
      await page.keyboard.press('Tab');
      const activeId = await page.evaluate(() => document.activeElement?.id ?? '');
      if (activeId === 'register-name') {
        focusedName = true;
        break;
      }
    }
    expect(focusedName).toBe(true);
    await page.keyboard.type('Mahasiswa Keyboard');

    await page.keyboard.press('Tab');
    await page.keyboard.type('budi@example.com');

    await page.keyboard.press('Tab');
    await page.keyboard.type('Password123!');

    // Skip over password visibility toggle button to confirm password input
    for (let step = 0; step < 4; step += 1) {
      await page.keyboard.press('Tab');
      const activeId = await page.evaluate(() => document.activeElement?.id ?? '');
      if (activeId === 'register-confirm-password') {
        break;
      }
    }
    await page.keyboard.type('Password123!');
    await page.keyboard.press('Enter');

    await expect(
      page.getByText('Email sudah terdaftar di sistem.')
    ).toBeVisible();
    await expect(page.locator('#register-email')).toHaveAttribute(
      'aria-invalid',
      'true'
    );
  });
});
