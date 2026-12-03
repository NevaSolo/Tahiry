<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\Dossier;
use App\Models\Paiement;
use App\Models\Piece;
use App\Models\Promesse;
use App\Models\Relance;
use App\Services\Contexte;
use App\Services\ServiceDossiers;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Fiche dossier, création et modification manuelles (cahier des charges, sections 4.2 et 4.4). */
class DossierController extends Controller
{
    private const MONTANTS = ['montant_prete', 'capital_restant_du', 'impaye_capital', 'impaye_interets', 'impaye_penalites', 'montant_impaye'];

    public function __construct(private readonly ServiceDossiers $service) {}

    public function create(Contexte $contexte): View
    {
        abort_unless($contexte->peutAgir(), 403, 'Votre rôle ne permet pas de créer de dossier.');

        return view('dossiers.formulaire', [
            'dossier' => null,
            'agents' => $contexte->estAgent() ? collect() : Agent::affectables($contexte)->get(),
        ]);
    }

    public function store(Request $requete, Contexte $contexte): RedirectResponse
    {
        abort_unless($contexte->peutAgir(), 403, 'Votre rôle ne permet pas de créer de dossier.');
        $donnees = $this->valider($requete, $contexte, null);

        // Un agent crée ses propres dossiers ; superviseur et administrateur peuvent choisir l'agent
        $agent = $contexte->estAgent()
            ? Agent::rattacher($contexte)
            : ($donnees['agent'] ? Agent::affectables($contexte)->where('identifiant', $donnees['agent'])->first() : null);

        $dossier = $this->service->creer($donnees, $contexte, $agent);

        return redirect()->route('dossiers.show', $dossier)->with('succes', 'Dossier créé.');
    }

    public function show(Request $requete, Dossier $dossier, Contexte $contexte): View
    {
        $contexte->verifierPortee($dossier);
        $dossier->load('debiteur.photo');

        // Pièces du dossier, et la photo d'identité actuelle du client même si elle a été prise sur un autre de ses prêts
        $pieces = Piece::where(fn ($q) => $q->where('dossier_id', $dossier->id)
            ->when($dossier->debiteur->photo, fn ($q) => $q->orWhere('id', $dossier->debiteur->photo->id)))
            ->orderByRaw("CASE WHEN type = 'photo_identite' THEN 0 ELSE 1 END")->latest('id')->get();

        return view('dossiers.fiche', [
            'dossier' => $dossier,
            'onglet' => match ($requete->query('onglet')) {
                'pieces' => 'pieces',
                'echeancier' => $dossier->avec_echeancier ? 'echeancier' : 'historique',
                default => 'historique',
            },
            'echeances' => $dossier->avec_echeancier ? $dossier->echeances()->get() : collect(),
            'pieces' => $pieces->whereNull('supprime_le')->values(),
            'promesse' => $dossier->promesses()->where('statut', '!=', Promesse::REMPLACEE)->latest('id')->first(),
            'historique' => $this->historique($dossier),
            'agents' => $contexte->peutAffecter() ? Agent::affectables($contexte)->get() : collect(),
            'autresPrets' => $contexte->dossiers()->where('debiteur_id', $dossier->debiteur_id)->whereKeyNot($dossier->id)->get(),
            // Lettres de relance (lot 3) : modèles permis à cette personne, dernières lettres imprimées
            'modelesLettres' => \App\Services\ServiceLettres::modelesPermis($contexte),
            'lettres' => $dossier->lettres()->latest('cree_le')->latest('id')->limit(5)->get(),
            // Escalade (lot 4) : action proposée selon le retard et les paramètres de l'organisation
            'actionProposee' => app(\App\Services\Parametres::class)->actionPour($dossier),
            'totalPaye' => $dossier->paiements()->whereNull('annule_le')->sum('montant'),
        ]);
    }

    public function edit(Dossier $dossier, Contexte $contexte): View|RedirectResponse
    {
        $contexte->verifierPortee($dossier);
        if ($dossier->avec_echeancier) {
            return redirect()->route('prets.edit', $dossier);
        }
        abort_unless($contexte->peutModifier($dossier), 403, $dossier->origine === Dossier::ORIGINE_IMPORT
            ? "Ce dossier vient de l'état des impayés importé : il se met à jour au prochain import."
            : 'Votre rôle ne permet pas de modifier ce dossier.');

        return view('dossiers.formulaire', ['dossier' => $dossier->load('debiteur'), 'agents' => collect()]);
    }

