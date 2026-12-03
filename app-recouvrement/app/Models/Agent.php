<?php

namespace App\Models;

use App\Services\Contexte;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Personne de l'organisation connue de l'outil : mise à jour à chaque visite (le portail reste la référence).
 * Sert à affecter les dossiers et à reconnaître la colonne « agent » de l'import.
 *
 * Une personne citée par son e-mail dans un import avant sa première visite est enregistrée « en attente »
 * (identifiant provisoire) : ses dossiers lui reviennent automatiquement à sa première connexion.
 */
class Agent extends Model
{
    protected $table = 'agents';

    public $timestamps = false;

    public const PREFIXE_EN_ATTENTE = 'en-attente:';

    protected $guarded = ['id'];

    protected $casts = ['vu_le' => 'immutable_datetime'];

    public function estEnAttente(): bool
    {
        return str_starts_with($this->identifiant, self::PREFIXE_EN_ATTENTE);
    }

    /** Agents à qui l'on peut affecter des dossiers, dans la portée de la personne connectée. */
    public static function affectables(Contexte $contexte): Builder
    {
        return static::query()
            ->where('organisation', $contexte->organisation)
            ->where(fn (Builder $q) => $q->whereIn('role', ['agent', 'superviseur'])->orWhereNull('role'))
            ->when($contexte->estSuperviseur() && $contexte->agence, fn (Builder $q) => $q->where('agence', $contexte->agence))
            ->orderBy('nom');
    }

    /** Enregistre (ou met à jour) la personne connectée ; récupère les dossiers qui l'attendaient. */
    public static function rattacher(Contexte $contexte): self
    {
        return DB::transaction(function () use ($contexte) {
            $agent = static::where('organisation', $contexte->organisation)->where('identifiant', $contexte->identifiant)->first();

            if (! $agent && $contexte->email) {
                $enAttente = static::where('organisation', $contexte->organisation)
                    ->where('identifiant', self::PREFIXE_EN_ATTENTE.mb_strtolower($contexte->email))->first();
                if ($enAttente) {
                    Dossier::where('organisation', $contexte->organisation)
                        ->where('agent_identifiant', $enAttente->identifiant)
                        ->update(['agent_identifiant' => $contexte->identifiant, 'agent_nom' => $contexte->nom]);
                    $agent = $enAttente;
                }
            }

            $agent ??= new static(['organisation' => $contexte->organisation]);
            $agent->fill([
                'identifiant' => $contexte->identifiant,
                'nom' => $contexte->nom,
                'email' => $contexte->email ? mb_strtolower($contexte->email) : null,
                'agence' => $contexte->agence,
                'role' => $contexte->role,
                'langue' => $contexte->langue,
                'vu_le' => now(),
            ])->save();

            return $agent;
        });
    }
}
