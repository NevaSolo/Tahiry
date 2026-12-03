<?php

namespace Tests\Feature;

use App\Models\Dossier;
use App\Models\Lettre;
use App\Models\Piece;
use App\Models\Promesse;
use App\Services\Contexte;
use App\Services\Parametres;
use App\Services\ServiceLettres;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Lot 4 : paramètres de l'organisation, action proposée selon le retard, purge des pièces jointes. */
class ParametresTest extends TestCase
{
    private const REGLES = [
        'tolerance_promesses' => '3', 'file_sans_action_jours' => '7', 'echeances_rappel_jours' => '3',
        'echeancier_penalite_defaut' => '2', 'echeancier_jours_grace' => '0',
        'tranches' => ['30', '60', '90', '180'],
        'escalade' => ['appel' => '1', 'relance_1' => '15', 'relance_2' => '30', 'mise_en_demeure' => '60', 'signalement' => '90'],
    ];

    private function enregistrerRegles(array $surcharge, string $role = 'administrateur')
    {
        return $this->connecte($role)->put('/parametres/regles', array_replace_recursive(self::REGLES, $surcharge));
    }

    public function test_reserve_a_l_administrateur(): void
    {
        $this->connecte()->get('/parametres')->assertOk()->assertSee('Règles du recouvrement')->assertSee('Tranches de retard');
        $this->connecte()->get('/')->assertSee('href="'.route('parametres').'"', false);

        $this->connecte('superviseur')->get('/parametres')->assertForbidden();
        $this->connecte('superviseur')->get('/')->assertDontSee('href="'.route('parametres').'"', false);
        $this->enregistrerRegles(['tolerance_promesses' => '10'], 'superviseur')->assertForbidden();
        $this->connecte('agent')->put('/parametres/lettres/relance_1', ['objet' => 'x', 'paragraphes' => 'y', 'formule' => 'z'])->assertForbidden();
    }

    public function test_regles_enregistrees_et_appliquees(): void
    {
        $dossier = $this->dossier(); // 45 jours de retard

        $this->enregistrerRegles(['tolerance_promesses' => '5', 'echeancier_penalite_defaut' => '2,5', 'tranches' => ['10', '20', '40', '100']])
            ->assertRedirect('/parametres')->assertSessionHas('succes');

        $p = app(Parametres::class);
        $this->assertSame(5, $p->entier('imf-fanilo', 'tolerance_promesses'));
        $this->assertSame(2.5, $p->decimal('imf-fanilo', 'echeancier_penalite_defaut'));
        $this->assertSame(['41 à 100 j', '#B91C1C'], Dossier::libelleTranche(45, 'imf-fanilo'));
        $this->assertSame(['31 à 60 j', '#F59E0B'], Dossier::libelleTranche(45, 'autre-imf'), 'Une autre organisation garde les valeurs par défaut');

        // Valeur remise à la valeur par défaut : la ligne disparaît
        $this->assertDatabaseHas('parametres', ['organisation' => 'imf-fanilo', 'cle' => 'tolerance_promesses', 'modifie_par_nom' => 'Hery Rakoto']);
        $this->assertDatabaseMissing('parametres', ['cle' => 'file_sans_action_jours']);

        // Liste des impayés : filtre et pastilles avec les nouvelles tranches
        $this->connecte()->get('/impayes')->assertOk()->assertSee('41 à 100 j')->assertDontSee('31 à 60 j');
        $this->connecte()->get('/impayes?tranche=41-100')->assertOk()->assertSee($dossier->debiteur->nom);

        // Promesse : tolérance de 5 jours
        $promesse = Promesse::create(['dossier_id' => $dossier->id, 'montant' => 100000, 'echeance' => '2026-12-10', 'statut' => Promesse::EN_COURS,
            'auteur_identifiant' => 'sub-hery', 'auteur_nom' => 'Hery Rakoto']);
        $this->assertSame('2026-12-15', $promesse->limite()->toDateString());
    }

    public function test_regles_invalides_refusees(): void
    {
        $this->enregistrerRegles(['tranches' => ['30', '20', '90', '180']])->assertSessionHasErrors('tranches');
        $this->enregistrerRegles(['escalade' => ['relance_2' => '10']])->assertSessionHasErrors('escalade');
        $this->enregistrerRegles(['tolerance_promesses' => '45'])->assertSessionHasErrors('tolerance_promesses');
        $this->enregistrerRegles(['echeancier_penalite_defaut' => 'beaucoup'])->assertSessionHasErrors('echeancier_penalite_defaut');
        $this->assertSame(0, \DB::table('parametres')->count());
    }

