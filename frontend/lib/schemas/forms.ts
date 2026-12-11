import { z } from 'zod';

export function firstZodErrorMessage(error: z.ZodError): string {
  return error.issues[0]?.message ?? 'Data form tidak valid.';
}

export const loginFormSchema = z.object({
  email: z.string().trim().min(1, 'Email wajib diisi.').email('Format email tidak valid.'),
  password: z.string().min(1, 'Password wajib diisi.'),
});

export const registerFormSchema = z
  .object({
    name: z.string().trim().min(2, 'Nama lengkap minimal 2 karakter.').max(255),
    email: z.string().trim().min(1, 'Email wajib diisi.').email('Format email tidak valid.'),
    password: z.string().min(8, 'Password minimal 8 karakter.'),
    password_confirmation: z.string().min(8, 'Konfirmasi password minimal 8 karakter.'),
  })
  .refine((data) => data.password === data.password_confirmation, {
    message: 'Konfirmasi password tidak sama.',
    path: ['password_confirmation'],
  });

export const adminUsersFilterFormSchema = z.object({
  search: z.string().trim().max(255, 'Kata kunci pencarian maksimal 255 karakter.'),
  statusFilter: z.enum(['all', 'active', 'suspended']),
});

export const adminGroupsFilterFormSchema = z.object({
  search: z.string().trim().max(255, 'Kata kunci pencarian maksimal 255 karakter.'),
  privacyFilter: z.enum(['all', 'public', 'private']),
});

export const buddySearchFormSchema = z
  .object({
    search: z.string().trim().max(255, 'Kata kunci pencarian maksimal 255 karakter.'),
    day: z.string(),
    startTime: z.string(),
    endTime: z.string(),
  })
  .refine(
    (data) => !data.startTime || !data.endTime || data.endTime > data.startTime,
    {
      message: 'Jam selesai harus lebih besar dari jam mulai.',
      path: ['endTime'],
    }
  );

export const groupFormSchema = z.object({
  name: z.string().trim().min(2, 'Nama grup minimal 2 karakter.').max(255),
  subject_id: z.string().trim().min(1, 'Mata kuliah wajib dipilih.'),
  description: z.string().max(5000).optional().default(''),
  max_members: z.coerce
    .number()
    .int('Maksimal anggota harus bilangan bulat.')
    .min(2, 'Maksimal anggota minimal 2.')
    .max(500, 'Maksimal anggota terlalu besar.'),
  is_private: z.boolean().optional(),
});

export const studySessionFormSchema = z.object({
  title: z.string().trim().min(2, 'Judul sesi minimal 2 karakter.').max(255),
  study_group_id: z.string().trim().min(1, 'Grup belajar wajib dipilih.').optional(),
  date: z.string().trim().min(1, 'Tanggal sesi wajib diisi.'),
  time: z.string().trim().min(1, 'Jam sesi wajib diisi.'),
  duration_minutes: z.coerce
    .number()
    .int('Durasi harus bilangan bulat.')
    .min(15, 'Durasi minimal 15 menit.')
    .max(480, 'Durasi maksimal 480 menit.'),
  max_participants: z.coerce
    .number()
    .int('Kapasitas peserta harus bilangan bulat.')
    .min(2, 'Maksimal peserta minimal 2.')
    .max(100, 'Maksimal peserta 100.'),
  meeting_link: z
    .string()
    .trim()
    .refine((value) => value === '' || /^https?:\/\/.+/i.test(value), {
      message: 'Link meeting harus berupa URL yang valid.',
    })
    .optional(),
  description: z.string().max(5000).optional(),
});

export const materialFormSchema = z.object({
  title: z.string().trim().min(2, 'Judul materi minimal 2 karakter.').max(255),
  subject: z.string().trim().min(2, 'Mata kuliah wajib diisi.').max(255),
  description: z.string().max(5000).optional().default(''),
  hasFile: z.boolean(),
  isEditing: z.boolean(),
}).refine((data) => data.isEditing || data.hasFile, {
  message: 'File materi wajib diunggah.',
  path: ['hasFile'],
});

export const reportMaterialFormSchema = z.object({
  reason: z
    .string()
    .trim()
    .min(10, 'Alasan laporan minimal 10 karakter.')
    .max(1000, 'Alasan laporan maksimal 1000 karakter.'),
});

