import { z } from 'zod';
import { apiEnvelopeSchema } from './common';

export const learningStyleSchema = z.enum([
  'Visual',
  'Diskusi',
  'Membaca Mandiri',
  'Praktik Soal',
]);

export const userRoleSchema = z.enum(['user', 'admin']);
export const accountStatusSchema = z.enum(['active', 'suspended']);

export const userProfileSchema = z
  .object({
    bio: z.string().nullable().optional(),
    avatar_url: z.string().nullable().optional(),
    phone_number: z.string().nullable().optional(),
    university: z.string().nullable().optional(),
    major: z.string().nullable().optional(),
    github_url: z.string().nullable().optional(),
    linkedin_url: z.string().nullable().optional(),
  })
  .passthrough();

export const subjectSchema = z
  .object({
    id: z.number(),
    code: z.string().nullable().optional(),
    name: z.string(),
    proficiency_level: z
      .enum(['beginner', 'intermediate', 'advanced'])
      .optional(),
    type: z.enum(['learning', 'teaching']).optional(),
  })
  .passthrough();

export const availabilitySchema = z
  .object({
    id: z.number().optional(),
    day_of_week: z.number().int().min(0).max(6),
    start_time: z.string(),
    end_time: z.string(),
    timezone: z.string().nullable().optional(),
    is_recurring: z.boolean().optional(),
  })
  .passthrough();

export const userSchema = z
  .object({
    id: z.number(),
    name: z.string(),
    email: z.string(),
    role: userRoleSchema,
    account_status: accountStatusSchema,
    course: z.string().nullable().optional(),
    skills: z.array(z.string()).optional(),
    learning_styles: z.array(learningStyleSchema).optional(),
    subjects: z.array(subjectSchema).optional(),
    availabilities: z.array(availabilitySchema).optional(),
    last_active_at: z.string().nullable().optional(),
    bio: z.string().nullable().optional(),
    profile: userProfileSchema.nullable().optional(),
    created_at: z.string().nullable().optional(),
  })
  .passthrough();

export const authResponseSchema = z
  .object({
    message: z.string().optional(),
    access_token: z.string().optional(),
    token_type: z.string().optional(),
    user: userSchema.optional(),
    data: z.unknown().optional(),
    errors: z
      .record(z.string(), z.union([z.array(z.string()), z.string()]))
      .nullable()
      .optional(),
  })
  .passthrough();

export const buddySchema = userSchema.extend({
  match_score: z.number().optional(),
  matched_subjects: z.array(subjectSchema).optional(),
  availability_match: z.boolean().optional(),
  learning_style_match: z.boolean().optional(),
  is_connected: z.boolean().optional(),
  connection_id: z.number().nullable().optional(),
  connection_status: z.enum(['pending', 'accepted']).nullable().optional(),
  connection_direction: z.enum(['incoming', 'outgoing']).nullable().optional(),
});

export const relatedGroupSummarySchema = z
  .object({
    id: z.number(),
    name: z.string(),
    slug: z.string().nullable().optional(),
    description: z.string().nullable().optional(),
    max_members: z.number().optional(),
    members_count: z.number().optional(),
    is_private: z.boolean().optional(),
    is_full: z.boolean().optional(),
    membership_status: z.string().nullable().optional(),
    subject: subjectSchema.nullable().optional(),
  })
  .passthrough();

export const buddyDetailSchema = buddySchema.extend({
  related_groups: z.array(relatedGroupSummarySchema).optional(),
});

export const studyGroupSchema = z
  .object({
    id: z.number(),
    name: z.string(),
    slug: z.string().nullable().optional(),
    description: z.string().nullable().optional(),
    max_members: z.number().optional(),
    is_private: z.boolean().optional(),
    subject: subjectSchema.nullable().optional(),
    subject_id: z.number().nullable().optional(),
  })
  .passthrough();

export const studySessionStatusSchema = z.enum([
  'scheduled',
  'ongoing',
  'completed',
  'cancelled',
]);

export const studySessionSchema = z
  .object({
    id: z.number(),
    host_id: z.number(),
    study_group_id: z.number().nullable(),
    subject_id: z.number().nullable(),
    title: z.string(),
    description: z.string().nullable().optional(),
    meeting_link: z.string().nullable().optional(),
    max_participants: z.number(),
    scheduled_at: z.string(),
    duration_minutes: z.number(),
    status: studySessionStatusSchema,
    participants_count: z.number().optional(),
    study_group: studyGroupSchema.nullable().optional(),
    subject: subjectSchema.nullable().optional(),
  })
  .passthrough();

