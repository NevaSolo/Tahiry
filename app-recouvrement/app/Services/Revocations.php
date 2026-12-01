<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * Comptes dont l'accès à l'outil a été coupé par un webhook du portail (désactivation, accès retiré).
 * Vérifié à chaque page AVANT d'interroger le portail : la coupure est immédiate, même si le portail est injoignable.
 */
class Revocations
{
    private function cle(string $identifiantKeycloak): string
    {
        return "tahiry:revocation:{$identifiantKeycloak}";
    }

    public function revoquer(string $identifiantKeycloak, string $motif): bool
    {
        Cache::forever($this->cle($identifiantKeycloak), ['motif' => $motif, 'le' => now()->toIso8601String()]);

        return true;
    }

    public function retablir(string $identifiantKeycloak): bool
    {
        Cache::forget($this->cle($identifiantKeycloak));

        return true;
    }

    /** @return array{motif: string, le: string}|null */
    public function revocation(string $identifiantKeycloak): ?array
    {
        return Cache::get($this->cle($identifiantKeycloak));
    }
}
