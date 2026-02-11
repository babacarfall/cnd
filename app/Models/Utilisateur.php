<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

final class Utilisateur
{
    /**
     * Trouve un utilisateur par email exact OU par téléphone (après normalisation).
     * Téléphone attendu en base : chiffres uniquement (ex: 771234567 ou 221771234567).
     */
    public static function findByEmailOrPhone(PDO $pdo, string $ident): ?array
    {
        $ident = trim($ident);

        // 1) Email exact
        if (filter_var($ident, FILTER_VALIDATE_EMAIL)) {
            $sql = "SELECT id, nom, prenom, email, telephone, mot_de_passe_hash, role, etablissement_id, actif
                    FROM utilisateurs
                    WHERE email = :ident
                    LIMIT 1";
            $st = $pdo->prepare($sql);
            $st->execute([':ident' => $ident]);
            $u = $st->fetch(PDO::FETCH_ASSOC);
            if ($u) return $u;
        }

        // 2) Téléphone : on normalise l’entrée
        $digits = preg_replace('/\D+/', '', $ident); // ne garder que les chiffres
        if ($digits !== '') {
            // Accepte 9 chiffres (local SN) ou avec indicatif 221
            if (strlen($digits) === 9) {
                $norm = $digits; // ex: 771234567
            } elseif (strlen($digits) === 12 && str_starts_with($digits, '221')) {
                $norm = substr($digits, 3); // garder les 9 derniers
            } else {
                $norm = $digits; // laisser tel quel (autres formats)
            }

            $sql = "SELECT id, nom, prenom, email, telephone, mot_de_passe_hash, role, etablissement_id, actif
                    FROM utilisateurs
                    WHERE telephone = :tel
                    LIMIT 1";
            $st = $pdo->prepare($sql);
            $st->execute([':tel' => $norm]);
            $u = $st->fetch(PDO::FETCH_ASSOC);
            if ($u) return $u;
        }

        return null;
    }

    /** Cherche par ID */
    public static function findById(PDO $pdo, int $id): ?array
    {
        $st = $pdo->prepare("SELECT id, nom, prenom, email, telephone, mot_de_passe_hash, role, etablissement_id, actif
                             FROM utilisateurs WHERE id = :id LIMIT 1");
        $st->execute([':id' => $id]);
        $u = $st->fetch(PDO::FETCH_ASSOC);
        return $u ?: null;
    }
}