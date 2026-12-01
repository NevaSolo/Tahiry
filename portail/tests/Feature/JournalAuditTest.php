<?php

namespace Tests\Feature;

use App\Models\JournalAudit;
use App\Models\Organisation;
use App\Models\Outil;
use App\Models\Utilisateur;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

/** Écran Journal d'audit, export CSV et purge (F-50). */
class JournalAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Queue::fake();
        $this->travelTo(Carbon::parse('2026-12-01 10:00'));
        $this->seed([CatalogueSeeder::class, DemoSeeder::class]);
        JournalAudit::query()->delete(); // on part d'un journal vide (le jeu de démo en écrit)

        // Quelques actions de l'organisation IMF Fanilo
        $hery = $this->u('hery@exemple.mg');
        $rado = $this->u('rado@exemple.mg');
        $this->travelTo(Carbon::parse('2026-11-28 09:15'));
        JournalAudit::consigner('connexion', $rado, apres: ['premiere_connexion' => true]);
        $this->travelTo(Carbon::parse('2026-11-29 14:30'));
        JournalAudit::consigner('ouverture_outil', $rado, Outil::where('code', 'recouvrement')->first());
        $this->travelTo(Carbon::parse('2026-11-30 16:45'));
        JournalAudit::consigner('utilisateur_modifie', $hery, $rado,
            ['role_portail' => 'utilisateur', 'acces' => ['recouvrement' => 'agent']],
            ['role_portail' => 'facturation', 'acces' => ['recouvrement' => 'superviseur', 'credit' => 'analyste']]);
        $this->travelTo(Carbon::parse('2026-12-01 10:00'));

        // Une action d'une autre organisation : ne doit jamais apparaître
        $autre = Organisation::create(['code' => 'autre', 'nom' => 'Autre', 'type' => 'pme']);
        $etranger = Utilisateur::create(['organisation_id' => $autre->id, 'prenom' => 'Jean', 'nom' => 'Autre', 'email' => 'jean@autre.mg', 'role_portail' => 'admin_organisation']);
        JournalAudit::consigner('connexion', $etranger);
    }

    private function u(string $email): Utilisateur
    {
        return Utilisateur::where('email', $email)->firstOrFail();
    }

    private function lignes(string $url = '/journal'): array
    {
        return $this->actingAs($this->u('hery@exemple.mg'))->get($url)->viewData('page')['props']['lignes']['data'];
    }

    public function test_reserve_aux_administrateurs(): void
    {
        $this->actingAs($this->u('rado@exemple.mg'))->get('/journal')->assertForbidden();
        $this->actingAs($this->u('nirina@exemple.mg'))->get('/journal')->assertForbidden();
        $this->actingAs($this->u('rado@exemple.mg'))->get('/journal/export')->assertForbidden();
    }

    public function test_affiche_les_actions_de_l_organisation_de_la_plus_recente_a_la_plus_ancienne(): void
    {
        $this->actingAs($this->u('hery@exemple.mg'))->get('/journal')->assertOk()
            ->assertInertia(fn (Page $page) => $page->component('Journal/Index')->where('lignes.total', 3));

        $lignes = $this->lignes();
        $this->assertSame(['utilisateur_modifie', 'ouverture_outil', 'connexion'], array_column($lignes, 'action'));
        $this->assertNotContains('jean@autre.mg', array_column($lignes, 'auteurEmail'));
    }

    public function test_les_lignes_sont_lisibles_en_francais(): void
    {
        [$modification, $ouverture, $connexion] = $this->lignes();

        $this->assertSame('Rôle ou accès modifié', $modification['libelle']);
        $this->assertSame('Hery Rakoto', $modification['auteur']);
        $this->assertSame('Rado Andriana', $modification['cible']);
        $this->assertSame('Rôle : Utilisateur → Facturation · recouvrement : agent → superviseur · credit : accès ajouté (analyste)', $modification['detail']);

        $this->assertSame('Ouverture d’un outil', $ouverture['libelle']);
        $this->assertSame('Recouvrement', $ouverture['cible']);

        $this->assertSame('Première connexion', $connexion['detail']);
        $this->assertSame('acces', $connexion['categorie']);
    }

    public function test_une_action_systeme_est_rattachee_a_l_organisation_de_l_element_concerne(): void
    {
        $abonnement = $this->u('hery@exemple.mg')->organisation->abonnementEnVigueur;
        JournalAudit::consigner('alerte_echeance', null, $abonnement, apres: ['palier' => 30, 'jours_restants' => 23, 'destinataires' => ['a', 'b']]);

        $ligne = $this->lignes('/journal?action=alerte_echeance')[0];
        $this->assertSame('Système', $ligne['auteur']);
        $this->assertStringStartsWith('Abonnement Pack Institution', $ligne['cible']);
        $this->assertSame('Fin dans 23 jour(s) · 2 destinataire(s)', $ligne['detail']);
    }

    public function test_filtres_personne_action_et_periode(): void
    {
        $rado = $this->u('rado@exemple.mg');

        $this->assertSame(['ouverture_outil', 'connexion'], array_column($this->lignes("/journal?personne={$rado->id}"), 'action'));
        $this->assertSame(['ouverture_outil'], array_column($this->lignes('/journal?action=ouverture_outil'), 'action'));
        $this->assertSame(['ouverture_outil'], array_column($this->lignes('/journal?du=2026-11-29&au=2026-11-29'), 'action'));
        $this->assertSame(['utilisateur_modifie', 'ouverture_outil'], array_column($this->lignes('/journal?du=2026-11-29'), 'action'));
    }

    public function test_filtres_invalides_refuses(): void
    {
        $hery = $this->u('hery@exemple.mg');

        $this->actingAs($hery)->get('/journal?action=pirate')->assertSessionHasErrors('action');
        $this->actingAs($hery)->get('/journal?du=2026-12-01&au=2026-11-01')->assertSessionHasErrors('au');
    }

    public function test_export_csv(): void
    {
        $reponse = $this->actingAs($this->u('hery@exemple.mg'))->get('/journal/export');

        $reponse->assertOk();
        $this->assertStringContainsString('text/csv', $reponse->headers->get('Content-Type'));
        $this->assertMatchesRegularExpression('/attachment; filename=journal-audit-2026-12-01-\d{6}\.csv/', $reponse->headers->get('Content-Disposition'));

        $contenu = $reponse->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $contenu, 'BOM UTF-8 pour Excel');

        $lignes = array_map(fn ($l) => str_getcsv($l, ';'), array_filter(explode("\n", substr($contenu, 3))));
        $this->assertSame(['Date', 'Heure', 'Auteur', 'E-mail', 'Action', 'Cible', 'Détail', 'Adresse IP', 'Navigateur'], $lignes[0]);
        $this->assertCount(4, $lignes); // en-tête + 3 lignes (l'export est tracé après le comptage)
        $this->assertSame(['30/11/2026', '16:45:00', 'Hery Rakoto', 'hery@exemple.mg', 'Rôle ou accès modifié', 'Rado Andriana'], array_slice($lignes[1], 0, 6));
    }

    public function test_l_export_respecte_les_filtres_et_est_lui_meme_trace(): void
    {
        $contenu = $this->actingAs($this->u('hery@exemple.mg'))->get('/journal/export?action=connexion')->streamedContent();

        $this->assertSame(2, substr_count($contenu, "\n")); // en-tête + 1 ligne
        $trace = JournalAudit::where('action', 'journal_exporte')->firstOrFail();
        $this->assertSame(1, $trace->apres_json['lignes']);
        $this->assertSame(['action' => 'connexion'], $trace->apres_json['filtres']);
    }

    public function test_purge_des_entrees_de_plus_de_12_mois(): void
    {
        $this->travelTo(Carbon::parse('2025-11-15 10:00'));
        JournalAudit::consigner('connexion', $this->u('rado@exemple.mg')); // 12,5 mois : supprimée
        $this->travelTo(Carbon::parse('2025-12-15 10:00'));
        JournalAudit::consigner('connexion', $this->u('rado@exemple.mg')); // 11,5 mois : conservée
        $this->travelTo(Carbon::parse('2026-12-01 10:00'));

        $this->artisan('tahiry:purger-journal')->expectsOutputToContain('1 entrée(s) antérieure(s) au 01/12/2025 supprimée(s).')->assertSuccessful();

        $this->assertSame(5, JournalAudit::count());
    }
}