    public function update(Request $requete, Dossier $dossier, Contexte $contexte): RedirectResponse
    {
        $contexte->verifierPortee($dossier);
        abort_unless($contexte->peutModifier($dossier) && ! $dossier->avec_echeancier, 403, 'Ce dossier ne peut pas être modifié à la main.');

        $changes = $this->service->modifier($dossier, $this->valider($requete, $contexte, $dossier), $contexte);

        return redirect()->route('dossiers.show', $dossier)
            ->with('succes', $changes ? "Dossier modifié ({$changes} ".($changes > 1 ? 'champs' : 'champ').').' : 'Aucune modification.');
    }

    private function valider(Request $requete, Contexte $contexte, ?Dossier $dossier): array
    {
        $this->lireMontants($requete, self::MONTANTS);
        $montant = ['nullable', 'integer', 'min:0', 'max:100000000000'];

        $donnees = $requete->validate([
            'nom' => ['required', 'string', 'max:255'],
            'numero_client' => $dossier ? ['prohibited'] : ['nullable', 'string', 'max:40'],
            'telephone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9 +().-]+$/'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'numero_pret' => $dossier ? ['prohibited'] : ['required', 'string', 'max:40',
                Rule::unique('dossiers', 'numero_pret')->where('organisation', $contexte->organisation)],
            'agence' => ['required', Rule::in($contexte->agencesVisibles())],
            'produit' => ['nullable', 'string', 'max:255'],
            'date_deblocage' => ['nullable', 'date', 'before_or_equal:today'],
            'montant_prete' => $montant,
            'capital_restant_du' => $montant,
            'impaye_capital' => $montant,
            'impaye_interets' => $montant,
            'impaye_penalites' => $montant,
            'montant_impaye' => $montant,
            'date_premier_impaye' => ['required', 'date', 'before_or_equal:today'],
            'agent' => ['nullable', 'string', 'max:64'],
        ], [
            'numero_pret.unique' => 'Ce numéro de prêt existe déjà : ouvrez le dossier existant plutôt que d\'en créer un second.',
            'agence.in' => 'Choisissez une agence de la liste.',
            'telephone.regex' => 'Le numéro de téléphone ne peut contenir que des chiffres, espaces et « + ».',
            '*.integer' => 'Montant illisible : saisissez un nombre en Ariary, par exemple 1 250 000.',
        ], [
            'nom' => 'nom du client', 'numero_pret' => 'numéro de prêt', 'date_premier_impaye' => 'date du premier impayé',
            'date_deblocage' => 'date de déblocage',
        ]);

        $detail = (int) ($donnees['impaye_capital'] ?? 0) + (int) ($donnees['impaye_interets'] ?? 0) + (int) ($donnees['impaye_penalites'] ?? 0);
        if ($detail === 0 && empty($donnees['montant_impaye'])) {
            throw ValidationException::withMessages(['montant_impaye' => 'Indiquez le montant impayé (total, ou capital, intérêts et pénalités).']);
        }

        return $donnees + ['numero_client' => null, 'agent' => null] + array_fill_keys(['telephone', 'adresse', 'produit', 'date_deblocage'], null);
    }

