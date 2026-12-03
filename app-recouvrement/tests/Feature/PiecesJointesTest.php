<?php

namespace Tests\Feature;

use App\Models\ConsultationPiece;
use App\Models\Dossier;
use App\Models\Piece;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Photo d'identité et pièces jointes (cahier des charges, section 3.4). */
class PiecesJointesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function image(int $largeur = 800, int $hauteur = 600, string $nom = 'photo.jpg'): UploadedFile
    {
        $image = imagecreatetruecolor($largeur, $hauteur);
        imagefill($image, 0, 0, imagecolorallocate($image, 30, 120, 200));
        $chemin = tempnam(sys_get_temp_dir(), 'img');
        imagejpeg($image, $chemin, 90);

        return new UploadedFile($chemin, $nom, 'image/jpeg', null, true);
    }

    private function pdf(): UploadedFile
    {
        $chemin = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($chemin, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF");

        return new UploadedFile($chemin, 'contrat signé.pdf', 'application/pdf', null, true);
    }

    public function test_photo_d_identite_reduite_avec_miniature_et_affichee(): void
    {
        $dossier = $this->dossier();

        $this->connecte()->post("/dossiers/{$dossier->id}/pieces", ['type' => 'photo_identite', 'fichier' => $this->image(4000, 3000)])
            ->assertRedirect("/dossiers/{$dossier->id}?onglet=pieces")
            ->assertSessionHas('succes', 'Photo d\'identité ajoutée.');

        $piece = Piece::sole();
        $this->assertSame(['imf-fanilo', $dossier->debiteur_id, 'image/jpeg'], [$piece->organisation, $piece->debiteur_id, $piece->mime]);
        Storage::disk('local')->assertExists([$piece->chemin, $piece->miniature]);
        $this->assertStringStartsWith('pieces/imf-fanilo/', $piece->chemin);
        // Réduite à 1 600 px ; miniature à 320 px
        $this->assertSame([1600, 1200], array_slice(getimagesizefromstring(Storage::disk('local')->get($piece->chemin)), 0, 2));
        $this->assertSame(320, getimagesizefromstring(Storage::disk('local')->get($piece->miniature))[0]);

        $this->connecte()->get("/dossiers/{$dossier->id}")->assertSee(route('pieces.miniature', $piece), false);
        $this->connecte()->get("/pieces/{$piece->id}/miniature")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame(0, ConsultationPiece::count(), 'la miniature n\'est pas une ouverture');
    }

    public function test_ouverture_et_telechargement_journalises(): void
    {
        $dossier = $this->dossier();
        $this->connecte()->post("/dossiers/{$dossier->id}/pieces", ['type' => 'contrat', 'fichier' => $this->pdf()])->assertSessionHasNoErrors();
        $piece = Piece::sole();
        $this->assertNull($piece->miniature);

        $this->connecte()->get("/pieces/{$piece->id}")->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $reponse = $this->connecte('lecture', null, 'sub-lecteur', 'Lecteur')->get("/pieces/{$piece->id}/telecharger")->assertOk();
        $this->assertStringContainsString('attachment', $reponse->headers->get('Content-Disposition'));

        $this->assertSame([['sub-hery', 'ouverture'], ['sub-lecteur', 'telechargement']],
            ConsultationPiece::orderBy('id')->get()->map(fn ($c) => [$c->identifiant, $c->action])->all());

        $this->connecte()->get("/dossiers/{$dossier->id}?onglet=pieces")->assertSee('Contrat de prêt')->assertSee('Pièces jointes (1)');
    }

    public function test_formats_et_tailles_refuses(): void
    {
        $dossier = $this->dossier();
        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        // Page HTML déguisée en .jpg : le contenu est examiné, pas l'extension
        $chemin = tempnam(sys_get_temp_dir(), 'htm');
        file_put_contents($chemin, '<!DOCTYPE html><html><body><script>alert(1)</script></body></html>');
        $html = new UploadedFile($chemin, 'page.jpg', 'image/jpeg', null, true);

        $this->connecte()->post("/dossiers/{$dossier->id}/pieces", ['type' => 'autre', 'fichier' => $svg])
            ->assertSessionHasErrors(['fichier' => 'Format non accepté : photo (JPEG, PNG, WebP) ou PDF.']);
        $this->connecte()->post("/dossiers/{$dossier->id}/pieces", ['type' => 'autre', 'fichier' => $html])->assertSessionHasErrors('fichier');
        $this->connecte()->post("/dossiers/{$dossier->id}/pieces", ['type' => 'autre', 'fichier' => UploadedFile::fake()->create('gros.pdf', 6000, 'application/pdf')])
            ->assertSessionHasErrors(['fichier' => 'Le fichier dépasse 5 Mo.']);
        $this->connecte()->post("/dossiers/{$dossier->id}/pieces", ['type' => 'photo_identite', 'fichier' => $this->pdf()])
            ->assertSessionHasErrors(['fichier' => 'La photo d\'identité doit être une image.']);
        $this->connecte()->post("/dossiers/{$dossier->id}/pieces", ['type' => 'inconnu', 'fichier' => $this->pdf()])->assertSessionHasErrors('type');

        $this->assertSame(0, Piece::count());
    }

    /** PNG minimal dont l'en-tête annonce les dimensions voulues (aucun pixel : rien à décoder). */
    private function pngAnnonce(int $largeur, int $hauteur): UploadedFile
    {
        $bloc = fn (string $type, string $donnees) => pack('N', strlen($donnees)).$type.$donnees.pack('N', crc32($type.$donnees));
        $chemin = tempnam(sys_get_temp_dir(), 'png');
        file_put_contents($chemin, "\x89PNG\r\n\x1a\n".$bloc('IHDR', pack('NNCCCCC', $largeur, $hauteur, 8, 2, 0, 0, 0)).$bloc('IEND', ''));

        return new UploadedFile($chemin, 'photo-200mpx.png', 'image/png', null, true);
    }

    public function test_photo_trop_grande_refusee_avant_d_etre_decodee(): void
    {
        $dossier = $this->dossier();

        // 10 000 × 6 000 = 60 Mpx : décodée, elle demanderait environ 300 Mo de mémoire au serveur
        $this->connecte()->post("/dossiers/{$dossier->id}/pieces", ['type' => 'photo_identite', 'fichier' => $this->pngAnnonce(10000, 6000)])
            ->assertSessionHasErrors(['fichier' => 'La photo est trop grande (10 000 × 6 000 pixels, 60 mégapixels ; 50 au maximum). Reprenez-la en qualité standard ou réduisez-la avant de l’envoyer.']);

        // Le seuil se règle dans la configuration
        config(['recouvrement.pieces_pixels_max' => 1_000_000]);
        $this->connecte()->post("/dossiers/{$dossier->id}/pieces", ['type' => 'autre', 'fichier' => $this->image(1600, 1000)])->assertSessionHasErrors('fichier');
        $this->connecte()->post("/dossiers/{$dossier->id}/pieces", ['type' => 'autre', 'fichier' => $this->image(800, 600)])->assertSessionHasNoErrors();

        $this->assertSame(1, Piece::count());
    }

    public function test_droits_sur_les_pieces(): void
    {
        $sien = $this->dossier(['agent_identifiant' => 'sub-rado']);
        $autre = $this->dossier();
        $this->connecte()->post("/dossiers/{$autre->id}/pieces", ['type' => 'cin_recto', 'fichier' => $this->image()]);
        $pieceAutre = Piece::sole();

        // L'agent ajoute sur ses dossiers, ne voit pas les pièces des autres
        $this->connecte('agent', 'Siège', 'sub-rado')->post("/dossiers/{$sien->id}/pieces", ['type' => 'cin_recto', 'fichier' => $this->image()])->assertSessionHasNoErrors();
        $this->connecte('agent', 'Siège', 'sub-rado')->post("/dossiers/{$autre->id}/pieces", ['type' => 'cin_recto', 'fichier' => $this->image()])->assertNotFound();
        $this->connecte('agent', 'Siège', 'sub-rado')->get("/pieces/{$pieceAutre->id}")->assertNotFound();
        $this->connecte('agent', 'Siège', 'sub-rado')->get("/pieces/{$pieceAutre->id}/miniature")->assertNotFound();

        // Lecture : voit, n'ajoute pas ; autre organisation : rien
        $this->connecte('lecture')->get("/pieces/{$pieceAutre->id}")->assertOk();
        $this->connecte('lecture')->post("/dossiers/{$autre->id}/pieces", ['type' => 'cin_recto', 'fichier' => $this->image()])->assertForbidden();
        $pieceAutre->update(['organisation' => 'autre-imf']);
        $this->connecte()->get("/pieces/{$pieceAutre->id}")->assertNotFound();
    }

    public function test_la_photo_d_identite_suit_le_client_sur_ses_autres_prets(): void
    {
        $premier = $this->dossier([], ['numero_client' => 'CL-PHOTO']);
        $second = Dossier::create($premier->only(['organisation', 'debiteur_id', 'agence', 'montant_impaye', 'date_premier_impaye', 'origine'])
            + ['numero_pret' => 'PR-SECOND', 'agent_identifiant' => 'sub-rado']);
        $this->connecte()->post("/dossiers/{$premier->id}/pieces", ['type' => 'photo_identite', 'fichier' => $this->image()]);
        $this->connecte()->post("/dossiers/{$premier->id}/pieces", ['type' => 'cin_recto', 'fichier' => $this->image()]);
        [$photo, $cin] = Piece::orderBy('id')->get()->all();

        // Rado ne voit que le second prêt : la photo d'identité oui, la CIN du premier prêt non
        $this->connecte('agent', 'Siège', 'sub-rado')->get("/dossiers/{$second->id}")->assertSee(route('pieces.miniature', $photo), false);
        $this->connecte('agent', 'Siège', 'sub-rado')->get("/pieces/{$photo->id}/miniature")->assertOk();
        $this->connecte('agent', 'Siège', 'sub-rado')->get("/pieces/{$cin->id}")->assertNotFound();

        // Nouvelle photo : la précédente reste dans l'historique, la nouvelle est l'actuelle
        $this->connecte()->post("/dossiers/{$premier->id}/pieces", ['type' => 'photo_identite', 'fichier' => $this->image(400, 400)]);
        $this->assertSame(Piece::latest('id')->first()->id, $premier->debiteur->photo()->first()->id);
    }

    public function test_suppression_par_un_administrateur_avec_motif(): void
    {
        $dossier = $this->dossier(['agent_identifiant' => 'sub-rado']);
        $this->connecte()->post("/dossiers/{$dossier->id}/pieces", ['type' => 'cin_recto', 'fichier' => $this->image()]);
        $piece = Piece::sole();
        $fichiers = [$piece->chemin, $piece->miniature];

        $this->connecte('agent', 'Siège', 'sub-rado')->delete("/pieces/{$piece->id}", ['motif' => 'Mauvais client'])->assertForbidden();
        $this->connecte()->delete("/pieces/{$piece->id}", ['motif' => ''])->assertSessionHasErrors('motif');
        $this->connecte()->delete("/pieces/{$piece->id}", ['motif' => 'CIN d\'un autre client'])->assertSessionHas('succes');

        $piece->refresh();
        $this->assertNotNull($piece->supprime_le);
        Storage::disk('local')->assertMissing($fichiers);
        $this->connecte()->get("/pieces/{$piece->id}")->assertNotFound();
        $this->connecte()->get("/dossiers/{$dossier->id}")->assertSee('CIN recto supprimée')->assertSee('Motif : CIN d&#039;un autre client', false);
        $this->connecte()->get("/dossiers/{$dossier->id}?onglet=pieces")->assertSee('Pièces jointes (0)');
    }

    public function test_photo_jointe_a_une_relance_et_recu_joint_a_un_paiement(): void
    {
        $dossier = $this->dossier();

        $this->connecte()->post("/dossiers/{$dossier->id}/relances", ['type' => 'visite', 'resultat' => 'joint', 'photo' => $this->image()])
            ->assertSessionHasNoErrors();
        $this->connecte()->post("/dossiers/{$dossier->id}/paiements", ['montant' => '10000', 'date_paiement' => now()->toDateString(),
            'moyen' => 'mvola', 'recu' => $this->image(300, 500, 'capture.jpg')])->assertSessionHasNoErrors();

        $visite = Piece::where('type', 'visite')->sole();
        $recu = Piece::where('type', 'recu')->sole();
        $this->assertNotNull($visite->relance_id);
        $this->assertNotNull($recu->paiement_id);

        // Une relance avec un fichier refusé n'est pas enregistrée
        $this->connecte()->post("/dossiers/{$dossier->id}/relances", ['type' => 'appel', 'resultat' => 'joint',
            'photo' => UploadedFile::fake()->createWithContent('x.svg', '<svg/>')])->assertSessionHasErrors('photo');
        $this->assertSame(1, $dossier->relances()->count());
    }
}
