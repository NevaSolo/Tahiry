<?php

namespace Tests\Feature;

use App\Models\Agence;
use App\Models\JournalAudit;
use App\Models\Organisation;
use App\Models\Utilisateur;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Paramètres de l'organisation (F-20, F-24) : profil, logo, agences. */
class ParametresTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([CatalogueSeeder::class, DemoSeeder::class]);
        Queue::fake();
        Storage::fake('local');
    }

    private function hery(): Utilisateur
    {
        return Utilisateur::where('email', 'hery@exemple.mg')->firstOrFail();
    }

    private function fanilo(): Organisation
    {
        return Organisation::where('code', 'imf-fanilo')->firstOrFail();
    }

    private function profil(array $surcharge = []): array
    {
        return $surcharge + [
            'nom' => 'IMF Fanilo SA', 'nif' => '4001234567', 'stat' => '64191 11 2015 0 00123', 'adresse' => 'Lot II J 45, Antananarivo',
            'telephone' => '+261 20 22 123 45', 'email' => 'direction@fanilo.mg', 'fuseau_horaire' => 'Indian/Antananarivo',
        ];
    }

    public function test_reserve_aux_administrateurs(): void
    {
        $rado = Utilisateur::where('email', 'rado@exemple.mg')->firstOrFail();

        $this->actingAs($rado)->get('/parametres')->assertForbidden();
        $this->actingAs($rado)->patch('/parametres/profil', $this->profil())->assertForbidden();
        $this->actingAs($this->hery())->get('/parametres')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('Parametres/Index')->where('organisation.code', 'imf-fanilo')->has('agences'));
    }

    public function test_modifier_le_profil(): void
    {
        $this->actingAs($this->hery())->patch('/parametres/profil', $this->profil(['code' => 'pirate', 'type' => 'banque', 'statut' => 'suspendu']))
            ->assertSessionHasNoErrors()->assertSessionHas('succes');

        $fanilo = $this->fanilo();
        $this->assertSame('IMF Fanilo SA', $fanilo->nom);
        $this->assertSame('imf-fanilo', $fanilo->code, 'Code, type et statut relèvent de l’éditeur');
        $this->assertSame('imf', $fanilo->type);
        $this->assertSame('actif', $fanilo->statut);
        $this->assertTrue(JournalAudit::where('action', 'organisation_modifiee')->where('organisation_id', $fanilo->id)->exists());

        // Transmis aux outils
        $this->actingAs($this->hery(), 'keycloak')->getJson('/api/me')->assertJsonPath('donnees.organisation.fuseauHoraire', 'Indian/Antananarivo');
    }

    public function test_validation_du_profil(): void
    {
        $this->actingAs($this->hery())->patch('/parametres/profil', $this->profil(['nom' => '', 'nif' => 'ABC', 'email' => 'pas-un-email', 'fuseau_horaire' => 'Mars/Olympus']))
            ->assertSessionHasErrors(['nom', 'nif', 'email', 'fuseau_horaire']);
    }

    public function test_logo_ajoute_affiche_puis_retire(): void
    {
        $this->actingAs($this->hery())->post('/parametres/logo', ['logo' => UploadedFile::fake()->image('logo.png', 300, 120)])->assertSessionHasNoErrors();

        $chemin = $this->fanilo()->chemin_logo;
        $this->assertNotNull($chemin);
        Storage::disk('local')->assertExists($chemin);

        $this->actingAs($this->hery())->get('/organisation/logo')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($this->hery())->get('/')->assertInertia(fn (AssertableInertia $p) => $p->where('auth.utilisateur.organisation.logo', fn ($url) => str_contains($url, '/organisation/logo')));

        $this->actingAs($this->hery())->delete('/parametres/logo')->assertSessionHas('succes');
        Storage::disk('local')->assertMissing($chemin);
        $this->assertNull($this->fanilo()->chemin_logo);
        $this->actingAs($this->hery())->get('/organisation/logo')->assertNotFound();
    }

    public function test_logo_refuse_s_il_n_est_pas_une_image_acceptee(): void
    {
        $this->actingAs($this->hery())->post('/parametres/logo', ['logo' => UploadedFile::fake()->create('logo.svg', 10, 'image/svg+xml')])->assertSessionHasErrors('logo');
        $this->actingAs($this->hery())->post('/parametres/logo', ['logo' => UploadedFile::fake()->image('petit.png', 20, 20)])->assertSessionHasErrors('logo');
        $this->actingAs($this->hery())->post('/parametres/logo', ['logo' => UploadedFile::fake()->image('lourd.png', 500, 500)->size(3000)])->assertSessionHasErrors('logo');
        $this->assertNull($this->fanilo()->chemin_logo);
    }

    public function test_agences_creer_renommer_supprimer(): void
    {
        $hery = $this->hery();

        $this->actingAs($hery)->post('/parametres/agences', ['nom' => 'Toamasina', 'region' => 'Atsinanana'])->assertSessionHas('succes');
        $agence = Agence::where('organisation_id', $this->fanilo()->id)->where('nom', 'Toamasina')->firstOrFail();

        $this->actingAs($hery)->post('/parametres/agences', ['nom' => 'Toamasina'])->assertSessionHasErrors('nom');

        $this->actingAs($hery)->patch("/parametres/agences/{$agence->id}", ['nom' => 'Toamasina Centre', 'region' => 'Atsinanana'])->assertSessionHas('succes');
        $this->assertSame('Toamasina Centre', $agence->refresh()->nom);

        $this->actingAs($hery)->delete("/parametres/agences/{$agence->id}")->assertSessionHas('succes');
        $this->assertModelMissing($agence);
        $this->assertTrue(JournalAudit::where('action', 'agence_supprimee')->exists());
    }

    public function test_une_agence_avec_des_utilisateurs_ne_se_supprime_pas(): void
    {
        $agence = $this->hery()->agence ?? Agence::where('organisation_id', $this->fanilo()->id)->whereHas('utilisateurs')->firstOrFail();

        $this->actingAs($this->hery())->delete("/parametres/agences/{$agence->id}")->assertSessionHas('erreur');
        $this->assertModelExists($agence);
    }

    public function test_on_ne_touche_pas_aux_agences_d_une_autre_organisation(): void
    {
        $autre = Organisation::create(['code' => 'imf-autre', 'nom' => 'IMF Autre', 'type' => 'imf', 'statut' => 'actif']);
        $agence = $autre->agences()->create(['nom' => 'Siège']);

        $this->actingAs($this->hery())->patch("/parametres/agences/{$agence->id}", ['nom' => 'Piraté'])->assertNotFound();
        $this->actingAs($this->hery())->delete("/parametres/agences/{$agence->id}")->assertNotFound();
        $this->assertSame('Siège', $agence->refresh()->nom);
    }
    public function test_fichier_refuse_par_php_message_compréhensible(): void
    {
        // Ce que reçoit Laravel quand le fichier dépasse upload_max_filesize : un envoi en erreur
        $chemin = tempnam(sys_get_temp_dir(), 'logo');
        $refuse = new UploadedFile($chemin, 'photo.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE, true);

        $this->actingAs($this->hery())->post('/parametres/logo', ['logo' => $refuse])
            ->assertSessionHasErrors(['logo' => 'Le logo n’a pas pu être envoyé : il dépasse probablement la taille autorisée (1 Mo). Réduisez l’image ou exportez-la en PNG ou WebP.']);
    }

    public function test_aucun_message_de_validation_n_affiche_sa_cle(): void
    {
        $this->assertSame('fr', app()->getLocale());

        foreach (array_keys(require lang_path('fr/validation.php')) as $regle) {
            if (in_array($regle, ['attributes', 'custom'], true)) {
                continue;
            }
            $this->assertNotSame("validation.{$regle}", __("validation.{$regle}"), "Règle « {$regle} » non traduite");
        }

        foreach (['uploaded', 'required', 'max.file', 'mimes', 'unique', 'email', 'dimensions'] as $cle) {
            $this->assertNotSame("validation.{$cle}", __("validation.{$cle}"));
        }
    }

    public function test_limite_d_envoi_jamais_superieure_a_celle_du_serveur(): void
    {
        $this->assertSame(2048, \App\Support\LimiteEnvoi::enKo('2M'));
        $this->assertSame(512, \App\Support\LimiteEnvoi::enKo('512K'));
        $this->assertSame(0, \App\Support\LimiteEnvoi::enKo('0'));

        $serveur = min(\App\Support\LimiteEnvoi::enKo(ini_get('upload_max_filesize')), \App\Support\LimiteEnvoi::enKo(ini_get('post_max_size')));
        $this->assertLessThanOrEqual($serveur ?: PHP_INT_MAX, \App\Actions\Support\GererTickets::tailleMaxKo());
        $this->assertSame('1 Mo', \App\Support\Taille::lisible(1024));
        $this->assertSame('1,5 Mo', \App\Support\Taille::lisible(1536));
        $this->assertSame('512 Ko', \App\Support\Taille::lisible(512));
    }
}
