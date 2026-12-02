<?php

namespace App\Http\Controllers;

use App\Actions\Utilisateurs\ImportUtilisateurs;
use App\Actions\Utilisateurs\OutilsSouscrits;
use App\Models\Outil;
use App\Models\Utilisateur;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Import CSV des utilisateurs (F-25), réservé aux administrateurs de l'organisation.
 * L'analyse est gardée 30 minutes (cache, liée à la personne) le temps de la confirmer ; le résultat, 24 heures pour le rapport.
 */
class ImportUtilisateursController extends Controller
{
    public function index(Request $requete, ImportUtilisateurs $import): Response
    {
        Gate::authorize('viewAny', Utilisateur::class);

        return Inertia::render('Utilisateurs/Import', $this->contexte($requete, $import) + ['analyse' => null]);
    }

    /** Modèle à remplir, avec les vraies agences et les vrais outils de l'organisation en exemple. */
    public function modele(Request $requete): StreamedResponse
    {
        Gate::authorize('viewAny', Utilisateur::class);
        $organisation = $requete->user()->organisation;
        $agence = $organisation->agences()->orderBy('nom')->value('nom') ?? '';
        $outil = OutilsSouscrits::pour($organisation)->first();
        $exempleOutil = $outil ? $outil->code.':'.collect($outil->roles_json)->last() : '';

        return response()->streamDownload(function () use ($agence, $exempleOutil) {
            $sortie = fopen('php://output', 'w');
            fwrite($sortie, "\xEF\xBB\xBF"); // BOM : Excel ouvre le fichier en UTF-8
            foreach ([
                ['prenom', 'nom', 'email', 'telephone', 'agence', 'role', 'outils'],
                ['Tiana', 'Rabe', 'tiana.rabe@exemple.mg', '+261 34 00 000 10', $agence, 'utilisateur', $exempleOutil],
                ['Mialy', 'Rasoa', 'mialy.rasoa@exemple.mg', '', $agence, 'facturation', ''],
            ] as $ligne) {
                fputcsv($sortie, $ligne, ';');
            }
            fclose($sortie);
        }, 'modele-import-utilisateurs.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function analyser(Request $requete, ImportUtilisateurs $import): RedirectResponse
    {
        Gate::authorize('viewAny', Utilisateur::class);
        $requete->validate(['fichier' => ['required', 'file', 'mimes:csv,txt', 'max:1024']], [
            'fichier.required' => __('Choisissez un fichier CSV.'),
            'fichier.mimes' => __('Le fichier doit être au format CSV (Excel : Fichier › Enregistrer sous › CSV UTF-8).'),
            'fichier.max' => __('Fichier trop lourd (1 Mo maximum).'),
        ]);

        $resultat = $import->analyser((string) file_get_contents($requete->file('fichier')->getRealPath()), $requete->user()->organisation);
        if ($resultat['erreurGlobale']) {
            return back()->withErrors(['fichier' => $resultat['erreurGlobale']]);
        }

        $jeton = (string) Str::uuid();
        Cache::put($this->cle($jeton), [
            'utilisateur_id' => $requete->user()->id,
            'fichier' => mb_substr($requete->file('fichier')->getClientOriginalName(), 0, 120),
            'lignes' => $resultat['lignes'],
            'resultats' => null,
        ], now()->addMinutes(30));

        return redirect()->route('utilisateurs.import.show', $jeton);
    }

    public function show(Request $requete, string $jeton, ImportUtilisateurs $import): Response|RedirectResponse
    {
        $analyse = $this->analyse($requete, $jeton);
        if (! $analyse) {
            return redirect()->route('utilisateurs.import')->with('erreur', __('Cet aperçu a expiré (30 minutes) : envoyez de nouveau le fichier.'));
        }

        return Inertia::render('Utilisateurs/Import', $this->contexte($requete, $import) + ['analyse' => [
            'jeton' => $jeton,
            'fichier' => $analyse['fichier'],
            'lignes' => $analyse['resultats'] ?? $analyse['lignes'],
            'importe' => $analyse['resultats'] !== null,
        ]]);
    }

    public function importer(Request $requete, string $jeton, ImportUtilisateurs $import): RedirectResponse
    {
        $analyse = $this->analyse($requete, $jeton);
        if (! $analyse) {
            return redirect()->route('utilisateurs.import')->with('erreur', __('Cet aperçu a expiré (30 minutes) : envoyez de nouveau le fichier.'));
        }
        if ($analyse['resultats'] !== null) {
            return redirect()->route('utilisateurs.import.show', $jeton)->with('erreur', __('Ce fichier a déjà été importé.'));
        }

        // Verrou : un double clic n'importe pas deux fois
        $verrou = Cache::lock("import:{$jeton}", 600);
        if (! $verrou->get()) {
            return back()->with('erreur', __('Import déjà en cours.'));
        }

        try {
            $resultats = $import->importer($requete->user(), $analyse['lignes']);
            Cache::put($this->cle($jeton), ['resultats' => $resultats] + $analyse, now()->addDay());
        } finally {
            $verrou->release();
        }

        $invites = collect($resultats)->where('resultat', 'invite')->count();

        return redirect()->route('utilisateurs.import.show', $jeton)
            ->with($invites ? 'succes' : 'erreur', $invites ? "{$invites} invitation(s) envoyée(s). Chaque personne reçoit un e-mail pour choisir son mot de passe (lien valable 72 h)." : 'Aucune invitation envoyée : voir le détail ligne par ligne.');
    }

    /** Rapport CSV (après import : ce qui a été fait ; avant : les erreurs à corriger). */
    public function rapport(Request $requete, string $jeton): StreamedResponse|RedirectResponse
    {
        $analyse = $this->analyse($requete, $jeton);
        if (! $analyse) {
            return redirect()->route('utilisateurs.import')->with('erreur', __('Ce rapport a expiré.'));
        }

        $lignes = $analyse['resultats'] ?? $analyse['lignes'];
        $statuts = ['invite' => 'Invité', 'erreur' => 'Échec', 'ignoree' => 'Refusée'];

        return response()->streamDownload(function () use ($lignes, $statuts) {
            $sortie = fopen('php://output', 'w');
            fwrite($sortie, "\xEF\xBB\xBF");
            fputcsv($sortie, ['ligne', 'prenom', 'nom', 'email', 'statut', 'detail'], ';');
            foreach ($lignes as $l) {
                $statut = isset($l['resultat']) ? $statuts[$l['resultat']] : ($l['erreurs'] ? 'À corriger' : 'Prête');
                $detail = $l['detail'] ?? implode(' ', $l['erreurs']);
                fputcsv($sortie, [$l['numero'], $l['prenom'], $l['nom'], $l['email'], $statut, $detail], ';');
            }
            fclose($sortie);
        }, 'rapport-import-utilisateurs.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function contexte(Request $requete, ImportUtilisateurs $import): array
    {
        $organisation = $requete->user()->organisation;

        return [
            'placesRestantes' => $import->placesRestantes($organisation),
            'lignesMax' => ImportUtilisateurs::LIGNES_MAX,
            'agences' => $organisation->agences()->orderBy('nom')->pluck('nom'),
            'outils' => OutilsSouscrits::pour($organisation)->map(fn (Outil $o) => ['code' => $o->code, 'nom' => $o->nom, 'roles' => $o->roles_json])->values(),
        ];
    }

    /** Analyse en cache, uniquement pour la personne qui l'a lancée. */
    private function analyse(Request $requete, string $jeton): ?array
    {
        Gate::authorize('viewAny', Utilisateur::class);
        $analyse = Cache::get($this->cle($jeton));

        return $analyse && $analyse['utilisateur_id'] === $requete->user()->id ? $analyse : null;
    }

    private function cle(string $jeton): string
    {
        return "import-utilisateurs:{$jeton}";
    }
}
