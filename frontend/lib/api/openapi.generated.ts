/**
 * AUTO-GENERATED from docs/openapi.yaml by frontend/scripts/generate-openapi-types.mjs.
 * Do not edit manually. Run `npm --prefix frontend run openapi:types` to regenerate.
 */

export interface OpenApiSchemas {
  MessageResponse: {
    message?: string;
    data?: unknown | null;
  };
  ErrorEnvelope: {
    message?: string;
    errors?: Record<string, Array<string>>;
  };
  RegisterRequest: {
    name: string;
    email: string;
    password: string;
    password_confirmation: string;
  };
  LoginRequest: {
    email: string;
    password: string;
  };
  UpdateProfileRequest: {
    name?: string;
    bio?: string | null;
    phone_number?: string | null;
    university?: string | null;
    major?: string | null;
  };
  StoreGroupRequest: {
    subject_id: number;
    name: string;
    description?: string | null;
    max_members: number;
    is_private?: boolean;
  };
  UpdateGroupRequest: {
    name?: string;
    description?: string | null;
    max_members?: number;
    is_private?: boolean;
  };
  StoreStudySessionRequest: {
    study_group_id: number;
    title: string;
    description?: string | null;
    meeting_link?: string | null;
    max_participants: number;
    scheduled_at: string;
    duration_minutes: number;
  };
  StoreMaterialReportRequest: {
    reason: string;
  };
  StoreQuizRequest: {
    subject_id?: number | null;
    title: string;
    description?: string | null;
    duration_minutes?: number | null;
    max_attempts?: number | null;
    pass_score?: number;
    is_published?: boolean;
    questions: Array<Record<string, unknown>>;
  };
  SaveTutorProfileRequest: {
    bio?: string | null;
    hourly_rate?: number | null;
    subject_ids: Array<number>;
    format_online: boolean;
    format_offline: boolean;
    availability: Array<{
      day_of_week: number;
      start_time: string;
      end_time: string;
    }>;
  };
  StoreTutoringRequest: {
    tutor_profile_id: number;
    subject_id: number;
    topic: string;
    notes?: string | null;
    scheduled_at: string;
    duration_minutes: number;
  };
  StoreTutoringReviewRequest: {
    rating: number;
    comment?: string | null;
  };
  Subject: {
    id: number;
    code?: string | null;
    name: string;
  };
  User: {
    id: number;
    name: string;
    email: string;
    role: "admin" | "user";
    account_status: "active" | "suspended";
    bio?: string | null;
    last_active_at?: string | null;
  };
  AuthResponse: {
    message?: string;
    user?: OpenApiSchemas['User'];
  };
  StudyGroup: {
    id: number;
    creator_id?: number;
    subject_id?: number | null;
    name: string;
    slug?: string;
    description?: string | null;
    max_members?: number;
    is_private?: boolean;
  };
  StudyGroupEnvelope: {
    message?: string;
    data?: OpenApiSchemas['StudyGroup'];
  };
  StudyGroupListResponse: {
    data: Array<OpenApiSchemas['StudyGroup']>;
  };
  StudySession: {
    id: number;
    host_id: number;
    study_group_id: number | null;
    subject_id: number | null;
    title: string;
    max_participants: number;
    duration_minutes: number;
    scheduled_at: string;
    status: "scheduled" | "ongoing" | "completed" | "cancelled";
  };
  StudySessionEnvelope: {
    message?: string;
    data?: OpenApiSchemas['StudySession'];
  };
  StudySessionListResponse: {
    message?: string;
    data: Array<OpenApiSchemas['StudySession']>;
  };
  Material: {
    id: number;
    user_id?: number;
    title: string;
    subject?: string;
    description?: string | null;
    file_type?: string;
    file_size?: number;
  };
  MaterialListResponse: {
    data: Array<OpenApiSchemas['Material']>;
  };
  Quiz: {
    id: number;
    title: string;
    duration_minutes?: number | null;
    max_attempts?: number | null;
    pass_score?: number;
    is_published?: boolean;
  };
  TutorProfile: {
    id: number;
    user_id: number;
    bio?: string | null;
    hourly_rate?: number;
    is_verified?: boolean;
    status?: "active" | "inactive";
    rating_avg?: number;
    reviews_count?: number;
    format_online?: boolean;
    format_offline?: boolean;
  };
  NotificationItem: {
    id: string;
    type: string;
    read_at?: string | null;
    created_at?: string;
  };
  NotificationListResponse: {
    notifications: Array<OpenApiSchemas['NotificationItem']>;
    unread_count: number;
  };
  AdminDashboardStats: {
    total_users: number;
    active_users: number;
    suspended_users: number;
    total_groups: number;
    total_sessions: number;
    total_materials: number;
    total_quizzes: number;
    published_quizzes: number;
    total_tutors: number;
    verified_tutors: number;
    total_material_reports: number;
    pending_material_reports: number;
  };
  AdminDashboardResponse: {
    stats: OpenApiSchemas['AdminDashboardStats'];
  };
}

