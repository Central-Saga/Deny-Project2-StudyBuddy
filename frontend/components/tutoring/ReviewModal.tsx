"use client";

import { useState, type FormEvent } from "react";
import {
  Loader2,
  Star,
  X,
} from "lucide-react";
import FieldError from "@/components/ui/FieldError";
import { extractZodFieldErrors, type FieldErrors } from "@/lib/api";
import { firstZodErrorMessage, reviewTutorFormSchema } from "@/lib/schemas";
import type { TutoringController } from "@/hooks/tutoring/useTutoringPage";

export default function ReviewModal({ ctrl }: { ctrl: TutoringController }) {
  const {
    saving,
    error,
    fieldErrors: serverFieldErrors,
    setFieldErrors: setServerFieldErrors,
    reviewRequest,
    setReviewRequest,
    reviewForm,
    setReviewForm,
    submitReview,
  } = ctrl;
  const [validationError, setValidationError] = useState("");
  const [localFieldErrors, setLocalFieldErrors] = useState<FieldErrors>({});
  const fieldErrors: FieldErrors = { ...serverFieldErrors, ...localFieldErrors };
  const bannerError = validationError || error;

  if (!reviewRequest) return null;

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

    const parsed = reviewTutorFormSchema.safeParse(reviewForm);

    if (!parsed.success) {
      event.preventDefault();
      setLocalFieldErrors(extractZodFieldErrors(parsed.error));
      setValidationError(firstZodErrorMessage(parsed.error));
      return;
    }

    setLocalFieldErrors({});
    setValidationError("");
    void submitReview(event);
  };

  return (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4">
          <div className="w-full max-w-md rounded-3xl bg-white shadow-2xl">
            <div className="flex items-center justify-between border-b border-slate-100 px-5 py-4">
              <div>
                <p className="text-[10px] font-bold uppercase tracking-[0.15em] text-amber-600">
                  Review Tutor
                </p>
                <h2 className="mt-1 text-lg font-bold text-slate-900">
                  Nilai sesi dengan {reviewRequest.tutor_name}
                </h2>
              </div>

              <button
                type="button"
                onClick={() => setReviewRequest(null)}
                className="flex h-9 w-9 items-center justify-center rounded-xl text-slate-400 hover:bg-slate-100"
              >
                <X className="h-5 w-5" />
              </button>
            </div>

            <form onSubmit={handleValidatedSubmit} className="space-y-5 p-5">
              {bannerError && (
                <p role="alert" className="rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-xs font-medium text-red-700">
                  {bannerError}
                </p>
              )}
              <div>
                <label className="mb-2 block text-xs font-bold text-slate-600">
                  Rating
                </label>
                <div className="flex gap-2" aria-invalid={Boolean(fieldErrors.rating)}>
                  {[1, 2, 3, 4, 5].map((rating) => (
                    <button
                      key={rating}
                      type="button"
                      onClick={() => {
                        clearFieldError("rating");
                        setReviewForm((previous) => ({
                          ...previous,
                          rating,
                        }));
                      }}
                      aria-label={`${rating} bintang`}
                      className="rounded-xl p-1.5 transition hover:bg-amber-50"
                    >
                      <Star
                        className={`h-7 w-7 ${
                          rating <= reviewForm.rating
                            ? "fill-amber-400 text-amber-400"
                            : "text-slate-300"
                        }`}
                      />
                    </button>
                  ))}
                </div>
                <p className="mt-2 text-[11px] text-slate-400">
                  {reviewForm.rating} dari 5 bintang
                </p>
                <FieldError id="review-rating-error" field="rating" message={fieldErrors.rating} />
              </div>

              <div>
                <label className="mb-1.5 block text-xs font-bold text-slate-600">
                  Komentar <span className="font-normal text-slate-400">(opsional)</span>
                </label>
                <textarea
                  rows={4}
                  aria-invalid={Boolean(fieldErrors.comment)}
                  aria-describedby={fieldErrors.comment ? "review-comment-error" : undefined}
                  value={reviewForm.comment}
                  onChange={(event) => {
                    clearFieldError("comment");
                    setReviewForm((previous) => ({
                      ...previous,
                      comment: event.target.value,
                    }));
                  }}
                  placeholder="Contoh: Penjelasan mudah dipahami dan membantu."
                  className={`w-full rounded-xl border bg-slate-50 px-3 py-3 text-sm text-slate-800 ${
                    fieldErrors.comment ? "border-red-500" : "border-slate-200"
                  }`}
                />
                <FieldError id="review-comment-error" field="comment" message={fieldErrors.comment} />
              </div>

              <button
                type="submit"
                disabled={saving}
                aria-busy={saving}
                className="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-amber-500 px-5 py-3 text-xs font-bold text-white hover:bg-amber-600 disabled:opacity-60"
              >
                {saving ? (
                  <Loader2 className="h-4 w-4 animate-spin" />
                ) : (
                  <Star className="h-4 w-4" />
                )}
                {saving ? "Mengirim..." : "Kirim Review"}
              </button>
            </form>
          </div>
        </div>
  );
}
