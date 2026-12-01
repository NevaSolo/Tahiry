<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\FactureController as FactureClient;
use App\Models\Facture;
use App\Models\JournalAudit;
use App\Models\Organisation;
use App\Services\Facturation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Factures de toutes les organisations (F-62) : suivi, paiements, annulations, facturation du mois. */
class FactureController extends Controller
{
    public function index(Request $requete): Response
    {
        $filtres = $requete->validate([
            'organisation' => ['nullable', 'integer'],
            'etat' => ['nullable', 'in:en_attente,en_retard,payee,annulee,a_regler'],
            'mois' => ['nullable', 'date_format:Y-m'],
            'numero' => ['nullable', 'string', 'max:20'],
        ]);
        $aujourdhui = Carbon::today()->toDateString();

        $factures = Facture::with('organisation:id,nom')
            ->when($filtres['organisation'] ?? null, fn ($q, $id) => $q->where('organisation_id', $id))
            ->when($filtres['numero'] ?? null, fn ($q, $n) => $q->where('numero', 'like', '%'.strtoupper($n).'%'))
            ->when($filtres['mois'] ?? null, fn ($q, $m) => $q->whereYear('emise_le', substr($m, 0, 4))->whereMonth('emise_le', substr($m, 5, 2)))
            ->when($filtres['etat'] ?? null, fn ($q, $etat) => match ($etat) {
                'a_regler' => $q->where('statut', 'en_attente'),
                'en_retard' => $q->where('statut', 'en_attente')->whereDate('echeance_le', '<', $aujourdhui),
                'en_attente' => $q->where('statut', 'en_attente')->whereDate('echeance_le', '>=', $aujourdhui),
                default => $q->where('statut', $etat),
            })
            ->orderByDesc('emise_le')
            ->orderByDesc('numero')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Facture $f) => self::resume($f));

        $enAttente = Facture::where('statut', 'en_attente');

        return Inertia::render('Admin/Factures/Index', [
            'factures' => $factures,
            'filtres' => $filtres,
            'totaux' => [
                'aEncaisserTtc' => (int) (clone $enAttente)->sum('montant_ttc'),
                'enRetardTtc' => (int) (clone $enAttente)->whereDate('echeance_le', '<', $aujourdhui)->sum('montant_ttc'),
                'encaisseMoisTtc' => (int) Facture::where('statut', 'payee')->whereYear('payee_le', now()->year)->whereMonth('payee_le', now()->month)->sum('montant_ttc'),
            ],
            'organisations' => Organisation::where('type', '!=', 'editeur')->orderBy('nom')->get(['id', 'nom']),
            'moyensPaiement' => Facture::MOYENS_PAIEMENT,
            'moisCourant' => now()->format('Y-m'),
            'editeurFictif' => (bool) config('tahiry.editeur.fictif'),
        ]);
    }

    public function payer(Request $requete, Facture $facture, Facturation $facturation): RedirectResponse
    {
        $donnees = $requete->validate([
            'moyen' => ['required', Rule::in(Facture::MOYENS_PAIEMENT)],
            'reference' => ['nullable', 'string', 'max:100'],
            'payee_le' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:'.$facture->emise_le->toDateString()],
        ], [
            'moyen.required' => 'Choisissez le moyen de paiement.',
            'payee_le.before_or_equal' => 'La date de paiement ne peut pas être dans le futur.',
            'payee_le.after_or_equal' => 'La date de paiement précède l’émission de la facture.',
        ]);

        if ($facture->statut === 'payee') {
            return back()->with('erreur', "La facture {$facture->numero} est déjà marquée payée.");
        }

        $facturation->marquerPayee($facture, $donnees['moyen'], $donnees['reference'] ?? null, Carbon::createFromFormat('Y-m-d', $donnees['payee_le']), $requete->user());

        return back()->with('succes', "Paiement de la facture {$facture->numero} enregistré.");
    }

    public function annuler(Request $requete, Facture $facture, Facturation $facturation): RedirectResponse
    {
        $motif = $requete->validate(['motif' => ['required', 'string', 'min:5', 'max:255']], [
            'motif.required' => 'Indiquez le motif de l’annulation (il figure sur la facture).',
            'motif.min' => 'Motif trop court.',
        ])['motif'];

        if ($facture->statut === 'annulee') {
            return back()->with('erreur', "La facture {$facture->numero} est déjà annulée.");
        }

        $facturation->annuler($facture, $motif, $requete->user());

        return back()->with('succes', "Facture {$facture->numero} annulée. Son numéro reste attribué.");
    }

    /** Lance la facturation d'un mois (comme la tâche planifiée du 1er) : sans doublon. */
    public function generer(Request $requete, Facturation $facturation): RedirectResponse
    {
        $mois = $requete->validate(['mois' => ['required', 'date_format:Y-m', 'before_or_equal:'.now()->format('Y-m')]], [
            'mois.before_or_equal' => 'On ne facture pas un mois à venir.',
        ])['mois'];

        $resultat = $facturation->facturerTous(Carbon::createFromFormat('Y-m-d', "{$mois}-01")->startOfDay());
        $creees = collect($resultat['creees']);

        JournalAudit::consigner('factures_generees', $requete->user(), apres: [
            'mois' => $mois, 'emises' => $creees->count(), 'numeros' => $creees->pluck('numero')->all(),
        ]);

        $libelleMois = Carbon::createFromFormat('Y-m-d', "{$mois}-01")->locale('fr')->translatedFormat('F Y');

        return back()->with('succes', $creees->isEmpty()
            ? "Facturation de {$libelleMois} : rien de nouveau ({$resultat['existantes']} facture(s) déjà émise(s))."
            : "Facturation de {$libelleMois} : {$creees->count()} facture(s) émise(s) ({$creees->pluck('numero')->join(', ')}).");
    }

    public static function resume(Facture $f): array
    {
        return FactureClient::resume($f) + [
            'organisationId' => $f->organisation_id,
            'organisation' => $f->organisation?->nom,
            'referencePaiement' => $f->reference_paiement,
            'motifAnnulation' => $f->motif_annulation,
        ];
    }
}