export interface OpenApiPaths {
  '/api/v1/health': 'GET';
  '/api/v1/health/ready': 'GET';
  '/api/v1/register': 'POST';
  '/api/v1/login': 'POST';
  '/api/v1/me': 'GET';
  '/api/v1/logout': 'POST';
  '/api/v1/subjects': 'GET';
  '/api/v1/profile': 'PUT' | 'PATCH';
  '/api/v1/profile/avatar': 'POST';
  '/api/v1/groups': 'GET' | 'POST';
  '/api/v1/groups/{group}': 'GET' | 'PUT' | 'PATCH' | 'DELETE';
  '/api/v1/groups/{group}/toggle-join': 'POST';
  '/api/v1/groups/{group}/members/{member}/status': 'PATCH';
  '/api/v1/study-sessions': 'GET' | 'POST';
  '/api/v1/study-sessions/{studySession}': 'GET' | 'PUT' | 'PATCH' | 'DELETE';
  '/api/v1/study-sessions/{studySession}/join': 'POST';
  '/api/v1/study-sessions/{studySession}/leave': 'POST';
  '/api/v1/materials': 'GET' | 'POST';
  '/api/v1/materials/{material}': 'GET' | 'PUT' | 'PATCH' | 'DELETE';
  '/api/v1/materials/{material}/download': 'GET';
  '/api/v1/materials/{material}/reports': 'POST';
  '/api/v1/material-reports': 'GET';
  '/api/v1/quizzes': 'GET' | 'POST';
  '/api/v1/quizzes/{quiz}': 'GET' | 'PUT' | 'PATCH' | 'DELETE';
  '/api/v1/quizzes/{quiz}/attempts': 'POST';
  '/api/v1/quizzes/{quiz}/attempts/{attempt}/submit': 'POST';
  '/api/v1/tutoring/tutors': 'GET';
  '/api/v1/tutoring/profile/me': 'GET';
  '/api/v1/tutoring/profile': 'POST' | 'PUT' | 'PATCH';
  '/api/v1/tutoring/profile/status': 'PUT' | 'PATCH';
  '/api/v1/tutoring/requests': 'GET' | 'POST';
  '/api/v1/tutoring/requests/{id}/status': 'PUT' | 'PATCH';
  '/api/v1/tutoring/requests/{id}/session': 'PUT' | 'PATCH';
  '/api/v1/tutoring/requests/{tutoringRequest}/reviews': 'POST';
  '/api/v1/tutoring/tutors/{tutorProfile}/reviews': 'GET';
  '/api/v1/buddies': 'GET';
  '/api/v1/buddies/{id}': 'GET';
  '/api/v1/buddies/{id}/connect': 'POST';
  '/api/v1/buddy-connections': 'GET';
  '/api/v1/buddy-connections/{connection}/accept': 'PATCH';
  '/api/v1/buddy-connections/{connection}/reject': 'PATCH';
  '/api/v1/buddy-connections/{connection}': 'DELETE';
  '/api/v1/notifications': 'GET';
  '/api/v1/notifications/{id}/read': 'PATCH';
  '/api/v1/notifications/read-all': 'POST';
  '/api/v1/admin/dashboard': 'GET';
  '/api/v1/admin/users': 'GET';
  '/api/v1/admin/users/{user}': 'GET';
  '/api/v1/admin/users/{user}/status': 'PATCH';
  '/api/v1/admin/groups': 'GET';
  '/api/v1/admin/groups/{group}': 'GET';
  '/api/v1/admin/tutors': 'GET';
  '/api/v1/admin/tutors/{tutorProfile}': 'GET';
  '/api/v1/admin/tutors/{tutorProfile}/verification': 'PATCH';
  '/api/v1/admin/quizzes': 'GET';
  '/api/v1/admin/quizzes/{quiz}': 'GET';
  '/api/v1/admin/quizzes/{quiz}/disable': 'POST';
  '/api/v1/admin/quizzes/{quiz}/restore': 'POST';
  '/api/v1/admin/material-reports': 'GET';
  '/api/v1/admin/material-reports/{report}': 'GET' | 'PATCH';
  '/api/v1/admin/material-reports/{report}/download': 'GET';
  '/api/v1/admin/material-reports/{report}/remove-material': 'POST';
  '/api/v1/admin/material-reports/{report}/restore-material': 'POST';
}

export type OpenApiSchemaName = keyof OpenApiSchemas;
export type OpenApiPath = keyof OpenApiPaths;