    /** Historique du dossier, du plus récent au plus ancien : relances, paiements, modifications, affectations, imports. */
    private function historique(Dossier $dossier): Collection
    {
        $evenements = collect();

        foreach ($dossier->promesses()->whereIn('statut', [Promesse::TENUE, Promesse::TENUE_PARTIE, Promesse::ROMPUE])->get() as $pr) {
            $evenements->push(['le' => $pr->statut_le, 'genre' => 'promesse', 'statut' => $pr->statut,
                'titre' => 'Promesse '.mb_strtolower(Promesse::STATUTS[$pr->statut]),
                'texte' => Format::ariary($pr->montant).' promis pour le '.Format::date($pr->echeance).' · payé dans le délai : '.Format::ariary((int) $pr->montant_paye),
                'auteur' => null]);
        }
        foreach ($dossier->pieces()->get() as $pi) {
            $evenements->push(['le' => $pi->cree_le, 'genre' => 'piece', 'titre' => $pi->libelle().' ajoutée', 'piece' => $pi,
                'texte' => $pi->nom, 'auteur' => $pi->auteur_nom]);
            if ($pi->estSupprimee()) {
                $evenements->push(['le' => $pi->supprime_le, 'genre' => 'piece', 'titre' => $pi->libelle().' supprimée',
                    'texte' => 'Motif : '.$pi->motif_suppression, 'auteur' => $pi->supprime_par_nom]);
            }
        }
        foreach ($dossier->relances()->with(['promesse', 'pieces'])->get() as $r) {
            $detail = $r->promesse ? 'Promesse de '.Format::ariary($r->promesse->montant).' pour le '.Format::date($r->promesse->echeance).'.' : null;
            $evenements->push(['le' => $r->cree_le, 'genre' => 'relance', 'titre' => (Relance::TYPES[$r->type] ?? $r->type).' · '.(Relance::RESULTATS[$r->resultat] ?? $r->resultat),
                'texte' => $r->commentaire, 'detail' => $detail, 'auteur' => $r->auteur_nom, 'resultat' => $r->resultat]);
        }
        foreach ($dossier->paiements()->get() as $p) {
            $titre = $p->source === 'import'
                ? 'Paiement constaté à l\'import : '.Format::ariary($p->montant)
                : 'Paiement de '.Format::ariary($p->montant).($p->moyen ? ' · '.(Paiement::MOYENS[$p->moyen] ?? $p->moyen) : '');
            $evenements->push(['le' => $p->cree_le, 'genre' => 'paiement', 'titre' => $titre, 'paiement' => $p, 'auteur' => $p->auteur_nom,
                'detail' => 'Payé le '.Format::date($p->date_paiement).($p->reference ? ' · réf. '.$p->reference : '')]);
        }
        foreach ($dossier->modifications()->get() as $m) {
            $evenements->push(['le' => $m->cree_le, 'genre' => 'modification', 'titre' => ServiceDossiers::libelleChamp($m->champ),
                'texte' => ($m->ancienne_valeur ?? '(vide)').' → '.($m->nouvelle_valeur ?? '(vide)'), 'auteur' => $m->auteur_nom]);
        }
        foreach ($dossier->affectations()->get() as $a) {
            $evenements->push(['le' => $a->cree_le, 'genre' => 'affectation', 'titre' => $a->agent_nom ? 'Affecté à '.$a->agent_nom : 'Affectation retirée',
                'auteur' => $a->par_nom]);
        }
        foreach ($dossier->lettres()->get() as $l) {
            $evenements->push(['le' => $l->cree_le, 'genre' => 'lettre', 'titre' => 'Lettre imprimée : '.mb_strtolower(\App\Services\ServiceLettres::MODELES[$l->modele]['libelle'] ?? $l->modele),
                'texte' => 'Réf. '.$l->reference.' · impayé de '.Format::ariary($l->montant_impaye).' · '.$l->jours_retard.' j de retard', 'auteur' => $l->auteur_nom]);
        }
        foreach ($dossier->etats()->with('import')->get() as $e) {
            $evenements->push(['le' => $e->cree_le, 'genre' => 'import', 'titre' => 'Import de l\'état des impayés',
                'texte' => 'Impayé : '.Format::ariary($e->montant_impaye).' · '.$e->jours_retard.' j de retard',
                'auteur' => $e->import?->auteur_nom]);
        }
        $evenements->push(['le' => $dossier->cree_le, 'genre' => 'creation',
            'titre' => match (true) {
                $dossier->avec_echeancier => 'Prêt enregistré avec échéancier : '.Format::ariary((int) $dossier->montant_prete).' sur '.$dossier->duree_mois.' mois',
                $dossier->origine === Dossier::ORIGINE_MANUELLE => 'Dossier créé à la main',
                default => 'Dossier créé par import',
            },
            'auteur' => $dossier->cree_par_nom]);

        // À la même seconde, l'ordre d'enregistrement : la création reste en bas
        $rang = ['creation' => 0, 'import' => 1, 'affectation' => 2, 'modification' => 3, 'paiement' => 4, 'piece' => 5, 'relance' => 6, 'promesse' => 7, 'lettre' => 8];

        return $evenements->sortBy([fn ($a, $b) => $b['le'] <=> $a['le'], fn ($a, $b) => $rang[$b['genre']] <=> $rang[$a['genre']]])->values();
    }
}
