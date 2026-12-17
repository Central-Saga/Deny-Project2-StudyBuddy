import { createPageMetadata } from '@/lib/metadata';
import LoginClientLoader from '@/components/login/LoginClientLoader';

export const dynamic = 'force-dynamic';

export const metadata = createPageMetadata({ title: 'Masuk', description: 'Masuk ke akun Study Buddy.', path: '/login' });

export default function Page() {
  return <LoginClientLoader />;
}
