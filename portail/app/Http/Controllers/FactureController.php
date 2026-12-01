<?php

namespace App\Http\Controllers;

use App\Models\Facture;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Écran Facturation : factures de l'organisation (F-32). */
class FactureController extends Controller
{
    public function index(Request $requete): Response
    {
        Gate::authorize('viewAny', Facture::class);

        $organisationId = $requete->user()->organisation_id;
        $filtres = $requete->validate([
            'annee' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'etat' => ['nullable', 'in:en_attente,en_retard,payee,annulee'],
        ]);

        $factures = Facture::where('organisation_id', $organisationId)
            ->when($filtres['annee'] ?? null, fn ($q, $a) => $q->whereYear('emise_le', $a))
            ->when($filtres['etat'] ?? null, function ($q, $etat) {
                $aujourdhui = Carbon::today()->toDateString();

                match ($etat) {
                    'en_retard' => $q->where('statut', 'en_attente')->whereDate('echeance_le', '<', $aujourdhui),
                    'en_attente' => $q->where('statut', 'en_attente')->whereDate('echeance_le', '>=', $aujourdhui),
                    default => $q->where('statut', $etat),
                };
            })
            ->orderByDesc('emise_le')
            ->orderByDesc('numero')
            ->paginate(24)
            ->withQueryString()
            ->through(fn (Facture $f) => self::resume($f));

        $aRegler = Facture::where('organisation_id', $organisationId)->where('statut', 'en_attente');

        return Inertia::render('Factures/Index', [
            'factures' => $factures,
            'filtres' => $filtres,
            'annees' => Facture::where('organisation_id', $organisationId)
                ->get(['emise_le'])->map(fn ($f) => $f->emise_le->year)->unique()->sortDesc()->values(),
            'synthese' => [
                'aReglerTtc' => (int) (clone $aRegler)->sum('montant_ttc'),
                'aReglerNombre' => (clone $aRegler)->count(),
                'enRetardTtc' => (int) (clone $aRegler)->whereDate('echeance_le', '<', Carbon::today()->toDateString())->sum('montant_ttc'),
                'enRetardNombre' => (clone $aRegler)->whereDate('echeance_le', '<', Carbon::today()->toDateString())->count(),
            ],
            'editeurFictif' => config('tahiry.editeur.fictif'),
        ]);
    }

    /**
     * Facture en PDF (affichée dans le navigateur, ou téléchargée avec ?telecharger=1).
     * Générée à la demande à partir des données figées de la facture : le PDF est toujours identique.
     */
    public function pdf(Request $requete, Facture $facture): SymfonyResponse
    {
        Gate::authorize('view', $facture);

        $pdf = Pdf::setOptions([
            'defaultFont' => 'DejaVu Sans',
            'isRemoteEnabled' => false, // aucune ressource externe chargée
            'isPhpEnabled' => false,
        ])
            ->loadView('pdf.facture', ['facture' => $facture, 'paiement' => config('tahiry.paiement')])
            ->setPaper('a4');

        $nom = "{$facture->numero}.pdf";

        return $requete->boolean('telecharger') ? $pdf->download($nom) : $pdf->stream($nom);
    }

    /** Résumé d'une facture pour les listes (écrans Facturation et Abonnements). */
    public static function resume(Facture $f): array
    {
        return [
            'id' => $f->id,
            'numero' => $f->numero,
            'libelle' => $f->lignes_json[0]['libelle'] ?? '',
            'periodeDebut' => $f->periode_debut->toDateString(),
            'periodeFin' => $f->periode_fin->toDateString(),
            'emiseLe' => $f->emise_le->toDateString(),
            'echeanceLe' => $f->echeance_le->toDateString(),
            'montantHt' => $f->montant_ht,
            'montantTtc' => $f->montant_ttc,
            'etat' => $f->etat(),
            'payeeLe' => $f->payee_le?->toDateString(),
            'moyenPaiement' => $f->moyen_paiement,
        ];
    }
}
