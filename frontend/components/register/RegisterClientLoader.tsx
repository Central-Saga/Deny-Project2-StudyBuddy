'use client';

import dynamic from 'next/dynamic';

function RegisterSkeleton() {
  return (
    <div
      className="min-h-screen w-full bg-gradient-to-br from-blue-50 via-white to-indigo-50 flex items-center justify-center p-4"
      aria-busy="true"
      aria-label="Memuat halaman pendaftaran"
    >
      <div className="w-full max-w-md min-h-[560px] rounded-2xl border border-gray-100 bg-white/90 p-8 shadow-xl" />
    </div>
  );
}

const RegisterClient = dynamic(() => import('./RegisterClient'), {
  ssr: false,
  loading: () => <RegisterSkeleton />,
});

export default function RegisterClientLoader() {
  return <RegisterClient />;
}
