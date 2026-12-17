'use client';
import {
  apiFetch,
  extractZodFieldErrors,
  parseApiError,
  type FieldErrors,
} from '@/lib/api';
import FieldError from '@/components/ui/FieldError';
import { API_URL, clearAuthSession } from '@/lib/auth';
import {
  authResponseSchema,
  firstZodErrorMessage,
  readOptionalValidatedJson,
  readValidatedJson,
  registerFormSchema,
} from '@/lib/schemas';
import { useEffect, useState } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import {
  Eye,
  EyeOff,
  GraduationCap,
  Lock,
  Mail,
  User,
} from 'lucide-react';
export default function RegisterPage() {
  const router = useRouter();
const [
    checkingSession,
    setCheckingSession,
  ] = useState(true);
const [
    showPassword,
    setShowPassword,
  ] = useState(false);
const [
    showConfirmPassword,
    setShowConfirmPassword,
  ] = useState(false);
const [loading, setLoading] =
    useState(false);
const [
    errorMessage,
    setErrorMessage,
  ] = useState('');
const [fieldErrors, setFieldErrors] = useState<FieldErrors>({});
const clearFieldError = (field: string) => {
  setFieldErrors((prev) => {
    if (!prev[field]) return prev;
    const next = { ...prev };
    delete next[field];
    return next;
  });
};
const [formData, setFormData] =
    useState({
      name: '',
      email: '',
      password: '',
      password_confirmation: '',
    });
// =========================================================
  // JIKA SUDAH LOGIN, LANGSUNG KE DASHBOARD
  // =========================================================
  useEffect(() => {
    let active = true;
const checkExistingSession =
      async () => {
try {
          const response = await apiFetch(
            `${API_URL}/me`,
            {
              method: 'GET',
headers: {
                Accept:
                  'application/json',
              },
cache: 'no-store',
            }
          );
if (response.ok) {
            await readValidatedJson(
              response,
              authResponseSchema,
              '/me'
            );
router.replace(
              '/dashboard'
            );
return;
          }
if (
            response.status === 401
          ) {
            clearAuthSession();
          }
        } catch (error) {
          console.error(
            'Gagal memeriksa sesi:',
            error
          );
        }
if (active) {
          setCheckingSession(false);
        }
      };
checkExistingSession();
return () => {
      active = false;
    };
  }, [router]);
// =========================================================
  // REGISTER
  // =========================================================
  const handleSubmit = async (
    event: React.FormEvent
  ) => {
    event.preventDefault();
if (loading) {
      return;
    }
setErrorMessage('');
setFieldErrors({});
const parsedForm = registerFormSchema.safeParse(formData);
if (!parsedForm.success) {
  setFieldErrors(extractZodFieldErrors(parsedForm.error));
  setErrorMessage(firstZodErrorMessage(parsedForm.error));
  return;
}
setLoading(true);
try {
      const response = await apiFetch(
        `${API_URL}/register`,
        {
          method: 'POST',
headers: {
            'Content-Type':
              'application/json',
Accept:
              'application/json',
          },
body: JSON.stringify({
            name:
              formData.name.trim(),
email:
              formData.email.trim(),
password:
              formData.password,
password_confirmation:
              formData.password_confirmation,
          }),
        }
      );
const data = await readOptionalValidatedJson(
        response,
        authResponseSchema,
        {},
        '/register'
      );
if (!response.ok) {
        const parsed = parseApiError(
          data,
          'Gagal melakukan pendaftaran.',
          response.status
        );
        setFieldErrors(parsed.fieldErrors);
        setErrorMessage(parsed.message);
        return;
      }
if (!data.user) {
        throw new Error(
          'Respons registrasi tidak valid.'
        );
      }
router.replace('/dashboard');
    } catch (error: unknown) {
      setErrorMessage(
        error instanceof Error
          ? error.message
          : 'Terjadi kesalahan pada server.'
      );
    } finally {
      setLoading(false);
    }
  };
if (checkingSession) {
    return (
      <main
        id="main-content"
        tabIndex={-1}
        className="flex min-h-screen items-center justify-center bg-slate-50"
      >
        <div className="flex flex-col items-center gap-3" role="status" aria-live="polite">
          <div className="h-10 w-10 animate-spin rounded-full border-4 border-slate-200 border-t-blue-700" />
<p className="text-xs font-medium text-slate-600">
            Memeriksa sesi...
          </p>
        </div>
      </main>
    );
  }
return (
    <main
      id="main-content"
      tabIndex={-1}
      className="grid min-h-screen w-full grid-cols-1 bg-slate-50 font-sans lg:grid-cols-2"
    >
      {/* =====================================================
          BRANDING
      ====================================================== */}
      <div className="relative hidden flex-col justify-between overflow-hidden bg-gradient-to-br from-blue-700 via-blue-800 to-indigo-950 p-12 text-white lg:flex">
        <div className="relative z-10 flex items-center gap-3">
          <div className="rounded-2xl border border-white/25 bg-white/15 p-3 backdrop-blur-md">
            <GraduationCap className="h-8 w-8" aria-hidden="true" />
          </div>
<div>
            <p className="text-xl font-bold tracking-tight">
              Study Buddy
            </p>
<p className="text-xs text-blue-100">
              Learn Together, Grow Together
            </p>
          </div>
        </div>
<div className="relative z-10 my-auto max-w-md space-y-4">
<h2 className="text-3xl font-extrabold leading-tight">
            Mulai Belajar Bersama
          </h2>
<p className="text-sm leading-relaxed text-blue-100">
            Buat akun Study Buddy untuk
            menemukan teman belajar, bergabung
            dengan grup, berbagi materi, dan
            mengikuti sesi tutoring.
          </p>
        </div>
<p className="relative z-10 text-xs text-blue-100">
          © 2026 Study Buddy Platform. All
          rights reserved.
        </p>
<div className="pointer-events-none absolute -left-24 -top-24 h-96 w-96 rounded-full bg-blue-500/20 blur-3xl" />
<div className="pointer-events-none absolute -bottom-24 -right-24 h-96 w-96 rounded-full bg-indigo-500/20 blur-3xl" />
      </div>
{/* =====================================================
          REGISTER FORM
      ====================================================== */}
      <div className="flex items-center justify-center bg-white p-6 sm:p-10 lg:p-12">
        <div className="w-full max-w-md space-y-6">
          {/* Mobile Logo */}
          <div className="flex items-center gap-3 lg:hidden">
            <div className="flex h-11 w-11 items-center justify-center rounded-xl bg-blue-700 text-white shadow-sm shadow-blue-500/20">
              <GraduationCap className="h-6 w-6" aria-hidden="true" />
            </div>
<div>
              <p className="text-lg font-bold text-slate-900">
                Study Buddy
              </p>
<p className="text-[11px] font-medium text-blue-700">
                Learn Together, Grow Together
              </p>
            </div>
          </div>
<div>
            <h1 className="text-2xl font-extrabold tracking-tight text-slate-900 sm:text-3xl">
              Buat Akun Baru
            </h1>
<p className="mt-1.5 text-sm text-slate-600">
              Mulai perjalanan belajar
              kolaboratif kamu hari ini.
            </p>
          </div>
{errorMessage && (
            <div
              role="alert"
              aria-live="assertive"
              className="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700"
            >
              {errorMessage}
            </div>
          )}
<form
            onSubmit={handleSubmit}
            className="space-y-4"
          >
            {/* Name */}
            <div>
              <label
                htmlFor="register-name"
                className="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-slate-700"
              >
                Nama Lengkap
              </label>
<div className="relative">
                <User className="pointer-events-none absolute left-3.5 top-1/2 h-5 w-5 -translate-y-1/2 text-slate-400" />
<input
                  id="register-name"
                  type="text"
                  required
                  autoComplete="name"
                  disabled={loading}
                  aria-invalid={Boolean(fieldErrors.name)}
                  aria-describedby={fieldErrors.name ? 'register-name-error' : undefined}
                  value={formData.name}
                  onChange={(event) => {
                    clearFieldError('name');
                    setFormData(
                      (previous) => ({
                        ...previous,
                        name: event.target.value,
                      })
                    );
                  }}
                  placeholder="Nama lengkap Anda"
                  className={`w-full rounded-xl border bg-slate-50 py-2.5 pl-11 pr-4 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:bg-white focus:ring-2 disabled:cursor-not-allowed disabled:opacity-60 ${
                    fieldErrors.name
                      ? 'border-red-500 focus:border-red-500 focus:ring-red-100'
                      : 'border-slate-200 focus:border-blue-300 focus:ring-blue-100'
                  }`}
                />
              </div>
              <FieldError id="register-name-error" field="name" message={fieldErrors.name} />
            </div>
{/* Email */}
            <div>
              <label
                htmlFor="register-email"
                className="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-slate-700"
              >
                Email
              </label>
<div className="relative">
                <Mail className="pointer-events-none absolute left-3.5 top-1/2 h-5 w-5 -translate-y-1/2 text-slate-400" />
<input
                  id="register-email"
                  type="email"
                  required
                  autoComplete="email"
                  disabled={loading}
                  aria-invalid={Boolean(fieldErrors.email)}
                  aria-describedby={fieldErrors.email ? 'register-email-error' : undefined}
                  value={formData.email}
                  onChange={(event) => {
                    clearFieldError('email');
                    setFormData(
                      (previous) => ({
                        ...previous,
                        email: event.target.value,
                      })
                    );
                  }}
                  placeholder="example@email.com"
                  className={`w-full rounded-xl border bg-slate-50 py-2.5 pl-11 pr-4 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:bg-white focus:ring-2 disabled:cursor-not-allowed disabled:opacity-60 ${
                    fieldErrors.email
                      ? 'border-red-500 focus:border-red-500 focus:ring-red-100'
                      : 'border-slate-200 focus:border-blue-300 focus:ring-blue-100'
                  }`}
                />
              </div>
              <FieldError id="register-email-error" field="email" message={fieldErrors.email} />
            </div>
{/* Password */}
            <div>
              <label
                htmlFor="register-password"
                className="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-slate-700"
              >
                Password
              </label>
<div className="relative">
                <Lock className="pointer-events-none absolute left-3.5 top-1/2 h-5 w-5 -translate-y-1/2 text-slate-400" />
<input
                  id="register-password"
                  type={
                    showPassword
                      ? 'text'
                      : 'password'
                  }
                  required
                  minLength={8}
                  autoComplete="new-password"
                  disabled={loading}
                  aria-invalid={Boolean(fieldErrors.password)}
                  aria-describedby={fieldErrors.password ? 'register-password-error' : undefined}
                  value={formData.password}
                  onChange={(event) => {
                    clearFieldError('password');
                    setFormData(
                      (previous) => ({
                        ...previous,
                        password: event.target.value,
                      })
                    );
                  }}
                  placeholder="Minimal 8 karakter"
                  className={`w-full rounded-xl border bg-slate-50 py-2.5 pl-11 pr-11 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:bg-white focus:ring-2 disabled:cursor-not-allowed disabled:opacity-60 ${
                    fieldErrors.password
                      ? 'border-red-500 focus:border-red-500 focus:ring-red-100'
                      : 'border-slate-200 focus:border-blue-300 focus:ring-blue-100'
                  }`}
                />
<button
                  type="button"
                  aria-label={
                    showPassword
                      ? 'Sembunyikan password'
                      : 'Tampilkan password'
                  }
                  onClick={() =>
                    setShowPassword(
                      (previous) =>
                        !previous
                    )
                  }
                  className="absolute inset-y-0 right-0 flex items-center pr-3.5 text-slate-400 transition hover:text-slate-600"
                >
                  {showPassword ? (
                    <EyeOff className="h-5 w-5" />
                  ) : (
                    <Eye className="h-5 w-5" />
                  )}
                </button>
              </div>
              <FieldError id="register-password-error" field="password" message={fieldErrors.password} />
<p className="mt-1.5 text-[11px] text-slate-600">
                Gunakan minimal 8 karakter.
              </p>
            </div>
{/* Confirmation */}
            <div>
              <label
                htmlFor="register-confirm-password"
                className="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-slate-700"
              >
                Konfirmasi Password
              </label>
<div className="relative">
                <Lock className="pointer-events-none absolute left-3.5 top-1/2 h-5 w-5 -translate-y-1/2 text-slate-400" />
<input
                  id="register-confirm-password"
                  type={
                    showConfirmPassword
                      ? 'text'
                      : 'password'
                  }
                  required
                  minLength={8}
                  autoComplete="new-password"
                  disabled={loading}
                  aria-invalid={Boolean(fieldErrors.password_confirmation)}
                  aria-describedby={
                    fieldErrors.password_confirmation
                      ? 'register-confirm-password-error'
                      : undefined
                  }
                  value={
                    formData.password_confirmation
                  }
                  onChange={(event) => {
                    clearFieldError('password_confirmation');
                    setFormData(
                      (previous) => ({
                        ...previous,
                        password_confirmation: event.target.value,
                      })
                    );
                  }}
                  placeholder="Ulangi password"
                  className={`w-full rounded-xl border bg-slate-50 py-2.5 pl-11 pr-11 text-sm text-slate-800 outline-none transition placeholder:text-slate-400 focus:bg-white focus:ring-2 disabled:cursor-not-allowed disabled:opacity-60 ${
                    fieldErrors.password_confirmation
                      ? 'border-red-500 focus:border-red-500 focus:ring-red-100'
                      : 'border-slate-200 focus:border-blue-300 focus:ring-blue-100'
                  }`}
                />
<button
                  type="button"
                  aria-label={
                    showConfirmPassword
                      ? 'Sembunyikan konfirmasi password'
                      : 'Tampilkan konfirmasi password'
                  }
                  onClick={() =>
                    setShowConfirmPassword(
                      (previous) =>
                        !previous
                    )
                  }
                  className="absolute inset-y-0 right-0 flex items-center pr-3.5 text-slate-400 transition hover:text-slate-600"
                >
                  {showConfirmPassword ? (
                    <EyeOff className="h-5 w-5" />
                  ) : (
                    <Eye className="h-5 w-5" />
                  )}
                </button>
              </div>
              <FieldError
                id="register-confirm-password-error"
                field="password_confirmation"
                message={fieldErrors.password_confirmation}
              />
            </div>
<button
              type="submit"
              disabled={loading}
              aria-busy={loading}
              className="flex w-full items-center justify-center rounded-xl bg-blue-700 px-4 py-3 text-sm font-semibold text-white shadow-md shadow-blue-500/20 transition hover:bg-blue-800 disabled:cursor-not-allowed disabled:bg-blue-400"
            >
              {loading ? (
                <span className="flex items-center gap-2">
                  <span className="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" />
Mendaftarkan...
                </span>
              ) : (
                'Daftar Sekarang'
              )}
            </button>
          </form>
<p className="text-center text-sm text-slate-600">
            Sudah punya akun?{' '}
<Link
              href="/login"
              className="font-bold text-blue-700 transition hover:text-blue-800 hover:underline"
            >
              Masuk di sini
            </Link>
          </p>
        </div>
      </div>
    </main>
  );
}
