<?php

namespace App\Services;

use App\Models\Affectation;
use App\Models\Agent;
use App\Models\Debiteur;
use App\Models\Dossier;
use App\Models\Modification;
use App\Models\Paiement;
use App\Models\Promesse;
use App\Models\Relance;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Actions sur les dossiers (cahier des charges Recouvrement, sections 4.2 à 4.5).
 * Tout est tracé : modifications (ancienne et nouvelle valeur), paiements jamais supprimés, relances non modifiables.
 */
class ServiceDossiers
{
    public function __construct(private readonly ServicePromesses $promesses, private readonly ServiceEcheancier $echeancier) {}

    /** Champs journalisés à la modification d'un dossier créé à la main. */
    private const LIBELLES = [
        'nom' => 'Nom du client', 'telephone' => 'Téléphone', 'adresse' => 'Adresse', 'numero_client' => 'N° client',
        'agence' => 'Agence', 'produit' => 'Produit', 'date_deblocage' => 'Date de déblocage', 'montant_prete' => 'Montant prêté',
        'capital_restant_du' => 'Capital restant dû', 'impaye_capital' => 'Capital impayé', 'impaye_interets' => 'Intérêts impayés',
        'impaye_penalites' => 'Pénalités', 'montant_impaye' => 'Total impayé', 'date_premier_impaye' => 'Date du premier impayé',
        'duree_mois' => 'Durée', 'taux_annuel' => 'Taux d’intérêt annuel', 'methode_interets' => 'Calcul des intérêts',
        'date_premiere_echeance' => 'Première échéance', 'taux_penalite' => 'Taux de pénalité',
    ];

    /** Création manuelle : le dossier d'un agent lui est affecté d'office. */
    public function creer(array $donnees, Contexte $contexte, ?Agent $agent): Dossier
    {
        return DB::transaction(function () use ($donnees, $contexte, $agent) {
            $numeroClient = $donnees['numero_client'] ?: $this->numeroClientManuel($contexte->organisation);
            $debiteur = Debiteur::firstOrNew(['organisation' => $contexte->organisation, 'numero_client' => $numeroClient]);
            $debiteur->fill(['nom' => $donnees['nom'], 'telephone' => $donnees['telephone'] ?: $debiteur->telephone, 'adresse' => $donnees['adresse'] ?: $debiteur->adresse])->save();

            $dossier = Dossier::create($this->montants($donnees) + [
                'organisation' => $contexte->organisation,
                'debiteur_id' => $debiteur->id,
                'numero_pret' => $donnees['numero_pret'],
                'agence' => $donnees['agence'],
                'produit' => $donnees['produit'] ?: null,
                'date_deblocage' => $donnees['date_deblocage'] ?: null,
                'montant_prete' => $donnees['montant_prete'],
                'capital_restant_du' => $donnees['capital_restant_du'],
                'date_premier_impaye' => $donnees['date_premier_impaye'],
                'origine' => Dossier::ORIGINE_MANUELLE,
                'agent_identifiant' => $agent?->identifiant,
                'agent_nom' => $agent?->nom,
                'cree_par_nom' => $contexte->nom,
                'derniere_action_le' => now(),
            ]);

            if ($agent) {
                Affectation::create(['dossier_id' => $dossier->id, 'agent_identifiant' => $agent->identifiant, 'agent_nom' => $agent->nom, 'par_nom' => $contexte->nom]);
            }

            return $dossier;
        });
    }

    /** Modification d'un dossier créé à la main : chaque champ changé est journalisé. */
    public function modifier(Dossier $dossier, array $donnees, Contexte $contexte): int
    {
        return DB::transaction(function () use ($dossier, $donnees, $contexte) {
            $debiteur = $dossier->debiteur;
            $avant = [
                'nom' => $debiteur->nom, 'telephone' => $debiteur->telephone, 'adresse' => $debiteur->adresse,
            ] + $dossier->only(['agence', 'produit', 'montant_prete', 'capital_restant_du', 'impaye_capital', 'impaye_interets', 'impaye_penalites', 'montant_impaye'])
              + ['date_deblocage' => $dossier->date_deblocage?->toDateString(), 'date_premier_impaye' => $dossier->date_premier_impaye->toDateString()];

            $apres = [
                'nom' => $donnees['nom'], 'telephone' => $donnees['telephone'] ?: null, 'adresse' => $donnees['adresse'] ?: null,
                'agence' => $donnees['agence'], 'produit' => $donnees['produit'] ?: null,
                'montant_prete' => $donnees['montant_prete'], 'capital_restant_du' => $donnees['capital_restant_du'],
                'date_deblocage' => $donnees['date_deblocage'] ?: null, 'date_premier_impaye' => $donnees['date_premier_impaye'],
            ] + $this->montants($donnees);

            $changes = 0;
            foreach ($apres as $champ => $valeur) {
                if ((string) ($avant[$champ] ?? '') === (string) ($valeur ?? '')) {
                    continue;
                }
                $changes++;
                Modification::create([
                    'dossier_id' => $dossier->id,
                    'champ' => $champ,
                    'ancienne_valeur' => $this->lisible($champ, $avant[$champ] ?? null),
                    'nouvelle_valeur' => $this->lisible($champ, $valeur),
                    'auteur_nom' => $contexte->nom,
                ]);
            }

            if ($changes) {
                $debiteur->update(['nom' => $apres['nom'], 'telephone' => $apres['telephone'], 'adresse' => $apres['adresse']]);
                $dossier->update(array_diff_key($apres, array_flip(['nom', 'telephone', 'adresse'])));
            }

            return $changes;
        });
    }

