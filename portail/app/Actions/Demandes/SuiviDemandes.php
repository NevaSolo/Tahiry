<?php

namespace App\Actions\Demandes;

use App\Models\Abonnement;
use App\Models\DemandeAbonnement;
use App\Models\DemandeDemo;
use App\Models\JournalAudit;
use App\Models\Utilisateur;
use App\Notifications\DemandeTraitee;
use App\Notifications\NouvelleDemande;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Notification;

/**
 * Suivi des demandes par l'équipe Tahiry (F-64).
 *
 * - Démonstration : nouvelle → contactée → démo faite → gagnée / perdue.
 * - Évolution d'abonnement : nouvelle → en cours → traitée / refusée ; le client voit la réponse et la reçoit par e-mail.
 * - La première personne qui fait avancer une demande non attribuée la prend en charge.
 * - La note interne n'est jamais montrée au client ni écrite dans le journal.
 */
class SuiviDemandes
{
    /** Prévient l'équipe Tahiry (super-admins actifs) d'une nouvelle demande. */
    public static function signaler(DemandeDemo|DemandeAbonnement $demande): void
    {
        $equipe = Utilisateur::where('role_portail', Utilisateur::ROLE_SUPER_ADMIN)->where('statut', 'actif')->get();

        if ($equipe->isNotEmpty()) {
            Notification::send($equipe, new NouvelleDemande($demande));
        }
    }

    /** @param  array{statut?: string, assignee_a?: ?int, note_interne?: ?string}  $donnees */
    public function mettreAJourDemo(DemandeDemo $demande, array $donnees, Utilisateur $acteur): void
    {
        $this->appliquer($demande, $donnees, $acteur, DemandeDemo::STATUTS_FERMES);
    }

    /** @param  array{statut?: string, assignee_a?: ?int, note_interne?: ?string, reponse?: ?string}  $donnees */
    public function mettreAJourAbonnement(DemandeAbonnement $demande, array $donnees, Utilisateur $acteur): void
    {
        $vientDeSeFermer = $this->appliquer($demande, $donnees, $acteur, DemandeAbonnement::STATUTS_FERMES, fn () => $demande->traitee_par = $acteur->id);

        if ($vientDeSeFermer) {
            $this->prevenirDemandeur($demande);
        }
    }

    /** Une demande d'évolution aboutit à un abonnement enregistré depuis le back-office : elle est close automatiquement. */
    public function cloturerParAbonnement(DemandeAbonnement $demande, Abonnement $abonnement, Utilisateur $acteur): void
    {
        if (in_array($demande->statut, DemandeAbonnement::STATUTS_FERMES, true)) {
            return;
        }

        $abonnement->loadMissing('offre');
        $this->mettreAJourAbonnement($demande, [
            'statut' => 'traitee',
            'reponse' => $demande->reponse ?: "Votre abonnement {$abonnement->offre->nom} est enregistré du {$abonnement->debut_le->format('d/m/Y')} au {$abonnement->fin_le->format('d/m/Y')}"
                .($abonnement->limiteUtilisateurs() ? ", pour {$abonnement->limiteUtilisateurs()} utilisateurs." : '.'),
        ], $acteur);
    }

    /** @return bool true si la demande vient de passer à un statut fermé */
    private function appliquer(Model $demande, array $donnees, Utilisateur $acteur, array $statutsFermes, ?callable $aLaFermeture = null): bool
    {
        $avant = ['statut' => $demande->statut, 'assignee_a' => $demande->assignee_a];
        $demande->fill(array_intersect_key($donnees, array_flip(['statut', 'assignee_a', 'note_interne', 'reponse'])));

        // Faire avancer une demande non attribuée = la prendre en charge
        if (! array_key_exists('assignee_a', $donnees) && $demande->assignee_a === null && $demande->statut !== $avant['statut']) {
            $demande->assignee_a = $acteur->id;
        }

        $vientDeSeFermer = in_array($demande->statut, $statutsFermes, true) && ! in_array($avant['statut'], $statutsFermes, true);
        if ($vientDeSeFermer) {
            $demande->traitee_le = now();
            $aLaFermeture && $aLaFermeture();
        } elseif (! in_array($demande->statut, $statutsFermes, true)) {
            $demande->traitee_le = null; // réouverture
        }

        $demande->save();

        $apres = ['statut' => $demande->statut, 'assignee_a' => $demande->assignee_a];
        if ($apres !== $avant) {
            JournalAudit::consigner('demande_suivie', $acteur, $demande, $avant, $apres + ['type' => $demande instanceof DemandeDemo ? 'demo' : $demande->type]);
        }

        return $vientDeSeFermer;
    }

    private function prevenirDemandeur(DemandeAbonnement $demande): void
    {
        $demandeur = $demande->utilisateur;

        if ($demandeur && $demandeur->statut === 'actif') {
            $demandeur->notify(new DemandeTraitee($demande));
        }
    }
}
