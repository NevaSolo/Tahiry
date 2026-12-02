<?php

namespace App\Services;

use App\Models\Organisation;
use App\Models\Outil;
use App\Models\Utilisateur;

/**
 * Droits d'une organisation (F-71) : ce que son abonnement autorise, pour que chaque outil le vérifie lui-même.
 *
 * « acces_ouvert » est la réponse courte à la question d'un outil : « dois-je laisser entrer cette organisation ? »
 * (organisation active, abonnement en vigueur — délai de grâce compris — et outil inclus dans l'offre).
 */
class DroitsOrganisation
{
    /** @param  Outil|null  $outil  limite la réponse à cet outil (appel par le compte de service d'un outil) */
    public function calculer(Organisation $organisation, ?Outil $outil = null): array
    {
        $organisation->loadMissing('abonnementEnVigueur.offre.outils');
        $abonnement = $organisation->abonnementEnVigueur;
        $active = $organisation->estActive();
        $inclus = $abonnement?->offre->outils->pluck('id')->all() ?? [];

        $outils = ($outil ? collect([$outil]) : Outil::where('statut', '!=', 'inactif')->orderBy('ordre')->orderBy('nom')->get())
            ->map(function (Outil $o) use ($inclus, $active) {
                $souscrit = in_array($o->id, $inclus, true);

                return [
                    'code' => $o->code,
                    'nom' => $o->nom,
                    'souscrit' => $souscrit,
                    'statut_catalogue' => $o->statut,
                    // Utilisable maintenant : souscrit, organisation active, outil ouvert (actif ou bêta)
                    'acces_ouvert' => $active && $souscrit && in_array($o->statut, OutilsUtilisateur::STATUTS_OUVRABLES, true),
                    'roles' => $o->roles_json ?? [],
                ];
            })
            ->when(! $outil, fn ($liste) => $liste->filter(fn ($o) => $o['souscrit']))
            ->values();

        $occupes = Utilisateur::where('organisation_id', $organisation->id)->whereIn('statut', ['actif', 'invite'])->count();
        $max = $abonnement?->limiteUtilisateurs();

        return [
            'organisation' => [
                'code' => $organisation->code,
                'nom' => $organisation->nom,
                'statut' => $organisation->statut,
                'fuseau_horaire' => $organisation->fuseau_horaire,
            ],
            'acces_ouvert' => $active && $abonnement !== null && (! $outil || $outils->first()['acces_ouvert']),
            'abonnement' => $abonnement ? [
                'offre' => ['code' => $abonnement->offre->code, 'nom' => $abonnement->offre->nom],
                'debut_le' => $abonnement->debut_le->toDateString(),
                'fin_le' => $abonnement->fin_le->toDateString(),
                'fin_acces' => $abonnement->finAcces()->toDateString(),
                'jours_restants' => $abonnement->joursRestants(),
                'en_delai_de_grace' => $abonnement->estEnDelaiDeGrace(),
            ] : null,
            'limites' => [
                'utilisateurs_max' => $max,
                'utilisateurs_occupes' => $occupes,
                'utilisateurs_disponibles' => $max === null ? null : max(0, $max - $occupes),
            ],
            'outils' => $outils->all(),
        ];
    }
}
