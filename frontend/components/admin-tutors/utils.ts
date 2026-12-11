export function getStoredToken(): string {
  return "cookie";
}

export function clearAuthStorage(): void {
  // Sesi dikelola oleh httpOnly cookie di server.
}

export function formatDateTime(
  value?: string | null
): string {
  if (!value) return '-';

  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return '-';

  return new Intl.DateTimeFormat('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  }).format(date);
}

export function formatTime(value?: string | null) {
  return value ? value.slice(0, 5) : '-';
}

export function getInitials(name: string): string {
  return name
    .trim()
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0])
    .join('')
    .toUpperCase();
}

export function getDayName(dayOfWeek: number): string {
  const days = [
    'Minggu',
    'Senin',
    'Selasa',
    'Rabu',
    'Kamis',
    'Jumat',
    'Sabtu',
  ];

  return days[dayOfWeek] ?? '-';
}

export function getProficiencyLabel(
  value?: string | null
): string {
  switch (value) {
    case 'beginner':
      return 'Pemula';
    case 'intermediate':
      return 'Menengah';
    case 'advanced':
      return 'Mahir';
    default:
      return value || 'Mahir';
  }
}
