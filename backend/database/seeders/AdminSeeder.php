<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminSeeder extends Seeder
{
    /**
     * Seed akun administrator sistem.
     */
    public function run(): void
    {
        $admin = User::query()
            ->firstOrNew([
                'email' => (string) config(
                    'seeding.admin_email',
                    'admin@studybuddy.test'
                ),
            ]);

        $admin->name = (string) config(
            'seeding.admin_name',
            'Study Buddy Admin'
        );

        $admin->password = Hash::make(
            (string) config(
                'seeding.admin_password',
                'StudyBuddySeed123!'
            )
        );

        $admin->email_verified_at = $admin->email_verified_at ?? now();

        /*
         * Role dan account_status tidak
         * dimasukkan ke $fillable,
         * sehingga di-set secara eksplisit.
         */
        $admin->role =
            User::ROLE_ADMIN;

        $admin->account_status =
            User::STATUS_ACTIVE;

        $admin->save();

        /*
         * Pastikan admin memiliki profile
         * agar kompatibel dengan flow user.
         */
        $admin->profile()
            ->firstOrCreate([]);
    }
}
