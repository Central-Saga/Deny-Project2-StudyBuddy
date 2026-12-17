import { createPageMetadata } from '@/lib/metadata';
import RegisterClientLoader from '@/components/register/RegisterClientLoader';

export const dynamic = 'force-dynamic';

export const metadata = createPageMetadata({ title: 'Daftar', description: 'Buat akun Study Buddy baru.', path: '/register' });

export default function Page() {
  return <RegisterClientLoader />;
}
