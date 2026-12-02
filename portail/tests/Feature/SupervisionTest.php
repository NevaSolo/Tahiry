<?php

namespace Tests\Feature;

use App\Models\EtatOutil;
use App\Models\IncidentOutil;
use App\Models\JournalAudit;
use App\Models\Maintenance;
use App\Models\Outil;
use App\Models\Utilisateur;
use App\Notifications\EtatOutilChange;
use App\Notifications\MaintenancePlanifiee;
use App\Services\SanteOutils;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** État des outils (F-14) : contrôle de santé, incidents, maintenances planifiées. */
class SupervisionTest extends TestCase
{
    use RefreshDatabase;

    private int $statutSante = 200;
    private bool $injoignable = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([CatalogueSeeder::class, DemoSeeder::class]);
        Queue::fake();
        Notification::fake();

        Http::fake(function () {
            if ($this->injoignable) {
                return Http::failedConnection();
            }

            return Http::response('ok', $this->statutSante);
        });
    }

    private function recouvrement(): Outil
    {
        return Outil::where('code', 'recouvrement')->firstOrFail();
    }

    private function superAdmin(): Utilisateur
    {
        return Utilisateur::where('email', 'admin@tahiry.local')->firstOrFail();
    }

    private function u(string $prenom): Utilisateur
    {
        return Utilisateur::where('email', "{$prenom}@exemple.mg")->firstOrFail();
    }

    private function controler(): ?EtatOutil
    {
        $this->artisan('tahiry:verifier-sante')->assertSuccessful();

        return EtatOutil::where('outil_id', $this->recouvrement()->id)->first();
    }

    // --- Contrôle de santé ---

    public function test_panne_apres_deux_echecs_puis_retablissement(): void
    {
        $this->assertSame('http://localhost:8101/up', $this->recouvrement()->url_sante);
        $this->assertSame('en_ligne', $this->controler()->etat);

        // Un raté isolé ne déclenche rien
        $this->statutSante = 500;
        $etat = $this->controler();
        $this->assertSame('en_ligne', $etat->etat);
        $this->assertSame(1, $etat->echecs_consecutifs);
        $this->assertSame(0, IncidentOutil::count());

        // Deuxième échec : indisponible, incident ouvert, équipe prévenue
        $this->injoignable = true;
        $etat = $this->controler();
        $this->assertSame('hors_ligne', $etat->etat);
        $incident = IncidentOutil::firstOrFail();
        $this->assertNull($incident->fin_le);
        $this->assertStringContainsString('Injoignable', $incident->cause);
        Notification::assertSentTo($this->superAdmin(), EtatOutilChange::class, fn ($n) => $n->etat === 'hors_ligne');

        // Retour : incident clos, équipe prévenue
        $this->injoignable = false;
        $this->statutSante = 200;
        $this->assertSame('en_ligne', $this->controler()->etat);
        $this->assertNotNull($incident->refresh()->fin_le);
        Notification::assertSentTo($this->superAdmin(), EtatOutilChange::class, fn ($n) => $n->etat === 'en_ligne');
    }

    public function test_pas_d_alerte_pendant_une_maintenance(): void
    {
        $this->controler();
        Maintenance::create(['outil_id' => $this->recouvrement()->id, 'debut_le' => now()->subMinute(), 'fin_le' => now()->addHour(), 'message' => 'Mise à jour en cours']);

        $this->statutSante = 503;
        $this->controler();
        $this->assertSame('hors_ligne', $this->controler()->etat);

        $this->assertSame(0, IncidentOutil::count());
        Notification::assertNotSentTo($this->superAdmin(), EtatOutilChange::class);
    }

    public function test_disponibilite_sur_30_jours(): void
    {
        IncidentOutil::create(['outil_id' => $this->recouvrement()->id, 'debut_le' => now()->subDays(3), 'fin_le' => now()->subDays(3)->addMinutes(72)]);

        // 72 min sur 30 jours (43 200 min) : 99,83 %
        $this->assertSame(99.83, SanteOutils::disponibilite($this->recouvrement()));
    }

    // --- Lanceur ---

    public function test_maintenance_en_cours_l_outil_ne_s_ouvre_pas(): void
    {
        Maintenance::create(['outil_id' => $this->recouvrement()->id, 'debut_le' => now()->subMinutes(10), 'fin_le' => now()->addHour(), 'message' => 'Mise à jour de sécurité.']);

        $this->actingAs($this->u('rado'))->get('/')->assertInertia(fn (AssertableInertia $p) => $p
            ->where('outils', fn ($outils) => collect($outils)->firstWhere('code', 'recouvrement')['ouvrable'] === false
                && collect($outils)->firstWhere('code', 'recouvrement')['sante'] === 'maintenance'
                && collect($outils)->firstWhere('code', 'recouvrement')['maintenance']['enCours'] === true));

        $this->actingAs($this->u('rado'))->get('/outils/recouvrement/ouvrir')
            ->assertRedirect(route('accueil'))
            ->assertSessionHas('erreur', fn ($m) => str_contains($m, 'est en maintenance') && str_contains($m, 'Mise à jour de sécurité.'));
    }

    public function test_bandeau_seulement_dans_les_72_heures(): void
    {
        $m = Maintenance::create(['outil_id' => $this->recouvrement()->id, 'debut_le' => now()->addDays(2), 'fin_le' => now()->addDays(2)->addHour(), 'message' => 'Migration de serveur.']);

        $recouvrement = fn () => collect($this->actingAs($this->u('rado'))->get('/')->viewData('page')['props']['outils'])->firstWhere('code', 'recouvrement');
        $this->assertSame('Migration de serveur.', $recouvrement()['maintenance']['message']);
        $this->assertTrue($recouvrement()['ouvrable'], 'Une maintenance à venir n’empêche pas d’ouvrir l’outil');

        $m->update(['debut_le' => now()->addDays(5), 'fin_le' => now()->addDays(5)->addHour()]);
        $this->assertNull($recouvrement()['maintenance']);
    }

    public function test_etat_en_ligne_sur_la_carte(): void
    {
        $this->controler();
        $this->actingAs($this->u('rado'))->getJson('/')->assertOk();
        $outil = collect($this->actingAs($this->u('rado'))->get('/')->viewData('page')['props']['outils'])->firstWhere('code', 'recouvrement');
        $this->assertSame('en_ligne', $outil['sante']);
        $this->assertTrue($outil['ouvrable']);
    }

    // --- Back-office ---

    public function test_supervision_reservee_et_affichee(): void
    {
        $this->actingAs($this->u('hery'))->get('/admin/supervision')->assertForbidden();

        $this->controler();
        $this->actingAs($this->superAdmin())->get('/admin/supervision')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('Admin/Supervision/Index')
                ->where('outils', fn ($o) => collect($o)->firstWhere('code', 'recouvrement')['etat'] === 'en_ligne'
                    && collect($o)->firstWhere('code', 'recouvrement')['disponibilite30j'] == 100));
    }

    public function test_planifier_previent_les_administrateurs_concernes(): void
    {
        $debut = now()->addDay()->setTime(22, 0);

        $this->actingAs($this->superAdmin())->post('/admin/supervision/maintenances', [
            'outil_id' => $this->recouvrement()->id, 'debut_le' => $debut->format('Y-m-d\TH:i'), 'fin_le' => $debut->copy()->addHour()->format('Y-m-d\TH:i'),
            'message' => 'Mise à jour de sécurité, environ une heure.', 'prevenir' => true,
        ])->assertSessionHasNoErrors()->assertSessionHas('succes', fn ($m) => str_contains($m, 'administrateur(s) prévenu(s)'));

        $maintenance = Maintenance::firstOrFail();
        Notification::assertSentTo($this->u('hery'), MaintenancePlanifiee::class);
        Notification::assertNotSentTo($this->u('rado'), MaintenancePlanifiee::class);
        $this->assertTrue(JournalAudit::where('action', 'maintenance_planifiee')->exists());

        $objet = (new MaintenancePlanifiee($maintenance))->objet();
        $this->assertStringContainsString('de 22h00 à 23h00', $objet);

        // Chevauchement refusé, puis annulation
        $this->actingAs($this->superAdmin())->post('/admin/supervision/maintenances', [
            'outil_id' => $this->recouvrement()->id, 'debut_le' => $debut->copy()->addMinutes(30)->format('Y-m-d\TH:i'), 'fin_le' => $debut->copy()->addHours(2)->format('Y-m-d\TH:i'),
            'message' => 'Une autre intervention en même temps.',
        ])->assertSessionHasErrors('debut_le');

        $this->actingAs($this->superAdmin())->post("/admin/supervision/maintenances/{$maintenance->id}/annuler")->assertSessionHas('succes');
        $this->assertNotNull($maintenance->refresh()->annulee_le);
    }

    public function test_validation_d_une_maintenance(): void
    {
        $this->actingAs($this->superAdmin())->post('/admin/supervision/maintenances', [
            'outil_id' => $this->recouvrement()->id, 'debut_le' => now()->subDay()->format('Y-m-d\TH:i'), 'fin_le' => now()->subDays(2)->format('Y-m-d\TH:i'), 'message' => 'court',
        ])->assertSessionHasErrors(['debut_le', 'fin_le', 'message']);
        $this->assertSame(0, Maintenance::count());
    }

    public function test_verifier_maintenant(): void
    {
        $this->actingAs($this->superAdmin())->post("/admin/supervision/outils/{$this->recouvrement()->id}/verifier")
            ->assertSessionHas('succes', fn ($m) => str_contains($m, 'HTTP 200'));

        $this->statutSante = 500;
        $this->actingAs($this->superAdmin())->post("/admin/supervision/outils/{$this->recouvrement()->id}/verifier")
            ->assertSessionHas('erreur', fn ($m) => str_contains($m, 'HTTP 500'));
    }
}
