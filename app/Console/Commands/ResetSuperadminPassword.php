<?php

namespace App\Console\Commands;

use App\Auth\AdAuthenticator;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/**
 * Tetapkan password tempatan akaun `superadmin` (satu-satunya akaun yang
 * tidak login melalui AD). Akaun juga diaktifkan dan diberi peranan
 * superadmin. Akaun dicipta jika belum wujud.
 *
 * Berjalan di production juga, kerana inilah cara memulihkan akses admin.
 * Tukar password selepas login pertama.
 */
class ResetSuperadminPassword extends Command
{
    public const DEFAULT_PASSWORD = 'pass@1234';

    protected $signature = 'auth:reset-superadmin
                            {--password= : Password baharu (lalai: pass@1234)}
                            {--force : Langkau pengesahan}';

    protected $description = 'Tetapkan password tempatan akaun superadmin';

    public function handle(): int
    {
        $password = (string) ($this->option('password') ?: self::DEFAULT_PASSWORD);

        if (! $this->option('force') && ! $this->confirm('Tetapkan semula password akaun superadmin?')) {
            return self::FAILURE;
        }

        $user = User::firstOrNew(['username' => AdAuthenticator::LOCAL_ONLY_USERNAME]);

        if (! $user->exists) {
            $user->name = 'superadmin';
            $user->email = 'superadmin@helpdesk.local';
        }

        $user->password = Hash::make($password);
        $user->forceFill(['is_active' => true, 'deleted_at' => null])->save();
        $user->syncRoles(['superadmin']);

        $this->info('Password superadmin telah ditetapkan. Sila tukar selepas login pertama.');

        return self::SUCCESS;
    }
}
