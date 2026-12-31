<?php

namespace Tests\Support;

use App\Auth\Directory;
use App\Auth\DirectoryUnavailable;

/** Direktori AD tiruan untuk ujian; tiada sambungan rangkaian. */
class FakeDirectory implements Directory
{
    /** @var array<string, array{password:string, entry:array}> */
    private array $users = [];

    public bool $unavailable = false;

    public static function unavailable(): self
    {
        $fake = new self();
        $fake->unavailable = true;

        return $fake;
    }

    public function add(string $username, string $password, array $attributes = []): self
    {
        $this->users[$username] = [
            'password' => $password,
            'entry' => array_merge([
                'dn' => "CN={$username},OU=Users,DC=test",
                'name' => null,
                'email' => null,
                'bahagian' => null,
                'designation' => null,
                'guid' => null,
            ], $attributes),
        ];

        return $this;
    }

    public function find(string $username): ?array
    {
        $this->failIfUnavailable();

        return $this->users[$username]['entry'] ?? null;
    }

    public function attempt(string $dn, string $password): bool
    {
        $this->failIfUnavailable();

        foreach ($this->users as $user) {
            if ($user['entry']['dn'] === $dn) {
                return $user['password'] === $password;
            }
        }

        return false;
    }

    private function failIfUnavailable(): void
    {
        if ($this->unavailable) {
            throw new DirectoryUnavailable("Can't contact LDAP server");
        }
    }
}
