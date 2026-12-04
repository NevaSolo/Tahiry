<?php

namespace Tests\Feature;

use App\Mail\RecapitulatifEcheancesMail;
use App\Models\Agent;
use App\Models\Dossier;
use App\Services\Parametres;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Malagasy dans l'outil (lot 4) : langue reprise du portail, menu, « Ma file », échéances, e-mail du matin, échéancier PDF. */
class MalagasyTest extends TestCase
{
    /** Écrans et textes traduits : chaque texte passé à __() ou trans_choice() doit avoir sa traduction. */
    private const FICHIERS = [
        'resources/views/layouts/outil.blade.php',
        'resources/views/file/index.blade.php',
        'resources/views/echeances/index.blade.php',
        'resources/views/mail/recapitulatif-echeances.blade.php',
        'resources/views/mail/recapitulatif-echeances-texte.blade.php',
        'resources/views/prets/echeancier-pdf.blade.php',
        'app/Mail/RecapitulatifEcheancesMail.php',
        'app/Models/Echeance.php',
        'app/Http/Controllers/FileController.php',
        'app/Http/Controllers/EcheancierPdfController.php',
    ];

    public function test_chaque_texte_a_sa_traduction_avec_ses_parametres(): void
    {
        $mg = json_decode(file_get_contents(base_path('lang/mg.json')), true, flags: JSON_THROW_ON_ERROR);
        $cles = [];
        foreach (self::FICHIERS as $fichier) {
            preg_match_all("/(?:__|trans_choice|\\\$t)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/u", file_get_contents(base_path($fichier)), $trouves);
            $cles = array_merge($cles, str_replace("\\'", "'", $trouves[1]));
        }
        // Textes calculés : raisons de la file, étapes d'escalade, onglets des échéances, rôles
        $cles = array_merge($cles, ['Promesse rompue (:montant)', 'Promesse aujourd’hui', 'Promesse en retard', 'Jamais relancé', 'Sans action depuis :n j', 'Aucune action'],
            array_column(Parametres::ETAPES, 0), array_values(\App\Http\Controllers\EcheancesController::ONGLETS), array_values(\App\Services\Contexte::ROLES));

        $this->assertGreaterThan(100, count(array_unique($cles)));
        foreach (array_unique($cles) as $cle) {
            $this->assertArrayHasKey($cle, $mg, "Traduction malagasy manquante : « {$cle} »");
            preg_match_all('/:[a-z_]+/', $cle, $attendus);
            preg_match_all('/:[a-z_]+/', $mg[$cle], $traduits);
            $this->assertEqualsCanonicalizing(array_unique($attendus[0]), array_unique($traduits[0]), "Paramètres différents dans la traduction de « {$cle} »");
        }
    }

    public function test_l_outil_s_affiche_dans_la_langue_choisie_dans_le_portail(): void
    {
        $this->dossier(['agent_identifiant' => 'sub-rado', 'agent_nom' => 'Rado', 'derniere_action_le' => now()->subDays(12)]);

        $this->langue = 'mg';
        $this->connecte('agent', 'Siège', 'sub-rado')->get('/file')->assertOk()
            ->assertSee('<html lang="mg">', false)
            ->assertSee('Ny lisitro anio')->assertSee('Tsy voaloa')->assertSee('Hivoaka')
            ->assertSee('Mbola tsy nampahatsiahivina mihitsy')->assertSee('45 andro')
            ->assertSee('Soso-kevitra : taratasy fampahatsiahivana faharoa sy fitsidihana ny mpanjifa')
            ->assertDontSee('Ma file du jour');
        $this->assertSame('mg', Agent::where('identifiant', 'sub-rado')->value('langue'), 'Langue gardée pour l’e-mail du matin');
        $this->connecte('agent', 'Siège', 'sub-rado')->get('/echeances')->assertOk()->assertSee('7 andro manaraka')->assertSee('Mbola tsy misy findramam-bola manana fandaharana.');

        $this->langue = 'fr';
        $this->connecte('agent', 'Siège', 'sub-rado')->get('/file')->assertSee('Ma file du jour')->assertSee('<html lang="fr">', false);

        // Langue inconnue envoyée par le portail : français
        $this->langue = 'en';
        $this->connecte('agent', 'Siège', 'sub-rado')->get('/file')->assertSee('Ma file du jour');
    }

    public function test_malagasy_masque_par_defaut(): void
    {
        // Décision du 04/12/2026 : RECOUVREMENT_LANGUES=fr par défaut (les tests gardent fr,mg pour vérifier la fonctionnalité)
        config(['recouvrement.langues' => ['fr']]);
        $this->langue = 'mg';
        $this->connecte('agent', 'Siège', 'sub-rado')->get('/file')->assertOk()->assertSee('Ma file du jour')->assertSee('<html lang="fr">', false);

        $this->travelTo(CarbonImmutable::parse('2026-12-03 10:00:00'));
        $this->connecte()->post('/prets', [
            'nom' => 'Rakoto Jour', 'telephone' => '034 11 222 33', 'agence' => 'Siège', 'montant_prete' => '600000',
            'date_deblocage' => '2026-11-03', 'date_premiere_echeance' => '2026-12-03',
            'duree_mois' => 6, 'taux_annuel' => '24', 'methode_interets' => 'lineaire', 'taux_penalite' => '2',
        ])->assertRedirect();
        $pret = Dossier::where('avec_echeancier', true)->firstOrFail();
        $this->connecte()->get("/dossiers/{$pret->id}?onglet=echeancier")->assertSee('Imprimer pour le client')->assertDontSee('En malagasy');
        $reponse = $this->connecte()->get("/prets/{$pret->id}/echeancier.pdf?langue=mg")->assertOk();
        $this->assertStringContainsString('echeancier-', $reponse->headers->get('content-disposition'), 'Document en français');
    }

    public function test_e_mail_du_matin_dans_la_langue_de_l_agent(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-03 06:30:00'));
        Mail::fake();
        $this->langue = 'mg';
        $this->connecte('agent', 'Siège', 'sub-rado', 'Rado Andria', 'rado@exemple.mg')->post('/prets', [
            'nom' => 'Rakoto Jour', 'telephone' => '034 11 222 33', 'agence' => 'Siège', 'montant_prete' => '600000',
            'date_deblocage' => '2026-11-03', 'date_premiere_echeance' => '2026-12-03',
            'duree_mois' => 6, 'taux_annuel' => '24', 'methode_interets' => 'lineaire', 'taux_penalite' => '2',
        ])->assertRedirect();
        $this->assertTrue(Dossier::where('avec_echeancier', true)->exists());

        $this->artisan('recouvrement:recapitulatif-echeances')->assertSuccessful();

        Mail::assertSent(RecapitulatifEcheancesMail::class, function (RecapitulatifEcheancesMail $mail) {
            $this->assertSame('mg', $mail->locale);
            $html = $mail->locale('mg')->render();
            $this->assertStringContainsString('Manao ahoana Rado Andria,', $html);
            $this->assertStringContainsString('Anio : horaisina', $html);
            $this->assertStringContainsString('Sokafy ny lisitro anio', $html);
            app()->setLocale('mg');
            $this->assertSame('Ny fe-potoanao amin\'ny 03/12/2026 : 1 horaisina anio', $mail->envelope()->subject);
            app()->setLocale('fr');

            return true;
        });
    }
}
