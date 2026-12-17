import http from 'node:http';

const PORT = Number(process.env.MOCK_API_PORT ?? 3208);

const STUDENT_USER = {
  id: 2,
  name: 'Budi Santoso',
  email: 'budi@example.com',
  role: 'user',
  account_status: 'active',
  email_verified_at: '2026-01-01T00:00:00.000Z',
};

const ADMIN_USER = {
  id: 1,
  name: 'Admin StudyBuddy',
  email: 'admin@studybuddy.test',
  role: 'admin',
  account_status: 'active',
  email_verified_at: '2026-01-01T00:00:00.000Z',
};

function sendJson(res, status, payload, extraHeaders = {}) {
  res.writeHead(status, {
    'Content-Type': 'application/json',
    ...extraHeaders,
  });
  res.end(JSON.stringify(payload));
}

const server = http.createServer((req, res) => {
  const url = new URL(req.url ?? '/', `http://127.0.0.1:${PORT}`);
  const pathname = url.pathname;
  const cookie = String(req.headers.cookie ?? '');

  if (pathname === '/api/v1/health') {
    sendJson(res, 200, { status: 'ok' });
    return;
  }

  if (pathname === '/api/v1/me') {
    if (cookie.includes('studybuddy_auth_token=valid-admin-token')) {
      sendJson(res, 200, { success: true, user: ADMIN_USER });
      return;
    }
    if (cookie.includes('studybuddy_auth_token=valid-user-token')) {
      sendJson(res, 200, { success: true, user: STUDENT_USER });
      return;
    }
    sendJson(res, 401, { success: false, message: 'Unauthenticated.' });
    return;
  }

  if (pathname === '/api/v1/login' && req.method === 'POST') {
    let raw = '';
    req.on('data', (chunk) => {
      raw += chunk;
    });
    req.on('end', () => {
      let body = {};
      try {
        body = JSON.parse(raw || '{}');
      } catch {
        body = {};
      }
      if (body.email === ADMIN_USER.email && body.password === 'StudyBuddySeed123!') {
        sendJson(
          res,
          200,
          { success: true, message: 'Login berhasil.', user: ADMIN_USER },
          {
            'Set-Cookie':
              'studybuddy_auth_token=valid-admin-token; Path=/; HttpOnly; SameSite=Lax',
          }
        );
        return;
      }
      if (body.email === STUDENT_USER.email && body.password === 'StudyBuddySeed123!') {
        sendJson(
          res,
          200,
          { success: true, message: 'Login berhasil.', user: STUDENT_USER },
          {
            'Set-Cookie':
              'studybuddy_auth_token=valid-user-token; Path=/; HttpOnly; SameSite=Lax',
          }
        );
        return;
      }
      sendJson(res, 401, { success: false, message: 'Email atau password salah.' });
    });
    return;
  }

  if (pathname === '/api/v1/notifications') {
    sendJson(res, 200, { success: true, data: [], unread_count: 0 });
    return;
  }

  if (pathname === '/api/v1/admin/dashboard') {
    sendJson(res, 200, {
      success: true,
      data: {
        total_users: 12,
        active_users: 11,
        suspended_users: 1,
        total_groups: 4,
        total_tutors: 3,
        verified_tutors: 2,
        pending_tutors: 1,
        total_quizzes: 5,
        pending_reports: 0,
      },
    });
    return;
  }

  if (pathname.startsWith('/api/v1/')) {
    sendJson(res, 200, { success: true, data: [] });
    return;
  }

  sendJson(res, 404, { success: false, message: 'Not found' });
});

server.listen(PORT, '127.0.0.1', () => {
  console.log(`E2E Mock API server listening on http://127.0.0.1:${PORT}`);
});
