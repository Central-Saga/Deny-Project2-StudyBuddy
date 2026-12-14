<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DatabaseSchemaConstraintsAndIndexesAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_migration_foreign_keys_declare_explicit_constrained_and_on_delete(): void
    {
        $migrationFiles = glob(database_path('migrations/*.php')) ?: [];
        $this->assertNotEmpty($migrationFiles);

        $violations = [];
        $checkedForeignKeys = 0;

        foreach ($migrationFiles as $file) {
            $lines = file($file, FILE_IGNORE_NEW_LINES) ?: [];
            $count = count($lines);

            for ($i = 0; $i < $count; $i++) {
                if (preg_match('/(foreignId|foreignIdFor|foreignUlid|foreignUuid|->foreign\()/', $lines[$i]) !== 1) {
                    continue;
                }

                $statement = $lines[$i];
                $cursor = $i;
                while (! str_contains($statement, ';') && $cursor + 1 < $count) {
                    $cursor++;
                    $statement .= ' '.trim($lines[$cursor]);
                }

                $checkedForeignKeys++;
                $hasConstrained = preg_match('/(constrained\(|references\()/', $statement) === 1;
                $hasOnDelete = preg_match('/(cascadeOnDelete|nullOnDelete|restrictOnDelete|noActionOnDelete|onDelete\()/', $statement) === 1;

                if (! $hasConstrained || ! $hasOnDelete) {
                    $violations[] = basename($file).':'.($i + 1).' -> '.trim($statement);
                }
            }
        }

        $this->assertGreaterThanOrEqual(40, $checkedForeignKeys);
        $this->assertSame([], $violations, 'Every FK declaration in migrations must have explicit constrained() and onDelete behavior.');
    }

    public function test_all_postgresql_foreign_key_columns_have_valid_leading_indexes(): void
    {
        $rows = DB::select(
            "SELECT
                c.conrelid::regclass::text AS table_name,
                a.attname AS column_name,
                c.confdeltype AS del_action,
                EXISTS (
                    SELECT 1 FROM pg_index i
                    WHERE i.indrelid = c.conrelid
                      AND i.indisvalid
                      AND (string_to_array(i.indkey::text, ' '))[1]::int = a.attnum
                ) AS has_leading_index
            FROM pg_constraint c
            JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = ANY(c.conkey)
            JOIN pg_namespace n ON n.oid = c.connamespace
            WHERE c.contype = 'f' AND n.nspname = 'public'
            ORDER BY table_name, column_name"
        );

        $this->assertGreaterThanOrEqual(42, count($rows));

        $unindexed = [];
        $hasSessionsUserFk = false;

        foreach ($rows as $row) {
            if ($row->table_name === 'sessions' && $row->column_name === 'user_id') {
                $hasSessionsUserFk = true;
                $this->assertSame('n', $row->del_action);
            }

            if (! (bool) $row->has_leading_index) {
                $unindexed[] = "{$row->table_name}.{$row->column_name}";
            }
        }

        $this->assertTrue($hasSessionsUserFk, 'sessions.user_id must have an explicit FK to users.');
        $this->assertSame([], $unindexed, '100% of PostgreSQL FK columns must have a valid leading index.');
    }

    public function test_core_unique_constraints_exist_and_sessions_fk_is_enforced_at_runtime(): void
    {
        $uniqueIndexes = collect(DB::select(
            "SELECT indexname FROM pg_indexes WHERE schemaname = 'public' AND indexdef LIKE '%UNIQUE%'"
        ))->pluck('indexname')->all();

        foreach ([
            'users_email_unique',
            'profiles_user_id_unique',
            'group_members_study_group_id_user_id_unique',
            'session_participants_study_session_id_user_id_unique',
            'tutor_profiles_user_id_unique',
            'tutor_subjects_tutor_profile_id_subject_id_unique',
            'buddy_connections_requester_id_receiver_id_unique',
            'tutoring_reviews_request_unique',
            'quiz_answers_attempt_question_unique',
        ] as $expectedUnique) {
            $this->assertContains($expectedUnique, $uniqueIndexes);
        }

        // Invalid user_id in sessions must be rejected by FK constraint (savepoint isolates PG transaction).
        $rejected = false;
        try {
            DB::transaction(function (): void {
                DB::table('sessions')->insert([
                    'id' => (string) Str::uuid(),
                    'user_id' => 99999999,
                    'ip_address' => '127.0.0.1',
                    'user_agent' => 'AuditTest',
                    'payload' => 'test',
                    'last_activity' => time(),
                ]);
            });
        } catch (QueryException) {
            $rejected = true;
        }
        $this->assertTrue($rejected, 'Inserting an orphan sessions.user_id must fail with QueryException.');

        // Deleting a referenced user must set sessions.user_id to NULL (nullOnDelete).
        $user = User::factory()->create();
        $sessionId = (string) Str::uuid();
        DB::table('sessions')->insert([
            'id' => $sessionId,
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'AuditTest',
            'payload' => 'test',
            'last_activity' => time(),
        ]);

        $user->delete();

        $sessionRow = DB::table('sessions')->where('id', $sessionId)->first();
        $this->assertNotNull($sessionRow);
        $this->assertNull($sessionRow->user_id);
    }
}
