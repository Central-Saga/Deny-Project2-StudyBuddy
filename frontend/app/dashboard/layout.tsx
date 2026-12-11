import type { ReactNode } from 'react';
import { requireServerSession } from '@/lib/server-auth';
import DashboardLayoutClient from './DashboardLayoutClient';

export default async function DashboardLayout({
  children,
}: Readonly<{
  children: ReactNode;
}>) {
  await requireServerSession('user');

  return <DashboardLayoutClient>{children}</DashboardLayoutClient>;
}
