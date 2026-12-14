"use client";

import { useState, type FormEvent } from "react";
import {
  Loader2,
  Send,
  X,
} from "lucide-react";
import FieldError from "@/components/ui/FieldError";
import { extractZodFieldErrors, type FieldErrors } from "@/lib/api";
import { firstZodErrorMessage, requestTutorFormSchema } from "@/lib/schemas";
import type { TutoringController } from "@/hooks/tutoring/useTutoringPage";

export default function RequestTutorModal({ ctrl }: { ctrl: TutoringController }) {
  const {
    saving,
    error,
    fieldErrors: serverFieldErrors,
    setFieldErrors: setServerFieldErrors,
    requestTutor,
    setRequestTutor,
    requestForm,
    setRequestForm,
    submitRequest,
  } = ctrl;
  const [validationError, setValidationError] = useState("");
  const [localFieldErrors, setLocalFieldErrors] = useState<FieldErrors>({});
  const fieldErrors: FieldErrors = { ...serverFieldErrors, ...localFieldErrors };
  const bannerError = validationError || error;

  if (!requestTutor) return null;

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

    const parsed = requestTutorFormSchema.safeParse(requestForm);

    if (!parsed.success) {
      event.preventDefault();
      setLocalFieldErrors(extractZodFieldErrors(parsed.error));
      setValidationError(firstZodErrorMessage(parsed.error));
      return;
    }

    setLocalFieldErrors({});
    setValidationError("");
    void submitRequest(event);
  };

  return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4">
          <div className="max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-3xl bg-white shadow-2xl">
            <div className="flex items-center justify-between border-b border-slate-100 px-5 py-4">
              <div>
                <p className="text-[10px] font-bold uppercase tracking-[0.15em] text-emerald-600">
                  Request Tutoring
                </p>
                <h2 className="mt-1 text-lg font-bold text-slate-900">
                  Minta sesi dengan {requestTutor.name}
                </h2>
              </div>

              <button
                type="button"
                onClick={() => setRequestTutor(null)}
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
              <div>
                <label className="mb-1.5 block text-xs font-bold text-slate-600">
                  Mata kuliah
                </label>
                <select
                  required
                  aria-invalid={Boolean(fieldErrors.subject_id)}
                  aria-describedby={fieldErrors.subject_id ? "request-subject-error" : undefined}
                  value={requestForm.subject_id}
                  onChange={(event) => {
                    clearFieldError("subject_id");
                    setRequestForm({
                      ...requestForm,
                      subject_id: event.target.value,
                    });
                  }}
                  className={`w-full rounded-xl border bg-slate-50 px-3 py-3 text-sm text-slate-800 ${
                    fieldErrors.subject_id ? "border-red-500" : "border-slate-200"
                  }`}
                >
                  {requestTutor.subjects.map((subject) => (
                    <option key={subject.id} value={subject.id}>
                      {subject.name}
                    </option>
                  ))}
                </select>
                <FieldError id="request-subject-error" field="subject_id" message={fieldErrors.subject_id} />
              </div>

              <div>
                <label className="mb-1.5 block text-xs font-bold text-slate-600">
                  Topik
                </label>
                <input
                  required
                  aria-invalid={Boolean(fieldErrors.topic)}
                  aria-describedby={fieldErrors.topic ? "request-topic-error" : undefined}
                  value={requestForm.topic}
                  onChange={(event) => {
                    clearFieldError("topic");
                    setRequestForm({
                      ...requestForm,
                      topic: event.target.value,
                    });
                  }}
                  placeholder="Contoh: Normalisasi database"
                  className={`w-full rounded-xl border bg-slate-50 px-3 py-3 text-sm text-slate-800 ${
                    fieldErrors.topic ? "border-red-500" : "border-slate-200"
                  }`}
                />
                <FieldError id="request-topic-error" field="topic" message={fieldErrors.topic} />
              </div>

              <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div>
                  <label className="mb-1.5 block text-xs font-bold text-slate-600">
                    Usulan jadwal
                  </label>
                  <input
                    required
                    type="datetime-local"
                    aria-invalid={Boolean(fieldErrors.scheduled_at)}
                    aria-describedby={fieldErrors.scheduled_at ? "request-scheduled-error" : undefined}
                    value={requestForm.scheduled_at}
                    onChange={(event) => {
                      clearFieldError("scheduled_at");
                      setRequestForm({
                        ...requestForm,
                        scheduled_at: event.target.value,
                      });
                    }}
                    className={`w-full rounded-xl border bg-slate-50 px-3 py-3 text-sm text-slate-800 ${
                      fieldErrors.scheduled_at ? "border-red-500" : "border-slate-200"
                    }`}
                  />
                  <FieldError id="request-scheduled-error" field="scheduled_at" message={fieldErrors.scheduled_at} />
                </div>

                <div>
                  <label className="mb-1.5 block text-xs font-bold text-slate-600">
                    Durasi
                  </label>
                  <select
                    aria-invalid={Boolean(fieldErrors.duration_minutes)}
                    aria-describedby={fieldErrors.duration_minutes ? "request-duration-error" : undefined}
                    value={requestForm.duration_minutes}
                    onChange={(event) => {
                      clearFieldError("duration_minutes");
                      setRequestForm({
                        ...requestForm,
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
                  <FieldError id="request-duration-error" field="duration_minutes" message={fieldErrors.duration_minutes} />
                </div>
              </div>

              <p className="rounded-xl bg-blue-50 p-3 text-[11px] leading-5 text-blue-700">
                Pilih waktu yang sesuai dengan availability tutor. Tutor
                dapat menyesuaikan detail akhir saat menerima request.
              </p>

              <div>
                <label className="mb-1.5 block text-xs font-bold text-slate-600">
                  Kebutuhan belajar
                </label>
                <textarea
                  rows={3}
                  aria-invalid={Boolean(fieldErrors.notes)}
                  aria-describedby={fieldErrors.notes ? "request-notes-error" : undefined}
                  value={requestForm.notes}
                  onChange={(event) => {
                    clearFieldError("notes");
                    setRequestForm({
                      ...requestForm,
                      notes: event.target.value,
                    });
                  }}
                  className="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-3 text-sm text-slate-800"
                  placeholder="Jelaskan bagian yang ingin dibantu..."
                />
                <FieldError id="request-notes-error" field="notes" message={fieldErrors.notes} />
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
                  <Send className="h-4 w-4" />
                )}

                {saving ? "Mengirim..." : "Kirim Request"}
              </button>
            </form>
          </div>
        </div>
  );
}
