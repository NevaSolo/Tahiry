<?php

namespace Tests\Feature;

use App\Actions\Utilisateurs\GererInvitations;
use App\Models\Abonnement;
use App\Models\Invitation;
use App\Models\NotificationUtilisateur;
use App\Models\Organisation;
use App\Models\Outil;
use App\Models\TicketSupport;
use App\Models\Utilisateur;
use App\Services\AlertesEcheance;
use App\Services\Facturation;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Centre de notifications (F-40) : alimentation de la cloche par les événements, lecture, historique. */
class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([CatalogueSeeder::class, DemoSeeder::class]);
        // Les notifications s'exécutent réellement (cloche + e-mail vers le mailer « array ») ; les autres tâches sont simulées
        Queue::fakeExcept([SendQueuedNotifications::class]);
    }

    private function u(string $prenom): Utilisateur
    {
        return Utilisateur::where('email', "{$prenom}@exemple.mg")->firstOrFail();
    }

    private function superAdmin(): Utilisateur
    {
        return Utilisateur::where('email', 'admin@tahiry.local')->firstOrFail();
    }

    private function cloche(Utilisateur $u)
    {
        return NotificationUtilisateur::where('utilisateur_id', $u->id)->latest('id');
    }

    // --- Événements qui alimentent la cloche ---

    public function test_support_dans_les_deux_sens(): void
    {
        $this->actingAs($this->u('rado'))->post('/support', [
            'categorie' => 'outil', 'sujet' => 'Export impossible', 'description' => 'Erreur 500 sur l’export des impayés.',
        ]);
        $ticket = TicketSupport::latest('id')->firstOrFail();

        $equipe = $this->cloche($this->superAdmin())->firstOrFail();
        $this->assertSame('equipe', $equipe->type);
        $this->assertSame("/admin/support/{$ticket->id}", $equipe->lien);

        $this->actingAs($this->superAdmin())->post("/admin/support/{$ticket->id}/messages", ['corps' => 'Corrigé, réessayez.']);
        $client = $this->cloche($this->u('rado'))->firstOrFail();
        $this->assertSame('support', $client->type);
        $this->assertSame("/support/{$ticket->id}", $client->lien);
        $this->assertStringContainsString('Corrigé', $client->texte);
    }

    public function test_nouvelle_facture_pour_administrateurs_et_facturation(): void
    {
        $fanilo = Organisation::where('code', 'imf-fanilo')->firstOrFail();
        $a = Abonnement::create(['organisation_id' => $fanilo->id, 'offre_id' => $fanilo->abonnementEnVigueur->offre_id,
            'debut_le' => Carbon::today()->addYears(2)->startOfMonth(), 'fin_le' => Carbon::today()->addYears(3), 'jours_grace' => 7, 'statut' => 'actif']);

        $facture = app(Facturation::class)->facturerMois($a, $a->debut_le->copy());

        foreach (['hery', 'nirina'] as $prenom) {
            $n = $this->cloche($this->u($prenom))->firstOrFail();
            $this->assertSame('facture', $n->type);
            $this->assertSame("Nouvelle facture {$facture->numero}", $n->titre);
        }
        $this->assertFalse($this->cloche($this->u('rado'))->where('type', 'facture')->exists(), 'Un utilisateur simple ne voit pas la facturation');
    }

    public function test_invitation_acceptee_previent_qui_a_invite(): void
    {
        $hery = $this->u('hery');
        $invite = Utilisateur::create(['organisation_id' => $hery->organisation_id, 'prenom' => 'Tiana', 'nom' => 'Rabe', 'email' => 'tiana@exemple.mg', 'role_portail' => 'utilisateur', 'statut' => 'invite']);
        Invitation::create(['organisation_id' => $hery->organisation_id, 'utilisateur_id' => $invite->id, 'invite_par' => $hery->id,
            'email' => $invite->email, 'envoyee_le' => now(), 'expire_le' => now()->addDay()]);

        app(GererInvitations::class)->accepter($invite);

        $n = $this->cloche($hery)->firstOrFail();
        $this->assertSame('invitation', $n->type);
        $this->assertSame('Tiana Rabe a activé son compte', $n->titre);
    }

    public function test_alerte_d_echeance_dans_la_cloche(): void
    {
        $fanilo = Organisation::where('code', 'imf-fanilo')->firstOrFail();
        $fanilo->abonnementEnVigueur->update(['fin_le' => Carbon::today()->addDays(7)]);

        app(AlertesEcheance::class)->envoyer();

        $n = $this->cloche($this->u('hery'))->where('type', 'echeance')->firstOrFail();
        $this->assertSame('/abonnements', $n->lien);
        $this->assertStringContainsString('7 jours', $n->titre);
    }

    // --- Lecture ---

    public function test_cloche_compteur_et_lecture(): void
    {
        $rado = $this->u('rado');
        $n1 = NotificationUtilisateur::create(['utilisateur_id' => $rado->id, 'type' => 'support', 'titre' => 'Réponse reçue', 'lien' => '/support']);
        NotificationUtilisateur::create(['utilisateur_id' => $rado->id, 'type' => 'annonce', 'titre' => 'Nouveauté']);
        $autre = NotificationUtilisateur::create(['utilisateur_id' => $this->u('hery')->id, 'type' => 'facture', 'titre' => 'Facture de Hery']);

        $this->actingAs($rado)->get('/')->assertInertia(fn (AssertableInertia $p) => $p->where('notificationsNonLues', 2));
        $this->actingAs($rado)->getJson('/notifications/recentes')->assertOk()->assertJsonCount(2, 'notifications')->assertJsonPath('nonLues', 2);
        $this->actingAs($rado)->getJson('/notifications/compteur')->assertJsonPath('nonLues', 2);

        // Ouvrir : marque comme lue et mène à la page concernée
        $this->actingAs($rado)->get("/notifications/{$n1->id}")->assertRedirect('/support');
        $this->assertNotNull($n1->refresh()->lue_le);

        // Jamais la notification d'un autre
        $this->actingAs($rado)->get("/notifications/{$autre->id}")->assertNotFound();
        $this->assertNull($autre->refresh()->lue_le);

        $this->actingAs($rado)->postJson('/notifications/lues')->assertJsonPath('nonLues', 0);
        $this->actingAs($rado)->getJson('/notifications/compteur')->assertJsonPath('nonLues', 0);
        $this->assertNull($autre->refresh()->lue_le);
    }

    public function test_un_lien_externe_n_est_jamais_suivi(): void
    {
        $rado = $this->u('rado');
        $n = NotificationUtilisateur::create(['utilisateur_id' => $rado->id, 'type' => 'annonce', 'titre' => 'Piège', 'lien' => '//site-malveillant.example']);

        $this->actingAs($rado)->get("/notifications/{$n->id}")->assertRedirect(route('notifications.index'));
    }

    public function test_page_historique_et_filtre(): void
    {
        $rado = $this->u('rado');
        NotificationUtilisateur::create(['utilisateur_id' => $rado->id, 'type' => 'support', 'titre' => 'Lue', 'lue_le' => now()]);
        NotificationUtilisateur::create(['utilisateur_id' => $rado->id, 'type' => 'support', 'titre' => 'Non lue']);

        $this->actingAs($rado)->get('/notifications')->assertInertia(fn (AssertableInertia $p) => $p->component('Notifications/Index')->has('notifications.data', 2));
        $this->actingAs($rado)->get('/notifications?non_lues=1')->assertInertia(fn (AssertableInertia $p) => $p->has('notifications.data', 1)->where('notifications.data.0.titre', 'Non lue'));
    }

    public function test_purge_des_anciennes_notifications(): void
    {
        $rado = $this->u('rado');
        $vieilleLue = NotificationUtilisateur::create(['utilisateur_id' => $rado->id, 'type' => 'support', 'titre' => 'Vieille lue', 'lue_le' => now()]);
        $vieilleLue->forceFill(['cree_le' => now()->subMonths(4)])->save();
        $recenteLue = NotificationUtilisateur::create(['utilisateur_id' => $rado->id, 'type' => 'support', 'titre' => 'Récente lue', 'lue_le' => now()]);
        $tresVieille = NotificationUtilisateur::create(['utilisateur_id' => $rado->id, 'type' => 'support', 'titre' => 'Très vieille non lue']);
        $tresVieille->forceFill(['cree_le' => now()->subMonths(13)])->save();

        $this->artisan('tahiry:purger-notifications')->assertSuccessful();

        $this->assertModelMissing($vieilleLue);
        $this->assertModelMissing($tresVieille);
        $this->assertModelExists($recenteLue);
    }
}
