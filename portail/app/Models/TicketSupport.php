<?php

namespace App\Models;

use App\Models\Concerns\HorodatageFrancais;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Demande d'assistance (table tickets_support, F-41). */
class TicketSupport extends Model
{
    use HorodatageFrancais;

    public const CATEGORIES = [
        'connexion' => 'Connexion et mot de passe',
        'outil' => 'Problème dans un outil',
        'utilisateurs' => 'Utilisateurs et accès',
        'facturation' => 'Abonnement et facturation',
        'suggestion' => 'Suggestion d’amélioration',
        'autre' => 'Autre question',
    ];

    /** ouvert : attend une réponse de l'équipe ; attente_client : l'équipe a répondu. */
    public const STATUTS = ['ouvert', 'en_cours', 'attente_client', 'resolu'];
    public const STATUTS_A_TRAITER = ['ouvert', 'en_cours'];

    protected $table = 'tickets_support';

    protected $fillable = [
        'organisation_id', 'utilisateur_id', 'outil_id', 'categorie', 'sujet', 'bloquant', 'statut', 'assignee_a',
        'dernier_message_le', 'resolu_le',
    ];

    protected $attributes = ['statut' => 'ouvert', 'bloquant' => false];

    protected function casts(): array
    {
        return ['bloquant' => 'boolean', 'dernier_message_le' => 'datetime', 'resolu_le' => 'datetime'];
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class, 'organisation_id');
    }

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'utilisateur_id');
    }

    public function outil(): BelongsTo
    {
        return $this->belongsTo(Outil::class, 'outil_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'assignee_a');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(MessageSupport::class, 'ticket_id')->orderBy('cree_le')->orderBy('id');
    }

    /** Demandes visibles par un utilisateur du portail : les siennes, ou toutes celles de l'organisation pour un administrateur. */
    public function scopeVisiblesPar(Builder $requete, Utilisateur $utilisateur): Builder
    {
        return $requete->where('organisation_id', $utilisateur->organisation_id)
            ->when(! $utilisateur->estAdminOrganisation(), fn ($q) => $q->where('utilisateur_id', $utilisateur->id));
    }

    public function reference(): string
    {
        return sprintf('SUP-%05d', $this->id);
    }
}