export const materialSchema = z
  .object({
    id: z.number(),
    group_id: z.number().optional(),
    uploaded_by: z.number().optional(),
    title: z.string(),
    file_path: z.string().optional(),
    file_type: z.string().optional(),
    file_size: z.number().optional(),
    created_at: z.string().optional(),
    updated_at: z.string().optional(),
  })
  .passthrough();

export const quizOptionSchema = z
  .object({
    id: z.number().optional(),
    option_text: z.string(),
    is_correct: z.boolean().optional(),
  })
  .passthrough();

export const quizQuestionSchema = z
  .object({
    id: z.number().optional(),
    question_text: z.string(),
    question_type: z.enum(['multiple_choice', 'true_false', 'essay']),
    points: z.number().optional(),
    options: z.array(quizOptionSchema).optional(),
  })
  .passthrough();

export const quizSchema = z
  .object({
    id: z.number(),
    title: z.string(),
    description: z.string().nullable().optional(),
    duration_minutes: z.number().nullable().optional(),
    max_attempts: z.number().nullable().optional(),
    pass_score: z.number().optional(),
    is_published: z.boolean().optional(),
    questions: z.array(quizQuestionSchema).optional(),
  })
  .passthrough();

export const tutorProfileSchema = z
  .object({
    id: z.number(),
    user_id: z.number(),
    bio: z.string().nullable().optional(),
    hourly_rate: z.union([z.number(), z.string()]).optional(),
    is_verified: z.boolean().optional(),
    status: z.enum(['active', 'inactive']).optional(),
    rating_avg: z.union([z.number(), z.string()]).optional(),
    reviews_count: z.number().optional(),
    format_online: z.boolean().optional(),
    format_offline: z.boolean().optional(),
  })
  .passthrough();

export const tutoringRequestSchema = z
  .object({
    id: z.number(),
    student_id: z.number().optional(),
    tutor_profile_id: z.number().optional(),
    subject_id: z.number().optional(),
    topic: z.string(),
    scheduled_at: z.string(),
    duration_minutes: z.number(),
    status: z.enum([
      'pending',
      'accepted',
      'rejected',
      'completed',
      'cancelled',
    ]),
  })
  .passthrough();

export const tutoringReviewSchema = z
  .object({
    id: z.number(),
    rating: z.number().int().min(1).max(5),
    comment: z.string().nullable().optional(),
  })
  .passthrough();

export const notificationSchema = z
  .object({
    id: z.string(),
    type: z.string(),
    data: z.record(z.string(), z.unknown()).optional(),
    read_at: z.string().nullable().optional(),
    created_at: z.string().optional(),
  })
  .passthrough();

export const notificationListResponseSchema = z
  .object({
    notifications: z.array(notificationSchema).optional(),
    unread_count: z.number().optional(),
    message: z.string().optional(),
  })
  .passthrough();

export const jsonRecordSchema = z.record(z.string(), z.unknown());

export const apiJsonPayloadSchema = z.union([
  jsonRecordSchema,
  z.array(z.unknown()),
  z.null(),
]);

export const studyGroupEnvelopeSchema = apiEnvelopeSchema(studyGroupSchema);
export const studyGroupListEnvelopeSchema = apiEnvelopeSchema(
  z.array(studyGroupSchema)
);
export const studySessionEnvelopeSchema = apiEnvelopeSchema(studySessionSchema);
export const studySessionListEnvelopeSchema = apiEnvelopeSchema(
  z.array(studySessionSchema)
);
export const subjectListResponseSchema = z.union([
  z.array(subjectSchema),
  apiEnvelopeSchema(z.array(subjectSchema)),
]);
export const userResponseSchema = z.union([
  userSchema,
  apiEnvelopeSchema(userSchema),
  z.object({ user: userSchema }).passthrough(),
]);
export const quizListResponseSchema = z.union([
  z.array(quizSchema),
  apiEnvelopeSchema(z.array(quizSchema)),
]);
export const tutorListResponseSchema = z.union([
  z.array(tutorProfileSchema),
  apiEnvelopeSchema(z.array(tutorProfileSchema)),
]);
