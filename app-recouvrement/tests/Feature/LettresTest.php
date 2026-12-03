<?php

namespace Tests\Feature;

use App\Models\Dossier;
use App\Models\Lettre;
use App\Services\Contexte;
use App\Services\Portail;
use App\Services\ServiceLettres;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Lettres de relance en PDF (lot 3). */
class LettresTest extends TestCase
{
    private function imprimer(Dossier $dossier, string $modele, string $role = 'agent', string $identifiant = 'sub-rado')
    {
        return $this->connecte($role, 'Siège', $identifiant)->post("/dossiers/{$dossier->id}/lettres", ['modele' => $modele]);
    }

    public function test_un_agent_imprime_une_relance_pour_son_dossier(): void
    {
        $dossier = $this->dossier(['agent_identifiant' => 'sub-rado', 'agent_nom' => 'Rado']);

        $reponse = $this->imprimer($dossier, 'relance_1')->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $reponse->getContent());

        $lettre = Lettre::firstOrFail();
        $this->assertSame('LR-'.now()->year.'-00001', $lettre->reference);
        $this->assertSame(500000, (int) $lettre->montant_impaye);
        $this->assertSame(45, (int) $lettre->jours_retard);
        $this->assertNotNull($dossier->refresh()->derniere_action_le, 'La lettre compte comme une action');

