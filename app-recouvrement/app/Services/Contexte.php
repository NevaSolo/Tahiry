<?php

namespace App\Services;

use App\Models\Dossier;
use App\Models\Piece;
use Illuminate\Database\Eloquent\Builder;

/**
 * La personne connectée, telle que le portail la décrit : organisation, rôle dans l'outil, agence.
 * Construit à chaque page par le middleware « tahiry » et disponible par injection.
 *
 * Portée des dossiers (cahier des charges, section 3) :
 * - administrateur et lecture : toute l'organisation ;
 * - superviseur : son agence (toute l'organisation s'il n'est rattaché à aucune agence) ;
 * - agent : les dossiers qui lui sont affectés.
 */
final class Contexte
{
    public const ROLES = [
        'administrateur' => 'Administrateur',
        'superviseur' => 'Superviseur',
        'agent' => 'Agent de recouvrement',
        'lecture' => 'Lecture seule',
    ];

    /** @param  list<string>  $agences  agences de l'organisation (portail) */
    public function __construct(
        public readonly string $organisation,
        public readonly string $nomOrganisation,
        public readonly string $identifiant,
        public readonly string $nom,
        public readonly ?string $email,
        public readonly ?string $role,
        public readonly ?string $agence,
        public readonly array $agences,
        /** @var array{adresse?: ?string, telephone?: ?string, email?: ?string, nif?: ?string, stat?: ?string, logo?: bool} */
        public readonly array $coordonnees = [],
        /** Langue de l'interface choisie dans le portail : fr ou mg */
        public readonly string $langue = 'fr',
    ) {}

    /** Paramètre de l'organisation (lot 4), valeur par défaut si l'administrateur ne l'a pas modifié. */
    public function parametre(string $cle): mixed
    {
        return app(Parametres::class)->valeur($this->organisation, $cle);
    }

    public function estAdministrateur(): bool
    {
        return $this->role === 'administrateur';
    }

    public function estSuperviseur(): bool
    {
        return $this->role === 'superviseur';
    }

    public function estAgent(): bool
    {
        return $this->role === 'agent';
    }

    public function libelleRole(): string
    {
        return self::ROLES[$this->role] ?? 'Rôle inconnu';
    }

    /** Importer l'état des impayés : toute l'organisation est concernée. */
    public function peutImporter(): bool
    {
        return $this->estAdministrateur();
    }

    /** Créer un dossier, enregistrer relances et paiements. */
    public function peutAgir(): bool
    {
        return in_array($this->role, ['administrateur', 'superviseur', 'agent'], true);
    }

    public function peutAffecter(): bool
    {
        return in_array($this->role, ['administrateur', 'superviseur'], true);
    }

    /** Rapports et leur export : administrateur, superviseur (ses agences), lecture ; pas les agents (cahier des charges, 2.1). */
    public function peutVoirRapports(): bool
    {
        return in_array($this->role, ['administrateur', 'superviseur', 'lecture'], true);
    }

    /** Agences que la personne peut voir et choisir. */
    public function agencesVisibles(): array
    {
        if ($this->estSuperviseur() && $this->agence) {
            return [$this->agence];
        }
        if ($this->estAgent()) {
            return $this->agence ? [$this->agence] : $this->agences;
        }

        return $this->agences;
    }

    /** Dossiers de l'organisation visibles par la personne. */
    public function dossiers(): Builder
    {
        $requete = Dossier::query()->where('dossiers.organisation', $this->organisation);

        if ($this->estSuperviseur() && $this->agence) {
            $requete->where('dossiers.agence', $this->agence);
        } elseif ($this->estAgent()) {
            $requete->where('dossiers.agent_identifiant', $this->identifiant);
        } elseif (! in_array($this->role, ['administrateur', 'lecture', 'superviseur'], true)) {
            $requete->whereRaw('1 = 0');
        }

        return $requete;
    }

    /** Le dossier doit être dans la portée : sinon 404, sans révéler qu'il existe. */
    public function verifierPortee(Dossier $dossier): void
    {
        abort_unless($this->dossiers()->whereKey($dossier->id)->exists(), 404);
    }

    /**
     * Une pièce se voit si son dossier est dans la portée ; la photo d'identité, si l'un des prêts du débiteur l'est
     * (elle suit le client d'un prêt à l'autre). Sinon 404.
     */
    public function verifierPiece(Piece $piece): void
    {
        abort_if($piece->organisation !== $this->organisation, 404);
        $visible = $piece->dossier_id && $this->dossiers()->whereKey($piece->dossier_id)->exists();
        if (! $visible && $piece->type === 'photo_identite') {
            $visible = $this->dossiers()->where('dossiers.debiteur_id', $piece->debiteur_id)->exists();
        }
        abort_unless($visible, 404);
    }

    /** Suppression d'une pièce : administrateur seulement, avec un motif. */
    public function peutSupprimerPiece(): bool
    {
        return $this->estAdministrateur();
    }

    /** File du jour : personnes qui ont des dossiers affectés. */
    public function aUneFile(): bool
    {
        return in_array($this->role, ['agent', 'superviseur'], true);
    }

    /** Dossier créé à la main et modifiable par cette personne (les dossiers importés suivent le fichier de la banque). */
    public function peutModifier(Dossier $dossier): bool
    {
        return $dossier->origine === Dossier::ORIGINE_MANUELLE && $this->peutAgir();
    }
}