    public function test_action_proposee_selon_l_escalade(): void
    {
        $dossier = $this->dossier(['agent_identifiant' => 'sub-rado', 'agent_nom' => 'Rado']); // 45 jours

        $this->connecte('agent', 'Siège', 'sub-rado')->get("/dossiers/{$dossier->id}")->assertOk()
            ->assertSee('Action proposée · 45 j de retard')->assertSee('Lettre de 2e relance et visite au client')
            ->assertSee('Imprimer : 2e relance')->assertSee('Ensuite, à 60 j : mise en demeure.');
        $this->connecte('agent', 'Siège', 'sub-rado')->get('/file')->assertSee('Proposé : lettre de 2e relance et visite au client');

        // Seuil de la 2e relance repoussé à 50 jours : la 1re relance est proposée
        $this->enregistrerRegles(['escalade' => ['relance_2' => '50', 'mise_en_demeure' => '70', 'signalement' => '100']]);
        $this->connecte('agent', 'Siège', 'sub-rado')->get("/dossiers/{$dossier->id}")->assertSee('Imprimer la lettre de 1re relance');

        // Lettre imprimée : l'étape est marquée faite et disparaît de la file
        $this->connecte('agent', 'Siège', 'sub-rado')->post("/dossiers/{$dossier->id}/lettres", ['modele' => 'relance_1'])->assertOk();
        $this->connecte('agent', 'Siège', 'sub-rado')->get("/dossiers/{$dossier->id}")->assertSee('Lettre déjà imprimée le');
        $this->connecte('agent', 'Siège', 'sub-rado')->get('/file')->assertDontSee('Proposé :');

        // Mise en demeure proposée à un agent : à demander au superviseur
        $ancien = $this->dossier(['agent_identifiant' => 'sub-rado', 'agent_nom' => 'Rado', 'date_premier_impaye' => now()->subDays(80)->toDateString()]);
        $this->connecte('agent', 'Siège', 'sub-rado')->get("/dossiers/{$ancien->id}")->assertSee('Mise en demeure')->assertSee('Lettre à demander à votre superviseur.');

        // Dossier régularisé : aucune action proposée
        $dossier->update(['statut' => Dossier::REGULARISE, 'regularise_le' => now()]);
        $this->connecte('agent', 'Siège', 'sub-rado')->get("/dossiers/{$dossier->id}")->assertDontSee('Action proposée');
    }

    public function test_modele_de_lettre_personnalise(): void
    {
        $dossier = $this->dossier();
        $this->connecte()->put('/parametres/lettres/relance_1', [
            'objet' => 'Votre échéance du prêt :pret',
            'paragraphes' => "Bonjour :client,\nvotre prêt présente un impayé de :montant.\n\nMerci de passer à l'agence :agence.",
            'formule' => 'Cordialement.',
        ])->assertRedirect(route('parametres', ['onglet' => 'lettres', 'lettre' => 'relance_1']));

        $contexte = new Contexte('imf-fanilo', 'IMF Fanilo', 'sub-hery', 'Hery Rakoto', null, 'administrateur', 'Siège', []);
        $page = app(ServiceLettres::class)->page($dossier->load('debiteur'), new Lettre(['reference' => 'LR-X']), 'relance_1', $contexte);
        $this->assertSame('Votre échéance du prêt '.$dossier->numero_pret, $page['objet']);
        $this->assertSame(['Bonjour '.$dossier->debiteur->nom.', votre prêt présente un impayé de 500 000 Ar.', 'Merci de passer à l\'agence Siège.'],
            array_map(fn ($p) => str_replace(["\u{202F}", "\u{00A0}"], ' ', $p), $page['paragraphes']));

        $this->connecte()->get('/parametres?onglet=lettres&lettre=relance_1')->assertSee('modifié')->assertSee('Rétablir le texte proposé par Tahiry');
        $this->connecte()->get('/parametres/lettres/relance_1/apercu')->assertOk()->assertHeader('content-type', 'application/pdf');

        // Champ inconnu refusé ; texte de Tahiry rétabli
        $this->connecte()->put('/parametres/lettres/relance_1', ['objet' => 'Prêt :numero', 'paragraphes' => 'Texte', 'formule' => 'Salutations.'])
            ->assertSessionHasErrors('paragraphes');
        $this->connecte()->post('/parametres/lettres/relance_1/reinitialiser')->assertSessionHas('succes');
        $this->assertSame(ServiceLettres::MODELES['relance_1']['objet'], app(Parametres::class)->modeleLettre('imf-fanilo', 'relance_1')['objet']);
        $this->assertSame(0, \DB::table('parametres')->count());
    }

