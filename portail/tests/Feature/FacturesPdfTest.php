<?php

namespace Tests\Feature;

use App\Models\Facture;
use App\Models\Organisation;
use App\Models\Utilisateur;
use Database\Seeders\CatalogueSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Factures en PDF (données de démo au 01/12/2026). */
class FacturesPdfTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->travelTo(Carbon::parse('2026-12-01 08:00'));
        $this->seed([CatalogueSeeder::class, DemoSeeder::class]);
    }

    private function u(string $email): Utilisateur
    {
        return Utilisateur::where('email', $email)->firstOrFail();
    }

    /** HTML du gabarit PDF (le texte du PDF lui-même est compressé). */
    private function gabarit(string $numero): string
    {
        return view('pdf.facture', [
            'facture' => Facture::where('numero', $numero)->firstOrFail(),
            'paiement' => config('tahiry.paiement'),
        ])->render();
    }

    public function test_le_pdf_s_affiche_dans_le_navigateur(): void
    {
        $reponse = $this->actingAs($this->u('nirina@exemple.mg'))->get('/factures/FAC-2026-0012/pdf');

        $reponse->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $reponse->getContent());
        $this->assertStringContainsString('inline; filename=FAC-2026-0012.pdf', $reponse->headers->get('Content-Disposition'));
    }

    public function test_le_pdf_peut_etre_telecharge(): void
    {
        $reponse = $this->actingAs($this->u('hery@exemple.mg'))->get('/factures/FAC-2026-0012/pdf?telecharger=1');

        $this->assertStringContainsString('attachment; filename=FAC-2026-0012.pdf', $reponse->headers->get('Content-Disposition'));
    }

    public function test_acces_refuse_aux_autres_utilisateurs_et_organisations(): void
    {
        $this->actingAs($this->u('rado@exemple.mg'))->get('/factures/FAC-2026-0012/pdf')->assertForbidden();

        $autre = Organisation::create(['code' => 'autre', 'nom' => 'Autre', 'type' => 'pme']);
        $admin = Utilisateur::create(['organisation_id' => $autre->id, 'prenom' => 'Jean', 'nom' => 'Autre', 'email' => 'jean@autre.mg', 'role_portail' => 'admin_organisation']);
        $this->actingAs($admin)->get('/factures/FAC-2026-0012/pdf')->assertForbidden();

        $this->actingAs($this->u('hery@exemple.mg'))->get('/factures/FAC-9999-0001/pdf')->assertNotFound();
    }

    public function test_contenu_d_une_facture_en_attente(): void
    {
        $html = $this->gabarit('FAC-2026-0012');

        $this->assertStringContainsString('N° FAC-2026-0012', $html);
        $this->assertStringContainsString('IMF Fanilo', $html);
        $this->assertStringContainsString('du 01/12/2026 au 24/12/2026', $html);
        $this->assertStringContainsString('1 393 548 Ar', $html);   // HT
        $this->assertStringContainsString('278 710 Ar', $html);     // TVA
        $this->assertStringContainsString('1 672 258 Ar', $html);   // TTC
        $this->assertStringContainsString('Un million six cent soixante-douze mille deux cent cinquante-huit ariary', $html);
        $this->assertStringContainsString('À régler avant le', $html);
        $this->assertStringContainsString(config('tahiry.paiement.mvola'), $html);
        $this->assertStringContainsString('DOCUMENT DE DÉMONSTRATION', $html);
    }

    public function test_contenu_d_une_facture_payee(): void
    {
        $html = $this->gabarit('FAC-2026-0010');

        $this->assertStringContainsString('PAYÉE le 06/10/2026', $html);
        $this->assertStringContainsString('Virement bancaire', $html);
        $this->assertStringContainsString('Deux millions cent soixante mille ariary', $html);
        $this->assertStringNotContainsString('À régler avant le', $html);
    }

    public function test_sans_le_filigrane_quand_les_coordonnees_sont_reelles_a_l_emission(): void
    {
        // Les coordonnées sont figées à l'émission : c'est la facture qui décide, pas la configuration actuelle
        config(['tahiry.editeur.fictif' => false, 'tahiry.editeur.raison_sociale' => 'Tahiry SARL']);
        $facture = app(\App\Services\Facturation::class)->facturerMois(
            \App\Models\Abonnement::whereHas('offre', fn ($q) => $q->where('code', 'pack-institution'))->first()->fresh(),
            Carbon::parse('2026-12-01'),
        );
        // Facture déjà émise avec les coordonnées fictives : inchangée
        $this->assertStringContainsString('DOCUMENT DE DÉMONSTRATION', $this->gabarit($facture->numero));

        $facture->update(['statut' => 'annulee', 'motif_annulation' => 'Remplacée']);
        $nouvelle = app(\App\Services\Facturation::class)->facturerMois($facture->abonnement->fresh(), Carbon::parse('2026-12-01'));

        $html = $this->gabarit($nouvelle->numero);
        $this->assertStringNotContainsString('DOCUMENT DE DÉMONSTRATION', $html);
        $this->assertStringContainsString('Tahiry SARL', $html);
        $this->assertStringContainsString('FACTURE ANNULÉE', $this->gabarit($facture->numero));
    }
}
