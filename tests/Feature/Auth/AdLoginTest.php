<?php

namespace Tests\Feature\Auth;

use App\Auth\Directory;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\FeatureTestCase;
use Tests\Support\FakeDirectory;

/**
 * Login AD, mengikut keputusan:
 *  - Login guna AD. Jika AD tidak dapat dihubungi, password tempatan
 *    diterima selagi akaun tempatan aktif.
 *  - Hanya `superadmin` guna password tempatan.
 */
class AdLoginTest extends FeatureTestCase
{
    private FakeDirectory $ad;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ad = new FakeDirectory();
        $this->app->instance(Directory::class, $this->ad);
    }

    private function login(string $username, string $password)
    {
        return $this->post('/login', ['username' => $username, 'password' => $password]);
    }

    private function localUser(string $username, string $password, array $attrs = []): User
    {
        return User::factory()->create(array_merge([
            'username' => $username,
            'password' => Hash::make($password),
        ], $attrs));
    }

    public function test_ad_password_is_accepted_and_synced_locally()
    {
        $user = $this->localUser('akram', 'lama123');
        $this->ad->add('akram', 'baru-ad', ['name' => 'Ahmad Akram', 'bahagian' => 'BPM', 'designation' => 'Pegawai']);

        $this->login('akram', 'baru-ad');

        $this->assertAuthenticatedAs($user);
        $user->refresh();
        $this->assertTrue(Hash::check('baru-ad', $user->password));
        $this->assertSame('Ahmad Akram', $user->name);
        $this->assertSame('BPM', $user->ldap_bahagian);
        $this->assertSame('Pegawai', $user->designation);
    }

    public function test_old_local_password_is_rejected_when_ad_is_reachable()
    {
        $this->localUser('akram', 'lama123');
        $this->ad->add('akram', 'baru-ad');

        $this->login('akram', 'lama123');

        $this->assertGuest();
    }

    public function test_account_missing_from_ad_is_rejected_even_with_local_password()
    {
        $this->localUser('bekas.pegawai', 'lama123');

        $this->login('bekas.pegawai', 'lama123');

        $this->assertGuest();
    }

    public function test_first_ad_login_creates_local_account_with_pengguna_role()
    {
        $this->ad->add('baru', 'ad-pass', ['name' => 'Pegawai Baru', 'email' => 'baru@rurallink.gov.my']);

        $this->login('baru', 'ad-pass');

        $user = User::where('username', 'baru')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('baru@rurallink.gov.my', $user->email);
        $this->assertTrue($user->hasRole('pengguna'));
    }

    public function test_inactive_local_account_is_rejected_even_with_valid_ad_password()
    {
        $this->localUser('akram', 'x', ['is_active' => false]);
        $this->ad->add('akram', 'ad-pass');

        $this->login('akram', 'ad-pass');

        $this->assertGuest();
    }

    public function test_ad_unreachable_falls_back_to_local_password_for_active_account()
    {
        $user = $this->localUser('akram', 'lama123');
        $this->ad->unavailable = true;

        $this->login('akram', 'lama123');

        $this->assertAuthenticatedAs($user);
    }

    public function test_ad_unreachable_rejects_inactive_account_and_wrong_password()
    {
        $this->localUser('tidakaktif', 'lama123', ['is_active' => false]);
        $this->localUser('akram', 'lama123');
        $this->ad->unavailable = true;

        $this->login('tidakaktif', 'lama123');
        $this->assertGuest();

        $this->login('akram', 'salah');
        $this->assertGuest();
    }

    public function test_superadmin_uses_local_password_and_never_ad()
    {
        $admin = $this->localUser('superadmin', 'pass@1234');
        // Walaupun ada akaun AD bernama superadmin, password AD tidak diterima.
        $this->ad->add('superadmin', 'ad-pass');

        $this->login('superadmin', 'ad-pass');
        $this->assertGuest();

        $this->login('superadmin', 'pass@1234');
        $this->assertAuthenticatedAs($admin);
    }

    public function test_reset_superadmin_command_sets_default_password()
    {
        $this->artisan('auth:reset-superadmin --force')->assertSuccessful();

        $admin = User::where('username', 'superadmin')->firstOrFail();
        $this->assertTrue(Hash::check('pass@1234', $admin->password));
        $this->assertTrue($admin->hasRole('superadmin'));
        $this->assertTrue((bool) $admin->is_active);
    }
}
