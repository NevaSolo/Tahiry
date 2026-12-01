<?php

namespace App\Models;

use App\Models\Concerns\HorodatageFrancais;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Message d'une demande d'assistance (table messages_support). Une note interne n'est jamais montrée au client. */
class MessageSupport extends Model
{
    use HorodatageFrancais;

    protected $table = 'messages_support';

    protected $fillable = [
        'ticket_id', 'utilisateur_id', 'de_l_equipe', 'interne', 'corps', 'chemin_piece', 'nom_piece', 'type_piece', 'taille_piece',
    ];

    /** Le chemin de stockage ne sort pas : la pièce se télécharge par une route contrôlée. */
    protected $hidden = ['chemin_piece'];

    protected function casts(): array
    {
        return ['de_l_equipe' => 'boolean', 'interne' => 'boolean', 'taille_piece' => 'integer'];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(TicketSupport::class, 'ticket_id');
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'utilisateur_id');
    }

    public function estImage(): bool
    {
        return in_array($this->type_piece, ['image/png', 'image/jpeg', 'image/webp'], true);
    }
}