    public function enregistrerPaiement(Dossier $dossier, array $donnees, Contexte $contexte): Paiement
    {
        return DB::transaction(function () use ($dossier, $donnees, $contexte) {
            $dossier = Dossier::whereKey($dossier->id)->lockForUpdate()->first();
            if ($dossier->avec_echeancier) {
                // Prêt avec échéancier : le paiement est réparti sur les échéances par le recalcul
                $paiement = Paiement::create([
                    'dossier_id' => $dossier->id, 'montant' => $donnees['montant'], 'date_paiement' => $donnees['date_paiement'],
                    'moyen' => $donnees['moyen'], 'reference' => $donnees['reference'] ?: null, 'source' => 'manuel',
                    'auteur_identifiant' => $contexte->identifiant, 'auteur_nom' => $contexte->nom,
                ]);
                $dossier->update(['derniere_action_le' => now()]);
                $this->echeancier->recalculer($dossier, $contexte->nom);
                $this->promesses->evaluerDossiers([$dossier->id]);

                return $paiement;
            }
            $repartition = $dossier->imputer($donnees['montant']);
            $imputation = [];
            foreach (['impaye_penalites', 'impaye_interets', 'impaye_capital'] as $champ) {
                $imputation[$champ] = (int) $dossier->{$champ} - $repartition[$champ];
            }

            $paiement = Paiement::create([
                'dossier_id' => $dossier->id,
                'montant' => $donnees['montant'],
                'date_paiement' => $donnees['date_paiement'],
                'moyen' => $donnees['moyen'],
                'reference' => $donnees['reference'] ?: null,
                'source' => 'manuel',
                'imputation' => $imputation + ['montant_impaye' => (int) $dossier->montant_impaye - $repartition['montant_impaye']],
                'auteur_identifiant' => $contexte->identifiant,
                'auteur_nom' => $contexte->nom,
            ]);

            $dossier->fill($repartition + ['derniere_action_le' => now()]);
            // Plus rien à payer : régularisé d'office
            if ($dossier->montant_impaye === 0 && $dossier->estEnCours()) {
                $dossier->fill(['statut' => Dossier::REGULARISE, 'regularise_le' => now()]);
                Modification::create(['dossier_id' => $dossier->id, 'champ' => 'statut', 'ancienne_valeur' => 'En cours',
                    'nouvelle_valeur' => 'Régularisé (impayé soldé)', 'auteur_nom' => $contexte->nom]);
            }
            $dossier->save();
            $this->promesses->evaluerDossiers([$dossier->id]); // la promesse en cours est peut-être tenue

            return $paiement;
        });
    }

    /** Annulation motivée : le paiement reste visible, barré ; l'impayé est rétabli. */
    public function annulerPaiement(Paiement $paiement, string $motif, Contexte $contexte): void
    {
        DB::transaction(function () use ($paiement, $motif, $contexte) {
            $paiement = Paiement::whereKey($paiement->id)->lockForUpdate()->first();
            if ($paiement->estAnnule()) {
                throw ValidationException::withMessages(['motif' => 'Ce paiement est déjà annulé.']);
            }
            $paiement->update(['annule_le' => now(), 'annule_par_nom' => $contexte->nom, 'motif_annulation' => $motif]);

            $dossierPaye = Dossier::find($paiement->dossier_id);
            if ($dossierPaye?->avec_echeancier) {
                $dossierPaye->update(['derniere_action_le' => now()]);
                $this->echeancier->recalculer($dossierPaye, $contexte->nom);
                $this->promesses->evaluerDossiers([$dossierPaye->id]);

                return;
            }
            if ($paiement->source !== 'manuel') {
                // Un paiement constaté à l'import n'a pas modifié les montants (ils viennent du fichier)
                $this->promesses->evaluerDossiers([$paiement->dossier_id]);

                return;
            }
            $dossier = Dossier::whereKey($paiement->dossier_id)->lockForUpdate()->first();
            $imputation = $paiement->imputation ?? ['impaye_capital' => $paiement->montant, 'montant_impaye' => $paiement->montant];
            foreach (['impaye_penalites', 'impaye_interets', 'impaye_capital', 'montant_impaye'] as $champ) {
                $dossier->{$champ} = (int) $dossier->{$champ} + (int) ($imputation[$champ] ?? 0);
            }
            if (! $dossier->estEnCours() && $dossier->montant_impaye > 0) {
                $dossier->fill(['statut' => Dossier::EN_COURS, 'regularise_le' => null]);
                Modification::create(['dossier_id' => $dossier->id, 'champ' => 'statut', 'ancienne_valeur' => 'Régularisé',
                    'nouvelle_valeur' => 'En cours (paiement annulé)', 'auteur_nom' => $contexte->nom]);
            }
            $dossier->derniere_action_le = now();
            $dossier->save();
            $this->promesses->evaluerDossiers([$dossier->id]); // une promesse tenue grâce à ce paiement ne l'est plus
        });
    }

