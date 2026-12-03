<?php

namespace App\Http\Controllers;

use App\Services\Contexte;
use App\Services\Parametres;
use App\Services\ServiceLettres;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Paramètres de l'organisation (lot 4, réservé à l'administrateur) : règles du recouvrement (délais, tranches de
 * retard, escalade, échéanciers) et modèles des lettres de relance.
 */
class ParametresController extends Controller
{
    /** Champs utilisables dans les lettres : code => description affichée à l'administrateur. */
    public const CHAMPS_LETTRES = [
        ':client' => 'nom du client',
        ':pret' => 'numéro du prêt',
        ':montant' => 'montant impayé (125 000 Ar)',
        ':montant_lettres' => 'montant en lettres',
        ':date_impaye' => 'date du premier impayé',
        ':jours' => 'jours de retard',
        ':agence' => 'agence du prêt',
        ':delai' => 'délai laissé au client (8 jours)',
    ];

    private const PARAGRAPHES_MAX = 8;

    public function __construct(private readonly Parametres $parametres) {}

    public function index(Request $requete, Contexte $contexte): View
    {
        $this->autoriser($contexte);
        $onglet = $requete->query('onglet') === 'lettres' ? 'lettres' : 'regles';
        $lettre = array_key_exists((string) $requete->query('lettre'), ServiceLettres::MODELES) ? $requete->query('lettre') : 'relance_1';
        $org = $contexte->organisation;

        return view('parametres.index', [
            'onglet' => $onglet,
            'lettre' => $lettre,
            'reglages' => collect(Parametres::REGLAGES)->mapWithKeys(fn ($r, $cle) => [$cle => $this->parametres->valeur($org, $cle)])->all(),
            'tranches' => $this->parametres->valeur($org, 'tranches'),
            'escalade' => $this->parametres->escalade($org),
            'modeles' => collect(ServiceLettres::MODELES)->mapWithKeys(fn ($m, $code) => [$code => $this->parametres->modeleLettre($org, $code)])->all(),
            'derniere' => $this->parametres->derniereModification($org),
        ]);
    }

    public function regles(Request $requete, Contexte $contexte): RedirectResponse
    {
        $this->autoriser($contexte);

        // Décimales saisies avec une virgule (2,5)
        $requete->merge(collect(Parametres::REGLAGES)->keys()->mapWithKeys(fn ($cle) => [$cle => str_replace([',', ' ', '%'], ['.', '', ''], (string) $requete->input($cle))])->all());

        $regles = ['tranches' => ['required', 'array', 'size:4'], 'tranches.*' => ['required', 'integer', 'min:1', 'max:3650'],
            'escalade' => ['required', 'array'], 'escalade.*' => ['required', 'integer', 'min:1', 'max:3650']];
        $messages = ['tranches.*.*' => 'Chaque limite de tranche est un nombre de jours entre 1 et 3650.', 'escalade.*.*' => 'Chaque seuil est un nombre de jours entre 1 et 3650.'];
        foreach (Parametres::REGLAGES as $cle => [$libelle, $min, $max]) {
            $regles[$cle] = ['required', Parametres::estDecimal($cle) ? 'numeric' : 'integer', 'min:'.$min, 'max:'.$max];
            $messages[$cle.'.*'] = "« {$libelle} » : entre {$min} et {$max}.";
        }
        $valides = $requete->validate($regles, $messages);

        $tranches = array_map('intval', array_values($valides['tranches']));
        $escalade = [];
        foreach (array_keys(Parametres::ETAPES) as $code) {
            $escalade[$code] = (int) ($valides['escalade'][$code] ?? throw ValidationException::withMessages(['escalade' => 'Chaque étape doit avoir un seuil.']));
        }
        if (! $this->croissant($tranches)) {
            throw ValidationException::withMessages(['tranches' => 'Les limites des tranches doivent aller en augmentant (par exemple 30, 60, 90, 180).']);
        }
        if (! $this->croissant(array_values($escalade))) {
            throw ValidationException::withMessages(['escalade' => 'Les seuils d’escalade doivent aller en augmentant : chaque étape commence plus tard que la précédente.']);
        }

        $valeurs = ['tranches' => $tranches, 'escalade' => $escalade];
        foreach (array_keys(Parametres::REGLAGES) as $cle) {
            $valeurs[$cle] = Parametres::estDecimal($cle) ? round((float) $valides[$cle], 2) : (int) $valides[$cle];
        }
        $this->parametres->enregistrer($contexte->organisation, $valeurs, $contexte);

        return redirect()->route('parametres')->with('succes', 'Règles enregistrées. Elles s’appliquent dès maintenant à toute l’organisation.');
    }

