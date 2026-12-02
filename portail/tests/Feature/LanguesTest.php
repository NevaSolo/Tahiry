<?php

namespace Tests\Feature;

use App\Jobs\SynchroniserUtilisateurKeycloak;
use App\Models\Utilisateur;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

/** Langues de l'interface (F-80) : français (langue source) et malgache. */
class LanguesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Queue::fake();
        $this->seed([CatalogueSeeder::class, DemoSeeder::class]);
    }

    private function rado(): Utilisateur
    {
        return Utilisateur::where('email', 'rado@exemple.mg')->firstOrFail();
    }

    /** @return array<string, string> */
    private function dictionnaire(): array
    {
        return json_decode(file_get_contents(lang_path('mg.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_francais_par_defaut_sans_dictionnaire(): void
    {
        $this->actingAs($this->rado())->get('/')
            ->assertOk()
            ->assertSee('<html lang="fr"', false)
            ->assertInertia(fn (Page $page) => $page
                ->where('application.langue', 'fr')
                ->where('application.langues', ['fr' => 'Français', 'mg' => 'Malagasy'])
                ->where('traductions', []));
    }

    public function test_choisir_le_malagasy(): void
    {
        $rado = $this->rado();

        $this->actingAs($rado)->from('/')->patch('/compte/langue', ['langue' => 'mg'])->assertRedirect('/');

        $this->assertSame('mg', $rado->fresh()->langue);
        Queue::assertPushed(SynchroniserUtilisateurKeycloak::class, fn ($tache) => $tache->utilisateurId === $rado->id);

        $this->actingAs($rado->fresh())->get('/')
            ->assertOk()
            ->assertSee('<html lang="mg"', false)
            ->assertInertia(fn (Page $page) => $page
                ->where('application.langue', 'mg')
                ->where('traductions.Accueil', 'Fandraisana')
                ->where('traductions.Se déconnecter', 'Hivoaka'));

        // Retour au français
        $this->actingAs($rado->fresh())->patch('/compte/langue', ['langue' => 'fr']);
        $this->assertSame('fr', $rado->fresh()->langue);
    }

    public function test_langue_inconnue_refusee(): void
    {
        $rado = $this->rado();

        $this->actingAs($rado)->from('/')->patch('/compte/langue', ['langue' => 'xx'])->assertSessionHasErrors('langue');

        $this->assertSame('fr', $rado->fresh()->langue);
        Queue::assertNothingPushed();
    }

    public function test_choix_de_langue_reserve_aux_personnes_connectees(): void
    {
        $this->patch('/compte/langue', ['langue' => 'mg'])->assertRedirect();
        $this->assertSame('fr', $this->rado()->fresh()->langue);
    }

    public function test_chaque_texte_passe_a_t_a_sa_traduction(): void
    {
        $dictionnaire = $this->dictionnaire();
        $textes = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('js'))) as $fichier) {
            // traduction.js définit t() : ses exemples en commentaire ne sont pas des textes de l'interface
            if (! in_array($fichier->getExtension(), ['js', 'jsx'], true) || $fichier->getFilename() === 'traduction.js') {
                continue;
            }
            $source = file_get_contents($fichier->getPathname());
            $nom = str_replace(resource_path('js').DIRECTORY_SEPARATOR, '', $fichier->getPathname());

            // t('…') et t("…")
            preg_match_all('/\bt\(\s*(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)")/u', $source, $m);
            // t(condition ? '…' : '…')
            preg_match_all('/\bt\([^()\'"]*\?\s*\'([^\']*)\'\s*:\s*\'([^\']*)\'/u', $source, $ternaires);

            foreach ([...$m[1], ...$m[2], ...$ternaires[1], ...$ternaires[2]] as $texte) {
                if ($texte !== '') {
                    $textes[stripslashes($texte)] = $nom;
                }
            }
        }

        $this->assertNotEmpty($textes);
        $manquants = array_diff_key($textes, $dictionnaire);
        $this->assertSame([], $manquants, 'Textes sans traduction malgache dans lang/mg.json : '.implode(' | ', array_map(fn ($t, $f) => "« {$t} » ({$f})", array_keys($manquants), $manquants)));
    }

    public function test_les_libelles_traduits_par_variable_ont_leur_traduction(): void
    {
        $dictionnaire = $this->dictionnaire();

        // Rôles d'outils (libelleRoleOutil) et niveaux d'annonce (BandeauAnnonces) passent par t(variable)
        $roles = file_get_contents(resource_path('js/lib/roles.js'));
        preg_match('/LIBELLES_ROLES_OUTILS = \{(.*?)\};/s', $roles, $bloc);
        preg_match_all("/:\s*'([^']+)'/u", $bloc[1], $libelles);

        $annonces = file_get_contents(resource_path('js/Components/BandeauAnnonces.jsx'));
        preg_match_all("/libelle: '([^']+)'/u", $annonces, $niveaux);

        foreach ([...$libelles[1], ...$niveaux[1]] as $libelle) {
            $this->assertArrayHasKey($libelle, $dictionnaire, "Libellé sans traduction : « {$libelle} »");
        }
    }

    public function test_les_parametres_sont_conserves_dans_les_traductions(): void
    {
        foreach ($this->dictionnaire() as $source => $traduction) {
            preg_match_all('/:([a-zA-Z]+)/', $source, $attendus);
            preg_match_all('/:([a-zA-Z]+)/', $traduction, $presents);
            sort($attendus[1]);
            sort($presents[1]);

            $this->assertSame($attendus[1], $presents[1], "Paramètres différents entre « {$source} » et « {$traduction} »");
            $this->assertNotSame('', trim($traduction), "Traduction vide pour « {$source} »");
        }
    }
}
