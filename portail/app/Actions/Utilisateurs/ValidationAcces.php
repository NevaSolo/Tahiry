<?php

namespace App\Actions\Utilisateurs;

use App\Models\Outil;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Vérifie une liste d'accès « code de l'outil => rôle » demandée dans un formulaire :
 * l'outil doit être souscrit par l'organisation et le rôle doit exister dans l'outil.
 */
class ValidationAcces
{
    /**
     * @param  array<string, string>  $acces
     * @param  Collection<int, Outil>  $outilsSouscrits
     * @return array<int, array{role: string}> identifiant de l'outil => ['role' => …], prêt pour sync()
     */
    public static function convertir(array $acces, Collection $outilsSouscrits): array
    {
        $parCode = $outilsSouscrits->keyBy('code');
        $resultat = [];

        foreach ($acces as $code => $role) {
            $outil = $parCode->get($code);

            if (! $outil) {
                throw ValidationException::withMessages([
                    'acces' => __("L'outil « :code » n'est pas inclus dans l'abonnement de votre organisation.", ['code' => $code]),
                ]);
            }

            if (! in_array($role, $outil->roles_json ?? [], true)) {
                throw ValidationException::withMessages([
                    "acces.{$code}" => __("Le rôle « :role » n'existe pas dans l'outil :outil.", ['role' => $role, 'outil' => $outil->nom]),
                ]);
            }

            $resultat[$outil->id] = ['role' => $role];
        }

        return $resultat;
    }
}