    public function lettre(Request $requete, string $modele, Contexte $contexte): RedirectResponse
    {
        $this->autoriser($contexte);
        abort_unless(array_key_exists($modele, ServiceLettres::MODELES), 404);

        $valides = $requete->validate([
            'objet' => ['required', 'string', 'max:200'],
            'paragraphes' => ['required', 'string', 'max:6000'],
            'formule' => ['required', 'string', 'max:300'],
        ], [
            'objet.required' => 'Indiquez l’objet de la lettre.',
            'paragraphes.required' => 'Le texte de la lettre est vide.',
            'formule.required' => 'Indiquez la formule de politesse.',
        ]);

        // Un paragraphe par bloc séparé d'une ligne vide
        $paragraphes = array_values(array_filter(array_map(fn ($p) => trim(preg_replace('/\s*\R\s*/', ' ', $p)), preg_split('/\R\s*\R/', trim($valides['paragraphes'])))));
        if (count($paragraphes) > self::PARAGRAPHES_MAX) {
            throw ValidationException::withMessages(['paragraphes' => 'Au plus '.self::PARAGRAPHES_MAX.' paragraphes : la lettre doit tenir sur une page.']);
        }

        // Champ inconnu (faute de frappe) : refusé plutôt qu'imprimé tel quel chez le client
        $texte = $valides['objet'].' '.implode(' ', $paragraphes).' '.$valides['formule'];
        preg_match_all('/:[a-z_]+/', $texte, $trouves);
        $inconnus = array_diff(array_unique($trouves[0]), array_keys(self::CHAMPS_LETTRES));
        if ($inconnus) {
            throw ValidationException::withMessages(['paragraphes' => 'Champ inconnu : '.implode(', ', $inconnus).'. Champs possibles : '.implode(', ', array_keys(self::CHAMPS_LETTRES)).'.']);
        }

        $base = ServiceLettres::MODELES[$modele];
        $perso = ['objet' => trim($valides['objet']), 'paragraphes' => $paragraphes, 'formule' => trim($valides['formule'])];
        $identique = $perso == array_intersect_key($base, $perso);
        $this->parametres->enregistrer($contexte->organisation, ['lettre_'.$modele => $identique ? null : $perso], $contexte);

        return redirect()->route('parametres', ['onglet' => 'lettres', 'lettre' => $modele])
            ->with('succes', 'Modèle « '.$base['libelle'].' » enregistré : les prochaines lettres utiliseront ce texte.');
    }

    public function reinitialiserLettre(string $modele, Contexte $contexte): RedirectResponse
    {
        $this->autoriser($contexte);
        abort_unless(array_key_exists($modele, ServiceLettres::MODELES), 404);
        $this->parametres->enregistrer($contexte->organisation, ['lettre_'.$modele => null], $contexte);

        return redirect()->route('parametres', ['onglet' => 'lettres', 'lettre' => $modele])
            ->with('succes', 'Texte proposé par Tahiry rétabli pour « '.ServiceLettres::MODELES[$modele]['libelle'].' ».');
    }

    /** Aperçu PDF du modèle enregistré, avec un client fictif (rien n'est enregistré). */
    public function apercuLettre(Request $requete, string $modele, Contexte $contexte, ServiceLettres $lettres): Response
    {
        $this->autoriser($contexte);
        abort_unless(array_key_exists($modele, ServiceLettres::MODELES), 404);

        return $lettres->apercu($modele, $contexte, $requete->session()->get('keycloak.access_token'));
    }

    private function autoriser(Contexte $contexte): void
    {
        abort_unless($contexte->estAdministrateur(), 403, 'Les paramètres sont réservés à l’administrateur de l’organisation.');
    }

    private function croissant(array $valeurs): bool
    {
        for ($i = 1; $i < count($valeurs); $i++) {
            if ($valeurs[$i] <= $valeurs[$i - 1]) {
                return false;
            }
        }

        return true;
    }
}
