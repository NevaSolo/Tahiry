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

    public function test_malagasy_masque_par_defaut_en_production(): void
    {
        // Décision du 04/12/2026 : TAHIRY_LANGUES=fr (valeur par défaut) ; les tests gardent fr,mg pour vérifier la fonctionnalité
        config(['tahiry.langues' => ['fr' => 'Français']]);
        $rado = $this->rado();
        $rado->update(['langue' => 'mg']); // choisi avant le masquage

        $this->actingAs($rado)->get('/')
            ->assertSee('<html lang="fr"', false)
            ->assertInertia(fn (Page $page) => $page
                ->where('application.langue', 'fr')
                ->where('application.langues', ['fr' => 'Français'])
                ->where('traductions', []));
        $this->actingAs($rado)->from('/')->patch('/compte/langue', ['langue' => 'mg'])->assertSessionHasErrors('langue');
        $this->assertSame('fr', $rado->fresh()->langueEffective());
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

    public function test_messages_du_serveur_dans_la_langue_choisie(): void
    {
        $rado = $this->rado();
        $rado->update(['langue' => 'mg']);

        // Message flash
        $this->actingAs($rado)->from('/notifications')->post('/notifications/lues')
            ->assertSessionHas('succes', 'Voamarika ho voavaky avokoa ny fampandrenesana rehetra.');

        // Message de validation propre à l'écran, puis règle générique (lang/mg/validation.php, nom du champ traduit)
        $this->actingAs($rado)->from('/support')->post('/support', ['categorie' => 'connexion', 'outil_id' => 'abc', 'sujet' => '', 'description' => 'Un problème de test.'])
            ->assertSessionHasErrors([
                'sujet' => "Fintino amin'ny teny vitsivitsy ny fangatahanao.",
                'outil_id' => 'Tsy maintsy isa feno ny « fitaovana ».',
            ]);

        // Une personne en français garde ses messages en français
        $rado->update(['langue' => 'fr']);
        $this->actingAs($rado->fresh())->from('/notifications')->post('/notifications/lues')
            ->assertSessionHas('succes', 'Toutes les notifications sont marquées comme lues.');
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

        // __('…') côté serveur (messages flash, validation, import, pages d'erreur) : mêmes clés que l'interface
        $sources = new \AppendIterator;
        $sources->append(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path())));
        $sources->append(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'))));
        foreach ($sources as $fichier) {
            if ($fichier->getExtension() !== 'php') {
                continue;
            }
            preg_match_all('/\b__\(\s*(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\$]|\\\\.)*)")/u', file_get_contents($fichier->getPathname()), $m);
            preg_match_all('/\b__\([^()\'"]*\?\s*\'([^\']*)\'\s*:\s*\'([^\']*)\'/u', file_get_contents($fichier->getPathname()), $ternaires);
            foreach ([...$m[1], ...$m[2], ...$ternaires[1], ...$ternaires[2]] as $texte) {
                if ($texte !== '') {
                    $textes[stripslashes($texte)] = str_replace(base_path().DIRECTORY_SEPARATOR, '', $fichier->getPathname());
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

        // Libellés de rôles et de statuts (lib/roles.js), niveaux d'annonce, résultats d'import : passent par t(variable)
        $libelles = [];
        $roles = file_get_contents(resource_path('js/lib/roles.js'));
        preg_match_all('/export const (?:LIBELLES|DESCRIPTIONS)_[A-Z_]+ = \{(.*?)\};/s', $roles, $blocs);
        foreach ($blocs[1] as $bloc) {
            preg_match_all("/:\s*'([^']+)'/u", $bloc, $m);
            array_push($libelles, ...$m[1]);
        }

        $annonces = file_get_contents(resource_path('js/Components/BandeauAnnonces.jsx'));
        preg_match_all("/libelle: '([^']+)'/u", $annonces, $niveaux);
        array_push($libelles, ...$niveaux[1]);

        $import = file_get_contents(resource_path('js/Pages/Utilisateurs/Import.jsx'));
        preg_match('/const RESULTATS = \{(.*?)\};/s', $import, $bloc);
        preg_match_all("/\['([^']+)', '[a-z]+'\]/u", $bloc[1].file_get_contents(resource_path('js/Pages/Utilisateurs/Import.jsx')), $resultats);
        array_push($libelles, ...$resultats[1]);

        // États d'abonnement, de demande, de facture et de support : paires ['Libellé', 'type'] ; types de demande ; moyens de paiement
        foreach (['Pages/Abonnements/Index.jsx', 'Components/TableauFactures.jsx', 'Components/support/Fil.jsx'] as $fichier) {
            preg_match_all("/\['([^']+)', '[a-z]+'\]/u", file_get_contents(resource_path("js/{$fichier}")), $paires);
            array_push($libelles, ...$paires[1]);
        }
        $modale = file_get_contents(resource_path('js/Components/ModaleDemandeAbonnement.jsx'));
        preg_match_all("/(?:libelle|aide): '([^']+)'/u", $modale, $types);
        array_push($libelles, ...$types[1]);
        preg_match('/const MOYENS_PAIEMENT = \{(.*?)\};/s', file_get_contents(resource_path('js/Components/TableauFactures.jsx')), $moyens);
        preg_match_all("/:\s*'([^']+)'/u", $moyens[1], $m);
        array_push($libelles, ...$m[1]);
        // Libellés de l'équipe (Fil.jsx) et catégories de support envoyées par le serveur
        array_push($libelles, 'À traiter', 'Attente client', config('tahiry.support.horaires'), ...array_values(\App\Models\TicketSupport::CATEGORIES), ...array_values(\App\Models\ArticleAide::CATEGORIES));

        // Messages des demandes d'évolution d'abonnement (une phrase par type, passée à __() par variable)
        $messages = (new \ReflectionClassConstant(\App\Http\Controllers\DemandeAbonnementController::class, 'MESSAGES'))->getValue();
        array_push($libelles, ...array_merge(...array_values($messages)));

        $this->assertGreaterThan(50, count($libelles));

        foreach ($libelles as $libelle) {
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
