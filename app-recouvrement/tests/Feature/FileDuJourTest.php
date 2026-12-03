<?php

namespace Tests\Feature;

use App\Models\Promesse;
use App\Models\Relance;
use Tests\TestCase;

/** « Ma file du jour » de l'agent (cahier des charges, maquette 12). */
class FileDuJourTest extends TestCase
{
    private function relance(int $dossierId, string $ilYa): void
    {
        Relance::create(['dossier_id' => $dossierId, 'type' => 'appel', 'resultat' => 'joint', 'auteur_identifiant' => 'sub-rado',
            'auteur_nom' => 'Rado', 'cree_le' => now()->sub($ilYa)]);
    }

    public function test_ordre_de_la_file(): void
    {
        $this->travelTo(now()->setTime(15, 0)); // « il y a une heure » doit rester aujourd'hui
        $agent = ['agent_identifiant' => 'sub-rado', 'agent_nom' => 'Rado'];

        $sansAction = $this->dossier($agent + ['derniere_action_le' => now()->subDays(12)], ['nom' => 'Sans action']);
        $this->relance($sansAction->id, '12 days');
        $jamais = $this->dossier($agent, ['nom' => 'Jamais relancé']);
        $promesseJour = $this->dossier($agent + ['derniere_action_le' => now()->subDays(3)], ['nom' => 'Promesse du jour']);
        $this->relance($promesseJour->id, '3 days');
        Promesse::create(['dossier_id' => $promesseJour->id, 'montant' => 50000, 'echeance' => now()->toDateString(), 'cree_le' => now()->subDays(3)]);
        $rompue = $this->dossier($agent + ['derniere_action_le' => now()->subDays(8)], ['nom' => 'Promesse rompue']);
        $this->relance($rompue->id, '8 days');
        Promesse::create(['dossier_id' => $rompue->id, 'montant' => 70000, 'echeance' => now()->subDays(7)->toDateString(), 'cree_le' => now()->subDays(8)]);

        $recent = $this->dossier($agent + ['derniere_action_le' => now()->subDays(2)], ['nom' => 'Relancé récemment']);
        $this->relance($recent->id, '2 days');
        $fait = $this->dossier($agent + ['derniere_action_le' => now()->subHour()], ['nom' => 'Fait ce matin']);
        $this->relance($fait->id, '1 hour');
        $this->dossier(['agent_identifiant' => 'sub-autre'], ['nom' => 'Dossier d\'un collègue']);

        $this->connecte('agent', 'Siège', 'sub-rado', 'Rado')->get('/file')->assertOk()
            ->assertSeeInOrder(['Promesse rompue', 'Promesse du jour', 'Jamais relancé', 'Sans action'])
            ->assertSee('Promesse rompue (70')
            ->assertSee('Sans action depuis 12 j')
            ->assertDontSee('Relancé récemment')
            ->assertDontSee('Dossier d&#039;un collègue', false)
            ->assertSee('Déjà traités aujourd’hui (1)', false)
            ->assertSee('4 dossiers à traiter')
            ->assertSee('1 promesse aujourd’hui', false)
            ->assertSee('href="tel:', false);

        // La promesse a été rompue à l'affichage de la file
        $this->assertSame(Promesse::ROMPUE, Promesse::where('dossier_id', $rompue->id)->value('statut'));

        // Une relance après la rupture fait sortir le dossier de la file
        $this->connecte('agent', 'Siège', 'sub-rado', 'Rado')->post("/dossiers/{$rompue->id}/relances", ['type' => 'visite', 'resultat' => 'injoignable']);
        $this->connecte('agent', 'Siège', 'sub-rado', 'Rado')->get('/file')->assertSee('3 dossiers à traiter');
    }

    public function test_file_vide_et_acces(): void
    {
        $this->connecte('agent', 'Siège', 'sub-rado')->get('/file')->assertOk()->assertSee('Aucun dossier ne vous est affecté pour l’instant.', false);
        $this->connecte('agent', 'Siège', 'sub-rado')->get('/')->assertSee('Ma file');
        $this->connecte()->get('/')->assertDontSee('>Ma file<', false);
        $this->connecte('lecture')->get('/file')->assertForbidden();
    }
}
