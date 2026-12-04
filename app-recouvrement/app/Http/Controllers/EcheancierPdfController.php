<?php

namespace App\Http\Controllers;

use App\Models\Dossier;
use App\Services\Contexte;
use App\Services\Parametres;
use App\Services\ServiceLettres;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Échéancier imprimable à remettre au client : conditions du prêt, tableau d'amortissement et situation des paiements
 * au jour de l'impression, avec signatures. En-tête aux couleurs de l'institution (logo et coordonnées du portail).
 */
class EcheancierPdfController extends Controller
{
    public function __invoke(Request $requete, Dossier $dossier, Contexte $contexte, ServiceLettres $lettres, Parametres $parametres): Response
    {
        $contexte->verifierPortee($dossier);
        abort_unless($dossier->avec_echeancier, 404);

        $dossier->loadMissing('debiteur');
        $echeances = $dossier->echeances()->orderBy('numero')->get();
        $langue = $requete->query('langue') === 'mg' && in_array('mg', config('recouvrement.langues'), true) ? 'mg' : 'fr';

        $pdf = Pdf::loadView('prets.echeancier-pdf', [
            'dossier' => $dossier,
            'echeances' => $echeances,
            'organisation' => $contexte->nomOrganisation,
            'coordonnees' => $contexte->coordonnees,
            'logo' => $lettres->logo($contexte, $requete->session()->get('keycloak.access_token')),
            'imprimePar' => $contexte->nom,
            'joursGrace' => $parametres->entier($contexte->organisation, 'echeancier_jours_grace'),
            'langue' => $langue,
        ])->setPaper('a4')->setOption('isFontSubsettingEnabled', true);

        // Numéro de page posé après la mise en page (sans activer le PHP intégré du moteur PDF)
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $canvas = $dompdf->getCanvas();
        $canvas->page_text($canvas->get_width() - 75, $canvas->get_height() - 30, __('Page :n / :total', ['n' => '{PAGE_NUM}', 'total' => '{PAGE_COUNT}'], $langue),
            $dompdf->getFontMetrics()->getFont('DejaVu Sans'), 7, [0.58, 0.64, 0.72]);

        return $pdf->stream(($langue === 'mg' ? 'fandaharana-' : 'echeancier-').$dossier->numero_pret.'.pdf');
    }
}
