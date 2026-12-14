"use client";

import { useState, type FormEvent } from "react";
import {
  CheckCircle2,
  Loader2,
  X,
} from "lucide-react";
import FieldError from "@/components/ui/FieldError";
import { extractZodFieldErrors, type FieldErrors } from "@/lib/api";
import { firstZodErrorMessage, tutoringSessionFormSchema } from "@/lib/schemas";
import type { TutoringController } from "@/hooks/tutoring/useTutoringPage";

export default function SessionModal({ ctrl }: { ctrl: TutoringController }) {
  const {
    profile,
    saving,
    error,
    fieldErrors: serverFieldErrors,
    setFieldErrors: setServerFieldErrors,
    sessionRequest,
    setSessionRequest,
    sessionMode,
    sessionForm,
    setSessionForm,
    submitSession,
  } = ctrl;
  const [validationError, setValidationError] = useState("");
  const [localFieldErrors, setLocalFieldErrors] = useState<FieldErrors>({});
  const fieldErrors: FieldErrors = { ...serverFieldErrors, ...localFieldErrors };
  const bannerError = validationError || error;

  if (!sessionRequest) return null;

  const clearFieldError = (field: string) => {
    setLocalFieldErrors((prev) => {
      if (!prev[field]) return prev;
      const next = { ...prev };
      delete next[field];
      return next;
    });
    setServerFieldErrors((prev) => {
      if (!prev[field]) return prev;
      const next = { ...prev };
      delete next[field];
      return next;
    });
  };

  const handleValidatedSubmit = (event: FormEvent<HTMLFormElement>) => {
    if (saving) {
      event.preventDefault();
      return;
    }

    const parsed = tutoringSessionFormSchema.safeParse(sessionForm);

    if (!parsed.success) {
      event.preventDefault();
      setLocalFieldErrors(extractZodFieldErrors(parsed.error));
      setValidationError(firstZodErrorMessage(parsed.error));
      return;
    }

    setLocalFieldErrors({});
    setValidationError("");
    void submitSession(event);
  };

  return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4">
          <div className="max-h-[92vh] w-full max-w-lg overflow-y-auto rounded-3xl bg-white shadow-2xl">
            <div className="flex items-center justify-between border-b border-slate-100 px-5 py-4">
              <div>
                <p className="text-[10px] font-bold uppercase tracking-[0.15em] text-emerald-600">
                  Detail Sesi
                </p>
                <h2 className="mt-1 text-lg font-bold text-slate-900">
                  {sessionMode === "accept"
                    ? "Terima & Atur Sesi"
                    : "Edit Detail Sesi"}
                </h2>
              </div>

              <button
                type="button"
                onClick={() => setSessionRequest(null)}
                className="flex h-9 w-9 items-center justify-center rounded-xl text-slate-400 hover:bg-slate-100"
              >
                <X className="h-5 w-5" />
              </button>
            </div>

            <form onSubmit={handleValidatedSubmit} className="space-y-4 p-5">
              {bannerError && (
                <p role="alert" className="rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-xs font-medium text-red-700">
                  {bannerError}
                </p>
              )}
              <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div>
                  <label className="mb-1.5 block text-xs font-bold text-slate-600">
                    Jadwal sesi
                  </label>
                  <input
                    required
                    type="datetime-local"
                    aria-invalid={Boolean(fieldErrors.scheduled_at)}
                    aria-describedby={fieldErrors.scheduled_at ? "tutoring-session-scheduled-error" : undefined}
                    value={sessionForm.scheduled_at}
                    onChange={(event) => {
                      clearFieldError("scheduled_at");
                      setSessionForm({
                        ...sessionForm,
                        scheduled_at: event.target.value,
                      });
                    }}
                    className={`w-full rounded-xl border bg-slate-50 px-3 py-3 text-sm text-slate-800 ${
                      fieldErrors.scheduled_at ? "border-red-500" : "border-slate-200"
                    }`}
                  />
                  <FieldError id="tutoring-session-scheduled-error" field="scheduled_at" message={fieldErrors.scheduled_at} />
                </div>

                <div>
                  <label className="mb-1.5 block text-xs font-bold text-slate-600">
                    Durasi
                  </label>
                  <select
                    aria-invalid={Boolean(fieldErrors.duration_minutes)}
                    aria-describedby={fieldErrors.duration_minutes ? "tutoring-session-duration-error" : undefined}
                    value={sessionForm.duration_minutes}
                    onChange={(event) => {
                      clearFieldError("duration_minutes");
                      setSessionForm({
                        ...sessionForm,
                        duration_minutes: event.target.value,
                      });
                    }}
                    className={`w-full rounded-xl border bg-slate-50 px-3 py-3 text-sm text-slate-800 ${
                      fieldErrors.duration_minutes ? "border-red-500" : "border-slate-200"
                    }`}
                  >
                    <option value="30">30 menit</option>
                    <option value="60">60 menit</option>
                    <option value="90">90 menit</option>
                    <option value="120">120 menit</option>
                  </select>
                  <FieldError id="tutoring-session-duration-error" field="duration_minutes" message={fieldErrors.duration_minutes} />
                </div>
              </div>

              <div>
                <label className="mb-1.5 block text-xs font-bold text-slate-600">
                  Format sesi
                </label>
                <select
                  aria-invalid={Boolean(fieldErrors.session_format)}
                  value={sessionForm.session_format}
                  onChange={(event) => {
                    clearFieldError("session_format");
                    setSessionForm({
                      ...sessionForm,
                      session_format: event.target.value as
                        | "online"
                        | "offline",
                    });
                  }}
                  className="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-3 text-sm text-slate-800"
                >
                  {profile?.format_online && (
                    <option value="online">Online</option>
                  )}
                  {profile?.format_offline && (
                    <option value="offline">Offline</option>
                  )}
                </select>
                <FieldError field="session_format" message={fieldErrors.session_format} />
              </div>

              {sessionForm.session_format === "online" ? (
                <div>
                  <label className="mb-1.5 block text-xs font-bold text-slate-600">
                    Meeting link
                  </label>
                  <input
                    required
                    type="url"
                    aria-invalid={Boolean(fieldErrors.meeting_link)}
                    aria-describedby={fieldErrors.meeting_link ? "tutoring-session-link-error" : undefined}
                    value={sessionForm.meeting_link}
                    onChange={(event) => {
                      clearFieldError("meeting_link");
                      setSessionForm({
                        ...sessionForm,
                        meeting_link: event.target.value,
                      });
                    }}
                    placeholder="https://meet.google.com/..."
                    className={`w-full rounded-xl border bg-slate-50 px-3 py-3 text-sm text-slate-800 ${
                      fieldErrors.meeting_link ? "border-red-500" : "border-slate-200"
                    }`}
                  />
                  <FieldError id="tutoring-session-link-error" field="meeting_link" message={fieldErrors.meeting_link} />
                </div>
              ) : (
                <div>
                  <label className="mb-1.5 block text-xs font-bold text-slate-600">
                    Lokasi
                  </label>
                  <input
                    required
                    aria-invalid={Boolean(fieldErrors.location)}
                    aria-describedby={fieldErrors.location ? "tutoring-session-location-error" : undefined}
                    value={sessionForm.location}
                    onChange={(event) => {
                      clearFieldError("location");
                      setSessionForm({
                        ...sessionForm,
                        location: event.target.value,
                      });
                    }}
                    placeholder="Contoh: Perpustakaan Kampus"
                    className={`w-full rounded-xl border bg-slate-50 px-3 py-3 text-sm text-slate-800 ${
                      fieldErrors.location ? "border-red-500" : "border-slate-200"
                    }`}
                  />
                  <FieldError id="tutoring-session-location-error" field="location" message={fieldErrors.location} />
                </div>
              )}

              <div>
                <label className="mb-1.5 block text-xs font-bold text-slate-600">
                  Catatan tutor
                </label>
                <textarea
                  rows={3}
                  aria-invalid={Boolean(fieldErrors.session_notes)}
                  value={sessionForm.session_notes}
                  onChange={(event) => {
                    clearFieldError("session_notes");
                    setSessionForm({
                      ...sessionForm,
                      session_notes: event.target.value,
                    });
                  }}
                  placeholder="Contoh: Siapkan project atau materi yang ingin dibahas."
                  className="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-3 text-sm text-slate-800"
                />
                <FieldError field="session_notes" message={fieldErrors.session_notes} />
              </div>

              <button
                type="submit"
                disabled={saving}
                aria-busy={saving}
                className="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 px-5 py-3 text-xs font-bold text-white disabled:opacity-60"
              >
                {saving ? (
                  <Loader2 className="h-4 w-4 animate-spin" />
                ) : (
                  <CheckCircle2 className="h-4 w-4" />
                )}

                {saving
                  ? "Menyimpan..."
                  : sessionMode === "accept"
                    ? "Terima Request"
                    : "Simpan Detail Sesi"}
              </button>
            </form>
          </div>
        </div>
  );
}
