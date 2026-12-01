<?php

namespace Tests\Feature;

use App\Jobs\LivrerWebhook;
use App\Models\Abonnement;
use App\Models\EnvoiWebhook;
use App\Models\Outil;
use App\Models\Utilisateur;
use App\Services\Webhooks;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

/** Webhooks du portail vers les outils (F-73). */
class WebhooksTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'http://localhost:8101/api/webhooks/tahiry';
    private const SECRET = 'webhook-recouvrement-dev-a-changer';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Queue::fake();
        $this->travelTo(Carbon::parse('2026-12-01 10:00'));
        $this->seed([CatalogueSeeder::class, DemoSeeder::class]);
    }

    private function u(string $email): Utilisateur
    {
        return Utilisateur::where('email', $email)->firstOrFail();
    }

    private function envois(string $evenement): \Illuminate\Support\Collection
    {
        return EnvoiWebhook::with('outil')->where('evenement', $evenement)->get();
    }

    public function test_le_secret_est_chiffre_en_base_et_jamais_expose(): void
    {
        $outil = Outil::where('code', 'recouvrement')->first();

        $this->assertSame(self::SECRET, $outil->secret_webhook);
        $this->assertNotSame(self::SECRET, \DB::table('outils')->where('id', $outil->id)->value('secret_webhook'));
        $this->assertArrayNotHasKey('secret_webhook', $outil->toArray());
    }

    public function test_desactiver_un_compte_previent_les_outils(): void
    {
        $rado = $this->u('rado@exemple.mg');

        $this->actingAs($this->u('hery@exemple.mg'))->post("/utilisateurs/{$rado->id}/desactiver");

        $envoi = $this->envois('user.disabled')->sole(); // seul Recouvrement a une adresse de webhook
        $this->assertSame('recouvrement', $envoi->outil->code);
        $this->assertSame('rado@exemple.mg', $envoi->donnees_json['utilisateur']['email']);
        $this->assertSame('desactive', $envoi->donnees_json['utilisateur']['statut']);
        Queue::assertPushed(LivrerWebhook::class, fn ($job) => $job->envoiId === $envoi->id);

        $this->actingAs($this->u('hery@exemple.mg'))->post("/utilisateurs/{$rado->id}/reactiver");
        $this->assertCount(1, $this->envois('user.enabled'));
    }

    public function test_modifier_un_acces_previent_seulement_les_outils_concernes(): void
    {
        $rado = $this->u('rado@exemple.mg');

        // Rado : recouvrement agent → superviseur, et accès ajouté à credit (outil sans webhook : ignoré)
        $this->actingAs($this->u('hery@exemple.mg'))->patch("/utilisateurs/{$rado->id}", [
            'role_portail' => 'utilisateur', 'acces' => ['recouvrement' => 'superviseur', 'credit' => 'analyste'],
        ]);

        $envoi = $this->envois('user.access_changed')->sole();
        $this->assertSame('agent', $envoi->donnees_json['role_avant']);
        $this->assertSame('superviseur', $envoi->donnees_json['role']);

        // Accès retiré : role = null
        $this->actingAs($this->u('hery@exemple.mg'))->patch("/utilisateurs/{$rado->id}", ['role_portail' => 'utilisateur', 'acces' => []]);
        $this->assertNull($this->envois('user.access_changed')->last()->donnees_json['role']);

        // Changement du seul rôle portail : aucun outil concerné
        $avant = EnvoiWebhook::count();
        $this->actingAs($this->u('hery@exemple.mg'))->patch("/utilisateurs/{$rado->id}", ['role_portail' => 'facturation', 'acces' => []]);
        $this->assertSame($avant, EnvoiWebhook::count());
    }

    public function test_livraison_signee(): void
    {
        Http::fake([self::URL => Http::response(['ok' => true])]);
        $envoi = app(Webhooks::class)->statutUtilisateur(tap($this->u('rado@exemple.mg'))->update(['statut' => 'desactive']))->sole();

        (new LivrerWebhook($envoi->id))->handle();

        Http::assertSent(function (Request $r) use ($envoi) {
            $attendue = 'sha256='.hash_hmac('sha256', $r->header('X-Tahiry-Horodatage')[0].'.'.$r->body(), self::SECRET);

            return $r->url() === self::URL
                && $r->header('X-Tahiry-Evenement')[0] === 'user.disabled'
                && $r->header('X-Tahiry-Livraison')[0] === $envoi->identifiant
                && $r->header('X-Tahiry-Signature')[0] === $attendue
                && abs((int) $r->header('X-Tahiry-Horodatage')[0] - time()) < 5
                && $r['evenement'] === 'user.disabled'
                && $r['donnees']['utilisateur']['email'] === 'rado@exemple.mg';
        });

        $envoi->refresh();
        $this->assertSame('livre', $envoi->statut);
        $this->assertSame(1, $envoi->tentatives);
        $this->assertSame(200, $envoi->dernier_code_http);
    }

    public function test_echec_puis_abandon(): void
    {
        Http::fake([self::URL => Http::response('Erreur interne', 500)]);
        $envoi = app(Webhooks::class)->statutUtilisateur(tap($this->u('rado@exemple.mg'))->update(['statut' => 'desactive']))->sole();
        $tache = new LivrerWebhook($envoi->id);

        try {
            $tache->handle();
            $this->fail('Une réponse 500 doit déclencher une nouvelle tentative');
        } catch (RuntimeException) {
        }

        $envoi->refresh();
        $this->assertSame('en_attente', $envoi->statut);
        $this->assertSame(500, $envoi->dernier_code_http);
        $this->assertSame('Erreur interne', $envoi->derniere_erreur);
        $this->assertSame([60, 300, 1800, 7200, 21600], $tache->backoff());
        $this->assertSame(6, $tache->tries);

        $tache->failed(new RuntimeException('trop de tentatives'));
        $this->assertSame('abandonne', $envoi->fresh()->statut);
    }

    public function test_outil_injoignable(): void
    {
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('Connexion refusée'));
        $envoi = app(Webhooks::class)->statutUtilisateur(tap($this->u('rado@exemple.mg'))->update(['statut' => 'desactive']))->sole();

        $this->expectException(RuntimeException::class);
        try {
            (new LivrerWebhook($envoi->id))->handle();
        } finally {
            $this->assertSame('Connexion refusée', $envoi->fresh()->derniere_erreur);
        }
    }

    public function test_abonnement_expire_signale_une_seule_fois(): void
    {
        $pack = Abonnement::whereHas('offre', fn ($q) => $q->where('code', 'pack-institution'))->first(); // fin le 24/12, grâce jusqu'au 31/12

        $this->travelTo(Carbon::parse('2026-12-31 01:00'));
        $this->artisan('tahiry:verifier-abonnements')->expectsOutputToContain('0 abonnement(s)')->assertSuccessful(); // encore en grâce

        $this->travelTo(Carbon::parse('2027-01-01 01:00'));
        $this->artisan('tahiry:verifier-abonnements')
            ->expectsOutputToContain('IMF Fanilo · Pack Institution · accès fermés depuis le 01/01/2027 · 1 outil(s) prévenu(s)')
            ->assertSuccessful();
        $this->artisan('tahiry:verifier-abonnements')->expectsOutputToContain('0 abonnement(s)')->assertSuccessful();

        $envoi = $this->envois('subscription.expired')->sole();
        $this->assertSame($pack->id, $envoi->donnees_json['abonnement']['id']);
        $this->assertSame('imf-fanilo', $envoi->donnees_json['organisation']['code']);
    }

    public function test_pas_de_signalement_si_un_nouvel_abonnement_a_pris_le_relais(): void
    {
        Abonnement::create([
            'organisation_id' => $this->u('hery@exemple.mg')->organisation_id,
            'offre_id' => \App\Models\Offre::where('code', 'pack-institution')->value('id'),
            'debut_le' => '2026-12-25', 'fin_le' => '2027-12-24', 'jours_grace' => 7, 'statut' => 'actif',
        ]);

        $this->travelTo(Carbon::parse('2027-01-01 01:00'));
        $this->artisan('tahiry:verifier-abonnements')->assertSuccessful();

        $this->assertCount(0, $this->envois('subscription.expired'));
    }

    public function test_verification_planifiee_chaque_nuit(): void
    {
        $tache = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->first(fn ($e) => str_contains($e->command, 'tahiry:verifier-abonnements'));

        $this->assertSame('30 0 * * *', $tache->expression);
    }
}
