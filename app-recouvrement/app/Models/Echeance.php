<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mensualité d'un prêt géré avec un échéancier. Le montant (capital + intérêts) est fixé à la création ; les montants
 * payés et les pénalités sont recalculés à partir des paiements (App\Services\ServiceEcheancier).
 */
class Echeance extends Model
{
    protected $table = 'echeances';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['date_echeance' => 'immutable_date', 'soldee_le' => 'immutable_date'];

    public function dossier(): BelongsTo
    {
        return $this->belongsTo(Dossier::class);
    }

    public function payeTotal(): int
    {
        return (int) $this->paye_capital + (int) $this->paye_interet + (int) $this->paye_penalite;
    }

    /** Reste à payer : capital, intérêts et pénalités. */
    public function reste(): int
    {
        return (int) $this->montant + (int) $this->penalite - $this->payeTotal();
    }

    public function estEnRetard(?CarbonImmutable $aujourdhui = null): bool
    {
        return $this->reste() > 0 && $this->date_echeance->lt($aujourdhui ?? CarbonImmutable::today());
    }

    /** [libellé, fond, texte] de l'état affiché dans l'échéancier. */
    public function etat(): array
    {
        $aujourdhui = CarbonImmutable::today();
        if ($this->reste() <= 0) {
            return [__('Payée'), '#dcfce7', '#166534'];
        }
        if ($this->estEnRetard($aujourdhui)) {
            return [__('En retard · :n j', ['n' => (int) $this->date_echeance->diffInDays($aujourdhui)]), '#fee2e2', '#991b1b'];
        }
        if ($this->payeTotal() > 0) {
            return [__('Payée en partie'), '#fef3c7', '#78350f'];
        }

        return [$this->date_echeance->isSameDay($aujourdhui) ? __('Aujourd’hui') : __('À venir'), '#f1f5f9', '#334155'];
    }
}
