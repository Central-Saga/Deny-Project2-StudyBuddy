import { z } from 'zod';
import type { DashboardStats } from '@/components/admin-home/types';

const recordSchema = z.record(z.string(), z.unknown());

function asRecord(value: unknown): Record<string, unknown> | null {
  const parsed = recordSchema.safeParse(value);
  return parsed.success ? parsed.data : null;
}
import { EMPTY_STATS } from '@/components/admin-home/types';

export function getStoredToken(): string {
  return "cookie";
}

export function clearAuthStorage(): void {
  // Sesi dikelola oleh httpOnly cookie di server.
}

export function toNumber(value: unknown): number {
  const parsed = Number(value);

  return Number.isFinite(parsed)
    ? parsed
    : 0;
}

export function normalizeStats(
  payload: unknown
): DashboardStats {
  const root = asRecord(payload);

  if (!root) {
    return EMPTY_STATS;
  }

  const data = asRecord(root.data);
  const nestedStats = data ? asRecord(data.stats) : null;
  const directStats = asRecord(root.stats);

  const source =
    nestedStats ||
    directStats ||
    data ||
    root;

  return {
    total_users: toNumber(
      source.total_users
    ),
    active_users: toNumber(
      source.active_users
    ),
    suspended_users: toNumber(
      source.suspended_users
    ),
    total_groups: toNumber(
      source.total_groups
    ),
    total_sessions: toNumber(
      source.total_sessions
    ),
    total_materials: toNumber(
      source.total_materials
    ),
    total_quizzes: toNumber(
      source.total_quizzes
    ),
    published_quizzes: toNumber(
      source.published_quizzes
    ),
    total_tutors: toNumber(
      source.total_tutors
    ),
    verified_tutors: toNumber(
      source.verified_tutors
    ),
    total_material_reports: toNumber(
      source.total_material_reports
    ),
    pending_material_reports: toNumber(
      source.pending_material_reports
    ),
  };
}

export function percentage(
  part: number,
  total: number
): number {
  if (total <= 0) {
    return 0;
  }

  return Math.min(
    100,
    Math.max(
      0,
      Math.round((part / total) * 100)
    )
  );
}
