<?php

namespace Tests\Feature;

use App\Services\Revocations;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Réception des webhooks du portail (F-73). */
class WebhooksTest extends TestCase
{
    private const SECRET = 'secret-de-test';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.portail.secret_webhook' => self::SECRET]);
    }

    /** Envoie un webhook comme le portail : corps JSON signé « horodatage.corps ». */
    private function envoyer(string $evenement, array $donnees, array $surcharge = [])
    {
        $livraison = $surcharge['livraison'] ?? (string) Str::uuid();
        $corps = json_encode(['evenement' => $evenement, 'livraison' => $livraison, 'donnees' => $donnees]);
        $horodatage = (string) ($surcharge['horodatage'] ?? time());
        $signature = $surcharge['signature'] ?? 'sha256='.hash_hmac('sha256', "{$horodatage}.{$corps}", self::SECRET);

        return $this->call('POST', '/api/webhooks/tahiry', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_TAHIRY_EVENEMENT' => $evenement,
            'HTTP_X_TAHIRY_LIVRAISON' => $livraison,
            'HTTP_X_TAHIRY_HORODATAGE' => $horodatage,
            'HTTP_X_TAHIRY_SIGNATURE' => $signature,
        ], $corps);
    }

    private function utilisateur(): array
    {
        return ['utilisateur' => ['identifiant_keycloak' => 'sub-hery', 'email' => 'hery@exemple.mg']];
    }

    private function revoque(): bool
    {
        return app(Revocations::class)->revocation('sub-hery') !== null;
    }

    public function test_un_webhook_signe_est_accepte_et_traite(): void
    {
        $this->envoyer('user.disabled', $this->utilisateur())->assertOk()->assertJson(['statut' => 'traite']);

        $this->assertTrue($this->revoque());
    }

    public function test_signature_falsifiee_refusee(): void
    {
        $this->envoyer('user.disabled', $this->utilisateur(), ['signature' => 'sha256='.str_repeat('0', 64)])->assertStatus(401);

        $this->assertFalse($this->revoque());
    }

    public function test_corps_modifie_apres_signature_refuse(): void
    {
        $horodatage = (string) time();
        $signatureDuVraiCorps = 'sha256='.hash_hmac('sha256', $horodatage.'.{"evenement":"user.enabled"}', self::SECRET);

        $this->envoyer('user.disabled', $this->utilisateur(), ['horodatage' => $horodatage, 'signature' => $signatureDuVraiCorps])->assertStatus(401);
    }

    public function test_message_trop_ancien_refuse_contre_le_rejeu(): void
    {
        $this->envoyer('user.disabled', $this->utilisateur(), ['horodatage' => time() - 600])->assertStatus(401)->assertJson(['message' => 'Horodatage hors délai.']);
    }

    public function test_en_tetes_manquants_ou_outil_non_configure(): void
    {
        $this->postJson('/api/webhooks/tahiry', ['evenement' => 'user.disabled'])->assertStatus(400);

        config(['services.portail.secret_webhook' => null]);
        $this->envoyer('user.disabled', $this->utilisateur())->assertStatus(400);
    }

    public function test_une_livraison_deja_traitee_n_est_pas_retraitee(): void
    {
        $livraison = (string) Str::uuid();

        $this->envoyer('user.disabled', $this->utilisateur(), ['livraison' => $livraison])->assertJson(['statut' => 'traite']);
        app(Revocations::class)->retablir('sub-hery');

        // Le portail réessaie la même livraison (réponse perdue) : confirmé, mais pas retraité
        $this->envoyer('user.disabled', $this->utilisateur(), ['livraison' => $livraison])->assertOk()->assertJson(['statut' => 'deja_traite']);
        $this->assertFalse($this->revoque());
    }

    public function test_reactivation_et_acces(): void
    {
        $this->envoyer('user.disabled', $this->utilisateur());
        $this->envoyer('user.enabled', $this->utilisateur());
        $this->assertFalse($this->revoque());

        $this->envoyer('user.access_changed', $this->utilisateur() + ['role' => null, 'role_avant' => 'agent']);
        $this->assertTrue($this->revoque(), 'accès à l’outil retiré : coupure');

        $this->envoyer('user.access_changed', $this->utilisateur() + ['role' => 'superviseur', 'role_avant' => null]);
        $this->assertFalse($this->revoque(), 'accès rendu');
    }

    public function test_un_utilisateur_desactive_est_coupe_sans_meme_interroger_le_portail(): void
    {
        $this->envoyer('user.disabled', $this->utilisateur());
        Http::fake(); // le portail ne doit pas être appelé

        $this->withSession($this->sessionConnectee(['utilisateur' => ['identifiant' => 'sub-hery']]))
            ->get('/')
            ->assertForbidden()
            ->assertSee('Accès désactivé');

        Http::assertNothingSent();
        $this->assertNull(session('utilisateur'));
    }

    public function test_evenement_inconnu_accepte_sans_effet(): void
    {
        $this->envoyer('evenement.futur', ['x' => 1])->assertOk();
        $this->envoyer('subscription.expired', ['organisation' => ['code' => 'imf-fanilo']])->assertOk();
    }
}
