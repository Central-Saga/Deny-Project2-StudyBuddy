import type { z } from 'zod';
import { apiErrorEnvelopeSchema } from '@/lib/schemas/common';

export type FieldErrors = Record<string, string>;

export type SubmitStatus = 'idle' | 'submitting' | 'success' | 'error';

export interface ParsedApiError {
  status: number;
  message: string;
  fieldErrors: FieldErrors;
}

export class ApiValidationError extends Error {
  public readonly status: number;
  public readonly fieldErrors: FieldErrors;

  constructor(message: string, fieldErrors: FieldErrors = {}, status = 422) {
    super(message);
    this.name = 'ApiValidationError';
    this.status = status;
    this.fieldErrors = fieldErrors;
  }
}

export function extractFieldErrors(payload: unknown): FieldErrors {
  const parsed = apiErrorEnvelopeSchema.safeParse(payload);
  if (!parsed.success || !parsed.data.errors) {
    return {};
  }

  const fieldErrors: FieldErrors = {};

  for (const [rawKey, rawValue] of Object.entries(parsed.data.errors)) {
    const firstMessage = Array.isArray(rawValue)
      ? rawValue.find((item) => typeof item === 'string' && item.trim().length > 0)
      : typeof rawValue === 'string' && rawValue.trim().length > 0
        ? rawValue
        : undefined;

    if (!firstMessage) {
      continue;
    }

    const trimmed = firstMessage.trim();
    if (!fieldErrors[rawKey]) {
      fieldErrors[rawKey] = trimmed;
    }

    if (rawKey.includes('.')) {
      const baseKey = rawKey.split('.')[0];
      if (baseKey && !fieldErrors[baseKey]) {
        fieldErrors[baseKey] = trimmed;
      }
    }
  }

  return fieldErrors;
}

export function extractZodFieldErrors(error: z.ZodError): FieldErrors {
  const fieldErrors: FieldErrors = {};

  for (const issue of error.issues) {
    const fullPath = issue.path.map(String).join('.');
    const baseKey = issue.path.length > 0 ? String(issue.path[0]) : '_form';

    if (fullPath && !fieldErrors[fullPath]) {
      fieldErrors[fullPath] = issue.message;
    }
    if (baseKey && !fieldErrors[baseKey]) {
      fieldErrors[baseKey] = issue.message;
    }
  }

  return fieldErrors;
}

export function parseApiError(
  payload: unknown,
  fallbackMessage: string,
  status = 422
): ParsedApiError {
  const parsed = apiErrorEnvelopeSchema.safeParse(payload);
  const fieldErrors = extractFieldErrors(payload);
  const firstFieldMessage = Object.values(fieldErrors)[0];

  const serverMessage =
    parsed.success &&
    typeof parsed.data.message === 'string' &&
    parsed.data.message.trim().length > 0
      ? parsed.data.message.trim()
      : null;

  return {
    status,
    message: serverMessage ?? firstFieldMessage ?? fallbackMessage,
    fieldErrors,
  };
}

export function getUnmappedFieldErrors(
  fieldErrors: FieldErrors,
  knownFields: readonly string[]
): string[] {
  const known = new Set(knownFields);
  const unmapped: string[] = [];

  for (const [key, message] of Object.entries(fieldErrors)) {
    const baseKey = key.includes('.') ? key.split('.')[0] : key;
    if (!known.has(key) && !known.has(baseKey) && message.trim().length > 0) {
      unmapped.push(message);
    }
  }

  return unmapped;
}
