import type { ReactNode } from 'react';
import { requireServerSession } from '@/lib/server-auth';
import AdminLayoutClient from './AdminLayoutClient';

export default async function AdminLayout({
  children,
}: Readonly<{
  children: ReactNode;
}>) {
  await requireServerSession('admin');

  return <AdminLayoutClient>{children}</AdminLayoutClient>;
}
