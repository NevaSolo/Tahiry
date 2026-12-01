<?php

namespace Tests\Feature;

use App\Models\JournalAudit;
use App\Models\Organisation;
use App\Models\Utilisateur;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

class UtilisateursTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([CatalogueSeeder::class, DemoSeeder::class]);
        Queue::fake(); // la synchronisation Keycloak est testée dans SynchronisationKeycloakTest
    }

    private function u(string $email): Utilisateur
    {
        return Utilisateur::where('email', $email)->firstOrFail();
    }

    private function acces(Utilisateur $u): array
    {
        return $u->fresh()->outils->mapWithKeys(fn ($o) => [$o->code => $o->pivot->role])->sortKeys()->all();
    }

    // --- Accès à l'écran ---

    public function test_un_utilisateur_simple_n_a_pas_acces_a_l_ecran(): void
    {
        $this->actingAs($this->u('rado@exemple.mg'))->get('/utilisateurs')->assertForbidden();
        $this->actingAs($this->u('nirina@exemple.mg'))->get('/utilisateurs')->assertForbidden();
    }

    public function test_l_administrateur_voit_uniquement_les_comptes_de_son_organisation(): void
    {
        $this->actingAs($this->u('hery@exemple.mg'))
            ->get('/utilisateurs')
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page
                ->component('Utilisateurs/Index')
                ->has('utilisateurs.data', 5)
                ->where('compteurs.actifs', 4)
                ->where('compteurs.limite', 25)
                ->has('outilsSouscrits', 3)
                ->where('utilisateurs.data', fn ($liste) => collect($liste)->doesntContain('email', 'admin@tahiry.local'))
            );
    }

    public function test_les_filtres_recherche_role_outil_et_statut(): void
    {
        $hery = $this->u('hery@exemple.mg');
        $emails = fn (string $url) => collect($this->actingAs($hery)->get($url)->viewData('page')['props']['utilisateurs']['data'])
            ->pluck('email')->sort()->values()->all();

        $this->assertSame(['fara@exemple.mg'], $emails('/utilisateurs?recherche=rasoa'));
        $this->assertSame(['nirina@exemple.mg'], $emails('/utilisateurs?role=facturation'));
        $this->assertSame(['fara@exemple.mg', 'hery@exemple.mg'], $emails('/utilisateurs?outil=credit'));
        $this->assertSame(['mamy@exemple.mg'], $emails('/utilisateurs?statut=desactive'));
    }

    // --- Modification des rôles et des accès ---

    public function test_modifier_le_role_et_les_acces(): void
    {
        $hery = $this->u('hery@exemple.mg');
        $rado = $this->u('rado@exemple.mg');

        $this->actingAs($hery)->from('/utilisateurs')
            ->patch("/utilisateurs/{$rado->id}", [
                'role_portail' => 'facturation',
                'acces' => ['recouvrement' => 'superviseur', 'credit' => 'analyste'],
            ])
            ->assertRedirect('/utilisateurs')
            ->assertSessionHas('succes');

        $this->assertSame('facturation', $rado->fresh()->role_portail);
        $this->assertSame(['credit' => 'analyste', 'recouvrement' => 'superviseur'], $this->acces($rado));

        $journal = JournalAudit::where('action', 'utilisateur_modifie')->where('entite_id', $rado->id)->firstOrFail();
        $this->assertSame(['recouvrement' => 'agent'], $journal->avant_json['acces']);
    }

    public function test_retirer_tous_les_acces(): void
    {
        $rado = $this->u('rado@exemple.mg');

        $this->actingAs($this->u('hery@exemple.mg'))
            ->patch("/utilisateurs/{$rado->id}", ['role_portail' => 'utilisateur', 'acces' => []])
            ->assertSessionHasNoErrors();

        $this->assertSame([], $this->acces($rado));
    }

    public function test_un_outil_non_souscrit_ne_peut_pas_etre_attribue(): void
    {
        $rado = $this->u('rado@exemple.mg');

        $this->actingAs($this->u('hery@exemple.mg'))
            ->patch("/utilisateurs/{$rado->id}", ['role_portail' => 'utilisateur', 'acces' => ['kyc' => 'agent']])
            ->assertSessionHasErrors('acces');

        $this->assertSame(['recouvrement' => 'agent'], $this->acces($rado));
    }

    public function test_un_role_inexistant_dans_l_outil_est_refuse(): void
    {
        $rado = $this->u('rado@exemple.mg');

        $this->actingAs($this->u('hery@exemple.mg'))
            ->patch("/utilisateurs/{$rado->id}", ['role_portail' => 'utilisateur', 'acces' => ['recouvrement' => 'pirate']])
            ->assertSessionHasErrors('acces.recouvrement');
    }

    public function test_le_role_super_admin_ne_peut_pas_etre_attribue(): void
    {
        $rado = $this->u('rado@exemple.mg');

        $this->actingAs($this->u('hery@exemple.mg'))
            ->patch("/utilisateurs/{$rado->id}", ['role_portail' => 'super_admin', 'acces' => []])
            ->assertSessionHasErrors('role_portail');
    }

    public function test_les_acces_a_un_outil_qui_n_est_plus_souscrit_sont_conserves(): void
    {
        $mamy = $this->u('mamy@exemple.mg'); // accès « rapprochement », souscrit
        $hery = $this->u('hery@exemple.mg');
        $mamy->outils()->attach(\App\Models\Outil::where('code', 'paie')->value('id'), ['role' => 'lecture']); // non souscrit

        $this->actingAs($hery)
            ->patch("/utilisateurs/{$mamy->id}", ['role_portail' => 'utilisateur', 'acces' => ['recouvrement' => 'lecture']])
            ->assertSessionHasNoErrors();

        $this->assertSame(['paie' => 'lecture', 'recouvrement' => 'lecture'], $this->acces($mamy));
    }

    public function test_un_administrateur_ne_peut_pas_retirer_son_propre_role(): void
    {
        $hery = $this->u('hery@exemple.mg');

        $this->actingAs($hery)
            ->patch("/utilisateurs/{$hery->id}", ['role_portail' => 'utilisateur', 'acces' => []])
            ->assertSessionHasErrors('role_portail');

        $this->assertSame('admin_organisation', $hery->fresh()->role_portail);
    }

    public function test_le_dernier_administrateur_ne_peut_pas_etre_retrograde(): void
    {
        $hery = $this->u('hery@exemple.mg');
        $fara = $this->u('fara@exemple.mg');
        $fara->update(['role_portail' => 'admin_organisation']);

        // Fara rétrograde Hery : possible, Fara reste administratrice
        $this->actingAs($fara)->patch("/utilisateurs/{$hery->id}", ['role_portail' => 'utilisateur', 'acces' => []])
            ->assertSessionHasNoErrors();

        // Fara ne peut plus se rétrograder : elle est la dernière
        $this->actingAs($fara)->patch("/utilisateurs/{$fara->id}", ['role_portail' => 'utilisateur', 'acces' => []])
            ->assertSessionHasErrors('role_portail');
    }

    public function test_impossible_de_modifier_un_compte_d_une_autre_organisation(): void
    {
        $autre = Organisation::create(['code' => 'autre-imf', 'nom' => 'Autre IMF', 'type' => 'imf']);
        $etranger = Utilisateur::create(['organisation_id' => $autre->id, 'prenom' => 'Jean', 'nom' => 'Autre', 'email' => 'jean@autre.mg']);

        $this->actingAs($this->u('hery@exemple.mg'))
            ->patch("/utilisateurs/{$etranger->id}", ['role_portail' => 'utilisateur', 'acces' => []])
            ->assertForbidden();

        $this->actingAs($this->u('hery@exemple.mg'))->post("/utilisateurs/{$etranger->id}/desactiver")->assertForbidden();
    }

    // --- Désactivation et réactivation ---

    public function test_desactiver_coupe_l_acces_et_journalise(): void
    {
        $rado = $this->u('rado@exemple.mg');

        $this->actingAs($this->u('hery@exemple.mg'))->post("/utilisateurs/{$rado->id}/desactiver")->assertSessionHas('succes');

        $this->assertSame('desactive', $rado->fresh()->statut);
        $this->assertTrue(JournalAudit::where('action', 'utilisateur_desactive')->where('entite_id', $rado->id)->exists());
        $this->assertSame(['recouvrement' => 'agent'], $this->acces($rado), 'les accès sont conservés');

        // Rado perd immédiatement l'accès au portail
        $this->actingAs($rado->fresh())->get('/')->assertRedirect(route('connexion.refusee'));
    }

    public function test_on_ne_peut_pas_se_desactiver_soi_meme(): void
    {
        $hery = $this->u('hery@exemple.mg');

        $this->actingAs($hery)->post("/utilisateurs/{$hery->id}/desactiver")->assertSessionHasErrors('statut');
        $this->assertSame('actif', $hery->fresh()->statut);
    }

    public function test_reactiver_un_compte(): void
    {
        $mamy = $this->u('mamy@exemple.mg');

        $this->actingAs($this->u('hery@exemple.mg'))->post("/utilisateurs/{$mamy->id}/reactiver")->assertSessionHasNoErrors();

        $this->assertSame('actif', $mamy->fresh()->statut);
        $this->assertTrue(JournalAudit::where('action', 'utilisateur_reactive')->exists());
    }

    public function test_la_reactivation_respecte_la_limite_de_l_abonnement(): void
    {
        $hery = $this->u('hery@exemple.mg');
        $hery->organisation->abonnements()->update(['max_utilisateurs' => 4]); // 4 actifs déjà

        $this->actingAs($hery)->post('/utilisateurs/'.$this->u('mamy@exemple.mg')->id.'/reactiver')
            ->assertSessionHasErrors('statut');

        $this->assertSame('desactive', $this->u('mamy@exemple.mg')->statut);
    }
}
