<?php

namespace App\Services;

use App\Models\Abonnement;
use App\Models\DemandeAbonnement;
use App\Models\DemandeDemo;
use App\Models\EnvoiWebhook;
use App\Models\Facture;
use App\Models\JournalAudit;
use App\Models\Organisation;
use App\Models\Utilisateur;
use Illuminate\Support\Carbon;

/** Indicateurs du tableau de bord éditeur (F-63). Les organisations de type « editeur » (Tahiry) sont exclues. */
class IndicateursPlateforme
{
    public function calculer(): array
    {
        $aujourdhui = Carbon::today();
        $clients = Organisation::where('type', '!=', 'editeur')->with('abonnementEnVigueur.offre')->get();
        $idsClients = $clients->pluck('id');

        $enVigueur = $clients->map->abonnementEnVigueur->filter();
        $aRenouveler = $enVigueur->filter(fn (Abonnement $a) => $a->joursRestants() <= 30 && ! $this->aUnRelais($a));
        $enRetard = Facture::where('statut', 'en_attente')->whereDate('echeance_le', '<', $aujourdhui->toDateString());

        return [
            'organisations' => [
                'actives' => $clients->where('statut', 'actif')->count(),
                'suspendues' => $clients->where('statut', 'suspendu')->count(),
                'avecAbonnement' => $enVigueur->count(),
            ],
            'utilisateurs' => [
                'actifs' => Utilisateur::whereIn('organisation_id', $idsClients)->where('statut', 'actif')->count(),
                'invites' => Utilisateur::whereIn('organisation_id', $idsClients)->where('statut', 'invite')->count(),
                'connexions7Jours' => JournalAudit::where('action', 'connexion')->whereIn('organisation_id', $idsClients)
                    ->where('cree_le', '>=', now()->subDays(7))->distinct('utilisateur_id')->count('utilisateur_id'),
            ],
            // Revenu mensuel récurrent (HT) : prix mensuel des offres des abonnements en vigueur
            'revenuMensuelHt' => (int) $enVigueur->sum(fn (Abonnement $a) => $a->offre->prix_mensuel),
            'aEncaisserTtc' => (int) Facture::where('statut', 'en_attente')->sum('montant_ttc'),
            'facturesEnRetard' => ['nombre' => (clone $enRetard)->count(), 'ttc' => (int) (clone $enRetard)->sum('montant_ttc')],
            'demandesOuvertes' => DemandeDemo::whereIn('statut', DemandeDemo::STATUTS_OUVERTS)->count()
                + DemandeAbonnement::ouvertes()->count(),
            'webhooksEnEchec' => EnvoiWebhook::where('statut', 'abandonne')->where('evenement', '!=', 'ping')->where('cree_le', '>=', now()->subDays(30))->count(),

            'renouvellements' => $aRenouveler->sortBy(fn ($a) => $a->fin_le)->values()->map(fn (Abonnement $a) => [
                'organisationId' => $a->organisation_id,
                'organisation' => $clients->firstWhere('id', $a->organisation_id)->nom,
                'offre' => $a->offre->nom,
                'finLe' => $a->fin_le->toDateString(),
                'joursRestants' => $a->joursRestants(),
            ])->all(),
            'retards' => (clone $enRetard)->with('organisation:id,nom')->orderBy('echeance_le')->limit(5)->get()->map(fn (Facture $f) => [
                'organisationId' => $f->organisation_id,
                'organisation' => $f->organisation->nom,
                'numero' => $f->numero,
                'montantTtc' => $f->montant_ttc,
                'echeanceLe' => $f->echeance_le->toDateString(),
            ])->all(),
        ];
    }

    private function aUnRelais(Abonnement $a): bool
    {
        return Abonnement::where('organisation_id', $a->organisation_id)->where('id', '!=', $a->id)->where('statut', 'actif')
            ->whereDate('debut_le', '>', $a->debut_le)->whereDate('debut_le', '<=', $a->fin_le->copy()->addDay())->exists();
    }
}
