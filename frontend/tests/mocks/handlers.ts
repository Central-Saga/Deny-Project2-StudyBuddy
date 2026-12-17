import { http, HttpResponse, type HttpHandler } from 'msw';

export const MOCK_API_BASE = 'http://localhost:8000/api/v1';

export interface MockUser {
  id: number;
  name: string;
  email: string;
  role: 'user' | 'admin';
  account_status: 'active' | 'suspended';
  email_verified_at?: string | null;
}

export const defaultStudentUser: MockUser = {
  id: 2,
  name: 'Budi Santoso',
  email: 'budi@example.com',
  role: 'user',
  account_status: 'active',
  email_verified_at: '2026-01-01T00:00:00.000Z',
};

export const defaultAdminUser: MockUser = {
  id: 1,
  name: 'Admin StudyBuddy',
  email: 'admin@studybuddy.test',
  role: 'admin',
  account_status: 'active',
  email_verified_at: '2026-01-01T00:00:00.000Z',
};

export const defaultSubjects = [
  { id: 1, name: 'Algoritma & Pemrograman', code: 'CS101' },
  { id: 2, name: 'Basis Data', code: 'CS202' },
];

export const defaultGroups = [
  {
    id: 10,
    name: 'Grup Algoritma A',
    description: 'Diskusi mingguan struktur data dan algoritma.',
    subject_id: 1,
    max_members: 10,
    members_count: 3,
    is_private: false,
  },
];

export const defaultMaterials = [
  {
    id: 20,
    title: 'Ringkasan Graph & BFS',
    subject: 'Algoritma & Pemrograman',
    description: 'Catatan kuliah graf berarah dan tak berarah.',
    file_type: 'pdf',
    file_size: 102400,
  },
];

export const defaultQuizzes = [
  {
    id: 30,
    title: 'Kuis Kompleksitas Waktu',
    duration_minutes: 30,
    pass_score: 70,
    is_active: true,
  },
];

export const defaultNotifications = [
  {
    id: 'notif-1',
    type: 'session_reminder',
    read_at: null,
    created_at: '2026-12-17T01:00:00.000Z',
    data: {
      title: 'Sesi Belajar Dimulai Sebentar Lagi',
      message: 'Sesi Algoritma dimulai pukul 19:00 WIB.',
    },
  },
];

export function createValidationErrorResponse(
  errors: Record<string, string[]>,
  message = 'Data yang dikirim tidak valid.'
): Response {
  return HttpResponse.json(
    {
      success: false,
      message,
      errors,
    },
    { status: 422 }
  );
}

export function createHttpErrorResponse(
  status: number,
  message: string
): Response {
  return HttpResponse.json(
    {
      success: false,
      message,
    },
    { status }
  );
}

export const handlers: HttpHandler[] = [
  http.get('*/api/v1/me', () =>
    HttpResponse.json({
      success: true,
      user: defaultStudentUser,
    })
  ),

  http.post('*/api/v1/login', async ({ request }) => {
    const body = (await request.json().catch(() => ({}))) as {
      email?: string;
      password?: string;
    };

    if (body.email === defaultAdminUser.email && body.password === 'StudyBuddySeed123!') {
      return HttpResponse.json({
        success: true,
        message: 'Login berhasil.',
        user: defaultAdminUser,
      });
    }

    if (body.email === defaultStudentUser.email && body.password === 'StudyBuddySeed123!') {
      return HttpResponse.json({
        success: true,
        message: 'Login berhasil.',
        user: defaultStudentUser,
      });
    }

    return createHttpErrorResponse(401, 'Email atau password salah.');
  }),

  http.post('*/api/v1/register', async ({ request }) => {
    const body = (await request.json().catch(() => ({}))) as {
      name?: string;
      email?: string;
      password?: string;
    };

    if (body.email === defaultStudentUser.email) {
      return createValidationErrorResponse(
        { email: ['Email sudah terdaftar di sistem.'] },
        'Validasi pendaftaran gagal.'
      );
    }

    return HttpResponse.json(
      {
        success: true,
        message: 'Pendaftaran berhasil.',
        user: {
          id: 99,
          name: body.name ?? 'Mahasiswa Baru',
          email: body.email ?? 'baru@example.com',
          role: 'user',
          account_status: 'active',
        },
      },
      { status: 201 }
    );
  }),

  http.post('*/api/v1/logout', () =>
    HttpResponse.json({
      success: true,
      message: 'Berhasil keluar.',
    })
  ),

  http.get('*/api/v1/subjects', () =>
    HttpResponse.json({
      success: true,
      data: defaultSubjects,
    })
  ),

  http.get('*/api/v1/groups', () =>
    HttpResponse.json({
      success: true,
      data: defaultGroups,
    })
  ),

  http.post('*/api/v1/groups', async ({ request }) => {
    const body = (await request.json().catch(() => ({}))) as Record<string, unknown>;
    return HttpResponse.json(
      {
        success: true,
        message: 'Grup berhasil dibuat.',
        data: {
          id: 11,
          name: typeof body.name === 'string' ? body.name : 'Grup Baru',
          subject_id: Number(body.subject_id ?? 1),
          max_members: Number(body.max_members ?? 10),
        },
      },
      { status: 201 }
    );
  }),

  http.put('*/api/v1/groups/:id', async ({ params, request }) => {
    const body = (await request.json().catch(() => ({}))) as Record<string, unknown>;
    return HttpResponse.json({
      success: true,
      message: 'Grup berhasil diperbarui.',
      data: {
        id: Number(params.id),
        name: typeof body.name === 'string' ? body.name : 'Grup Diperbarui',
      },
    });
  }),

  http.patch('*/api/v1/groups/:id', async ({ params, request }) => {
    const body = (await request.json().catch(() => ({}))) as Record<string, unknown>;
    return HttpResponse.json({
      success: true,
      message: 'Status grup berhasil diperbarui.',
      data: {
        id: Number(params.id),
        ...body,
      },
    });
  }),

  http.delete('*/api/v1/groups/:id', () =>
    HttpResponse.json({
      success: true,
      message: 'Grup berhasil dihapus.',
    })
  ),

  http.get('*/api/v1/study-sessions', () =>
    HttpResponse.json({
      success: true,
      data: [],
    })
  ),

  http.get('*/api/v1/materials', () =>
    HttpResponse.json({
      success: true,
      data: defaultMaterials,
    })
  ),

  http.get('*/api/v1/quizzes', () =>
    HttpResponse.json({
      success: true,
      data: defaultQuizzes,
    })
  ),

  http.get('*/api/v1/tutoring/tutors', () =>
    HttpResponse.json({
      success: true,
      data: [],
    })
  ),

  http.get('*/api/v1/notifications', () =>
    HttpResponse.json({
      success: true,
      data: defaultNotifications,
    })
  ),

  http.get('*/api/v1/health/ready', () =>
    HttpResponse.json({
      status: 'ok',
      checks: {
        database: { status: 'ok' },
        cache: { status: 'ok' },
        queue: { status: 'ok' },
      },
    })
  ),
];
