<?php

namespace App\Http\Controllers;

use App\Models\Affectation;
use App\Models\Agent;
use App\Models\Debiteur;
use App\Models\Dossier;
use App\Models\Modification;
use App\Services\Contexte;
use App\Services\ServiceEcheancier;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Prêts gérés avec un échéancier (décision du 03/12/2026) : saisie au déblocage (montant, durée, taux annuel, méthode
 * de calcul des intérêts, pénalités), l'outil calcule les mensualités et suit le remboursement.
 * Les conditions se corrigent tant qu'aucun paiement n'est enregistré ; l'échéancier est alors recalculé.
 */
class PretController extends Controller
{
    private const CONDITIONS = ['montant_prete', 'date_deblocage', 'duree_mois', 'taux_annuel', 'methode_interets', 'date_premiere_echeance', 'taux_penalite'];

    public function __construct(private readonly ServiceEcheancier $echeancier) {}

    public function create(Request $requete, Contexte $contexte): View
    {
        abort_unless($contexte->peutAgir(), 403, 'Votre rôle ne permet pas de créer de prêt.');

        // « Nouveau prêt pour ce client » depuis sa fiche : client prérempli (s'il est dans la portée)
        $client = null;
        if ($id = $requete->integer('client')) {
            $client = Debiteur::where('organisation', $contexte->organisation)->whereKey($id)
                ->whereIn('id', $contexte->dossiers()->select('dossiers.debiteur_id'))->first();
        }

        return view('prets.formulaire', [
            'dossier' => null,
            'client' => $client,
            'agents' => $contexte->estAgent() ? collect() : Agent::affectables($contexte)->get(),
        ]);
    }

    public function store(Request $requete, Contexte $contexte): RedirectResponse
    {
        abort_unless($contexte->peutAgir(), 403, 'Votre rôle ne permet pas de créer de prêt.');
        $donnees = $this->valider($requete, $contexte, null);

        $agent = $contexte->estAgent()
            ? Agent::rattacher($contexte)
            : (! empty($donnees['agent']) ? Agent::affectables($contexte)->where('identifiant', $donnees['agent'])->first() : null);

        $dossier = DB::transaction(function () use ($donnees, $contexte, $agent) {
            $numeroClient = $donnees['numero_client'] ?: $this->numeroClientManuel($contexte->organisation);
            $debiteur = Debiteur::firstOrNew(['organisation' => $contexte->organisation, 'numero_client' => $numeroClient]);
            $debiteur->fill(['nom' => $donnees['nom'], 'telephone' => $donnees['telephone'] ?: $debiteur->telephone, 'adresse' => $donnees['adresse'] ?: $debiteur->adresse])->save();

            $dossier = Dossier::create($this->conditions($donnees) + [
                'organisation' => $contexte->organisation,
                'debiteur_id' => $debiteur->id,
                'numero_pret' => $donnees['numero_pret'] ?: $this->numeroPret($contexte->organisation),
                'agence' => $donnees['agence'],
                'produit' => $donnees['produit'] ?: null,
                'capital_restant_du' => $donnees['montant_prete'],
                'origine' => Dossier::ORIGINE_MANUELLE,
                'avec_echeancier' => true,
                'statut' => Dossier::A_JOUR,
                'agent_identifiant' => $agent?->identifiant,
                'agent_nom' => $agent?->nom,
                'cree_par_nom' => $contexte->nom,
                'derniere_action_le' => now(),
            ]);
            if ($agent) {
                Affectation::create(['dossier_id' => $dossier->id, 'agent_identifiant' => $agent->identifiant, 'agent_nom' => $agent->nom, 'par_nom' => $contexte->nom]);
            }
            $this->echeancier->generer($dossier);

            return $dossier;
        });

        return redirect()->route('dossiers.show', [$dossier, 'onglet' => 'echeancier'])
            ->with('succes', 'Prêt enregistré : '.$dossier->duree_mois.' mensualités de '.Format::ariary((int) $dossier->refresh()->mensualite).'.');
    }

    public function edit(Dossier $dossier, Contexte $contexte): View
    {
        $this->autoriser($dossier, $contexte);

        return view('prets.formulaire', ['dossier' => $dossier->load('debiteur'), 'client' => $dossier->debiteur, 'agents' => collect()]);
    }