    public function test_purge_des_pieces_90_jours_apres_la_regularisation(): void
    {
        Storage::fake('local');
        $piece = function (Dossier $d, ?int $dossierId, string $type) {
            Storage::disk('local')->put("pieces/{$type}-{$d->id}.jpg", 'x');

            return Piece::create(['organisation' => 'imf-fanilo', 'debiteur_id' => $d->debiteur_id, 'dossier_id' => $dossierId, 'type' => $type,
                'nom' => 'photo.jpg', 'mime' => 'image/jpeg', 'taille' => 1, 'chemin' => "pieces/{$type}-{$d->id}.jpg",
                'auteur_identifiant' => 'sub-hery', 'auteur_nom' => 'Hery Rakoto']);
        };

        $ancien = $this->dossier(['statut' => Dossier::REGULARISE, 'regularise_le' => now()->subDays(91)]);
        $recent = $this->dossier(['statut' => Dossier::REGULARISE, 'regularise_le' => now()->subDays(89)]);
        $enCours = $this->dossier();
        // Client dont un autre prêt est encore en cours : sa photo d'identité reste
        $autre = Dossier::create(array_merge($enCours->only(['organisation', 'debiteur_id', 'agence', 'origine']), [
            'numero_pret' => 'PR-AUTRE', 'montant_impaye' => 0, 'statut' => Dossier::REGULARISE, 'regularise_le' => now()->subDays(200)]));

        $pAncien = $piece($ancien, $ancien->id, 'visite');
        $photoAncien = $piece($ancien, null, 'photo_identite');
        $pRecent = $piece($recent, $recent->id, 'visite');
        $pAutre = $piece($autre, $autre->id, 'recu');
        $photoEnCours = $piece($enCours, null, 'photo_identite');

        $this->artisan('recouvrement:purger-pieces')->expectsOutputToContain('3 pièce(s) effacée(s)')->assertSuccessful();

        $this->assertTrue($pAncien->refresh()->estSupprimee());
        $this->assertStringContainsString('90 jours', $pAncien->motif_suppression);
        Storage::disk('local')->assertMissing("pieces/visite-{$ancien->id}.jpg");
        $this->assertTrue($photoAncien->refresh()->estSupprimee(), 'Photo du client sans aucun prêt récent');
        $this->assertTrue($pAutre->refresh()->estSupprimee(), 'Pièce du prêt régularisé il y a 200 jours');
        $this->assertFalse($pRecent->refresh()->estSupprimee());
        $this->assertFalse($photoEnCours->refresh()->estSupprimee(), 'Le client a encore un prêt en cours');

        // Deuxième passage : rien de plus
        $this->artisan('recouvrement:purger-pieces')->expectsOutputToContain('0 pièce(s) effacée(s)');
    }

    public function test_echeancier_imprimable_en_francais_et_en_malagasy(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-03 10:00:00'));
        $this->connecte()->post('/prets', [
            'nom' => 'Rasoanirina Lalao', 'telephone' => '034 12 345 67', 'agence' => 'Siège',
            'montant_prete' => '1 200 000', 'date_deblocage' => '2026-09-01', 'date_premiere_echeance' => '2026-10-01',
            'duree_mois' => 12, 'taux_annuel' => '24', 'methode_interets' => 'lineaire', 'taux_penalite' => '3',
        ])->assertRedirect();
        $pret = Dossier::where('avec_echeancier', true)->firstOrFail();

        $this->connecte()->get("/dossiers/{$pret->id}?onglet=echeancier")->assertSee('Imprimer pour le client')->assertSee('En malagasy');
        $fr = $this->connecte()->get("/prets/{$pret->id}/echeancier.pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $fr->getContent());
        $this->assertStringContainsString('echeancier-'.$pret->numero_pret.'.pdf', $fr->headers->get('content-disposition'));
        $mg = $this->connecte()->get("/prets/{$pret->id}/echeancier.pdf?langue=mg")->assertOk();
        $this->assertStringContainsString('fandaharana-', $mg->headers->get('content-disposition'));

        // Contenu (rendu HTML avant conversion)
        $donnees = ['dossier' => $pret->load('debiteur'), 'echeances' => $pret->echeances()->orderBy('numero')->get(), 'organisation' => 'IMF Fanilo',
            'coordonnees' => [], 'logo' => null, 'imprimePar' => 'Hery Rakoto', 'joursGrace' => 0];
        $html = view('prets.echeancier-pdf', $donnees + ['langue' => 'fr'])->render();
        $this->assertStringContainsString('Échéancier de remboursement', $html);
        $this->assertStringContainsString('Rasoanirina Lalao', $html);
        $this->assertStringContainsString('3 échéance(s) en retard', $html);
        $this->assertStringContainsString('« Lu et approuvé », date et signature', $html);
        $html = view('prets.echeancier-pdf', $donnees + ['langue' => 'mg'])->render();
        $this->assertStringContainsString('Fandaharam-pandoavana ny trosa', $html);
        $this->assertStringContainsString('Fandoavana isam-bolana', $html);
        $this->assertStringNotContainsString('Mensualité', $html);

        // Droits : prêt hors portée, dossier sans échéancier
        $this->connecte('agent', 'Siège', 'sub-rado')->get("/prets/{$pret->id}/echeancier.pdf")->assertNotFound();
        $simple = $this->dossier();
        $this->connecte()->get("/prets/{$simple->id}/echeancier.pdf")->assertNotFound();
    }
}
