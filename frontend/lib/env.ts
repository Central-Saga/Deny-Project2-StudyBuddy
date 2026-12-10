import { z } from 'zod';

const publicEnvSchema = z.object({
  NEXT_PUBLIC_API_URL: z
    .string()
    .trim()
    .min(1)
    .refine(
      (value) =>
        value.startsWith('/') ||
        value.startsWith('http://') ||
        value.startsWith('https://'),
      'NEXT_PUBLIC_API_URL harus berupa path relatif (/) atau URL http(s).'
    )
    .default('/api/v1'),
  NEXT_PUBLIC_BACKEND_ORIGIN: z
    .string()
    .trim()
    .url()
    .default('http://localhost:8000'),
  NEXT_PUBLIC_SITE_URL: z
    .string()
    .trim()
    .url()
    .default('http://localhost:3000'),
});

export type PublicEnv = z.infer<typeof publicEnvSchema>;

export function parsePublicEnv(
  raw: Record<string, string | undefined>
): PublicEnv {
  const normalized = {
    NEXT_PUBLIC_API_URL: raw.NEXT_PUBLIC_API_URL?.trim() || undefined,
    NEXT_PUBLIC_BACKEND_ORIGIN:
      raw.NEXT_PUBLIC_BACKEND_ORIGIN?.trim() || undefined,
    NEXT_PUBLIC_SITE_URL: raw.NEXT_PUBLIC_SITE_URL?.trim() || undefined,
  };

  const parsed = publicEnvSchema.safeParse(normalized);

  if (!parsed.success) {
    return publicEnvSchema.parse({});
  }

  return parsed.data;
}

export const publicEnv = parsePublicEnv({
  NEXT_PUBLIC_API_URL: process.env.NEXT_PUBLIC_API_URL,
  NEXT_PUBLIC_BACKEND_ORIGIN: process.env.NEXT_PUBLIC_BACKEND_ORIGIN,
  NEXT_PUBLIC_SITE_URL: process.env.NEXT_PUBLIC_SITE_URL,
});
