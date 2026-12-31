<?php

namespace App\Auth;

use LdapRecord\Container;
use LdapRecord\LdapRecordException;
use LdapRecord\Models\ActiveDirectory\User as LdapUser;

/** Direktori sebenar melalui LdapRecord (sambungan `default` dalam config/ldap.php). */
class LdapDirectory implements Directory
{
    public function find(string $username): ?array
    {
        try {
            $user = LdapUser::query()
                ->select(['cn', 'userprincipalname', 'physicaldeliveryofficename', 'title', 'objectguid'])
                ->findBy('samaccountname', $username);
        } catch (LdapRecordException $e) {
            throw new DirectoryUnavailable($e->getMessage(), 0, $e);
        }

        if (! $user) {
            return null;
        }

        return [
            'dn' => (string) $user->getDn(),
            'name' => $user->getFirstAttribute('cn'),
            'email' => $user->getFirstAttribute('userprincipalname'),
            'bahagian' => $user->getFirstAttribute('physicaldeliveryofficename'),
            'designation' => $user->getFirstAttribute('title'),
            'guid' => $user->getConvertedGuid(),
        ];
    }

    public function attempt(string $dn, string $password): bool
    {
        try {
            // attempt() memulangkan false untuk password salah (BindException).
            return Container::getDefaultConnection()->auth()->attempt($dn, $password);
        } catch (LdapRecordException $e) {
            throw new DirectoryUnavailable($e->getMessage(), 0, $e);
        }
    }
}