        $this->connecte('agent', 'Siège', 'sub-rado')->get("/dossiers/{$dossier->id}")
            ->assertSee('Lettre imprimée : 1re relance')->assertSee($lettre->reference);
    }

    public function test_mise_en_demeure_reservee_aux_superviseurs_et_administrateurs(): void
    {
        $dossier = $this->dossier(['agent_identifiant' => 'sub-rado', 'agent_nom' => 'Rado']);

        $this->imprimer($dossier, 'mise_en_demeure')->assertForbidden();
        $this->connecte('agent', 'Siège', 'sub-rado')->get("/dossiers/{$dossier->id}")
            ->assertDontSee('Imprimer : mise en demeure')->assertSee('Imprimer : 1re relance');

        $this->imprimer($dossier, 'mise_en_demeure', 'superviseur', 'sub-fara')->assertOk();
        $this->imprimer($dossier, 'mise_en_demeure', 'administrateur', 'sub-hery')->assertOk();
        $this->assertSame(2, Lettre::where('modele', 'mise_en_demeure')->count());
    }

    public function test_lecture_seule_hors_portee_et_dossier_regularise(): void
    {
        $sien = $this->dossier(['agent_identifiant' => 'sub-rado']);
        $autre = $this->dossier(['agent_identifiant' => 'sub-autre']);
        $regularise = $this->dossier(['agent_identifiant' => 'sub-rado', 'statut' => Dossier::REGULARISE]);

        $this->imprimer($sien, 'relance_1', 'lecture', 'sub-lecteur')->assertForbidden();
        $this->imprimer($autre, 'relance_1')->assertNotFound();
        $this->imprimer($regularise, 'relance_1')->assertRedirect()->assertSessionHas('erreur');
        $this->imprimer($sien, 'modele-inconnu')->assertSessionHasErrors('modele');
        $this->assertSame(0, Lettre::count());
    }

    public function test_impression_par_lot(): void
    {
        $a = $this->dossier();
        $b = $this->dossier(['agence' => 'Agence Antsirabe']);
        $etranger = $this->dossier(['organisation' => 'imf-autre']);
        $regularise = $this->dossier(['statut' => Dossier::REGULARISE]);

        $this->connecte('superviseur', null, 'sub-fara')->post('/lettres/lot', ['modele' => 'relance_2', 'dossiers' => [$a->id, $b->id, $etranger->id, $regularise->id]])
            ->assertOk()->assertHeader('content-type', 'application/pdf');

        $lettres = Lettre::orderBy('id')->get();
        $this->assertSame([$b->id, $a->id], $lettres->pluck('dossier_id')->all(), 'Hors portée et régularisé ignorés ; triés par agence');
        $this->assertSame(['LR-'.now()->year.'-00001', 'LR-'.now()->year.'-00002'], $lettres->pluck('reference')->all());
        $this->assertNotNull($lettres[0]->lot);
        $this->assertSame($lettres[0]->lot, $lettres[1]->lot);

        $this->connecte('superviseur', null, 'sub-fara')->post('/lettres/lot', ['modele' => 'relance_2', 'dossiers' => [$etranger->id]])->assertSessionHas('erreur');
        $this->connecte('superviseur', null, 'sub-fara')->post('/lettres/lot', ['modele' => 'relance_2'])->assertSessionHasErrors('dossiers');
    }

    public function test_texte_des_lettres_rempli(): void
    {
        $dossier = $this->dossier(['montant_impaye' => 400000, 'agence' => 'Agence Antsirabe']);
        $contexte = new Contexte('imf-fanilo', 'IMF Fanilo', 'sub-fara', 'Fara Rasoa', null, 'superviseur', null, ['Siège', 'Agence Antsirabe']);
        $lettre = new Lettre(['reference' => 'LR-2026-00007']);

        $page = app(ServiceLettres::class)->page($dossier, $lettre, 'mise_en_demeure', $contexte);
        $texte = implode(' ', [$page['objet'], ...$page['paragraphes']]);

        $this->assertStringContainsString('quatre cent mille ariary', $texte);
        $this->assertStringContainsString('dans un délai de 8 jours', $texte);
        $this->assertStringContainsString($dossier->numero_pret, $page['objet']);
        $this->assertStringContainsString('45 jours de retard', $texte);
        $this->assertDoesNotMatchRegularExpression('/:[a-z_]+/', $texte, 'Aucun champ laissé non rempli');
        $this->assertSame('Superviseur', $page['qualite']);

        foreach (array_keys(ServiceLettres::MODELES) as $modele) {
            $p = app(ServiceLettres::class)->page($dossier, $lettre, $modele, $contexte);
            $this->assertDoesNotMatchRegularExpression('/:[a-z_]+/', implode(' ', [$p['objet'], ...$p['paragraphes']]), $modele);
        }
    }

    public function test_lettres_par_lot_depuis_la_liste(): void
    {
        $this->dossier(['agent_identifiant' => 'sub-rado']);

        // Agent : lettres par lot (sans affectation)
        $this->connecte('agent', 'Siège', 'sub-rado')->get('/impayes')
            ->assertSee('id="form-lettres"', false)->assertSee('Imprimer les lettres (PDF)')->assertDontSee('id="form-lot"', false)
            ->assertDontSee('<option value="mise_en_demeure">', false);
        // Superviseur : affectation et lettres
        $this->connecte('superviseur', 'Siège', 'sub-fara')->get('/impayes')
            ->assertSee('id="form-lot"', false)->assertSee('Imprimer les lettres (PDF)')->assertSee('<option value="mise_en_demeure">', false);
        // Lecture : rien
        $this->connecte('lecture', 'Siège', 'sub-lecteur')->get('/impayes')->assertDontSee('Imprimer les lettres');
    }

    public function test_logo_lu_aupres_du_portail(): void
    {
        Http::fake([
            self::PORTAIL.'/api/me/organisation/logo' => Http::sequence()
                ->push(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='), 200, ['Content-Type' => 'image/png'])
                ->push('<html>piège</html>', 200, ['Content-Type' => 'text/html'])
                ->push('', 404),
        ]);
        $portail = app(Portail::class);

        $this->assertSame('image/png', $portail->logo('jeton')['type']);
        $this->assertNull($portail->logo('jeton'), 'Un contenu qui n’est pas une image est ignoré');
        $this->assertNull($portail->logo('jeton'), 'Sans logo : null');
    }
}
