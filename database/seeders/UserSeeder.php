<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Akaun demo asas, satu bagi setiap peranan utama.
 *
 * Idempoten: `firstOrCreate` berpaut pada `username`, jadi seeder ini selamat
 * dijalankan semula. Password pengguna yang sudah ada TIDAK ditulis ganti —
 * gunakan `php artisan demo:reset-password` untuk itu.
 *
 * Password diambil daripada SEED_DEFAULT_PASSWORD dan di-hash secara eksplisit,
 * kerana model User tiada cast `hashed` pada medan password.
 */
class UserSeeder extends Seeder
{
    /** Semua akaun demo berada dalam bahagian yang sama. */
    private const BAHAGIAN = 'Bahagian Pengurusan Maklumat';

    public function run()
    {
        $password = getenv('SEED_DEFAULT_PASSWORD');

        if (empty($password)) {
            throw new \RuntimeException(
                'SEED_DEFAULT_PASSWORD environment variable is required.'
            );
        }

        foreach (self::accounts() as $data) {
            $user = User::firstOrCreate(
                ['username' => $data['username']],
                [
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'password' => Hash::make($password),
                    'ldap_bahagian' => self::BAHAGIAN,
                ]
            );

            // syncRoles dan bukan assignRole: menjadikan keahlian peranan
            // deterministik walaupun seeder dijalankan berulang kali.
            $user->syncRoles($data['roles']);
        }
    }

    /**
     * Satu sumber kebenaran untuk seeder dan ujian.
     *
     * Nama peranan mesti sepadan dengan RoleSeeder.
     *
     * @return array<int, array{username:string, name:string, email:string, roles:array<int,string>}>
     */
    public static function accounts(): array
    {
        return [
            [
                'username' => 'superadmin',
                'name' => 'superadmin',
                'email' => 'superadmin@gmail.com',
                'roles' => ['superadmin'],
            ],
            [
                'username' => 'jtk',
                'name' => 'jtk',
                'email' => 'jtk@gmail.com',
                'roles' => ['jtk'],
            ],
            [
                'username' => 'pptm',
                'name' => 'pptm',
                'email' => 'pptm@gmail.com',
                'roles' => ['pptm'],
            ],
            [
                'username' => 'ptm',
                'name' => 'ptm',
                'email' => 'ptm@gmail.com',
                'roles' => ['ptm'],
            ],
            [
                // Dua peranan dikekalkan seperti kelakuan sebelum ini.
                'username' => 'admin',
                'name' => 'admin',
                'email' => 'admin@gmail.com',
                'roles' => ['helpdesk.admin', 'pengguna'],
            ],
        ];
    }
}
