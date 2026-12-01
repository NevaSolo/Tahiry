<?php

namespace App\Models\Concerns;

/**
 * Horodatages selon la convention de nommage française (cahier des charges, section 9.1).
 *
 * Les constantes CREATED_AT / UPDATED_AT ne peuvent pas être redéfinies dans un trait :
 * on surcharge donc les accesseurs utilisés par Eloquent.
 */
trait HorodatageFrancais
{
    public function getCreatedAtColumn(): ?string
    {
        return 'cree_le';
    }

    public function getUpdatedAtColumn(): ?string
    {
        return 'modifie_le';
    }
}
