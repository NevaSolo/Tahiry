<?php

namespace Tests\Feature;

use App\Models\JournalAudit;
use App\Models\MessageSupport;
use App\Models\Organisation;
use App\Models\Outil;
use App\Models\TicketSupport;
use App\Models\Utilisateur;
use App\Notifications\Support;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Assistance (F-41) : demandes, fil d'échange, pièces jointes, back-office, e-mails. */
class SupportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([CatalogueSeeder::class, DemoSeeder::class]);
        Queue::fake();
        Notification::fake();
        Storage::fake('local');
    }

    private function u(string $prenom): Utilisateur
    {
        return Utilisateur::where('email', "{$prenom}@exemple.mg")->firstOrFail();
    }

    private function superAdmin(): Utilisateur
    {
        return Utilisateur::where('email', 'admin@tahiry.local')->firstOrFail();
    }

    private function nouvelle(Utilisateur $auteur, array $surcharge = []): TicketSupport
    {
        $this->actingAs($auteur)->post('/support', $surcharge + [
            'categorie' => 'outil',
            'outil_id' => Outil::where('code', 'recouvrement')->value('id'),
            'sujet' => 'Export des impayés impossible',
            'description' => 'Le bouton Exporter affiche une erreur 500 depuis ce matin.',
            'bloquant' => true,
            'piece' => UploadedFile::fake()->image('erreur.png', 800, 600),
        ])->assertSessionHasNoErrors();

        return TicketSupport::latest('id')->firstOrFail();
    }

    // --- Client ---

    public function test_envoyer_une_demande_previent_l_equipe(): void
    {
        $ticket = $this->nouvelle($this->u('rado'));

        $this->assertSame('ouvert', $ticket->statut);
        $this->assertTrue($ticket->bloquant);
        $premier = $ticket->messages()->firstOrFail();
        $this->assertSame('erreur.png', $premier->nom_piece);
        Storage::disk('local')->assertExists($premier->chemin_piece);

        Notification::assertSentTo($this->superAdmin(), Support::class, fn ($n) => $n->type === 'nouveau' && $n->ticket->is($ticket));
        $this->assertTrue(JournalAudit::where('action', 'ticket_support_cree')->exists());

        $html = (new Support($ticket, 'nouveau'))->toMail($this->superAdmin())->render();
        $this->assertStringContainsString('[Bloquant]', (new Support($ticket, 'nouveau'))->objet());
        $this->assertStringContainsString('rado@exemple.mg', $html);
        $this->assertStringContainsString("/admin/support/{$ticket->id}", $html);
    }

    public function test_validation_de_la_demande(): void
    {
        $this->actingAs($this->u('rado'))->post('/support', [
            'categorie' => 'inconnue', 'sujet' => 'ab', 'description' => '', 'piece' => UploadedFile::fake()->create('virus.exe', 10),
        ])->assertSessionHasErrors(['categorie', 'sujet', 'description', 'piece']);

        $this->assertSame(0, TicketSupport::count());
    }

    public function test_chacun_voit_ses_demandes_l_administrateur_toute_l_organisation(): void
    {
        $ticket = $this->nouvelle($this->u('rado'));

        $this->actingAs($this->u('fara'))->get("/support/{$ticket->id}")->assertNotFound();
        $this->actingAs($this->u('fara'))->get('/support')->assertInertia(fn (AssertableInertia $p) => $p->has('tickets.data', 0));
        $this->actingAs($this->u('hery'))->get('/support')->assertInertia(fn (AssertableInertia $p) => $p->has('tickets.data', 1)->where('voitTouteLOrganisation', true));
        $this->actingAs($this->u('hery'))->get("/support/{$ticket->id}")->assertOk();

        $autre = Organisation::create(['code' => 'imf-autre', 'nom' => 'IMF Autre', 'type' => 'imf', 'statut' => 'actif']);
        $etranger = Utilisateur::create(['organisation_id' => $autre->id, 'prenom' => 'Zo', 'nom' => 'Ny', 'email' => 'zo@autre.mg', 'role_portail' => 'admin_organisation', 'statut' => 'actif']);
        $this->actingAs($etranger)->get("/support/{$ticket->id}")->assertNotFound();
        $this->actingAs($etranger)->get(route('support.piece', $ticket->messages()->first()))->assertNotFound();
    }

    public function test_piece_jointe_protegee(): void
    {
        $message = $this->nouvelle($this->u('rado'))->messages()->firstOrFail();

        $this->actingAs($this->u('rado'))->get(route('support.piece', $message))->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Disposition', 'inline; filename=erreur.png');
        $this->actingAs($this->u('fara'))->get(route('support.piece', $message))->assertNotFound();
        $this->actingAs($this->superAdmin())->get(route('support.piece', $message))->assertOk();
    }

    // --- Échanges ---

    public function test_reponse_de_l_equipe_puis_du_client(): void
    {
        $ticket = $this->nouvelle($this->u('rado'));
        $admin = $this->superAdmin();

        $this->actingAs($admin)->post("/admin/support/{$ticket->id}/messages", ['corps' => 'Corrigé, pouvez-vous réessayer ?'])->assertSessionHas('succes');
        $ticket->refresh();
        $this->assertSame('attente_client', $ticket->statut);
        $this->assertSame($admin->id, $ticket->assignee_a, 'Répondre = prendre en charge');
        Notification::assertSentTo($this->u('rado'), Support::class, fn ($n) => $n->type === 'reponse_equipe');

        $this->actingAs($this->u('rado'))->post("/support/{$ticket->id}/messages", ['corps' => 'Toujours la même erreur.'])->assertSessionHas('succes');
        $this->assertSame('ouvert', $ticket->refresh()->statut);
        Notification::assertSentTo($admin, Support::class, fn ($n) => $n->type === 'reponse_client');
    }

    public function test_la_note_interne_reste_invisible_du_client(): void
    {
        $ticket = $this->nouvelle($this->u('rado'));

        $this->actingAs($this->superAdmin())->post("/admin/support/{$ticket->id}/messages", [
            'corps' => 'Bug connu, ticket dev #42', 'interne' => true, 'piece' => UploadedFile::fake()->image('trace.png', 100, 100),
        ])->assertSessionHas('succes');

        $this->assertSame('ouvert', $ticket->refresh()->statut, 'Une note interne ne change pas le statut');
        Notification::assertNotSentTo($this->u('rado'), Support::class, fn ($n) => $n->type === 'reponse_equipe');

        $page = $this->actingAs($this->u('rado'))->get("/support/{$ticket->id}")
            ->assertInertia(fn (AssertableInertia $p) => $p->has('messages', 1));
        $this->assertStringNotContainsString('ticket dev #42', $page->getContent());

        $note = MessageSupport::where('interne', true)->firstOrFail();
        $this->actingAs($this->u('rado'))->get(route('support.piece', $note))->assertNotFound();
        $this->actingAs($this->superAdmin())->get("/admin/support/{$ticket->id}")->assertInertia(fn (AssertableInertia $p) => $p->has('messages', 2));
    }

    public function test_le_client_cloture_puis_rouvre(): void
    {
        $ticket = $this->nouvelle($this->u('rado'));

        $this->actingAs($this->u('rado'))->post("/support/{$ticket->id}/resolu")->assertSessionHas('succes');
        $this->assertSame('resolu', $ticket->refresh()->statut);
        $this->assertNotNull($ticket->resolu_le);

        $this->actingAs($this->u('rado'))->post("/support/{$ticket->id}/messages", ['corps' => 'Le problème est revenu.'])
            ->assertSessionHas('succes', fn ($m) => str_contains($m, 'rouverte'));
        $this->assertSame('ouvert', $ticket->refresh()->statut);
        $this->assertNull($ticket->resolu_le);
    }

    // --- Back-office ---

    public function test_file_du_back_office_et_pastille(): void
    {
        $ticket = $this->nouvelle($this->u('rado'));

        $this->actingAs($this->u('hery'))->get('/admin/support')->assertForbidden();
        $this->actingAs($this->superAdmin())->get('/admin/support')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('Admin/Support/Index')
                ->where('tickets.data.0.id', $ticket->id)
                ->where('compteurs.bloquants', 1)
                ->where('backOffice.supportEnAttente', 1));
    }

    public function test_statut_et_prise_en_charge_par_l_equipe(): void
    {
        $ticket = $this->nouvelle($this->u('rado'));
        $admin = $this->superAdmin();

        $this->actingAs($admin)->patch("/admin/support/{$ticket->id}", ['assignee_a' => $admin->id, 'statut' => 'en_cours'])->assertSessionHas('succes');
        $this->assertSame('en_cours', $ticket->refresh()->statut);

        $this->actingAs($admin)->patch("/admin/support/{$ticket->id}", ['assignee_a' => $this->u('hery')->id])->assertSessionHasErrors('assignee_a');
        $this->actingAs($admin)->patch("/admin/support/{$ticket->id}", ['statut' => 'resolu']);
        $this->assertNotNull($ticket->refresh()->resolu_le);
        $this->assertTrue(JournalAudit::where('action', 'ticket_support_suivi')->where('organisation_id', $ticket->organisation_id)->exists());
    }
}
