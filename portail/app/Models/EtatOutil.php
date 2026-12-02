<?php

namespace App\Models;

use App\Models\Concerns\HorodatageFrancais;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Dernier résultat du contrôle de santé d'un outil (table etats_outils, F-14). */
class EtatOutil extends Model
{
    use HorodatageFrancais;

    protected $table = 'etats_outils';

    protected $fillable = ['outil_id', 'etat', 'code_http', 'duree_ms', 'erreur', 'echecs_consecutifs', 'verifie_le', 'depuis_le'];

    protected function casts(): array
    {
        return ['verifie_le' => 'datetime', 'depuis_le' => 'datetime', 'code_http' => 'integer', 'duree_ms' => 'integer', 'echecs_consecutifs' => 'integer'];
    }

    public function outil(): BelongsTo
    {
        return $this->belongsTo(Outil::class, 'outil_id');
    }
}
