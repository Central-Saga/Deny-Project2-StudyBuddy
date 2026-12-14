<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('availabilities', function (Blueprint $table) {
            $table->index('user_id', 'idx_availabilities_user_id');
        });

        Schema::table('buddy_connections', function (Blueprint $table) {
            $table->index('receiver_id', 'idx_buddy_connections_receiver_id');
        });

        Schema::table('group_members', function (Blueprint $table) {
            $table->index('user_id', 'idx_group_members_user_id');
        });

        Schema::table('material_reports', function (Blueprint $table) {
            $table->index('material_id', 'idx_material_reports_material_id');
            $table->index('reporter_id', 'idx_material_reports_reporter_id');
            $table->index('reviewed_by', 'idx_material_reports_reviewed_by');
        });

        Schema::table('materials', function (Blueprint $table) {
            $table->index('user_id', 'idx_materials_user_id');
        });

        Schema::table('profiles', function (Blueprint $table) {
            $table->unique('user_id', 'profiles_user_id_unique');
        });

        Schema::table('quiz_answers', function (Blueprint $table) {
            $table->unique(['quiz_attempt_id', 'quiz_question_id'], 'quiz_answers_attempt_question_unique');
            $table->index('quiz_option_id', 'idx_quiz_answers_option_id');
            $table->index('quiz_question_id', 'idx_quiz_answers_question_id');
        });

        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->index('quiz_id', 'idx_quiz_attempts_quiz_id');
            $table->index('user_id', 'idx_quiz_attempts_user_id');
        });

        Schema::table('quiz_options', function (Blueprint $table) {
            $table->index('quiz_question_id', 'idx_quiz_options_question_id');
        });

        Schema::table('quiz_questions', function (Blueprint $table) {
            $table->index('quiz_id', 'idx_quiz_questions_quiz_id');
        });

        Schema::table('quizzes', function (Blueprint $table) {
            $table->index('admin_disabled_by', 'idx_quizzes_admin_disabled_by');
            $table->index('creator_id', 'idx_quizzes_creator_id');
            $table->index('subject_id', 'idx_quizzes_subject_id');
        });

        Schema::table('session_participants', function (Blueprint $table) {
            $table->index('user_id', 'idx_session_participants_user_id');
        });

        Schema::table('study_groups', function (Blueprint $table) {
            $table->index('creator_id', 'idx_study_groups_creator_id');
            $table->index('subject_id', 'idx_study_groups_subject_id');
        });

        Schema::table('study_sessions', function (Blueprint $table) {
            $table->index('host_id', 'idx_study_sessions_host_id');
            $table->index('study_group_id', 'idx_study_sessions_group_id');
            $table->index('subject_id', 'idx_study_sessions_subject_id');
        });

        Schema::table('tutor_availabilities', function (Blueprint $table) {
            $table->index('tutor_profile_id', 'idx_tutor_avail_profile_id');
        });

        Schema::table('tutor_profiles', function (Blueprint $table) {
            $table->index('verified_by', 'idx_tutor_profiles_verified_by');
        });

        Schema::table('tutor_subjects', function (Blueprint $table) {
            $table->index('subject_id', 'idx_tutor_subjects_subject_id');
        });

        Schema::table('tutoring_requests', function (Blueprint $table) {
            $table->index('subject_id', 'idx_tutoring_requests_subject_id');
            $table->index('tutor_profile_id', 'idx_tutoring_requests_profile_id');
        });

        Schema::table('tutoring_reviews', function (Blueprint $table) {
            $table->index('student_id', 'idx_tutoring_reviews_student_id');
            $table->index('tutor_profile_id', 'idx_tutoring_reviews_profile_id');
        });

        Schema::table('user_subjects', function (Blueprint $table) {
            $table->index('subject_id', 'idx_user_subjects_subject_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('user_subjects', function (Blueprint $table) {
            $table->dropIndex('idx_user_subjects_subject_id');
        });

        Schema::table('tutoring_reviews', function (Blueprint $table) {
            $table->dropIndex('idx_tutoring_reviews_profile_id');
            $table->dropIndex('idx_tutoring_reviews_student_id');
        });

        Schema::table('tutoring_requests', function (Blueprint $table) {
            $table->dropIndex('idx_tutoring_requests_profile_id');
            $table->dropIndex('idx_tutoring_requests_subject_id');
        });

        Schema::table('tutor_subjects', function (Blueprint $table) {
            $table->dropIndex('idx_tutor_subjects_subject_id');
        });

        Schema::table('tutor_profiles', function (Blueprint $table) {
            $table->dropIndex('idx_tutor_profiles_verified_by');
        });

        Schema::table('tutor_availabilities', function (Blueprint $table) {
            $table->dropIndex('idx_tutor_avail_profile_id');
        });

        Schema::table('study_sessions', function (Blueprint $table) {
            $table->dropIndex('idx_study_sessions_subject_id');
            $table->dropIndex('idx_study_sessions_group_id');
            $table->dropIndex('idx_study_sessions_host_id');
        });

        Schema::table('study_groups', function (Blueprint $table) {
            $table->dropIndex('idx_study_groups_subject_id');
            $table->dropIndex('idx_study_groups_creator_id');
        });

        Schema::table('session_participants', function (Blueprint $table) {
            $table->dropIndex('idx_session_participants_user_id');
        });

        Schema::table('quizzes', function (Blueprint $table) {
            $table->dropIndex('idx_quizzes_subject_id');
            $table->dropIndex('idx_quizzes_creator_id');
            $table->dropIndex('idx_quizzes_admin_disabled_by');
        });

        Schema::table('quiz_questions', function (Blueprint $table) {
            $table->dropIndex('idx_quiz_questions_quiz_id');
        });

        Schema::table('quiz_options', function (Blueprint $table) {
            $table->dropIndex('idx_quiz_options_question_id');
        });

        Schema::table('quiz_attempts', function (Blueprint $table) {
            $table->dropIndex('idx_quiz_attempts_user_id');
            $table->dropIndex('idx_quiz_attempts_quiz_id');
        });

        Schema::table('quiz_answers', function (Blueprint $table) {
            $table->dropIndex('idx_quiz_answers_question_id');
            $table->dropIndex('idx_quiz_answers_option_id');
            $table->dropUnique('quiz_answers_attempt_question_unique');
        });

        Schema::table('profiles', function (Blueprint $table) {
            $table->dropUnique('profiles_user_id_unique');
        });

        Schema::table('materials', function (Blueprint $table) {
            $table->dropIndex('idx_materials_user_id');
        });

        Schema::table('material_reports', function (Blueprint $table) {
            $table->dropIndex('idx_material_reports_reviewed_by');
            $table->dropIndex('idx_material_reports_reporter_id');
            $table->dropIndex('idx_material_reports_material_id');
        });

        Schema::table('group_members', function (Blueprint $table) {
            $table->dropIndex('idx_group_members_user_id');
        });

        Schema::table('buddy_connections', function (Blueprint $table) {
            $table->dropIndex('idx_buddy_connections_receiver_id');
        });

        Schema::table('availabilities', function (Blueprint $table) {
            $table->dropIndex('idx_availabilities_user_id');
        });
    }
};
