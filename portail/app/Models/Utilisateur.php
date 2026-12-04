<?php

namespace App\Models;

use App\Models\Concerns\HorodatageFrancais;
use App\Support\NumeroMobile;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Profil local d'un utilisateur. L'identité (mot de passe, 2FA) est gérée par Keycloak :
 * aucune colonne de mot de passe ni de jeton « se souvenir de moi » ici.
 */
class Utilisateur extends Authenticatable
{
    use HorodatageFrancais, Notifiable;

    public const ROLE_SUPER_ADMIN = 'super_admin';
    public const ROLE_ADMIN_ORGANISATION = 'admin_organisation';
    public const ROLE_FACTURATION = 'facturation';
    public const ROLE_UTILISATEUR = 'utilisateur';

    protected $table = 'utilisateurs';

    /** Pas de jeton « se souvenir de moi » : la session longue est gérée par Keycloak. */
    protected $rememberTokenName = '';

    /** Valeurs par défaut aussi côté modèle (sinon absentes d'une instance tout juste créée). */
    protected $attributes = [
        'role_portail' => self::ROLE_UTILISATEUR,
        'langue' => 'fr',
        'statut' => 'actif',
    ];

    protected $fillable = [
        'identifiant_keycloak', 'organisation_id', 'agence_id', 'prenom', 'nom', 'email', 'telephone',
        'role_portail', 'langue', 'statut', 'derniere_connexion_le',
    ];

    protected function casts(): array
    {
        return [
            'derniere_connexion_le' => 'datetime',
        ];
    }

    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class, 'organisation_id');
    }

    public function agence(): BelongsTo
    {
        return $this->belongsTo(Agence::class, 'agence_id');
    }

    /** Outils auxquels l'utilisateur a accès, avec son rôle (pivot->role). */
    public function outils(): BelongsToMany
    {
        return $this->belongsToMany(Outil::class, 'acces_outils', 'utilisateur_id', 'outil_id')
            ->using(AccesOutil::class)
            ->withPivot('role')
            ->withTimestamps('cree_le', 'modifie_le');
    }

    /** Invitation en cours (ni acceptée ni annulée), pour un compte au statut « invite ». */
    public function invitationEnAttente(): HasOne
    {
        return $this->hasOne(Invitation::class, 'utilisateur_id')->whereNull('acceptee_le')->whereNull('annulee_le')->latestOfMany();
    }

    public function getNomCompletAttribute(): string
    {
        return trim("{$this->prenom} {$this->nom}");
    }

    public function getInitialesAttribute(): string
    {
        return mb_strtoupper(mb_substr($this->prenom, 0, 1).mb_substr($this->nom, 0, 1));
    }

    public function estActif(): bool
    {
        return $this->statut === 'actif';
    }

    public function estSuperAdmin(): bool
    {
        return $this->role_portail === self::ROLE_SUPER_ADMIN;
    }

    public function estAdminOrganisation(): bool
    {
        return in_array($this->role_portail, [self::ROLE_SUPER_ADMIN, self::ROLE_ADMIN_ORGANISATION], true);
    }

    /** Voit l'abonnement, les factures et peut demander une évolution de l'offre (administrateur, facturation). */
    public function gereAbonnement(): bool
    {
        return $this->estAdminOrganisation() || $this->role_portail === self::ROLE_FACTURATION;
    }

    /** Numéro du canal « sms » des notifications : mobile malgache normalisé, ou null. */
    public function routeNotificationForSms(): ?string
    {
        return NumeroMobile::normaliser($this->telephone);
    }

    public function peutRecevoirSms(): bool
    {
        return $this->routeNotificationForSms() !== null;
    }

    /** Pas de mot de passe local : empêche toute authentification par mot de passe côté Laravel. */
    public function getAuthPassword(): string
    {
        return '';
    }

    /** Langue réellement utilisée : celle choisie, si elle est proposée (config tahiry.langues), sinon le français. */
    public function langueEffective(): string
    {
        return array_key_exists((string) $this->langue, config('tahiry.langues')) ? $this->langue : 'fr';
    }
}
