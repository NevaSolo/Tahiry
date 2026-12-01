<?php

namespace Tests\Feature;

use App\Actions\RattacherUtilisateurKeycloak;
use App\Exceptions\ConnexionRefusee;
use App\Jobs\SynchroniserUtilisateurKeycloak;
use Illuminate\Support\Facades\Queue;
use App\Models\Invitation;
use App\Models\JournalAudit;
use App\Models\Utilisateur;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InvitationsTest extends TestCase
{
    use RefreshDatabase;

    private const ID_KEYCLOAK = '9b2f1c7e-0000-4000-8000-000000000001';
    private const ADMIN = 'http://localhost:8180/admin/realms/tahiry';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([CatalogueSeeder::class, DemoSeeder::class]);
        // La synchronisation Keycloak est testée à part (SynchronisationKeycloakTest)
        Queue::fake();
    }

    /** Simule l'API d'administration Keycloak. */
    private function simulerKeycloak(int $statutCreation = 201, int $statutEmail = 204): void
    {
        Http::fake([
            'localhost:8180/realms/tahiry/protocol/openid-connect/token' => Http::response(['access_token' => 'jeton-technique', 'expires_in' => 300]),
            'localhost:8180/admin/realms/tahiry/users/*/execute-actions-email*' => Http::response(null, $statutEmail),
            'localhost:8180/admin/realms/tahiry/users/*' => Http::response(null, 204),
            'localhost:8180/admin/realms/tahiry/users' => Http::response(null, $statutCreation, ['Location' => self::ADMIN.'/users/'.self::ID_KEYCLOAK]),
        ]);
    }

    private function hery(): Utilisateur
    {
        return Utilisateur::where('email', 'hery@exemple.mg')->firstOrFail();
    }

    private function donnees(array $surcharge = []): array
    {
        return $surcharge + [
            'prenom' => 'Tiana',
            'nom' => 'Rabe',
            'email' => 'Tiana@Exemple.mg',
            'telephone' => '',
            'agence_id' => null,
            'role_portail' => 'utilisateur',
            'acces' => ['recouvrement' => 'agent'],
        ];
    }

    public function test_inviter_cree_les_comptes_et_envoie_l_email(): void
    {
        $this->simulerKeycloak();

        $this->actingAs($this->hery())->from('/utilisateurs')
            ->post('/invitations', $this->donnees())
            ->assertRedirect('/utilisateurs')
            ->assertSessionHas('succes');

        $tiana = Utilisateur::where('email', 'tiana@exemple.mg')->firstOrFail();
        $this->assertSame('invite', $tiana->statut);
        $this->assertSame(self::ID_KEYCLOAK, $tiana->identifiant_keycloak);
        $this->assertSame(['recouvrement' => 'agent'], $tiana->outils->mapWithKeys(fn ($o) => [$o->code => $o->pivot->role])->all());

        $invitation = Invitation::where('utilisateur_id', $tiana->id)->firstOrFail();
        $this->assertEqualsWithDelta(now()->addHours(72)->timestamp, $invitation->expire_le->timestamp, 5);
        $this->assertTrue(JournalAudit::where('action', 'invitation_envoyee')->exists());

        // Compte Keycloak : e-mail en minuscules, groupe de l'organisation, sans mot de passe
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === self::ADMIN.'/users'
            && $r['email'] === 'tiana@exemple.mg'
            && $r['groups'] === ['/organisations/imf-fanilo']
            && ! isset($r['credentials']));

        // E-mail « choisir mon mot de passe », valable 72 h, retour vers le portail
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT'
            && str_contains($r->url(), '/users/'.self::ID_KEYCLOAK.'/execute-actions-email')
            && str_contains($r->url(), 'lifespan=259200')
            && str_contains($r->url(), 'client_id=portail')
            && $r->data() === ['UPDATE_PASSWORD']);

        // Rôles et accès recopiés dans Keycloak en arrière-plan
        Queue::assertPushed(SynchroniserUtilisateurKeycloak::class, fn ($job) => $job->utilisateurId === $tiana->id);
    }

    public function test_un_utilisateur_simple_ne_peut_pas_inviter(): void
    {
        $this->simulerKeycloak();

        $this->actingAs(Utilisateur::where('email', 'rado@exemple.mg')->first())
            ->post('/invitations', $this->donnees())
            ->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_e_mail_deja_utilise_dans_le_portail(): void
    {
        $this->simulerKeycloak();

        $this->actingAs($this->hery())->post('/invitations', $this->donnees(['email' => 'rado@exemple.mg']))
            ->assertSessionHasErrors('email');

        Http::assertNothingSent();
    }

    public function test_e_mail_deja_utilise_dans_keycloak(): void
    {
        $this->simulerKeycloak(statutCreation: 409);

        $this->actingAs($this->hery())->post('/invitations', $this->donnees())->assertSessionHasErrors('email');

        $this->assertFalse(Utilisateur::where('email', 'tiana@exemple.mg')->exists());
    }

    public function test_si_l_e_mail_ne_part_pas_rien_n_est_cree(): void
    {
        $this->simulerKeycloak(statutEmail: 500);

        $this->actingAs($this->hery())->post('/invitations', $this->donnees())->assertSessionHasErrors('email');

        $this->assertFalse(Utilisateur::where('email', 'tiana@exemple.mg')->exists());
        $this->assertSame(0, Invitation::count());
        // Le compte Keycloak créé est supprimé (pas de compte orphelin)
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && $r->url() === self::ADMIN.'/users/'.self::ID_KEYCLOAK);
    }

    public function test_les_outils_non_souscrits_sont_refuses(): void
    {
        $this->simulerKeycloak();

        $this->actingAs($this->hery())->post('/invitations', $this->donnees(['acces' => ['kyc' => 'agent']]))
            ->assertSessionHasErrors('acces');

        Http::assertNothingSent();
    }

    public function test_une_agence_d_une_autre_organisation_est_refusee(): void
    {
        $this->simulerKeycloak();
        $autre = \App\Models\Organisation::create(['code' => 'autre', 'nom' => 'Autre', 'type' => 'imf']);
        $agence = \App\Models\Agence::create(['organisation_id' => $autre->id, 'nom' => 'Ailleurs']);

        $this->actingAs($this->hery())->post('/invitations', $this->donnees(['agence_id' => $agence->id]))
            ->assertSessionHasErrors('agence_id');
    }

    public function test_la_limite_compte_les_invitations_en_attente(): void
    {
        $this->simulerKeycloak();
        $hery = $this->hery();
        $hery->organisation->abonnements()->update(['max_utilisateurs' => 5]); // 4 actifs

        $this->actingAs($hery)->post('/invitations', $this->donnees())->assertSessionHasNoErrors(); // 5e place
        $this->actingAs($hery)->post('/invitations', $this->donnees(['email' => 'autre@exemple.mg']))->assertSessionHasErrors('email');
    }

    public function test_renvoyer_prolonge_l_invitation(): void
    {
        $this->simulerKeycloak();
        $hery = $this->hery();
        $this->actingAs($hery)->post('/invitations', $this->donnees());
        $tiana = Utilisateur::where('email', 'tiana@exemple.mg')->first();
        Invitation::where('utilisateur_id', $tiana->id)->update(['expire_le' => now()->subDay()]);

        $this->actingAs($hery)->post("/utilisateurs/{$tiana->id}/invitation/renvoyer")->assertSessionHas('succes');

        $invitation = Invitation::where('utilisateur_id', $tiana->id)->first();
        $this->assertSame(2, $invitation->nombre_envois);
        $this->assertFalse($invitation->estExpiree());
    }

    public function test_annuler_supprime_les_comptes_et_garde_l_historique(): void
    {
        $this->simulerKeycloak();
        $hery = $this->hery();
        $this->actingAs($hery)->post('/invitations', $this->donnees());
        $tiana = Utilisateur::where('email', 'tiana@exemple.mg')->first();

        $this->actingAs($hery)->delete("/utilisateurs/{$tiana->id}/invitation")->assertSessionHas('succes');

        $this->assertNull(Utilisateur::find($tiana->id));
        $invitation = Invitation::where('email', 'tiana@exemple.mg')->firstOrFail();
        $this->assertNotNull($invitation->annulee_le);
        $this->assertNull($invitation->utilisateur_id);
        Http::assertSent(fn (Request $r) => $r->method() === 'DELETE' && $r->url() === self::ADMIN.'/users/'.self::ID_KEYCLOAK);
    }

    public function test_on_ne_peut_pas_desactiver_un_invite(): void
    {
        $this->simulerKeycloak();
        $hery = $this->hery();
        $this->actingAs($hery)->post('/invitations', $this->donnees());
        $tiana = Utilisateur::where('email', 'tiana@exemple.mg')->first();

        $this->actingAs($hery)->post("/utilisateurs/{$tiana->id}/desactiver")->assertSessionHasErrors('statut');
    }

    public function test_premiere_connexion_de_l_invite_active_le_compte(): void
    {
        $this->simulerKeycloak();
        $this->actingAs($this->hery())->post('/invitations', $this->donnees());
        auth()->logout();

        $tiana = app(RattacherUtilisateurKeycloak::class)->executer(self::ID_KEYCLOAK, 'tiana@exemple.mg', ['imf-fanilo']);

        $this->assertSame('actif', $tiana->fresh()->statut);
        $this->assertNotNull(Invitation::where('utilisateur_id', $tiana->id)->first()->acceptee_le);
        $this->assertTrue(JournalAudit::where('action', 'invitation_acceptee')->exists());
    }

    public function test_une_invitation_expiree_refuse_la_connexion(): void
    {
        $this->simulerKeycloak();
        $this->actingAs($this->hery())->post('/invitations', $this->donnees());
        Invitation::query()->update(['expire_le' => now()->subMinute()]);

        $this->expectException(ConnexionRefusee::class);
        app(RattacherUtilisateurKeycloak::class)->executer(self::ID_KEYCLOAK, 'tiana@exemple.mg', ['imf-fanilo']);
    }

    public function test_l_ecran_affiche_l_invitation_en_attente(): void
    {
        $this->simulerKeycloak();
        $hery = $this->hery();
        $this->actingAs($hery)->post('/invitations', $this->donnees());

        $page = $this->actingAs($hery)->get('/utilisateurs?statut=invite')->viewData('page')['props'];

        $this->assertSame(1, $page['compteurs']['invitations']);
        $this->assertSame('tiana@exemple.mg', $page['utilisateurs']['data'][0]['email']);
        $this->assertFalse($page['utilisateurs']['data'][0]['invitation']['expiree']);
    }
}
