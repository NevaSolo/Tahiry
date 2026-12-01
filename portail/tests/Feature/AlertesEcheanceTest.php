<?php

namespace Tests\Feature;

use App\Models\Abonnement;
use App\Models\AlerteEcheance;
use App\Models\Offre;
use App\Models\Utilisateur;
use App\Notifications\EcheanceAbonnement;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

/** Alertes d'échéance (F-31) : l'abonnement de démo d'IMF Fanilo se termine le 24/12/2026. */
class AlertesEcheanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Queue::fake();
        Notification::fake();
        $this->travelTo(Carbon::parse('2026-12-01 07:00'));
        $this->seed([CatalogueSeeder::class, DemoSeeder::class]);
    }

    private function pack(): Abonnement
    {
        return Abonnement::whereHas('offre', fn ($q) => $q->where('code', 'pack-institution'))->firstOrFail();
    }

    private function u(string $email): Utilisateur
    {
        return Utilisateur::where('email', $email)->firstOrFail();
    }

    private function lancer(): void
    {
        $this->artisan('tahiry:alertes-echeance')->assertSuccessful();
    }

    public function test_alerte_aux_administrateurs_et_a_la_facturation_seulement(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00')); // J-7
        $this->lancer();

        Notification::assertSentTo([$this->u('hery@exemple.mg'), $this->u('nirina@exemple.mg')], EcheanceAbonnement::class,
            fn (EcheanceAbonnement $n) => $n->joursRestants === 7 && $n->objet() === 'Votre abonnement Tahiry prend fin dans 7 jours');

        foreach (['rado@exemple.mg', 'fara@exemple.mg', 'mamy@exemple.mg'] as $email) {
            Notification::assertNotSentTo($this->u($email), EcheanceAbonnement::class);
        }

        $alerte = AlerteEcheance::firstOrFail();
        $this->assertSame(7, $alerte->palier);
        $this->assertSame(2, $alerte->destinataires);
    }

    public function test_les_trois_paliers_au_fil_du_temps_sans_doublon(): void
    {
        $paliers = [];
        foreach (['2026-11-24', '2026-11-25', '2026-12-10', '2026-12-17', '2026-12-18', '2026-12-23', '2026-12-24', '2026-12-26'] as $jour) {
            $this->travelTo(Carbon::parse($jour.' 07:00'));
            $this->lancer();
            $this->lancer(); // relance le même jour : rien de plus
            $paliers[$jour] = AlerteEcheance::orderBy('id')->pluck('palier')->all();
        }

        $this->assertSame([30], $paliers['2026-11-24']);            // J-30
        $this->assertSame([30], $paliers['2026-12-10']);            // J-14 : rien de nouveau
        $this->assertSame([30, 7], $paliers['2026-12-17']);         // J-7
        $this->assertSame([30, 7, 1], $paliers['2026-12-23']);      // J-1
        $this->assertSame([30, 7, 1], $paliers['2026-12-26']);      // échéance passée : plus d'alerte
        Notification::assertSentTimes(EcheanceAbonnement::class, 6); // 3 paliers × 2 destinataires
    }

    public function test_rattrapage_d_un_palier_manque_sans_envoyer_les_paliers_perimes(): void
    {
        // Aucune exécution depuis longtemps, la commande tourne à J-5 : seule l'alerte « J-7 » part, avec les vrais jours restants
        $this->travelTo(Carbon::parse('2026-12-19 07:00'));
        $this->lancer();

        $this->assertSame([7], AlerteEcheance::pluck('palier')->all());
        $this->assertSame(5, AlerteEcheance::first()->jours_restants);
        Notification::assertSentTo($this->u('hery@exemple.mg'), EcheanceAbonnement::class,
            fn (EcheanceAbonnement $n) => $n->objet() === 'Votre abonnement Tahiry prend fin dans 5 jours');
    }

    public function test_alerte_de_la_veille(): void
    {
        $this->travelTo(Carbon::parse('2026-12-23 07:00'));
        $this->lancer();

        Notification::assertSentTo($this->u('hery@exemple.mg'), EcheanceAbonnement::class,
            fn (EcheanceAbonnement $n) => $n->objet() === 'Votre abonnement Tahiry prend fin demain');
    }

    public function test_pas_d_alerte_si_le_renouvellement_est_deja_enregistre(): void
    {
        Abonnement::create([
            'organisation_id' => $this->pack()->organisation_id,
            'offre_id' => Offre::where('code', 'pack-institution')->value('id'),
            'debut_le' => '2026-12-25', 'fin_le' => '2027-12-24', 'jours_grace' => 7, 'statut' => 'actif',
        ]);

        $this->travelTo(Carbon::parse('2026-12-17 07:00'));
        $this->lancer();

        $this->assertSame(0, AlerteEcheance::count());
        Notification::assertNothingSent();
    }

    public function test_pas_d_alerte_pour_un_abonnement_suspendu(): void
    {
        $this->pack()->update(['statut' => 'suspendu']);

        $this->travelTo(Carbon::parse('2026-12-17 07:00'));
        $this->lancer();

        Notification::assertNothingSent();
    }

    public function test_contenu_de_l_e_mail(): void
    {
        $this->travelTo(Carbon::parse('2026-12-17 07:00'));
        $notification = new EcheanceAbonnement($this->pack(), 7);
        $mail = $notification->toMail($this->u('hery@exemple.mg'));

        $this->assertSame('Votre abonnement Tahiry prend fin dans 7 jours', $mail->subject);
        $html = (string) $mail->render();

        $this->assertStringContainsString('Bonjour Hery', $html);
        $this->assertStringContainsString('« Pack Institution »', $html);
        $this->assertStringContainsString('IMF Fanilo', $html);
        $this->assertStringContainsString('24/12/2026', $html);  // fin
        $this->assertStringContainsString('31/12/2026', $html);  // fin du délai de grâce
        $this->assertStringContainsString('Recouvrement · Analyse crédit IA · Rapprochement', $html);
        $this->assertStringContainsString(route('abonnements.index'), $html);
        $this->assertStringContainsString('<strong>24/12/2026</strong>, dans 7 jours.', $html);

        // Version texte
        $texte = view('emails.echeance-abonnement-texte', $mail->viewData)->render();
        $this->assertStringContainsString('prend fin le 24/12/2026, dans 7 jours.', $texte);
    }

    public function test_les_alertes_sont_planifiees_chaque_matin(): void
    {
        $evenements = collect(app(Schedule::class)->events());

        $alerte = $evenements->first(fn ($e) => str_contains($e->command, 'tahiry:alertes-echeance'));
        $this->assertNotNull($alerte);
        $this->assertSame('0 7 * * *', $alerte->expression);
        $this->assertSame('Indian/Antananarivo', $alerte->timezone);

        $this->assertNotNull($evenements->first(fn ($e) => str_contains($e->command, 'tahiry:generer-factures')));
    }

    public function test_le_lanceur_explique_la_fermeture_apres_le_delai_de_grace(): void
    {
        $this->travelTo(Carbon::parse('2027-01-02 09:00')); // fin le 24/12, délai de grâce jusqu'au 31/12

        $this->actingAs($this->u('rado@exemple.mg'))->get('/')->assertInertia(fn (Page $page) => $page
            ->where('abonnement', null)
            ->where('abonnementExpire.offre', 'Pack Institution')
            ->where('abonnementExpire.finAcces', '2026-12-31')
            ->where('abonnementExpire.peutRenouveler', false));

        $this->actingAs($this->u('hery@exemple.mg'))->get('/')->assertInertia(fn (Page $page) => $page
            ->where('abonnementExpire.peutRenouveler', true));
    }

    public function test_pendant_le_delai_de_grace_pas_de_message_de_fermeture(): void
    {
        $this->travelTo(Carbon::parse('2026-12-28 09:00'));

        $this->actingAs($this->u('rado@exemple.mg'))->get('/')->assertInertia(fn (Page $page) => $page->where('abonnementExpire', null));
    }
}
