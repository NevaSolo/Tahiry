<?php

namespace App\Services;

use App\Models\Annonce;
use App\Models\NotificationUtilisateur;
use Illuminate\Support\Str;

/**
 * Envoi des annonces dans la cloche (F-15, F-40), une seule fois, au début de leur période d'affichage.
 * Insertion groupée : une annonce peut viser des milliers d'utilisateurs.
 */
class DiffusionAnnonces
{
    /** Diffuse l'annonce si elle doit l'être maintenant. Renvoie le nombre de destinataires. */
    public function diffuser(Annonce $annonce): int
    {
        if (! $annonce->dans_la_cloche || $annonce->diffusee_le || $annonce->etat() !== 'en_cours') {
            return 0;
        }

        // Marquée d'abord : deux exécutions simultanées ne diffusent pas deux fois
        $prise = Annonce::whereKey($annonce->id)->whereNull('diffusee_le')->update(['diffusee_le' => now()]);
        if (! $prise) {
            return 0;
        }

        $total = 0;
        $maintenant = now();
        $annonce->destinataires()->select('id')->chunkById(500, function ($utilisateurs) use ($annonce, $maintenant, &$total) {
            NotificationUtilisateur::insert($utilisateurs->map(fn ($u) => [
                'utilisateur_id' => $u->id,
                'type' => 'annonce',
                'titre' => Str::limit($annonce->titre, 157),
                'texte' => Str::limit($annonce->texte, 297),
                'lien' => $annonce->lien && str_starts_with($annonce->lien, '/') ? $annonce->lien : '/',
                'cree_le' => $maintenant,
                'modifie_le' => $maintenant,
            ])->all());
            $total += $utilisateurs->count();
        });

        return $total;
    }

    /** Annonces arrivées à leur heure de début (tâche planifiée). */
    public function diffuserEnAttente(): int
    {
        return Annonce::enCours()->where('dans_la_cloche', true)->whereNull('diffusee_le')->get()
            ->sum(fn (Annonce $a) => $this->diffuser($a));
    }
}
