<?php

namespace App\Http\Controllers;

use App\Models\Import;
use App\Services\Contexte;
use App\Services\Import\ServiceImport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Import de l'état des impayés : envoi du fichier, aperçu, validation (administrateurs). */
class ImportController extends Controller
{
    public function __construct(private readonly ServiceImport $service) {}

    public function index(Contexte $contexte): View
    {
        $this->autoriser($contexte);

        return view('imports.index', [
            'imports' => Import::where('organisation', $contexte->organisation)->latest('cree_le')->latest('id')->limit(20)->get(),
            'colonnes' => ServiceImport::LIBELLES,
            'synonymes' => ServiceImport::COLONNES,
        ]);
    }

    public function store(Request $requete, Contexte $contexte): RedirectResponse
    {
        $this->autoriser($contexte);
        $requete->validate([
            'fichier' => ['required', 'file', 'max:10240', 'extensions:csv,txt,xlsx'],
        ], [
            'fichier.required' => 'Choisissez le fichier de l\'état des impayés.',
            'fichier.max' => 'Le fichier dépasse 10 Mo.',
            'fichier.extensions' => 'Format non pris en charge : utilisez un fichier CSV ou Excel (.xlsx).',
            'fichier.uploaded' => 'Le fichier n\'a pas pu être envoyé (taille maximale du serveur dépassée ?).',
        ]);

        try {
            $import = $this->service->preparer($requete->file('fichier'), $contexte);
        } catch (RuntimeException $e) {
            return back()->withErrors(['fichier' => $e->getMessage()]);
        }

        return redirect()->route('imports.show', $import);
    }

    public function show(Import $import, Contexte $contexte): View
    {
        $this->autoriser($contexte, $import);

        return view('imports.apercu', ['import' => $import]);
    }

    public function valider(Import $import, Contexte $contexte): RedirectResponse
    {
        $this->autoriser($contexte, $import);

        try {
            $import = $this->service->valider($import, $contexte);
        } catch (RuntimeException $e) {
            return redirect()->route('imports.show', $import)->with('erreur', $e->getMessage());
        }

        return redirect()->route('imports.show', $import)->with('succes', 'Import validé : les dossiers sont à jour.');
    }

    public function annuler(Import $import, Contexte $contexte): RedirectResponse
    {
        $this->autoriser($contexte, $import);
        if ($import->statut === Import::APERCU) {
            $import->update(['statut' => Import::ANNULE, 'lignes' => null]);
        }

        return redirect()->route('imports.index')->with('succes', 'Import abandonné : aucun dossier n\'a été modifié.');
    }

    /** Rapport des lignes refusées, à corriger dans le fichier d'origine. */
    public function erreurs(Import $import, Contexte $contexte): StreamedResponse
    {
        $this->autoriser($contexte, $import);

        return response()->streamDownload(function () use ($import) {
            $sortie = fopen('php://output', 'w');
            fwrite($sortie, "\xEF\xBB\xBF");
            fputcsv($sortie, ['Ligne', 'N° de prêt', 'Niveau', 'Message'], ';', '"', '');
            foreach ($import->erreurs ?? [] as $e) {
                fputcsv($sortie, [$e['ligne'], $e['numero_pret'], $e['niveau'] === 'erreur' ? 'Erreur (ligne ignorée)' : 'Avertissement', $e['message']], ';', '"', '');
            }
            fclose($sortie);
        }, 'erreurs-import-'.$import->id.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Modèle de fichier : colonnes reconnues et deux lignes d'exemple. */
    public function modele(Contexte $contexte): StreamedResponse
    {
        $this->autoriser($contexte);
        $agence = $contexte->agences[0] ?? 'Siège';

        return response()->streamDownload(function () use ($agence) {
            $sortie = fopen('php://output', 'w');
            fwrite($sortie, "\xEF\xBB\xBF");
            $lignes = [
                ['N° de prêt', 'N° client', 'Nom du client', 'Agence', 'Capital impayé', 'Intérêts impayés', 'Pénalités', 'Total impayé',
                    'Date du premier impayé', 'Téléphone', 'Adresse', 'Produit', 'Date de déblocage', 'Montant prêté', 'Capital restant dû', 'Agent'],
                ['PR-2026-00125', 'CL-00871', 'RAKOTO Jean', $agence, '450000', '62000', '15000', '527000', '15/09/2026',
                    '034 12 345 67', 'Lot II A 45 Analakely', 'Crédit commerce', '10/01/2026', '3000000', '2100000', ''],
                ['PR-2026-00311', 'CL-01204', 'RASOA Marie', $agence, '', '', '', '180000', '02/11/2026',
                    '032 98 765 43', '', 'Crédit agricole', '', '', '', ''],
            ];
            foreach ($lignes as $ligne) {
                fputcsv($sortie, $ligne, ';', '"', '');
            }
            fclose($sortie);
        }, 'modele-etat-des-impayes.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function autoriser(Contexte $contexte, ?Import $import = null): void
    {
        abort_unless($contexte->peutImporter(), 403, 'L\'import de l\'état des impayés est réservé aux administrateurs de l\'outil.');
        abort_if($import && $import->organisation !== $contexte->organisation, 404);
    }
}
