<?php

namespace App\Auth;

/**
 * Direktori pengguna (Active Directory) untuk login.
 *
 * Dipisahkan daripada LdapRecord supaya aliran login boleh diuji tanpa
 * pelayan AD sebenar (lihat tests/Feature/Auth/AdLoginTest.php).
 */
interface Directory
{
    /**
     * Cari akaun mengikut samaccountname.
     *
     * @return array{dn:string, name:?string, email:?string, bahagian:?string, designation:?string, guid:?string}|null
     *
     * @throws DirectoryUnavailable jika AD tidak dapat dihubungi
     */
    public function find(string $username): ?array;

    /**
     * Sahkan password dengan bind sebagai pengguna tersebut.
     *
     * @throws DirectoryUnavailable jika AD tidak dapat dihubungi
     */
    public function attempt(string $dn, string $password): bool;
}
