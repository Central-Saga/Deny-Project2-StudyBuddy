<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class AdminDashboardService
{
    /**
     * Aggregated dashboard counts executed in a single SQL round-trip.
     *
     * @return array<string, int>
     */
    public function stats(): array
    {
        $row = DB::selectOne(
            'SELECT
                (SELECT COUNT(*) FROM users WHERE role = ?) AS total_users,
                (SELECT COUNT(*) FROM users WHERE role = ? AND account_status = ?) AS active_users,
                (SELECT COUNT(*) FROM users WHERE role = ? AND account_status = ?) AS suspended_users,
                (SELECT COUNT(*) FROM study_groups WHERE deleted_at IS NULL) AS total_groups,
                (SELECT COUNT(*) FROM study_sessions WHERE deleted_at IS NULL) AS total_sessions,
                (SELECT COUNT(*) FROM materials WHERE deleted_at IS NULL) AS total_materials,
                (SELECT COUNT(*) FROM quizzes) AS total_quizzes,
                (SELECT COUNT(*) FROM quizzes WHERE is_published = true) AS published_quizzes,
                (SELECT COUNT(*) FROM tutor_profiles) AS total_tutors,
                (SELECT COUNT(*) FROM tutor_profiles WHERE is_verified = true) AS verified_tutors,
                (SELECT COUNT(*) FROM material_reports) AS total_material_reports,
                (SELECT COUNT(*) FROM material_reports WHERE status = ?) AS pending_material_reports',
            [
                User::ROLE_USER,
                User::ROLE_USER,
                User::STATUS_ACTIVE,
                User::ROLE_USER,
                User::STATUS_SUSPENDED,
                'pending',
            ]
        );

        return [
            'total_users' => (int) ($row->total_users ?? 0),
            'active_users' => (int) ($row->active_users ?? 0),
            'suspended_users' => (int) ($row->suspended_users ?? 0),
            'total_groups' => (int) ($row->total_groups ?? 0),
            'total_sessions' => (int) ($row->total_sessions ?? 0),
            'total_materials' => (int) ($row->total_materials ?? 0),
            'total_quizzes' => (int) ($row->total_quizzes ?? 0),
            'published_quizzes' => (int) ($row->published_quizzes ?? 0),
            'total_tutors' => (int) ($row->total_tutors ?? 0),
            'verified_tutors' => (int) ($row->verified_tutors ?? 0),
            'total_material_reports' => (int) ($row->total_material_reports ?? 0),
            'pending_material_reports' => (int) ($row->pending_material_reports ?? 0),
        ];
    }
}
