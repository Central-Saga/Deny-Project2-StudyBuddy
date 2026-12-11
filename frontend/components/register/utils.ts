export function getApiError(
  data: unknown,
  fallback: string
): string {
  if (
    typeof data !== 'object' ||
    data === null
  ) {
    return fallback;
  }
const response = data as {
    message?: string;
    errors?: Record<string, string[]>;
  };
if (response.errors) {
    const firstError =
      Object.values(response.errors)[0];
if (
      Array.isArray(firstError) &&
      firstError.length > 0
    ) {
      return firstError[0];
    }
  }
return response.message || fallback;
}
