<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;

/** Journal d'audit non modifiable (table journal_audit). */
class JournalAudit extends Model
{
    public const CREATED_AT = 'cree_le';
    public const UPDATED_AT = null;

    protected $table = 'journal_audit';

    protected $fillable = [
        'organisation_id', 'utilisateur_id', 'action', 'entite', 'entite_id', 'avant_json', 'apres_json',
        'ip', 'navigateur',
    ];

    protected function casts(): array
    {
        return [
            'avant_json' => 'array',
            'apres_json' => 'array',
            'cree_le' => 'datetime',
        ];
    }

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'utilisateur_id');
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class, 'organisation_id');
    }

    /** Enregistre une action dans le journal. */
    public static function consigner(
        string $action,
        ?Utilisateur $utilisateur = null,
        ?Model $entite = null,
        ?array $avant = null,
        ?array $apres = null,
        ?Request $requete = null,
    ): self {
        $requete ??= request();

        return static::create([
            // L'organisation concernée par l'élément (abonnement, facture, utilisateur, l'organisation elle-même) prime :
            // une action du super-admin sur un client apparaît ainsi dans le journal de ce client.
            // À défaut (connexion, export…), celle de l'auteur.
            'organisation_id' => ($entite instanceof Organisation ? $entite->getKey() : $entite?->getAttribute('organisation_id'))
                ?? $utilisateur?->organisation_id,
            'utilisateur_id' => $utilisateur?->id,
            'action' => $action,
            'entite' => $entite ? $entite->getTable() : null,
            'entite_id' => $entite?->getKey(),
            'avant_json' => $avant,
            'apres_json' => $apres,
            'ip' => $requete?->ip(),
            'navigateur' => $requete ? mb_substr((string) $requete->userAgent(), 0, 255) : null,
        ]);
    }

    /** Le journal ne se modifie pas et ne se supprime pas. */
    protected static function booted(): void
    {
        static::updating(fn () => false);
        static::deleting(fn () => false);
    }
}
