<?php

namespace Tests\Feature;

use App\Models\JournalAudit;
use App\Models\Organisation;
use App\Models\Utilisateur;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Import CSV des utilisateurs (F-25). */
class ImportUtilisateursTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = 'http://localhost:8180/admin/realms/tahiry';

    /** Adresse pour laquelle Keycloak répond « compte déjà existant » (échec en cours d'import). */
    private ?string $emailDejaDansKeycloak = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed([CatalogueSeeder::class, DemoSeeder::class]);
        Queue::fake();

        Http::fake(function (Request $r) {
            $url = $r->url();
            if (str_contains($url, '/protocol/openid-connect/token')) {
                return Http::response(['access_token' => 'jeton', 'expires_in' => 300]);
            }
            if ($r->method() === 'POST' && $url === self::ADMIN.'/users') {
                return $r['email'] === $this->emailDejaDansKeycloak
                    ? Http::response(['errorMessage' => 'User exists with same email'], 409)
                    : Http::response(null, 201, ['Location' => self::ADMIN.'/users/'.Str::uuid()]);
            }
            if (str_contains($url, '/execute-actions-email') || str_contains($url, '/users/')) {
                return Http::response(null, 204);
            }

            return Http::response(null, 404);
        });
    }

    private function hery(): Utilisateur
    {
        return Utilisateur::where('email', 'hery@exemple.mg')->firstOrFail();
    }

    private function fichier(string $contenu, string $nom = 'equipe.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nom, $contenu);
    }

    /** Envoie le fichier et renvoie les lignes de l'aperçu. */
    private function analyser(string $contenu): array
    {
        $reponse = $this->actingAs($this->hery())->post('/utilisateurs/import', ['fichier' => $this->fichier($contenu)]);
        $reponse->assertSessionHasNoErrors()->assertRedirect();
        $page = $this->actingAs($this->hery())->get($reponse->headers->get('Location'));

        // En cas d'adresse en double, la première occurrence est gardée
        return ['jeton' => basename($reponse->headers->get('Location')), 'lignes' => collect($page->viewData('page')['props']['analyse']['lignes'])->reverse()->keyBy('email'), 'tout' => collect($page->viewData('page')['props']['analyse']['lignes'])];
    }

    public function test_reserve_aux_administrateurs(): void
    {
        $rado = Utilisateur::where('email', 'rado@exemple.mg')->firstOrFail();

        $this->actingAs($rado)->get('/utilisateurs/import')->assertForbidden();
        $this->actingAs($rado)->post('/utilisateurs/import', ['fichier' => $this->fichier("prenom;nom;email\nA;B;a@b.mg")])->assertForbidden();
        $this->actingAs($this->hery())->get('/utilisateurs/import')->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('Utilisateurs/Import')->where('analyse', null)
                ->where('placesRestantes', 25 - Utilisateur::where('organisation_id', $this->hery()->organisation_id)->whereIn('statut', ['actif', 'invite'])->count()));
    }

    public function test_modele_pret_pour_excel(): void
    {
        $contenu = $this->actingAs($this->hery())->get('/utilisateurs/import/modele')->assertOk()->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $contenu);
        $this->assertStringContainsString('prenom;nom;email;telephone;agence;role;outils', $contenu);
        $this->assertStringContainsString('Agence Antsirabe', $contenu);
        $this->assertStringContainsString('recouvrement:', $contenu);
    }

    public function test_apercu_detecte_chaque_erreur_sans_rien_creer(): void
    {
        $avant = Utilisateur::count();
        $csv = implode("\n", [
            'Prénom;Nom;E-mail;Téléphone;Agence;Rôle;Outils',
            'Tiana;Rabe;Tiana.Rabe@Exemple.mg;+261 34 00 000 10;agence antsirabe;Utilisateur;recouvrement:Agent',
            'Mialy;Rasoa;mialy@exemple.mg;;Siège;Facturation;',
            'Doublon;Fichier;tiana.rabe@exemple.mg;;;;',
            'Deja;Pris;rado@exemple.mg;;;;',
            'Sans;Email;;;;;',
            'Mauvais;Format;pas-un-email;;;;',
            'Agence;Inconnue;agence@exemple.mg;;Toliara;;',
            'Role;Inconnu;role@exemple.mg;;;directeur;',
            'Outil;NonSouscrit;outil@exemple.mg;;;;kyc:agent',
            'Role;Outil;roleoutil@exemple.mg;;;;recouvrement:pdg',
        ]);

        $analyse = $this->analyser($csv);
        $l = $analyse['lignes'];
        $tout = $analyse['tout'];

        $this->assertSame([], $l['tiana.rabe@exemple.mg']['erreurs']);
        $this->assertSame('Agence Antsirabe', $l['tiana.rabe@exemple.mg']['agence']);
        $this->assertSame(['recouvrement' => 'agent'], $l['tiana.rabe@exemple.mg']['acces']);
        $this->assertSame('facturation', $l['mialy@exemple.mg']['role_portail']);
        $this->assertStringContainsString('déjà ligne 2', $tout->first(fn ($x) => $x['prenom'] === 'Doublon')['erreurs'][0]);
        $this->assertStringContainsString('déjà utilisée', $l['rado@exemple.mg']['erreurs'][0]);
        $this->assertStringContainsString('manquante', $tout->first(fn ($x) => $x['prenom'] === 'Sans')['erreurs'][0]);
        $this->assertStringContainsString('invalide', $l['pas-un-email']['erreurs'][0]);
        $this->assertStringContainsString('Agence inconnue : « Toliara »', $l['agence@exemple.mg']['erreurs'][0]);
        $this->assertStringContainsString('Rôle inconnu', $l['role@exemple.mg']['erreurs'][0]);
        $this->assertStringContainsString('non inclus dans votre abonnement', $l['outil@exemple.mg']['erreurs'][0]);
        $this->assertStringContainsString('inconnu dans Recouvrement', $l['roleoutil@exemple.mg']['erreurs'][0]);

        $this->assertSame($avant, Utilisateur::count(), 'L’aperçu ne crée rien');
        Http::assertNotSent(fn (Request $r) => $r->method() === 'POST' && $r->url() === self::ADMIN.'/users');
    }

    public function test_fichier_excel_windows_et_virgules(): void
    {
        // Fichier enregistré par Excel en « CSV (séparateur : virgule) », encodage Windows-1252
        $csv = mb_convert_encoding("prenom,nom,email\nHérilala,Andrianaivo,herilala@exemple.mg\n", 'Windows-1252', 'UTF-8');

        $l = $this->analyser($csv)['lignes'];
        $this->assertSame('Hérilala', $l['herilala@exemple.mg']['prenom']);
        $this->assertSame([], $l['herilala@exemple.mg']['erreurs']);
    }

    public function test_fichier_inutilisable(): void
    {
        $this->actingAs($this->hery())->post('/utilisateurs/import', ['fichier' => $this->fichier("nom;telephone\nRabe;034")])
            ->assertSessionHasErrors(['fichier' => 'Colonne(s) obligatoire(s) absente(s) : prenom, email. Partez du modèle à télécharger (première ligne : prenom;nom;email;telephone;agence;role;outils).']);

        $trop = "prenom;nom;email\n".implode("\n", array_map(fn ($i) => "P{$i};N{$i};p{$i}@exemple.mg", range(1, 101)));
        $this->actingAs($this->hery())->post('/utilisateurs/import', ['fichier' => $this->fichier($trop)])->assertSessionHasErrors('fichier');

        $this->actingAs($this->hery())->post('/utilisateurs/import', ['fichier' => UploadedFile::fake()->create('photo.png', 10, 'image/png')])->assertSessionHasErrors('fichier');
    }

    public function test_limite_de_l_abonnement(): void
    {
        $fanilo = Organisation::where('code', 'imf-fanilo')->firstOrFail();
        $fanilo->abonnementEnVigueur->update(['max_utilisateurs' => Utilisateur::where('organisation_id', $fanilo->id)->whereIn('statut', ['actif', 'invite'])->count() + 2]);

        $l = $this->analyser("prenom;nom;email\nA;Un;a1@exemple.mg\nB;Deux;b2@exemple.mg\nC;Trois;c3@exemple.mg")['lignes'];

        $this->assertSame([], $l['a1@exemple.mg']['erreurs']);
        $this->assertSame([], $l['b2@exemple.mg']['erreurs']);
        $this->assertStringContainsString('Limite de l’abonnement atteinte (2 place(s) restante(s))', $l['c3@exemple.mg']['erreurs'][0]);
    }

    public function test_import_invite_les_lignes_valides_et_produit_un_rapport(): void
    {
        $this->emailDejaDansKeycloak = 'fantome@exemple.mg';
        $analyse = $this->analyser(implode("\n", [
            'prenom;nom;email;agence;role;outils',
            'Tiana;Rabe;tiana@exemple.mg;Siège;administrateur;recouvrement:superviseur',
            'Mialy;Rasoa;mialy@exemple.mg;;;',
            'Fantome;Keycloak;fantome@exemple.mg;;;',
            'Erreur;Ligne;pas-un-email;;;',
        ]));

        $this->actingAs($this->hery())->post("/utilisateurs/import/{$analyse['jeton']}")
            ->assertRedirect("/utilisateurs/import/{$analyse['jeton']}")
            ->assertSessionHas('succes', fn ($m) => str_starts_with($m, '2 invitation(s) envoyée(s)'));

        $tiana = Utilisateur::where('email', 'tiana@exemple.mg')->firstOrFail();
        $this->assertSame('invite', $tiana->statut);
        $this->assertSame('admin_organisation', $tiana->role_portail);
        $this->assertSame('Siège', $tiana->agence->nom);
        $this->assertSame('superviseur', $tiana->outils->firstWhere('code', 'recouvrement')->pivot->role);
        $this->assertTrue(Utilisateur::where('email', 'mialy@exemple.mg')->exists());
        $this->assertFalse(Utilisateur::where('email', 'fantome@exemple.mg')->exists());

        $page = collect($this->actingAs($this->hery())->get("/utilisateurs/import/{$analyse['jeton']}")->viewData('page')['props']['analyse']['lignes'])->keyBy('email');
        $this->assertSame('invite', $page['tiana@exemple.mg']['resultat']);
        $this->assertSame('erreur', $page['fantome@exemple.mg']['resultat']);
        $this->assertStringContainsString('compte de connexion existe déjà', $page['fantome@exemple.mg']['detail']);
        $this->assertSame('ignoree', $page['pas-un-email']['resultat']);

        $rapport = $this->actingAs($this->hery())->get("/utilisateurs/import/{$analyse['jeton']}/rapport")->streamedContent();
        $this->assertStringContainsString('tiana@exemple.mg;Invité;', $rapport);
        $this->assertStringContainsString('fantome@exemple.mg;Échec;', $rapport);

        $this->assertTrue(JournalAudit::where('action', 'utilisateurs_importes')->where('apres_json->invites', 2)->exists());

        // Pas de double import
        $this->actingAs($this->hery())->post("/utilisateurs/import/{$analyse['jeton']}")->assertSessionHas('erreur', 'Ce fichier a déjà été importé.');
        $this->assertSame(1, Utilisateur::where('email', 'tiana@exemple.mg')->count());
    }

    public function test_l_apercu_n_appartient_qu_a_qui_l_a_lance(): void
    {
        $analyse = $this->analyser("prenom;nom;email\nA;B;ab@exemple.mg");
        $autreAdmin = Utilisateur::create(['organisation_id' => $this->hery()->organisation_id, 'prenom' => 'Lala', 'nom' => 'Admin', 'email' => 'lala@exemple.mg', 'role_portail' => 'admin_organisation', 'statut' => 'actif']);

        $this->actingAs($autreAdmin)->get("/utilisateurs/import/{$analyse['jeton']}")->assertRedirect('/utilisateurs/import');
        $this->actingAs($autreAdmin)->post("/utilisateurs/import/{$analyse['jeton']}")->assertRedirect('/utilisateurs/import');
        $this->assertFalse(Utilisateur::where('email', 'ab@exemple.mg')->exists());
    }
}
