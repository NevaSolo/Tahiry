<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Paramètres de chaque organisation (lot 4, cahier des charges 4.9) : tranches de retard, tolérance des promesses,
 * règles d'escalade, modèles de lettres et réglages des prêts avec échéancier.
 *
 * Seuls les paramètres modifiés sont enregistrés (table `parametres`) ; les autres prennent la valeur par défaut
 * de config/recouvrement.php. Lus une fois par heure au plus (cache vidé à chaque enregistrement).
 */
class Parametres
{
    /** Réglages simples : clé => [libellé, minimum, maximum, unité, aide]. */
    public const REGLAGES = [
        'tolerance_promesses' => ['Tolérance des promesses', 0, 30, 'jours', 'Une promesse est tenue si le montant promis est payé au plus tard ce nombre de jours après la date promise.'],
        'file_sans_action_jours' => ['Relancer un dossier sans action depuis', 1, 90, 'jours', 'Passé ce délai sans relance ni lettre, le dossier revient dans la file du jour de l’agent.'],
        'echeances_rappel_jours' => ['Prévenir le client avant l’échéance', 0, 15, 'jours', 'Les échéances des prochains jours apparaissent dans « Ma file » et dans l’e-mail du matin de l’agent.'],
        'echeancier_penalite_defaut' => ['Pénalité de retard proposée', 0, 50, '% par mois', 'Proposée à la saisie d’un nouveau prêt ; chaque prêt garde son propre taux.'],
        'echeancier_jours_grace' => ['Délai de grâce avant pénalités', 0, 60, 'jours', 'Les pénalités ne courent qu’après ce nombre de jours suivant la date de l’échéance.'],
    ];

    /** Réglages décimaux (les autres sont des nombres entiers de jours). */
    private const DECIMAUX = ['echeancier_penalite_defaut'];

    /** Couleurs des tranches de retard (charte : de l'ambre au bordeaux). */
    public const COULEURS_TRANCHES = ['#FBBF24', '#F59E0B', '#EF4444', '#B91C1C', '#7F1D1D'];

    /** Étapes d'escalade : code => [action proposée, qui, modèle de lettre à imprimer]. Seuils modifiables. */
    public const ETAPES = [
        'appel' => ['Appeler le client ou lui envoyer un SMS', 'Agent', null],
        'relance_1' => ['Imprimer la lettre de 1re relance', 'Agent', 'relance_1'],
        'relance_2' => ['Lettre de 2e relance et visite au client', 'Agent', 'relance_2'],
        'mise_en_demeure' => ['Mise en demeure', 'Superviseur ou administrateur', 'mise_en_demeure'],
        'signalement' => ['Décision du superviseur : rééchelonnement ou contentieux', 'Superviseur', null],
    ];

    public const ESCALADE_DEFAUT = ['appel' => 1, 'relance_1' => 15, 'relance_2' => 30, 'mise_en_demeure' => 60, 'signalement' => 90];

    public const TRANCHES_DEFAUT = [30, 60, 90, 180];

    /** Lecture gardée le temps de la requête (le service est un singleton). */
    private array $memoire = [];

    /** Valeurs enregistrées pour l'organisation (sans les valeurs par défaut). */
    public function enregistrees(string $organisation): array
    {
        return $this->memoire[$organisation] ??= Cache::remember("parametres:{$organisation}", now()->addHour(), fn () => DB::table('parametres')
            ->where('organisation', $organisation)->pluck('valeur', 'cle')
            ->map(fn ($v) => json_decode($v, true))->all());
    }

    public function valeur(?string $organisation, string $cle): mixed
    {
        $enregistrees = $organisation ? $this->enregistrees($organisation) : [];

        return $enregistrees[$cle] ?? $this->defaut($cle);
    }

    public function entier(?string $organisation, string $cle): int
    {
        return (int) $this->valeur($organisation, $cle);
    }

    public function decimal(?string $organisation, string $cle): float
    {
        return (float) $this->valeur($organisation, $cle);
    }

    public function defaut(string $cle): mixed
    {
        return match (true) {
            $cle === 'tranches' => self::TRANCHES_DEFAUT,
            $cle === 'escalade' => self::ESCALADE_DEFAUT,
            str_starts_with($cle, 'lettre_') => null,
            default => config('recouvrement.'.$cle),
        };
    }

