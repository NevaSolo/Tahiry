<?php

namespace App\Services;

use App\Models\Paiement;
use App\Models\Promesse;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Statut des promesses (cahier des charges, section 4.5).
 *
 * Une promesse est tenue si les paiements du dossier (saisis à la main ou constatés à l'import, non annulés),
 * datés entre la promesse et la date promise + tolérance, atteignent le montant promis.
 * Passé ce délai : « tenue en partie » si une partie a été payée, « rompue » sinon.
 * Le calcul repart toujours des paiements : l'annulation d'un paiement fait revenir la promesse en arrière.
 */
class ServicePromesses
{
    /** Recalcule les promesses des dossiers donnés (après un paiement ou son annulation). */
    public function evaluerDossiers(array $dossierIds): int
    {
        return $this->evaluer(Promesse::whereIn('dossier_id', $dossierIds)->where('statut', '!=', Promesse::REMPLACEE));
    }

    /** Promesses en cours d'une organisation (après un import, et chaque matin pour celles dont le délai est passé). */
    public function evaluerOrganisation(?string $organisation = null, bool $seulementEchues = false): int
    {
        $requete = Promesse::where('statut', Promesse::EN_COURS)
            ->when($organisation, fn (Builder $q) => $q->whereHas('dossier', fn ($d) => $d->where('organisation', $organisation)))
            // Tolérance propre à chaque organisation : on retient toute promesse dont la date est passée, la limite exacte
            // (date + tolérance de l'organisation) est appliquée par evaluer()
            ->when($seulementEchues, fn (Builder $q) => $q->where('echeance', '<', CarbonImmutable::today()->toDateString()));

        return $this->evaluer($requete);
    }

    private function evaluer(Builder $requete): int
    {
        $aujourdhui = CarbonImmutable::today();
        $changes = 0;

        // lazyById : sûr même si la mise à jour fait sortir la promesse du filtre
        $requete->with('dossier:id,organisation')->lazyById(200)->each(function (Promesse $promesse) use ($aujourdhui, &$changes) {
            $paye = (int) Paiement::where('dossier_id', $promesse->dossier_id)
                ->whereNull('annule_le')
                ->whereBetween('date_paiement', [$promesse->cree_le->toDateString(), $promesse->limite()->toDateString()])
                ->sum('montant');

            $statut = match (true) {
                $paye >= $promesse->montant => Promesse::TENUE,
                $aujourdhui->greaterThan($promesse->limite()) => $paye > 0 ? Promesse::TENUE_PARTIE : Promesse::ROMPUE,
                default => Promesse::EN_COURS,
            };

            if ($statut !== $promesse->statut || $paye !== (int) $promesse->montant_paye) {
                $promesse->update([
                    'statut' => $statut,
                    'montant_paye' => $paye,
                    'statut_le' => $statut === $promesse->statut ? $promesse->statut_le : ($statut === Promesse::EN_COURS ? null : now()),
                ]);
                $changes++;
            }
        });

        return $changes;
    }
}