    public function regulariser(Dossier $dossier, Contexte $contexte): void
    {
        DB::transaction(function () use ($dossier, $contexte) {
            $dossier->update(['statut' => Dossier::REGULARISE, 'regularise_le' => now(), 'derniere_action_le' => now()]);
            Modification::create(['dossier_id' => $dossier->id, 'champ' => 'statut', 'ancienne_valeur' => 'En cours',
                'nouvelle_valeur' => 'Régularisé', 'auteur_nom' => $contexte->nom]);
        });
    }

    public function affecter(Dossier $dossier, ?Agent $agent, Contexte $contexte): void
    {
        if ($dossier->agent_identifiant === $agent?->identifiant) {
            return;
        }
        DB::transaction(function () use ($dossier, $agent, $contexte) {
            $dossier->update(['agent_identifiant' => $agent?->identifiant, 'agent_nom' => $agent?->nom]);
            Affectation::create(['dossier_id' => $dossier->id, 'agent_identifiant' => $agent?->identifiant,
                'agent_nom' => $agent?->nom, 'par_nom' => $contexte->nom]);
        });
    }

    /** Relance : date et auteur automatiques ; une promesse est enregistrée avec si le résultat est « promesse ». */
    public function enregistrerRelance(Dossier $dossier, array $donnees, Contexte $contexte): Relance
    {
        return DB::transaction(function () use ($dossier, $donnees, $contexte) {
            $relance = Relance::create([
                'dossier_id' => $dossier->id,
                'type' => $donnees['type'],
                'resultat' => $donnees['resultat'],
                'commentaire' => $donnees['commentaire'] ?: null,
                'auteur_identifiant' => $contexte->identifiant,
                'auteur_nom' => $contexte->nom,
            ]);
            if ($donnees['resultat'] === 'promesse') {
                // Une nouvelle promesse prend la suite de celle en cours
                Promesse::where('dossier_id', $dossier->id)->where('statut', Promesse::EN_COURS)
                    ->update(['statut' => Promesse::REMPLACEE, 'statut_le' => now()]);
                Promesse::create(['dossier_id' => $dossier->id, 'relance_id' => $relance->id,
                    'montant' => $donnees['montant_promis'], 'echeance' => $donnees['date_promise']]);
            }
            $dossier->update(['derniere_action_le' => now()]);

            return $relance;
        });
    }

    /** Montants de l'impayé : le total vaut la somme du détail s'il est donné. */
    private function montants(array $donnees): array
    {
        $detail = [
            'impaye_capital' => (int) ($donnees['impaye_capital'] ?? 0),
            'impaye_interets' => (int) ($donnees['impaye_interets'] ?? 0),
            'impaye_penalites' => (int) ($donnees['impaye_penalites'] ?? 0),
        ];
        $somme = array_sum($detail);

        return $detail + ['montant_impaye' => $somme > 0 ? $somme : (int) ($donnees['montant_impaye'] ?? 0)];
    }

    /** Numéro attribué à un client saisi sans numéro : M-000001, M-000002… */
    private function numeroClientManuel(string $organisation): string
    {
        $dernier = Debiteur::where('organisation', $organisation)->where('numero_client', 'like', 'M-%')
            ->orderByDesc('numero_client')->value('numero_client');

        return sprintf('M-%06d', $dernier ? ((int) substr($dernier, 2)) + 1 : 1);
    }

    private function lisible(string $champ, mixed $valeur): ?string
    {
        if ($valeur === null || $valeur === '') {
            return null;
        }
        if (in_array($champ, ['montant_prete', 'capital_restant_du', 'impaye_capital', 'impaye_interets', 'impaye_penalites', 'montant_impaye'], true)) {
            return Format::ariary((int) $valeur);
        }
        if (str_starts_with($champ, 'date_')) {
            return Format::date(CarbonImmutable::parse($valeur));
        }

        return (string) $valeur;
    }

    public static function libelleChamp(string $champ): string
    {
        return self::LIBELLES[$champ] ?? match ($champ) {
            'statut' => 'Statut',
            'origine' => 'Origine',
            default => $champ,
        };
    }
}
