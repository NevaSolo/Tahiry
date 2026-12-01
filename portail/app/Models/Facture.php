<?php

namespace App\Models;

use App\Models\Concerns\HorodatageFrancais;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/** Facture (table factures, F-32). */
class Facture extends Model
{
    use HorodatageFrancais;

    public const MOYENS_PAIEMENT = ['virement', 'mvola', 'orange_money', 'especes', 'cheque'];

    /** Seules ces colonnes peuvent changer après l'émission. */
    private const MODIFIABLES_APRES_EMISSION = [
        'statut', 'payee_le', 'moyen_paiement', 'reference_paiement', 'motif_annulation', 'modifie_le',
    ];

    protected $table = 'factures';

    protected $fillable = [
        'numero', 'organisation_id', 'abonnement_id', 'periode_debut', 'periode_fin', 'lignes_json',
        'montant_ht', 'taux_tva', 'montant_tva', 'montant_ttc', 'editeur_json', 'client_json',
        'emise_le', 'echeance_le', 'statut', 'payee_le', 'moyen_paiement', 'reference_paiement', 'motif_annulation',
    ];

    protected $attributes = [
        'statut' => 'en_attente',
    ];

    protected function casts(): array
    {
        return [
            'periode_debut' => 'date',
            'periode_fin' => 'date',
            'emise_le' => 'date',
            'echeance_le' => 'date',
            'payee_le' => 'date',
            'lignes_json' => 'array',
            'editeur_json' => 'array',
            'client_json' => 'array',
            'montant_ht' => 'integer',
            'montant_tva' => 'integer',
            'montant_ttc' => 'integer',
            'taux_tva' => 'float',
        ];
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class, 'organisation_id');
    }

    public function abonnement(): BelongsTo
    {
        return $this->belongsTo(Abonnement::class, 'abonnement_id');
    }

    /** État affiché : payee, annulee, en_retard (échéance dépassée) ou en_attente. */
    public function etat(): string
    {
        if ($this->statut === 'en_attente' && $this->echeance_le->lt(Carbon::today())) {
            return 'en_retard';
        }

        return $this->statut;
    }

    /** Une facture émise est figée : seuls le statut et le paiement peuvent évoluer. */
    protected static function booted(): void
    {
        static::updating(function (Facture $facture) {
            $interdites = array_diff(array_keys($facture->getDirty()), self::MODIFIABLES_APRES_EMISSION);

            if ($interdites !== []) {
                throw new LogicException('Une facture émise ne peut pas être modifiée ('.implode(', ', $interdites).'). Annulez-la et émettez-en une nouvelle.');
            }
        });

        static::deleting(fn () => throw new LogicException('Une facture ne se supprime pas : annulez-la.'));
    }
}
