<?php
declare(strict_types=1);

namespace App\Services;

final class Auth
{
    /** Retourne le chemin du dashboard selon le rôle applicatif */
 public static function dashboardPathForRole(string $role): string
    {
        switch (strtoupper($role)) {
            case 'CNDT':             return '/cndt';
            case 'ADMIN_SECTORIEL':  return '/admin-secteur';
            case 'ADMIN':            return '/admin';
            case 'DIRECTEUR':        return '/etablissement';
            case 'ETABLISSEMENT':    return '/etablissement';
            case 'MEDECIN':          return '/medecin';
            case 'LABORATOIRE':      return '/laboratoire';
            case 'TRANSPORT':        return '/transport';
            default:                 return '/';
        }
    }
}
