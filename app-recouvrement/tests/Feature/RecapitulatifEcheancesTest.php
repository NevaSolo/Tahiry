<?php

namespace Tests\Feature;

use App\Mail\RecapitulatifEcheancesMail;
use App\Models\Agent;
use App\Models\Dossier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** E-mail du matin aux agents : échéances du jour, à rappeler, en retard. */
class RecapitulatifEcheancesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-03 06:30:00'));
        Mail::fake();
        foreach ([['sub-rado', 'Rado Andria', 'rado@exemple.mg'], ['sub-lova', 'Lova Rakoto', 'lova@exemple.mg'], ['sub-mamy', 'Mamy Sans Mail', null]] as [$id, $nom, $email]) {
            Agent::create(['organisation' => 'imf-fanilo', 'identifiant' => $id, 'nom' => $nom, 'email' => $email, 'agence' => 'Siège', 'role' => 'agent']);
        }
    }

    private function pret(string $nom, string $premiere, string $identifiant): Dossier
    {
        // L'agent se connecte avec son propre nom et son adresse (la fiche agent est mise à jour à chaque visite)
        $agent = Agent::where('identifiant', $identifiant)->firstOrFail();
        $this->connecte('agent', 'Siège', $identifiant, $agent->nom, (string) $agent->email)->post('/prets', [
            'nom' => $nom, 'telephone' => '034 11 222 33', 'agence' => 'Siège', 'montant_prete' => '600000',
            'date_deblocage' => CarbonImmutable::parse($premiere)->subMonth()->toDateString(), 'date_premiere_echeance' => $premiere,
            'duree_mois' => 6, 'taux_annuel' => '24', 'methode_interets' => 'lineaire', 'taux_penalite' => '2',
        ])->assertRedirect();

        return Dossier::latest('id')->firstOrFail();
    }

    public function test_un_e_mail_par_agent_avec_ses_echeances(): void
    {
        $this->pret('Rakoto Jour', '2026-12-03', 'sub-rado');
        $this->pret('Rabe Bientôt', '2026-12-05', 'sub-rado');
        $this->pret('Randria Retard', '2026-11-20', 'sub-rado');
        $this->pret('Rasoa Loin', '2026-12-20', 'sub-lova');   // rien dans les 3 jours : pas d'e-mail
        $this->pret('Sans Mail', '2026-12-03', 'sub-mamy');    // pas d'adresse : ignoré

        $this->artisan('recouvrement:recapitulatif-echeances')->expectsOutputToContain('1 e-mail(s) envoyé(s)')->assertSuccessful();

        Mail::assertSent(RecapitulatifEcheancesMail::class, 1);
        Mail::assertSent(RecapitulatifEcheancesMail::class, function (RecapitulatifEcheancesMail $mail) {
            $html = $mail->render();
            $this->assertSame('Vos échéances du 03/12/2026 : 1 à encaisser aujourd’hui, 1 à rappeler, 1 en retard', $mail->envelope()->subject);
            $this->assertStringContainsString('Bonjour Rado Andria', $html);
            $this->assertStringContainsString('Rakoto Jour', $html);
            $this->assertStringContainsString('Rabe Bientôt', $html);
            $this->assertStringContainsString('Randria Retard', $html);
            $this->assertStringNotContainsString('Rasoa Loin', $html);
            $this->assertStringContainsString('http://localhost/file', str_replace(config('app.url'), 'http://localhost', $html));

            return $mail->hasTo('rado@exemple.mg');
        });
        $this->assertSame(1, DB::table('recapitulatifs_envoyes')->count());
    }

    public function test_jamais_deux_fois_le_meme_jour_mais_le_lendemain_oui(): void
    {
        $this->pret('Rakoto Jour', '2026-12-03', 'sub-rado');

        $this->artisan('recouvrement:recapitulatif-echeances')->assertSuccessful();
        $this->artisan('recouvrement:recapitulatif-echeances')->assertSuccessful();
        Mail::assertSent(RecapitulatifEcheancesMail::class, 1);

        // Le lendemain : l'échéance est en retard, nouveau récapitulatif
        $this->travelTo(CarbonImmutable::parse('2026-12-04 06:30:00'));
        $this->artisan('recouvrement:echeanciers')->assertSuccessful();
        $this->artisan('recouvrement:recapitulatif-echeances')->assertSuccessful();
        Mail::assertSent(RecapitulatifEcheancesMail::class, 2);
        Mail::assertSent(RecapitulatifEcheancesMail::class, fn ($m) => str_contains($m->envelope()->subject, '1 en retard'));
    }

    public function test_rien_a_envoyer_sans_echeance_proche_ni_pret_solde(): void
    {
        $d = $this->pret('Rakoto Jour', '2026-12-03', 'sub-rado');
        $d->update(['statut' => Dossier::REGULARISE]);

        $this->artisan('recouvrement:recapitulatif-echeances')->expectsOutputToContain('0 e-mail(s) envoyé(s)')->assertSuccessful();
        Mail::assertNothingSent();
    }
}
