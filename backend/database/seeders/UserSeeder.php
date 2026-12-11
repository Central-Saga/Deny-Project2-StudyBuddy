<?php

namespace Database\Seeders;

use App\Models\Profile;
use App\Models\Subject;
use App\Models\User;
use App\Models\UserSubject;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $seedPassword = (string) config(
            'seeding.seed_password',
            'StudyBuddySeed123!'
        );

        // 1. Akun Budi (User utama / Tutor Mahasiswa Senior)
        $budi = User::query()->firstOrNew(['email' => 'budi@example.com']);
        $budi->name = 'Budi Santoso';
        $budi->password = Hash::make($seedPassword);
        $budi->email_verified_at = $budi->email_verified_at ?? now();
        $budi->role = User::ROLE_USER;
        $budi->account_status = User::STATUS_ACTIVE;
        $budi->save();

        Profile::firstOrCreate(['user_id' => $budi->id], [
            'bio' => 'Mahasiswa Informatika semester 6 yang suka berbagi ilmu seputar Pemrograman Web dan Laravel.',
            'university' => 'Universitas Indonesia',
            'major' => 'Teknik Informatika',
            'phone_number' => '081234567890',
            'github_url' => 'https://github.com/budisantoso',
        ]);

        // 2. Akun Siti (User tambahan untuk uji multi-user / IDOR)
        $siti = User::query()->firstOrNew(['email' => 'siti@example.com']);
        $siti->name = 'Siti Aminah';
        $siti->password = Hash::make($seedPassword);
        $siti->email_verified_at = $siti->email_verified_at ?? now();
        $siti->role = User::ROLE_USER;
        $siti->account_status = User::STATUS_ACTIVE;
        $siti->save();

        Profile::firstOrCreate(['user_id' => $siti->id], [
            'bio' => 'Sedang giat belajar Struktur Data dan Matematika Diskrit.',
            'university' => 'Institut Teknologi Bandung',
            'major' => 'Sistem Informasi',
            'phone_number' => '089876543210',
        ]);

        // Hubungkan User dengan Subject
        $webDev = Subject::where('code', 'CS101')->first();
        $sda = Subject::where('code', 'CS102')->first();

        if ($webDev) {
            UserSubject::firstOrCreate(
                [
                    'user_id' => $budi->id,
                    'subject_id' => $webDev->id,
                    'type' => 'teaching',
                ],
                ['proficiency_level' => 'advanced']
            );
        }

        if ($sda) {
            UserSubject::firstOrCreate(
                [
                    'user_id' => $siti->id,
                    'subject_id' => $sda->id,
                    'type' => 'learning',
                ],
                ['proficiency_level' => 'beginner']
            );
        }
    }
}
