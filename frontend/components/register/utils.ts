import { apiErrorEnvelopeSchema } from '@/lib/schemas';

export function getApiError(data: unknown, fallback: string): string {
  const parsed = apiErrorEnvelopeSchema.safeParse(data);
  if (!parsed.success) {
    return fallback;
  }

  if (parsed.data.errors) {
    const firstError = Object.values(parsed.data.errors)[0];
    if (Array.isArray(firstError) && firstError.length > 0) {
      return firstError[0];
    }
  }

  return parsed.data.message || fallback;
}
