import { z } from 'zod';

export class ApiResponseValidationError extends Error {
  public readonly issues: z.ZodIssue[];
  public readonly endpoint?: string;
  public readonly status?: number;

  constructor(
    issues: z.ZodIssue[],
    context?: { endpoint?: string; status?: number; message?: string }
  ) {
    const firstIssue = issues[0];
    const pathText =
      firstIssue && firstIssue.path.length > 0
        ? firstIssue.path.join('.')
        : 'root';
    const detail = firstIssue
      ? `${pathText}: ${firstIssue.message}`
      : 'payload tidak valid';

    super(
      context?.message ??
        `Respons API tidak sesuai kontrak skema${
          context?.endpoint ? ` (${context.endpoint})` : ''
        }: ${detail}`
    );

    this.name = 'ApiResponseValidationError';
    this.issues = issues;
    this.endpoint = context?.endpoint;
    this.status = context?.status;
  }
}

export const apiValidationErrorsSchema = z.record(
  z.string(),
  z.union([z.array(z.string()), z.string()])
);

export const apiStringArrayErrorsSchema = z.record(
  z.string(),
  z.array(z.string())
);

export function typedZodSchema<T>(baseSchema: z.ZodType): z.ZodType<T> {
  return z.custom<T>((value) => baseSchema.safeParse(value).success, {
    message: 'Payload tidak sesuai kontrak skema domain.',
  });
}

export const apiMessageWithErrorsSchema = z
  .object({
    success: z.boolean().optional(),
    message: z.string().optional(),
    data: z.unknown().optional(),
    errors: apiStringArrayErrorsSchema.optional(),
  })
  .passthrough();

export const apiErrorEnvelopeSchema = z
  .object({
    success: z.boolean().optional(),
    message: z.string().nullable().optional(),
    data: z.unknown().optional(),
    errors: apiValidationErrorsSchema.nullable().optional(),
  })
  .passthrough();

export type ApiErrorEnvelope = z.infer<typeof apiErrorEnvelopeSchema>;

export const apiMessageResponseSchema = z
  .object({
    success: z.boolean().optional(),
    message: z.string().optional(),
    data: z.unknown().optional(),
    errors: apiValidationErrorsSchema.nullable().optional(),
  })
  .passthrough();

export type ApiMessageResponse = z.infer<typeof apiMessageResponseSchema>;

export function apiEnvelopeSchema<T extends z.ZodTypeAny>(dataSchema: T) {
  return z
    .object({
      success: z.boolean().optional(),
      message: z.string().optional(),
      data: dataSchema,
      errors: apiValidationErrorsSchema.nullable().optional(),
    })
    .passthrough();
}

export function apiDataOrDirectSchema<T extends z.ZodTypeAny>(dataSchema: T) {
  return z.union([dataSchema, apiEnvelopeSchema(dataSchema)]);
}

export function parseApiPayload<T>(
  schema: z.ZodType<T>,
  payload: unknown,
  context?: { endpoint?: string; status?: number }
): T {
  const result = schema.safeParse(payload);

  if (!result.success) {
    throw new ApiResponseValidationError(result.error.issues, context);
  }

  return result.data;
}

export function safeParseApiPayload<T>(
  schema: z.ZodType<T>,
  payload: unknown
): T | null {
  const result = schema.safeParse(payload);
  return result.success ? result.data : null;
}

export async function readValidatedJson<T>(
  response: Response,
  schema: z.ZodType<T>,
  endpoint?: string
): Promise<T> {
  let raw: unknown;

  try {
    raw = await response.json();
  } catch {
    throw new ApiResponseValidationError(
      [
        {
          code: 'custom',
          path: [],
          message: 'Body respons bukan JSON yang valid.',
        },
      ],
      { endpoint, status: response.status }
    );
  }

  return parseApiPayload(schema, raw, {
    endpoint,
    status: response.status,
  });
}

export async function readErrorPayload(
  response: Response
): Promise<ApiErrorEnvelope | null> {
  try {
    const raw: unknown = await response.json();
    const parsed = apiErrorEnvelopeSchema.safeParse(raw);
    return parsed.success ? parsed.data : null;
  } catch {
    return null;
  }
}

export async function readOptionalValidatedJson<T>(
  response: Response,
  schema: z.ZodType<T>,
  fallback: T,
  endpoint?: string
): Promise<T> {
  let raw: unknown;

  try {
    raw = await response.json();
  } catch {
    return fallback;
  }

  const result = schema.safeParse(raw);
  if (!result.success) {
    if (response.ok) {
      throw new ApiResponseValidationError(result.error.issues, {
        endpoint,
        status: response.status,
      });
    }
    return fallback;
  }

  return result.data;
}