    /** Tranches de retard : code => [libellé, jours minimum, jours maximum (null : sans limite), couleur]. */
    public function tranches(?string $organisation): array
    {
        $bornes = $this->valeur($organisation, 'tranches');
        $tranches = [];
        $min = 0;
        foreach ($bornes as $i => $max) {
            $tranches[($min ?: 1).'-'.$max] = [($min ?: 1).' à '.$max.' j', $min, $max, self::COULEURS_TRANCHES[$i]];
            $min = $max + 1;
        }
        $dernier = end($bornes);
        $tranches[$dernier.'+'] = ['Plus de '.$dernier.' j', $dernier + 1, null, self::COULEURS_TRANCHES[4]];

        return $tranches;
    }

    /** Étapes d'escalade avec leur seuil, de la plus douce à la plus ferme. */
    public function escalade(?string $organisation): array
    {
        $seuils = $this->valeur($organisation, 'escalade') + self::ESCALADE_DEFAUT;
        $etapes = [];
        foreach (self::ETAPES as $code => [$action, $qui, $modele]) {
            $etapes[$code] = ['action' => $action, 'qui' => $qui, 'modele' => $modele, 'jours' => (int) $seuils[$code]];
        }

        return $etapes;
    }

    /** Étape proposée pour un retard donné (la plus ferme dont le seuil est atteint), null si aucun retard. */
    public function etapeProposee(?string $organisation, int $joursRetard): ?array
    {
        $proposee = null;
        foreach ($this->escalade($organisation) as $code => $etape) {
            if ($joursRetard >= $etape['jours']) {
                $proposee = $etape + ['code' => $code];
            }
        }

        return $proposee;
    }

    /**
     * Action proposée pour un dossier en cours : étape d'escalade atteinte, lettre correspondante déjà imprimée
     * pendant cet impayé (le cas échéant) et étape suivante. Null si le dossier n'est pas en retard.
     *
     * @return array{code: string, action: string, qui: string, modele: ?string, jours: int, faite: ?\App\Models\Lettre, suivante: ?array}|null
     */
    public function actionPour(\App\Models\Dossier $dossier): ?array
    {
        if (! $dossier->estEnCours()) {
            return null;
        }
        $etape = $this->etapeProposee($dossier->organisation, $dossier->joursRetard());
        if (! $etape) {
            return null;
        }
        $faite = null;
        if ($etape['modele']) {
            $lettres = $dossier->relationLoaded('lettres') ? $dossier->lettres : $dossier->lettres()->get();
            $faite = $lettres->where('modele', $etape['modele'])
                ->filter(fn ($l) => ! $dossier->date_premier_impaye || $l->cree_le->gte($dossier->date_premier_impaye))
                ->sortByDesc('cree_le')->first();
        }
        $etapes = $this->escalade($dossier->organisation);
        $codes = array_keys($etapes);
        $suivant = $codes[array_search($etape['code'], $codes, true) + 1] ?? null;

        return $etape + ['faite' => $faite, 'suivante' => $suivant ? $etapes[$suivant] : null];
    }

    /** Modèle de lettre de l'organisation : texte proposé par Tahiry, remplacé par celui de l'administrateur s'il l'a modifié. */
    public function modeleLettre(?string $organisation, string $code): array
    {
        $base = ServiceLettres::MODELES[$code];
        $perso = $this->valeur($organisation, 'lettre_'.$code);

        return $perso ? array_merge($base, array_intersect_key($perso, array_flip(['objet', 'paragraphes', 'formule'])), ['personnalise' => true]) : $base + ['personnalise' => false];
    }

    /** Enregistre des paramètres ; une valeur égale à la valeur par défaut est simplement retirée. */
    public function enregistrer(string $organisation, array $valeurs, Contexte $contexte): void
    {
        DB::transaction(function () use ($organisation, $valeurs, $contexte) {
            foreach ($valeurs as $cle => $valeur) {
                $requete = DB::table('parametres')->where('organisation', $organisation)->where('cle', $cle);
                if ($valeur === null || $valeur == $this->defaut($cle)) {
                    $requete->delete();

                    continue;
                }
                DB::table('parametres')->updateOrInsert(['organisation' => $organisation, 'cle' => $cle], [
                    'valeur' => json_encode($valeur, JSON_UNESCAPED_UNICODE),
                    'modifie_par_identifiant' => $contexte->identifiant,
                    'modifie_par_nom' => $contexte->nom,
                    'modifie_le' => now(),
                ]);
            }
        });
        Cache::forget("parametres:{$organisation}");
        unset($this->memoire[$organisation]);
    }

    /** Dernière modification (pour l'écran Paramètres). */
    public function derniereModification(string $organisation): ?object
    {
        return DB::table('parametres')->where('organisation', $organisation)->orderByDesc('modifie_le')->first(['modifie_par_nom', 'modifie_le']);
    }

    public static function estDecimal(string $cle): bool
    {
        return in_array($cle, self::DECIMAUX, true);
    }
}
