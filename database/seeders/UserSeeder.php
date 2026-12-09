<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        //
        $password = getenv('SEED_DEFAULT_PASSWORD');

        if (empty($password)) {
            throw new \RuntimeException(
                'SEED_DEFAULT_PASSWORD environment variable is required.'
            );
        }
        $user = User::create([
            'name' => 'superadmin',
            'email' => 'superadmin@gmail.com',
            'username' => 'superadmin',
            'ldap_bahagian' => 'Bahagian Pengurusan Maklumat'
        ]);
        $user->assignRole('superadmin');


        $user = User::create([
            'name' => 'jtk',
            'email' => 'jtk@gmail.com',
            'username' => 'jtk',
            'ldap_bahagian' => 'Bahagian Pengurusan Maklumat'
        ]);
        $user->assignRole('jtk');

        $user = User::create([
            'name' => 'pptm',
            'email' => 'pptm@gmail.com',
            'username' => 'pptm',
            'ldap_bahagian' => 'Bahagian Pengurusan Maklumat'
        ]);
        $user->assignRole('pptm');

        $user = User::create([
            'name' => 'ptm,',
            'email' => 'ptm@gmail.com',
            'username' => 'ptm',
            'ldap_bahagian' => 'Bahagian Pengurusan Maklumat'
        ]);
        $user->assignRole('ptm');

        $user = User::create([
            'name' => 'admin,',
            'email' => 'admin@gmail.com',
            'username' => 'admin',
            'ldap_bahagian' => 'Bahagian Pengurusan Maklumat'
        ]);
        $user->assignRole('helpdesk.admin');


        $user->assignRole('pengguna');
    }
}