    public function update(Request $requete, Dossier $dossier, Contexte $contexte): RedirectResponse
    {
        $this->autoriser($dossier, $contexte);
        $verrouille = $dossier->paiements()->whereNull('annule_le')->exists();
        if ($verrouille) {
            // Paiements enregistrés : les conditions ne changent plus (champs désactivés dans le formulaire)
            $requete->merge($this->conditionsDe($dossier));
        }
        $donnees = $this->valider($requete, $contexte, $dossier);

        $changes = DB::transaction(function () use ($dossier, $donnees, $contexte, $verrouille) {
            $debiteur = $dossier->debiteur;
            $avant = ['nom' => $debiteur->nom, 'telephone' => $debiteur->telephone, 'adresse' => $debiteur->adresse,
                'agence' => $dossier->agence, 'produit' => $dossier->produit] + $this->conditionsDe($dossier);
            $apres = ['nom' => $donnees['nom'], 'telephone' => $donnees['telephone'] ?: null, 'adresse' => $donnees['adresse'] ?: null,
                'agence' => $donnees['agence'], 'produit' => $donnees['produit'] ?: null] + ($verrouille ? $this->conditionsDe($dossier) : $this->conditions($donnees));

            $changes = 0;
            foreach ($apres as $champ => $valeur) {
                if ((string) ($avant[$champ] ?? '') === (string) ($valeur ?? '')) {
                    continue;
                }
                $changes++;
                Modification::create(['dossier_id' => $dossier->id, 'champ' => $champ, 'ancienne_valeur' => $this->lisible($champ, $avant[$champ]),
                    'nouvelle_valeur' => $this->lisible($champ, $valeur), 'auteur_nom' => $contexte->nom]);
            }
            if (! $changes) {
                return 0;
            }
            $debiteur->update(['nom' => $apres['nom'], 'telephone' => $apres['telephone'], 'adresse' => $apres['adresse']]);
            $dossier->update(array_diff_key($apres, array_flip(['nom', 'telephone', 'adresse'])));
            if (! $verrouille && array_diff_assoc(array_map('strval', $this->conditionsDe($dossier->refresh())), array_map('strval', $avant)) !== []) {
                $dossier->update(['capital_restant_du' => $dossier->montant_prete]);
                $this->echeancier->generer($dossier);
            }

            return $changes;
        });

        return redirect()->route('dossiers.show', [$dossier, 'onglet' => 'echeancier'])
            ->with('succes', $changes ? "Prêt modifié ({$changes} ".($changes > 1 ? 'champs' : 'champ').').' : 'Aucune modification.');
    }

    /** Aperçu de l'échéancier pendant la saisie (même calcul que l'enregistrement). */
    public function apercu(Request $requete, Contexte $contexte)
    {
        abort_unless($contexte->peutAgir(), 403);
        $this->lireMontants($requete, ['montant_prete']);
        $requete->merge(['taux_annuel' => $this->lireTaux($requete->input('taux_annuel'))]);
        $d = $requete->validate([
            'montant_prete' => ['required', 'integer', 'min:1000', 'max:100000000000'],
            'duree_mois' => ['required', 'integer', 'min:1', 'max:120'],
            'taux_annuel' => ['required', 'numeric', 'min:0', 'max:200'],
            'methode_interets' => ['required', Rule::in(array_keys(Dossier::METHODES))],
            'date_premiere_echeance' => ['required', 'date_format:Y-m-d'],
        ]);
        $lignes = ServiceEcheancier::calculer((int) $d['montant_prete'], (int) $d['duree_mois'], (float) $d['taux_annuel'], $d['methode_interets'],
            CarbonImmutable::createFromFormat('!Y-m-d', $d['date_premiere_echeance']));

        return response()->json([
            'lignes' => array_map(fn ($l) => $l + ['date' => Format::date(CarbonImmutable::parse($l['date_echeance']))], $lignes),
            'interets' => array_sum(array_column($lignes, 'interet')),
            'total' => array_sum(array_column($lignes, 'montant')),
        ]);
    }

    private function autoriser(Dossier $dossier, Contexte $contexte): void
    {
        $contexte->verifierPortee($dossier);
        abort_unless($dossier->avec_echeancier && $contexte->peutAgir(), 403, 'Ce dossier ne peut pas être modifié ici.');
    }

