import { expect, test } from '@playwright/test';

test.describe('StudyBuddy Critical Frontend E2E Flows', () => {
  test('renders landing page without console/page errors and navigates to /login and /register', async ({
    page,
  }) => {
    const pageErrors: string[] = [];
    page.on('pageerror', (err) => pageErrors.push(err.message));

    await page.route('**/api/v1/me', (route) =>
      route.fulfill({
        status: 401,
        contentType: 'application/json',
        body: JSON.stringify({ success: false, message: 'Unauthenticated.' }),
      })
    );

    const response = await page.goto('/');
    expect(response?.status()).toBe(200);
    await expect(page.locator('main')).toBeVisible();

    await page.goto('/login');
    await expect(
      page.getByRole('heading', { name: /masuk ke akun/i })
    ).toBeVisible();

    await page.getByRole('link', { name: /daftar di sini/i }).click();
    await expect(page).toHaveURL(/\/register$/);
    await expect(
      page.getByRole('heading', { name: /buat akun baru/i })
    ).toBeVisible();

    expect(pageErrors).toEqual([]);
  });

  test('redirects unauthenticated /dashboard and /admin requests to /login with redirect query', async ({
    page,
  }) => {
    await page.route('**/api/v1/me', (route) =>
      route.fulfill({
        status: 401,
        contentType: 'application/json',
        body: JSON.stringify({ success: false, message: 'Unauthenticated.' }),
      })
    );

    await page.goto('/dashboard');
    await expect(page).toHaveURL(/\/login\?redirect=%2Fdashboard/);
    await expect(
      page.getByRole('heading', { name: /masuk ke akun/i })
    ).toBeVisible();

    await page.goto('/admin');
    await expect(page).toHaveURL(/\/login\?redirect=%2Fadmin/);
    await expect(
      page.getByRole('heading', { name: /masuk ke akun/i })
    ).toBeVisible();
  });

  test('handles login 422 validation errors, 401 auth errors, and successful 200 login flow', async ({
    page,
  }) => {
    let loginAttempt = 0;

    await page.route('**/api/v1/me', (route) =>
      route.fulfill({
        status: 401,
        contentType: 'application/json',
        body: JSON.stringify({ success: false, message: 'Unauthenticated.' }),
      })
    );

    await page.route('**/api/v1/login', async (route) => {
      loginAttempt += 1;

      if (loginAttempt === 1) {
        await route.fulfill({
          status: 422,
          contentType: 'application/json',
          body: JSON.stringify({
            success: false,
            message: 'Validasi gagal.',
            errors: {
              email: ['Email tidak ditemukan pada sistem.'],
            },
          }),
        });
        return;
      }

      if (loginAttempt === 2) {
        await route.fulfill({
          status: 401,
          contentType: 'application/json',
          body: JSON.stringify({
            success: false,
            message: 'Email atau password salah.',
          }),
        });
        return;
      }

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
    });

    await page.goto('/login');

    const emailInput = page.getByLabel(/email/i);
    const passwordInput = page.getByLabel(/^password$/i);
    const submitButton = page.getByRole('button', { name: /masuk sekarang/i });

    // 1. Server 422 per-field error
    await emailInput.fill('tidakada@example.com');
    await passwordInput.fill('Password123!');
    await submitButton.click();

    await expect(
      page.getByText('Email tidak ditemukan pada sistem.')
    ).toBeVisible();
    await expect(emailInput).toHaveAttribute('aria-invalid', 'true');

    // 2. Server 401 error
    await emailInput.fill('budi@example.com');
    await passwordInput.fill('SalahPassword123!');
    await submitButton.click();

    await expect(page.getByRole('alert').first()).toContainText(
      'Email atau password salah.'
    );

    // 3. Server 200 login succeeds and triggers redirect to /dashboard
    const dashboardRequested = page.waitForRequest((req) =>
      new URL(req.url()).pathname.startsWith('/dashboard')
    );
    await passwordInput.fill('StudyBuddySeed123!');
    await submitButton.click();
    await dashboardRequested;
    expect(loginAttempt).toBe(3);
  });

  test('handles register 422 field validation, 500 server error, and network failure gracefully', async ({
    page,
  }) => {
    let registerAttempt = 0;

    await page.route('**/api/v1/me', (route) =>
      route.fulfill({
        status: 401,
        contentType: 'application/json',
        body: JSON.stringify({ success: false, message: 'Unauthenticated.' }),
      })
    );

    await page.route('**/api/v1/register', async (route) => {
      registerAttempt += 1;

      if (registerAttempt === 1) {
        await route.fulfill({
          status: 422,
          contentType: 'application/json',
          body: JSON.stringify({
            success: false,
            message: 'Validasi pendaftaran gagal.',
            errors: {
              email: ['Email sudah terdaftar di sistem.'],
            },
          }),
        });
        return;
      }

      if (registerAttempt === 2) {
        await route.fulfill({
          status: 500,
          contentType: 'application/json',
          body: JSON.stringify({
            success: false,
            message: 'Server sedang sibuk. Coba beberapa saat lagi.',
          }),
        });
        return;
      }

      await route.abort('failed');
    });

    await page.goto('/register');

    const nameInput = page.getByLabel(/nama lengkap/i);
    const emailInput = page.getByLabel(/email/i);
    const passwordInput = page.getByLabel(/^password$/i);
    const confirmInput = page.getByLabel(/^konfirmasi password$/i);
    const submitButton = page.getByRole('button', { name: /daftar sekarang/i });

    await nameInput.fill('Mahasiswa Baru');
    await emailInput.fill('budi@example.com');
    await passwordInput.fill('Password123!');
    await confirmInput.fill('Password123!');

    // 1. 422 per-field error
    await submitButton.click();
    await expect(
      page.getByText('Email sudah terdaftar di sistem.')
    ).toBeVisible();
    await expect(emailInput).toHaveAttribute('aria-invalid', 'true');

    // 2. 500 server error
    await emailInput.fill('baru@example.com');
    await submitButton.click();
    await expect(page.getByRole('alert').first()).toContainText(
      'Server sedang sibuk'
    );

    // 3. Network failure
    await submitButton.click();
    await expect(page.getByRole('alert').first()).toContainText(
      'Tidak dapat terhubung ke server'
    );
    await expect(submitButton).toBeEnabled();
  });

  test('renders custom 404 page on unknown route with navigation back home', async ({
    page,
  }) => {
    const response = await page.goto('/halaman-tidak-ada-496');
    expect(response?.status()).toBe(404);
    await expect(
      page.getByRole('heading', { name: /halaman tidak ditemukan/i })
    ).toBeVisible();
    await expect(
      page.getByRole('link', { name: /kembali ke beranda/i })
    ).toHaveAttribute('href', '/');
  });
});
