'use client';

interface FieldErrorProps {
  id?: string;
  field: string;
  message?: string;
}

export default function FieldError({ id, field, message }: FieldErrorProps) {
  if (!message) {
    return null;
  }

  return (
    <p
      id={id ?? `${field}-error`}
      role="alert"
      data-field-error={field}
      className="mt-1 text-xs font-medium text-red-600"
    >
      {message}
    </p>
  );
}
