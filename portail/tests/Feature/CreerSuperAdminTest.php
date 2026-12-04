<?php

namespace Tests\Feature;

use App\Models\Invitation;
use App\Models\Organisation;
use App\Models\Utilisateur;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Première installation en production : base vide (catalogue seul), aucun utilisateur. */
class CreerSuperAdminTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = 'http://localhost:8180/admin/realms/tahiry';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogueSeeder::class);
        Queue::fake();

        Http::fake([
            'localhost:8180/realms/tahiry/protocol/openid-connect/token' => Http::response(['access_token' => 'jeton', 'expires_in' => 300]),
            'localhost:8180/admin/realms/tahiry/group-by-path/organisations' => Http::response(['id' => 'g-org']),
            'localhost:8180/admin/realms/tahiry/groups/*' => Http::response(null, 201),
            'localhost:8180/admin/realms/tahiry/users/*/execute-actions-email*' => Http::response(null, 204),
            'localhost:8180/admin/realms/tahiry/users' => Http::response(null, 201, ['Location' => self::ADMIN.'/users/kc-super']),
            '*' => Http::response(null, 204),
        ]);
    }

    public function test_cree_l_organisation_editeur_et_invite_le_super_admin(): void
    {
        $this->artisan('tahiry:creer-super-admin', ['email' => 'Chef@Exemple.mg', '--prenom' => 'Voahangy', '--nom' => 'Rasoa'])
            ->assertSuccessful();

        $tahiry = Organisation::where('code', 'tahiry')->firstOrFail();
        $this->assertSame('editeur', $tahiry->type);

        $chef = Utilisateur::where('email', 'chef@exemple.mg')->firstOrFail();
        $this->assertSame(Utilisateur::ROLE_SUPER_ADMIN, $chef->role_portail);
        $this->assertSame('invite', $chef->statut);
        $this->assertSame($tahiry->id, $chef->organisation_id);
        $this->assertNull(Invitation::where('utilisateur_id', $chef->id)->value('invite_par'));

        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/execute-actions-email'));
    }

    public function test_relancee_ne_cree_rien_en_double(): void
    {
        $this->artisan('tahiry:creer-super-admin', ['email' => 'chef@exemple.mg', '--prenom' => 'V', '--nom' => 'R'])->assertSuccessful();
        $this->artisan('tahiry:creer-super-admin', ['email' => 'chef@exemple.mg', '--prenom' => 'V', '--nom' => 'R'])
            ->expectsOutputToContain('existe déjà')
            ->assertSuccessful();

        $this->assertSame(1, Utilisateur::count());
        $this->assertSame(1, Organisation::where('code', 'tahiry')->count());
    }

    public function test_refuse_sans_nom(): void
    {
        $this->artisan('tahiry:creer-super-admin', ['email' => 'chef@exemple.mg'])->assertExitCode(2);
        $this->assertSame(0, Utilisateur::count());
    }
}
