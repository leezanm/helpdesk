<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

/**
 * Login melalui Active Directory, mengikut kelakuan sistem lama (adldap2):
 *
 *  1. Akaun `superadmin` sahaja menggunakan password tempatan, tanpa AD.
 *  2. Pengguna lain disahkan terhadap AD (samaccountname). Jika berjaya,
 *     akaun tempatan dicipta atau dikemas kini daripada AD, dan password
 *     di-hash disalin ke `users.password` supaya fallback berfungsi.
 *  3. Jika AD TIDAK DAPAT DIHUBUNGI, pengguna boleh login dengan password
 *     tempatan selagi akaun tempatan aktif.
 *
 * Jika AD dapat dihubungi tetapi menolak (password salah atau akaun tiada
 * dalam AD), login ditolak. Tiada fallback dalam keadaan itu, supaya akaun
 * yang dinyahaktifkan dalam AD tidak boleh masuk dengan hash lama.
 *
 * Akaun tempatan yang tidak aktif (`is_active = false`) atau dipadam
 * (`deleted_at`) sentiasa ditolak.
 */
class AdAuthenticator
{
    /** Satu-satunya akaun yang login dengan password tempatan. */
    public const LOCAL_ONLY_USERNAME = 'superadmin';

    public function __construct(private Directory $directory)
    {
    }

    public function authenticate(string $username, string $password): ?User
    {
        $username = trim($username);

        if ($username === '' || $password === '') {
            return null;
        }

        $local = User::where('username', $username)->first();

        if ($username === self::LOCAL_ONLY_USERNAME) {
            return $this->checkLocal($local, $password);
        }

        try {
            $entry = $this->directory->find($username);

            if ($entry === null) {
                Log::info('Login AD ditolak: akaun tiada dalam AD.', ['username' => $username]);

                return null;
            }

            if (! $this->directory->attempt($entry['dn'], $password)) {
                return null;
            }
        } catch (DirectoryUnavailable $e) {
            Log::warning('AD tidak dapat dihubungi; login guna password tempatan.', [
                'username' => $username,
                'error' => $e->getMessage(),
            ]);

            return $this->checkLocal($local, $password);
        }

        if ($local && ! $this->isUsable($local)) {
            return null;
        }

        return $this->syncFromDirectory($local, $username, $password, $entry);
    }

    private function checkLocal(?User $user, string $password): ?User
    {
        if (! $user || ! $this->isUsable($user)) {
            return null;
        }

        return Hash::check($password, $user->password) ? $user : null;
    }

    private function isUsable(User $user): bool
    {
        return (bool) $user->is_active && $user->deleted_at === null;
    }

    /** Cipta atau kemas kini akaun tempatan daripada AD, dan salin hash password. */
    private function syncFromDirectory(?User $user, string $username, string $password, array $entry): User
    {
        $user ??= new User(['username' => $username]);

        $email = filled($entry['email']) ? $entry['email'] : ($user->email ?: $username);
        // Elak perlanggaran unik jika emel AD sudah dipakai akaun tempatan lain.
        if (User::where('email', $email)->whereKeyNot($user->id)->exists()) {
            $email = $user->email ?: $username;
        }

        $user->forceFill(array_filter([
            'name' => $entry['name'] ?: ($user->name ?: $username),
            'email' => $email,
            'ldap_bahagian' => $entry['bahagian'],
            'designation' => $entry['designation'],
            'objectguid' => $entry['guid'],
        ], fn ($v) => filled($v)));

        $user->password = Hash::make($password);
        $user->save(); // UserObserver memberi peranan `pengguna` kepada akaun baharu.

        return $user;
    }
}
