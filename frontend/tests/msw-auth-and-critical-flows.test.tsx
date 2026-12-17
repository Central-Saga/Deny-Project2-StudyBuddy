// @vitest-environment jsdom
import '@testing-library/jest-dom/vitest';
import { cleanup, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { delay, http, HttpResponse } from 'msw';
import LoginPage from '@/components/login/LoginClient';
import RegisterPage from '@/components/register/RegisterClient';
import { setupMswServer } from './mocks/lifecycle';
import {
  createHttpErrorResponse,
  createValidationErrorResponse,
  defaultAdminUser,
  defaultStudentUser,
} from './mocks/handlers';
import { server } from './mocks/server';

const replaceMock = vi.fn();

vi.mock('next/navigation', () => ({
  useRouter: () => ({
    replace: replaceMock,
    push: vi.fn(),
    refresh: vi.fn(),
  }),
}));

setupMswServer();

describe('MSW Auth Flows: LoginClient & RegisterClient', () => {
  beforeEach(() => {
    replaceMock.mockReset();
    window.history.replaceState({}, '', '/login');
    // Default unauthenticated state on /login and /register
    server.use(
      http.get('*/api/v1/me', () =>
        createHttpErrorResponse(401, 'Unauthenticated.')
      )
    );
  });

  afterEach(() => {
    cleanup();
  });

  it('redirects immediately when LoginClient detects an existing authenticated session', async () => {
    window.history.replaceState({}, '', '/login?redirect=/dashboard/groups');
    server.use(
      http.get('*/api/v1/me', () =>
        HttpResponse.json({ success: true, user: defaultStudentUser })
      )
    );

    render(<LoginPage />);

    await waitFor(() => {
      expect(replaceMock).toHaveBeenCalledWith('/dashboard/groups');
    });
  });

  it('displays server 422 field errors with aria-invalid and clears error when user types', async () => {
    server.use(
      http.post('*/api/v1/login', () =>
        createValidationErrorResponse(
          {
            email: ['Email tidak terdaftar di StudyBuddy.'],
            password: ['Password tidak cocok dengan akun.'],
          },
          'Validasi login gagal.'
        )
      )
    );

    const user = userEvent.setup();
    render(<LoginPage />);

    const emailInput = await screen.findByLabelText(/email/i);
    const passwordInput = screen.getByLabelText(/^password$/i);

    await user.type(emailInput, 'unknown@example.com');
    await user.type(passwordInput, 'WrongPass123!');
    await user.click(screen.getByRole('button', { name: /masuk sekarang/i }));

    expect(
      await screen.findByText('Email tidak terdaftar di StudyBuddy.')
    ).toBeInTheDocument();
    expect(
      screen.getByText('Password tidak cocok dengan akun.')
    ).toBeInTheDocument();
    expect(emailInput).toHaveAttribute('aria-invalid', 'true');
    expect(passwordInput).toHaveAttribute('aria-invalid', 'true');

    // Typing clears field error
    await user.type(emailInput, 'a');
    expect(
      screen.queryByText('Email tidak terdaftar di StudyBuddy.')
    ).not.toBeInTheDocument();
    expect(emailInput).toHaveAttribute('aria-invalid', 'false');
  });

  it('handles 401, 500, and network errors on LoginClient without crashing and re-enables submit', async () => {
    const user = userEvent.setup();
    render(<LoginPage />);

    const emailInput = await screen.findByLabelText(/email/i);
    const passwordInput = screen.getByLabelText(/^password$/i);
    const submitButton = screen.getByRole('button', { name: /masuk sekarang/i });

    // 401 invalid credentials
    await user.type(emailInput, 'budi@example.com');
    await user.type(passwordInput, 'salah1234');
    await user.click(submitButton);

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'Email atau password salah.'
    );
    expect(submitButton).toBeEnabled();

    // 500 server error
    server.use(
      http.post('*/api/v1/login', () =>
        createHttpErrorResponse(500, 'Server sedang mengalami gangguan.')
      )
    );
    await user.click(submitButton);
    expect(await screen.findByRole('alert')).toHaveTextContent(
      'Server sedang mengalami gangguan.'
    );

    // Network failure
    server.use(http.post('*/api/v1/login', () => HttpResponse.error()));
    await user.click(submitButton);
    expect(await screen.findByRole('alert')).toHaveTextContent(
      'Tidak dapat terhubung ke server'
    );
    expect(submitButton).toBeEnabled();
  });

  it('prevents double-submit while login request is pending and redirects admin to /admin', async () => {
    let postCount = 0;
    server.use(
      http.post('*/api/v1/login', async () => {
        postCount += 1;
        await delay(80);
        return HttpResponse.json({
          success: true,
          user: defaultAdminUser,
        });
      })
    );

    const user = userEvent.setup();
    render(<LoginPage />);

    const emailInput = await screen.findByLabelText(/email/i);
    const passwordInput = screen.getByLabelText(/^password$/i);
    const submitButton = screen.getByRole('button', { name: /masuk sekarang/i });

    await user.type(emailInput, defaultAdminUser.email);
    await user.type(passwordInput, 'StudyBuddySeed123!');

    // Toggle password visibility button works
    await user.click(screen.getByRole('button', { name: /tampilkan password/i }));
    expect(passwordInput).toHaveAttribute('type', 'text');

    // Click twice rapidly
    const clickOne = user.click(submitButton);
    await waitFor(() => {
      expect(submitButton).toBeDisabled();
      expect(submitButton).toHaveAttribute('aria-busy', 'true');
    });
    await clickOne;

    await waitFor(() => {
      expect(replaceMock).toHaveBeenCalledWith('/admin');
    });
    expect(postCount).toBe(1);
  });

  it('validates RegisterClient client-side mismatch, server 422 email error, server 500, and 201 success', async () => {
    window.history.replaceState({}, '', '/register');
    const user = userEvent.setup();
    render(<RegisterPage />);

    const nameInput = await screen.findByLabelText(/nama lengkap/i);
    const emailInput = screen.getByLabelText(/email/i);
    const passwordInput = screen.getByLabelText(/^password$/i);
    const confirmInput = screen.getByLabelText(/^konfirmasi password$/i);
    const submitButton = screen.getByRole('button', { name: /daftar sekarang/i });

    // Client-side password mismatch
    await user.type(nameInput, 'Siti Rahma');
    await user.type(emailInput, defaultStudentUser.email);
    await user.type(passwordInput, 'Password123!');
    await user.type(confirmInput, 'Different123!');
    await user.click(submitButton);

    const mismatchAlerts = await screen.findAllByText(
      'Konfirmasi password tidak sama.'
    );
    expect(mismatchAlerts.length).toBeGreaterThanOrEqual(1);
    expect(
      document.getElementById('register-confirm-password-error')
    ).toHaveTextContent('Konfirmasi password tidak sama.');
    expect(confirmInput).toHaveAttribute('aria-invalid', 'true');

    // Fix confirmation -> triggers server 422 duplicate email from default MSW handler
    await user.clear(confirmInput);
    await user.type(confirmInput, 'Password123!');
    await user.click(submitButton);

    expect(
      await screen.findByText('Email sudah terdaftar di sistem.')
    ).toBeInTheDocument();
    expect(emailInput).toHaveAttribute('aria-invalid', 'true');

    // Server 500 error
    server.use(
      http.post('*/api/v1/register', () =>
        createHttpErrorResponse(500, 'Gagal menyimpan akun baru.')
      )
    );
    await user.clear(emailInput);
    await user.type(emailInput, 'mahasiswa.baru@example.com');
    await user.click(submitButton);
    expect(await screen.findByRole('alert')).toHaveTextContent(
      'Gagal menyimpan akun baru.'
    );

    // Reset handler -> 201 success redirects to /dashboard
    server.resetHandlers();
    server.use(
      http.get('*/api/v1/me', () =>
        createHttpErrorResponse(401, 'Unauthenticated.')
      )
    );
    await user.click(submitButton);

    await waitFor(() => {
      expect(replaceMock).toHaveBeenCalledWith('/dashboard');
    });
  });
});
