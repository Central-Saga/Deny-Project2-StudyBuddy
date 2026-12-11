import type { z } from 'zod';
import type {
  authResponseSchema,
  materialSchema,
  notificationListResponseSchema,
  quizSchema,
  studyGroupSchema,
  studySessionSchema,
  subjectSchema,
  tutorProfileSchema,
  userSchema,
} from '@/lib/schemas';
import type { OpenApiPath, OpenApiPaths, OpenApiSchemaName, OpenApiSchemas } from './openapi.generated';

export type { OpenApiPath, OpenApiPaths, OpenApiSchemaName, OpenApiSchemas };

export type ApiUser = OpenApiSchemas['User'];
export type ApiAuthResponse = OpenApiSchemas['AuthResponse'];
export type ApiSubject = OpenApiSchemas['Subject'];
export type ApiStudyGroup = OpenApiSchemas['StudyGroup'];
export type ApiStudySession = OpenApiSchemas['StudySession'];
export type ApiMaterial = OpenApiSchemas['Material'];
export type ApiQuiz = OpenApiSchemas['Quiz'];
export type ApiTutorProfile = OpenApiSchemas['TutorProfile'];
export type ApiNotificationListResponse = OpenApiSchemas['NotificationListResponse'];
export type ApiAdminDashboardStats = OpenApiSchemas['AdminDashboardStats'];

/**
 * Compile-time contract assertions verifying that OpenAPI schema types
 * remain assignable to the corresponding runtime Zod boundary schemas.
 */
type AssertAssignable<T, U extends T> = readonly [T, U];

export type OpenApiZodSyncAssertions = [
  AssertAssignable<z.infer<typeof userSchema>, ApiUser>,
  AssertAssignable<z.infer<typeof authResponseSchema>, ApiAuthResponse>,
  AssertAssignable<z.infer<typeof subjectSchema>, ApiSubject>,
  AssertAssignable<z.infer<typeof studyGroupSchema>, ApiStudyGroup>,
  AssertAssignable<z.infer<typeof studySessionSchema>, ApiStudySession>,
  AssertAssignable<z.infer<typeof materialSchema>, ApiMaterial>,
  AssertAssignable<z.infer<typeof quizSchema>, ApiQuiz>,
  AssertAssignable<z.infer<typeof tutorProfileSchema>, ApiTutorProfile>,
  AssertAssignable<z.infer<typeof notificationListResponseSchema>, ApiNotificationListResponse>,
];