    private function valider(Request $requete, Contexte $contexte, ?Dossier $dossier): array
    {
        $this->lireMontants($requete, ['montant_prete']);
        $requete->merge(['taux_annuel' => $this->lireTaux($requete->input('taux_annuel')), 'taux_penalite' => $this->lireTaux($requete->input('taux_penalite'))]);

        return $requete->validate([
            'nom' => ['required', 'string', 'max:255'],
            'numero_client' => $dossier ? ['prohibited'] : ['nullable', 'string', 'max:40'],
            'telephone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9 +().-]+$/'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'numero_pret' => $dossier ? ['prohibited'] : ['nullable', 'string', 'max:40', Rule::unique('dossiers', 'numero_pret')->where('organisation', $contexte->organisation)],
            'agence' => ['required', Rule::in($contexte->agencesVisibles())],
            'produit' => ['nullable', 'string', 'max:255'],
            'montant_prete' => ['required', 'integer', 'min:1000', 'max:100000000000'],
            'date_deblocage' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'duree_mois' => ['required', 'integer', 'min:1', 'max:120'],
            'taux_annuel' => ['required', 'numeric', 'min:0', 'max:200'],
            'methode_interets' => ['required', Rule::in(array_keys(Dossier::METHODES))],
            'date_premiere_echeance' => ['required', 'date_format:Y-m-d', 'after:date_deblocage'],
            'taux_penalite' => ['required', 'numeric', 'min:0', 'max:50'],
            'agent' => ['nullable', 'string', 'max:64'],
        ], [
            'numero_pret.unique' => 'Ce numéro de prêt existe déjà dans l’organisation.',
            'agence.in' => 'Choisissez une agence de la liste.',
            'telephone.regex' => 'Le numéro de téléphone ne peut contenir que des chiffres, espaces et « + ».',
            'montant_prete.integer' => 'Montant illisible : saisissez un nombre en Ariary, par exemple 1 500 000.',
            'montant_prete.min' => 'Le montant prêté doit être d’au moins 1 000 Ar.',
            'date_premiere_echeance.after' => 'La première échéance doit venir après la date de déblocage.',
            'date_deblocage.before_or_equal' => 'La date de déblocage ne peut pas être dans le futur.',
            'taux_annuel.numeric' => 'Taux illisible : saisissez par exemple 24 ou 24,5.',
            'taux_penalite.numeric' => 'Taux illisible : saisissez par exemple 2 ou 1,5.',
        ], [
            'nom' => 'nom du client', 'montant_prete' => 'montant prêté', 'date_deblocage' => 'date de déblocage', 'duree_mois' => 'durée',
            'taux_annuel' => 'taux d’intérêt annuel', 'methode_interets' => 'méthode de calcul', 'date_premiere_echeance' => 'date de la première échéance',
            'taux_penalite' => 'taux de pénalité',
        ]) + ['numero_client' => null, 'numero_pret' => null, 'telephone' => null, 'adresse' => null, 'produit' => null, 'agent' => null];
    }

    private function conditions(array $d): array
    {
        return [
            'montant_prete' => (int) $d['montant_prete'], 'date_deblocage' => $d['date_deblocage'], 'duree_mois' => (int) $d['duree_mois'],
            'taux_annuel' => (float) $d['taux_annuel'], 'methode_interets' => $d['methode_interets'],
            'date_premiere_echeance' => $d['date_premiere_echeance'], 'taux_penalite' => (float) $d['taux_penalite'],
        ];
    }

    private function conditionsDe(Dossier $dossier): array
    {
        return [
            'montant_prete' => (int) $dossier->montant_prete, 'date_deblocage' => $dossier->date_deblocage?->toDateString(), 'duree_mois' => (int) $dossier->duree_mois,
            'taux_annuel' => (float) $dossier->taux_annuel, 'methode_interets' => $dossier->methode_interets,
            'date_premiere_echeance' => $dossier->date_premiere_echeance?->toDateString(), 'taux_penalite' => (float) $dossier->taux_penalite,
        ];
    }

    /** « 24,5 », « 24.5 % » → 24.5 ; vide → null ; illisible → texte laissé tel quel (refusé par la validation). */
    private function lireTaux(mixed $valeur): mixed
    {
        if ($valeur === null || trim((string) $valeur) === '') {
            return null;
        }
        $texte = str_replace([',', '%', ' ', "\u{00A0}"], ['.', '', '', ''], trim((string) $valeur));

        return is_numeric($texte) ? (float) $texte : $valeur;
    }

    private function lisible(string $champ, mixed $valeur): ?string
    {
        return match (true) {
            $valeur === null || $valeur === '' => null,
            $champ === 'montant_prete' => Format::ariary((int) $valeur),
            str_starts_with($champ, 'date_') => Format::date(CarbonImmutable::parse($valeur)),
            $champ === 'taux_annuel' => str_replace('.', ',', (string) (float) $valeur).' % par an',
            $champ === 'taux_penalite' => str_replace('.', ',', (string) (float) $valeur).' % par mois',
            $champ === 'duree_mois' => $valeur.' mois',
            $champ === 'methode_interets' => explode(' (', Dossier::METHODES[$valeur] ?? $valeur)[0],
            default => (string) $valeur,
        };
    }

    /** Numéro attribué à un client saisi sans numéro : M-000001, M-000002… (même suite que les dossiers saisis à la main). */
    private function numeroClientManuel(string $organisation): string
    {
        $dernier = Debiteur::where('organisation', $organisation)->where('numero_client', 'like', 'M-%')->orderByDesc('numero_client')->value('numero_client');

        return sprintf('M-%06d', $dernier ? ((int) substr($dernier, 2)) + 1 : 1);
    }

    /** Numéro de prêt attribué s'il n'est pas saisi : PR-2026-00001… */
    private function numeroPret(string $organisation): string
    {
        $prefixe = 'PR-'.now()->year.'-';
        $dernier = Dossier::where('organisation', $organisation)->where('numero_pret', 'like', $prefixe.'%')->lockForUpdate()->max('numero_pret');

        return $prefixe.str_pad((string) ($dernier ? (int) substr($dernier, strlen($prefixe)) + 1 : 1), 5, '0', STR_PAD_LEFT);
    }
}
