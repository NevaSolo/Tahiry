<?php

namespace Tests\Feature;

use App\Models\Abonnement;
use App\Models\Utilisateur;
use App\Notifications\EcheanceAbonnement;
use App\Notifications\InvitationEnvoyee;
use App\Sms\Expediteur;
use App\Sms\PiloteJournal;
use App\Sms\TexteSms;
use App\Support\NumeroMobile;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;
use Tests\TestCase;

/** SMS (F-21 invitation, F-31 alertes d'échéance) : canal de notification et pilote « journal ». */
class SmsTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, array{numero: string, texte: string}> SMS « envoyés » par le faux fournisseur */
    private array $envoyes = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-12-17 07:00')); // J-7 de l'abonnement de démo d'IMF Fanilo
        $this->seed([CatalogueSeeder::class, DemoSeeder::class]);

        $envoyes = &$this->envoyes;
        $this->app->instance(Expediteur::class, new class($envoyes) implements Expediteur
        {
            public function __construct(private array &$envoyes) {}

            public function envoyer(string $numero, string $texte): void
            {
                $this->envoyes[] = ['numero' => $numero, 'texte' => $texte];
            }
        });
    }

    private function u(string $email): Utilisateur
    {
        return Utilisateur::where('email', $email)->firstOrFail();
    }

    public function test_normalisation_des_numeros_mobiles_malgaches(): void
    {
        foreach (['034 12 345 67', '0341234567', '+261 34 12 345 67', '261341234567', '00261341234567', '034.12.345.67', '(034) 12-345-67'] as $saisie) {
            $this->assertSame('+261341234567', NumeroMobile::normaliser($saisie), $saisie);
        }

        foreach (['032', '033', '037', '038', '039'] as $prefixe) {
            $this->assertSame('+261'.substr($prefixe, 1).'1234567', NumeroMobile::normaliser($prefixe.'1234567'));
        }

        // Fixe, numéro étranger, trop court ou trop long, vide : pas de SMS
        foreach (['020 22 000 00', '+33 6 12 34 56 78', '034 12 345', '0341234567890', '', null, 'n/a'] as $saisie) {
            $this->assertNull(NumeroMobile::normaliser($saisie), var_export($saisie, true));
        }
    }

    public function test_segments_et_encodage(): void
    {
        $this->assertSame(1, TexteSms::segments(str_repeat('a', 160)));
        $this->assertSame(2, TexteSms::segments(str_repeat('a', 161)));
        $this->assertTrue(TexteSms::estGsm7("Tahiry : l'abonnement prend fin demain (é è à ù)."));
        // Apostrophe typographique ou « ê » : tout le message passe en UCS-2 (70 caractères par SMS)
        $this->assertFalse(TexteSms::estGsm7('aujourd’hui'));
        $this->assertSame(2, TexteSms::segments('ê'.str_repeat('a', 70)));
        // Caractères de la table d'extension (€) : comptent double
        $this->assertSame(2, TexteSms::segments(str_repeat('€', 81)));
    }

    public function test_sms_d_invitation_si_un_mobile_est_renseigne(): void
    {
        $tiana = $this->u('rado@exemple.mg');
        $tiana->update(['telephone' => '034 12 345 67']);

        $tiana->notifyNow(new InvitationEnvoyee);

        $this->assertCount(1, $this->envoyes);
        $this->assertSame('+261341234567', $this->envoyes[0]['numero']);
        $this->assertSame(
            "Tahiry : IMF Fanilo vous invite. Ouvrez l'e-mail envoyé à r***@exemple.mg pour choisir votre mot de passe (lien valable 72 h).",
            $this->envoyes[0]['texte'],
        );
        $this->assertTrue(TexteSms::estGsm7($this->envoyes[0]['texte']));
        $this->assertSame(1, TexteSms::segments($this->envoyes[0]['texte']));
    }

    public function test_pas_de_sms_sans_mobile_valide(): void
    {
        $rado = $this->u('rado@exemple.mg');

        foreach ([null, '+261 20 22 000 00'] as $telephone) {
            $rado->update(['telephone' => $telephone]);
            $this->assertFalse($rado->peutRecevoirSms());
            $this->assertSame([], (new InvitationEnvoyee)->via($rado));
            $rado->notifyNow(new InvitationEnvoyee);
        }

        $this->assertSame([], $this->envoyes);
    }

    public function test_inviter_et_renvoyer_envoient_le_sms(): void
    {
        Queue::fake();
        Notification::fake();
        Http::fake([
            'localhost:8180/realms/tahiry/protocol/openid-connect/token' => Http::response(['access_token' => 'jeton', 'expires_in' => 300]),
            'localhost:8180/admin/realms/tahiry/users/*/execute-actions-email*' => Http::response(null, 204),
            'localhost:8180/admin/realms/tahiry/users' => Http::response(null, 201, ['Location' => 'http://localhost:8180/admin/realms/tahiry/users/9b2f1c7e-0000-4000-8000-000000000009']),
        ]);

        $this->actingAs($this->u('hery@exemple.mg'))->from('/utilisateurs')->post('/invitations', [
            'prenom' => 'Tiana', 'nom' => 'Rabe', 'email' => 'tiana@exemple.mg', 'telephone' => '034 12 345 67',
            'agence_id' => null, 'role_portail' => 'utilisateur', 'acces' => ['recouvrement' => 'agent'],
        ])->assertSessionHas('succes');

        $tiana = $this->u('tiana@exemple.mg');
        Notification::assertSentToTimes($tiana, InvitationEnvoyee::class, 1);
        Notification::assertSentTo($tiana, InvitationEnvoyee::class, fn ($n, array $canaux) => $canaux === ['sms']);

        $this->actingAs($this->u('hery@exemple.mg'))->post("/utilisateurs/{$tiana->id}/invitation/renvoyer");
        Notification::assertSentToTimes($tiana, InvitationEnvoyee::class, 2);
    }

    public function test_alerte_d_echeance_par_sms_aux_destinataires_avec_mobile(): void
    {
        Notification::fake();
        $this->u('nirina@exemple.mg')->update(['telephone' => null]);

        $this->artisan('tahiry:alertes-echeance')->assertSuccessful();

        Notification::assertSentTo($this->u('hery@exemple.mg'), EcheanceAbonnement::class, fn ($n, array $canaux) => in_array('sms', $canaux, true));
        Notification::assertSentTo($this->u('nirina@exemple.mg'), EcheanceAbonnement::class, fn ($n, array $canaux) => $canaux === ['mail', 'cloche']);
    }

    public function test_texte_du_sms_d_echeance(): void
    {
        $abonnement = Abonnement::whereHas('offre', fn ($q) => $q->where('code', 'pack-institution'))->firstOrFail();
        $hery = $this->u('hery@exemple.mg');

        $texte = (new EcheanceAbonnement($abonnement, 7))->toSms($hery);

        $this->assertStringStartsWith('Tahiry : votre offre '.$abonnement->offre->nom.' finit dans 7 jours ('.$abonnement->fin_le->format('d/m/Y').').', $texte);
        $this->assertStringContainsString('Outils fermés le '.$abonnement->finAcces()->format('d/m/Y').' sans renouvellement.', $texte);
        $this->assertStringEndsWith('/abonnements', $texte);
        $this->assertTrue(TexteSms::estGsm7($texte), $texte);

        // Un seul SMS facturé, y compris avec une adresse de production plus longue que localhost
        \Illuminate\Support\Facades\URL::forceRootUrl('https://portail.tahiry.mg');
        \Illuminate\Support\Facades\URL::forceScheme('https');
        $texte = (new EcheanceAbonnement($abonnement, 30))->toSms($hery);
        $this->assertStringEndsWith('https://portail.tahiry.mg/abonnements', $texte);
        $this->assertSame(1, TexteSms::segments($texte), $texte.' ('.mb_strlen($texte).' caractères)');

        $this->assertStringContainsString("finit aujourd'hui", (new EcheanceAbonnement($abonnement, 0))->toSms($hery));
        $this->assertStringContainsString('finit demain', (new EcheanceAbonnement($abonnement, 1))->toSms($hery));
    }

    public function test_le_pilote_journal_ecrit_le_sms_sans_l_envoyer(): void
    {
        Http::fake();
        Log::shouldReceive('channel')->once()->with('sms')->andReturnSelf();
        Log::shouldReceive('info')->once()->withArgs(fn (string $message, array $contexte) => $message === 'SMS de Tahiry vers +261341234567'
            && $contexte['texte'] === 'Bonjour' && $contexte['segments'] === 1 && $contexte['encodage'] === 'GSM-7');

        (new PiloteJournal('Tahiry'))->envoyer('+261341234567', 'Bonjour');

        Http::assertNothingSent();
    }

    public function test_pilote_par_defaut_et_pilote_inconnu(): void
    {
        $this->app->forgetInstance(Expediteur::class);
        $this->assertInstanceOf(PiloteJournal::class, $this->app->make(Expediteur::class));

        $this->app->forgetInstance(Expediteur::class);
        config(['services.sms.pilote' => 'inexistant']);
        $this->expectException(InvalidArgumentException::class);
        $this->app->make(Expediteur::class);
    }
}