export const profileEditorFormSchema = z.object({
  name: z.string().trim().min(2, 'Nama lengkap minimal 2 karakter.').max(255),
  email: z.string().trim().email('Format email tidak valid.').optional().or(z.literal('')),
  phone: z.string().max(50).optional().default(''),
  university: z.string().max(255).optional().default(''),
  major: z.string().max(255).optional().default(''),
  bio: z.string().max(2000).optional().default(''),
});

export const quizFormSchema = z.object({
  title: z.string().trim().min(2, 'Judul kuis minimal 2 karakter.').max(255),
  duration_minutes: z.coerce
    .number()
    .int('Durasi kuis harus bilangan bulat.')
    .min(1, 'Durasi kuis minimal 1 menit.')
    .max(300, 'Durasi kuis maksimal 300 menit.'),
  pass_score: z.coerce
    .number()
    .min(0, 'Nilai lulus tidak boleh negatif.')
    .max(100, 'Nilai lulus maksimal 100.'),
  max_attempts: z
    .union([z.literal(''), z.coerce.number().int().min(1, 'Batas percobaan minimal 1.').max(100)])
    .optional(),
  questions_count: z.number().int().min(1, 'Kuis harus memiliki minimal 1 soal.'),
});

export const requestTutorFormSchema = z.object({
  subject_id: z.string().trim().min(1, 'Mata kuliah wajib dipilih.'),
  topic: z.string().trim().min(2, 'Topik minimal 2 karakter.').max(255),
  scheduled_at: z.string().trim().min(1, 'Usulan jadwal wajib diisi.'),
  duration_minutes: z.coerce
    .number()
    .int('Durasi harus bilangan bulat.')
    .min(30, 'Durasi tutoring minimal 30 menit.')
    .max(240, 'Durasi tutoring maksimal 240 menit.'),
  notes: z.string().max(5000).optional().default(''),
});

export const reviewTutorFormSchema = z.object({
  rating: z.coerce
    .number()
    .int('Rating harus bilangan bulat.')
    .min(1, 'Rating minimal 1 bintang.')
    .max(5, 'Rating maksimal 5 bintang.'),
  comment: z.string().max(1000, 'Komentar maksimal 1000 karakter.').optional().default(''),
});

export const tutoringSessionFormSchema = z
  .object({
    scheduled_at: z.string().trim().min(1, 'Jadwal sesi wajib diisi.'),
    duration_minutes: z.coerce
      .number()
      .int('Durasi harus bilangan bulat.')
      .min(30, 'Durasi minimal 30 menit.')
      .max(240, 'Durasi maksimal 240 menit.'),
    session_format: z.enum(['online', 'offline']),
    meeting_link: z
      .string()
      .trim()
      .refine((value) => value === '' || /^https?:\/\/.+/i.test(value), {
        message: 'Meeting link harus berupa URL yang valid.',
      })
      .optional(),
    location: z.string().max(500).optional(),
    session_notes: z.string().max(5000).optional(),
  })
  .refine(
    (data) =>
      data.session_format !== 'online' ||
      Boolean(data.meeting_link && data.meeting_link.trim().length > 0),
    {
      message: 'Meeting link wajib diisi untuk sesi online.',
      path: ['meeting_link'],
    }
  );

export const tutorProfileFormSchema = z
  .object({
    bio: z.string().max(5000).optional().default(''),
    hourly_rate: z
      .union([
        z.literal(''),
        z.coerce.number().min(0, 'Tarif per jam tidak boleh negatif.'),
      ])
      .optional(),
    subject_ids: z.array(z.number().int().positive()).min(1, 'Pilih minimal 1 mata kuliah.'),
    format_online: z.boolean(),
    format_offline: z.boolean(),
    availability: z
      .array(
        z.object({
          day_of_week: z.coerce.number().int().min(0).max(6),
          start_time: z.string().min(1, 'Jam mulai wajib diisi.'),
          end_time: z.string().min(1, 'Jam selesai wajib diisi.'),
        })
      )
      .min(1, 'Tambahkan minimal 1 jadwal ketersediaan.'),
  })
  .refine((data) => data.format_online || data.format_offline, {
    message: 'Pilih minimal satu format tutoring (Online atau Offline).',
    path: ['format_online'],
  });

export const tutorSearchFilterFormSchema = z.object({
  subjectFilter: z.string().max(32),
  formatFilter: z.enum(['', 'online', 'offline']),
  dayFilter: z.string().max(8),
  timeFilter: z
    .string()
    .refine((value) => value === '' || /^\d{2}:\d{2}$/.test(value), {
      message: 'Format waktu harus HH:MM.',
    }),
});
