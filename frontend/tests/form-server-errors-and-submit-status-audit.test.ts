import { readFileSync } from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";
import React from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { describe, expect, it } from "vitest";
import FieldError from "@/components/ui/FieldError";
import TextField from "@/components/profile/TextField";
import {
  ApiValidationError,
  extractFieldErrors,
  extractZodFieldErrors,
  getUnmappedFieldErrors,
  parseApiError,
} from "@/lib/api";
import { loginFormSchema, registerFormSchema } from "@/lib/schemas";

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const frontendDir = path.resolve(__dirname, "..");

const MUTATION_FORM_FILES = [
  "components/login/LoginClient.tsx",
  "components/register/RegisterClient.tsx",
  "components/profile/ProfileEditor.tsx",
  "components/groups/GroupFormModal.tsx",
  "components/groups/GroupSessionModal.tsx",
  "components/tutoring/SessionModal.tsx",
  "components/materials/MaterialFormModal.tsx",
  "components/materials/ReportMaterialModal.tsx",
  "components/quizzes/QuizFormModal.tsx",
  "components/tutoring/TutorProfileModal.tsx",
  "components/tutoring/RequestTutorModal.tsx",
  "components/tutoring/ReviewModal.tsx",
] as const;

describe("Issue #214 — Form Server 422 Field Errors & Submit Status Audit", () => {
  it("parses Laravel 422 multi-field and nested error payloads safely without throwing", () => {
    const laravel422 = {
      success: false,
      message: "Data yang dikirim tidak valid.",
      errors: {
        email: ["Email sudah terdaftar.", "Format email tidak valid."],
        password: ["Password minimal 8 karakter."],
        "questions.0.question_text": ["Teks pertanyaan wajib diisi."],
      },
    };

    const parsed = parseApiError(laravel422, "Fallback error.", 422);
    expect(parsed.status).toBe(422);
    expect(parsed.message).toBe("Data yang dikirim tidak valid.");
    expect(parsed.fieldErrors.email).toBe("Email sudah terdaftar.");
    expect(parsed.fieldErrors.password).toBe("Password minimal 8 karakter.");
    expect(parsed.fieldErrors["questions.0.question_text"]).toBe(
      "Teks pertanyaan wajib diisi."
    );
    expect(parsed.fieldErrors.questions).toBe("Teks pertanyaan wajib diisi.");

    const unmapped = getUnmappedFieldErrors(parsed.fieldErrors, ["email", "password"]);
    expect(unmapped).toContain("Teks pertanyaan wajib diisi.");

    const fallback = parseApiError(null, "Terjadi kesalahan server.", 500);
    expect(fallback.status).toBe(500);
    expect(fallback.message).toBe("Terjadi kesalahan server.");
    expect(fallback.fieldErrors).toEqual({});

    const err = new ApiValidationError("Validasi gagal", parsed.fieldErrors, 422);
    expect(err.status).toBe(422);
    expect(err.fieldErrors.email).toBe("Email sudah terdaftar.");
  });

  it("maps client-side Zod validation failures into unified FieldErrors", () => {
    const loginResult = loginFormSchema.safeParse({
      email: "bukan-email",
      password: "",
    });
    expect(loginResult.success).toBe(false);
    if (!loginResult.success) {
      const fields = extractZodFieldErrors(loginResult.error);
      expect(fields.email).toBeTruthy();
      expect(fields.password).toBeTruthy();
    }

    const regResult = registerFormSchema.safeParse({
      name: "",
      email: "invalid",
      password: "123",
      password_confirmation: "456",
    });
    expect(regResult.success).toBe(false);
    if (!regResult.success) {
      const fields = extractZodFieldErrors(regResult.error);
      expect(fields.name).toBeTruthy();
      expect(fields.email).toBeTruthy();
      expect(fields.password).toBeTruthy();
    }

    expect(extractFieldErrors({ errors: { title: "Judul wajib diisi." } })).toEqual({
      title: "Judul wajib diisi.",
    });
  });

  it("renders accessible per-field 422 error markup with role=alert, data-field-error, and aria-invalid", () => {
    const emptyMarkup = renderToStaticMarkup(
      React.createElement(FieldError, { field: "email", message: "" })
    );
    expect(emptyMarkup).toBe("");

    const errorMarkup = renderToStaticMarkup(
      React.createElement(FieldError, {
        id: "login-email-error",
        field: "email",
        message: "Email sudah terdaftar.",
      })
    );
    expect(errorMarkup).toContain('role="alert"');
    expect(errorMarkup).toContain('data-field-error="email"');
    expect(errorMarkup).toContain('id="login-email-error"');
    expect(errorMarkup).toContain("Email sudah terdaftar.");

    const textFieldMarkup = renderToStaticMarkup(
      React.createElement(TextField, {
        label: "Nama Lengkap",
        field: "name",
        error: "Nama lengkap wajib diisi.",
        value: "",
        onChange: () => undefined,
      })
    );
    expect(textFieldMarkup).toContain('aria-invalid="true"');
    expect(textFieldMarkup).toContain('aria-describedby="profile-name-error"');
    expect(textFieldMarkup).toContain('data-field-error="name"');
    expect(textFieldMarkup).toContain("Nama lengkap wajib diisi.");
  });

  it("enforces per-field 422 error rendering, aria-invalid, and aria-busy submit protection on 100% (12/12) mutation forms", () => {
    const missingFieldError: string[] = [];
    const missingAriaInvalid: string[] = [];
    const missingAriaBusy: string[] = [];
    const missingDisabled: string[] = [];

    for (const relPath of MUTATION_FORM_FILES) {
      const content = readFileSync(path.join(frontendDir, relPath), "utf8");

      if (!content.includes("<FieldError") && !content.includes("FieldError")) {
        missingFieldError.push(relPath);
      }
      if (!content.includes("aria-invalid")) {
        missingAriaInvalid.push(relPath);
      }
      if (!content.includes("aria-busy=")) {
        missingAriaBusy.push(relPath);
      }
      if (!content.includes("disabled={")) {
        missingDisabled.push(relPath);
      }
    }

    expect(MUTATION_FORM_FILES.length).toBe(12);
    expect(missingFieldError).toEqual([]);
    expect(missingAriaInvalid).toEqual([]);
    expect(missingAriaBusy).toEqual([]);
    expect(missingDisabled).toEqual([]);
  });
});
