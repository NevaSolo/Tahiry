<?php

namespace App\Actions\Utilisateurs;

use App\Models\JournalAudit;
use App\Models\Organisation;
use App\Models\Outil;
use App\Models\Utilisateur;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Import CSV des utilisateurs (F-25).
 *
 * 1. analyser() lit le fichier et vérifie chaque ligne SANS rien créer (aperçu) ;
 * 2. importer() invite les lignes valides une par une avec les règles habituelles (GererInvitations).
 *
 * Colonnes : prenom, nom, email (obligatoires), telephone, agence, role, outils (« recouvrement:agent|credit:analyste »).
 * Séparateur « ; » ou « , », encodage UTF-8 ou Windows-1252 (fichier enregistré par Excel), en-têtes souples.
 */
class ImportUtilisateurs
{
    public const LIGNES_MAX = 100;

    /** En-têtes acceptés (sans accents, minuscules, sans espaces ni tirets) => colonne. */
    private const EN_TETES = [
        'prenom' => 'prenom', 'prenoms' => 'prenom', 'firstname' => 'prenom',
        'nom' => 'nom', 'nomdefamille' => 'nom', 'lastname' => 'nom',
        'email' => 'email', 'mail' => 'email', 'courriel' => 'email', 'adresseemail' => 'email', 'adressemail' => 'email',
        'telephone' => 'telephone', 'tel' => 'telephone', 'mobile' => 'telephone', 'portable' => 'telephone',
        'agence' => 'agence', 'site' => 'agence',
        'role' => 'role', 'roleportail' => 'role', 'profil' => 'role',
        'outils' => 'outils', 'outil' => 'outils', 'acces' => 'outils',
    ];

    /** Rôles portail acceptés dans le fichier (code ou libellé) => code. */
    private const ROLES = [
        'utilisateur' => 'utilisateur', 'user' => 'utilisateur', '' => 'utilisateur',
        'administrateur' => 'admin_organisation', 'admin' => 'admin_organisation', 'adminorganisation' => 'admin_organisation',
        'facturation' => 'facturation', 'comptable' => 'facturation',
    ];

    public function __construct(private readonly GererInvitations $invitations) {}

    /**
     * @return array{lignes: array<int, array>, erreurGlobale: ?string}
     */
    public function analyser(string $contenu, Organisation $organisation): array
    {
        $contenu = $this->enUtf8($contenu);
        $lignesBrutes = preg_split('/\r\n|\r|\n/', $contenu);
        $lignesBrutes = array_values(array_filter($lignesBrutes, fn ($l) => trim($l, " \t;,") !== ''));

        if (count($lignesBrutes) < 2) {
            return ['lignes' => [], 'erreurGlobale' => __('Le fichier est vide ou ne contient que la ligne d’en-tête.')];
        }

        $separateur = $this->separateur($lignesBrutes[0]);
        $colonnes = array_map(fn ($e) => self::EN_TETES[$this->cle($e)] ?? null, str_getcsv($lignesBrutes[0], $separateur));
        $manquantes = array_diff(['prenom', 'nom', 'email'], $colonnes);

        if ($manquantes) {
            return ['lignes' => [], 'erreurGlobale' => __('Colonne(s) obligatoire(s) absente(s) : :colonnes. Partez du modèle à télécharger (première ligne : prenom;nom;email;telephone;agence;role;outils).', ['colonnes' => implode(', ', $manquantes)])];
        }

        if (count($lignesBrutes) - 1 > self::LIGNES_MAX) {
            return ['lignes' => [], 'erreurGlobale' => __('Le fichier compte :n lignes : :max au maximum par import. Découpez-le en plusieurs fichiers.', ['n' => count($lignesBrutes) - 1, 'max' => self::LIGNES_MAX])];
        }

        $agences = $organisation->agences()->get(['id', 'nom']);
        $outils = OutilsSouscrits::pour($organisation);
        $emailsExistants = Utilisateur::pluck('email')->map(fn ($e) => mb_strtolower($e))->flip();
        $vus = [];
        $lignes = [];

        foreach (array_slice($lignesBrutes, 1) as $i => $brute) {
            $valeurs = str_getcsv($brute, $separateur);
            $champ = fn (string $nom) => trim((string) ($valeurs[array_search($nom, $colonnes, true)] ?? ''));
            $erreurs = [];

            $prenom = $champ('prenom');
            $nom = $champ('nom');
            $email = mb_strtolower($champ('email'));
            $telephone = in_array('telephone', $colonnes, true) ? $champ('telephone') : '';

            if ($prenom === '' || mb_strlen($prenom) > 100) {
                $erreurs[] = __('Prénom manquant ou trop long.');
            }
            if ($nom === '' || mb_strlen($nom) > 100) {
                $erreurs[] = __('Nom manquant ou trop long.');
            }
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $erreurs[] = $email === '' ? __('Adresse e-mail manquante.') : __('Adresse e-mail invalide : :email.', ['email' => $email]);
            } elseif (isset($vus[$email])) {
                $erreurs[] = __('Adresse en double dans le fichier (déjà ligne :ligne).', ['ligne' => $vus[$email]]);
            } elseif (isset($emailsExistants[$email])) {
                $erreurs[] = __('Cette adresse e-mail est déjà utilisée par un compte Tahiry.');
            }
            if (mb_strlen($telephone) > 30) {
                $erreurs[] = __('Téléphone trop long.');
            }
            $numero = $i + 2; // numéro de ligne dans le fichier (l'en-tête est la ligne 1)
            if ($email !== '') {
                $vus[$email] ??= $numero;
            }

            // Agence (par nom, sans tenir compte des majuscules ni des accents)
            $agenceSaisie = in_array('agence', $colonnes, true) ? $champ('agence') : '';
            $agence = $agenceSaisie === '' ? null : $agences->first(fn ($a) => $this->cle($a->nom) === $this->cle($agenceSaisie));
            if ($agenceSaisie !== '' && ! $agence) {
                $erreurs[] = $agences->isNotEmpty()
                    ? __('Agence inconnue : « :agence » (agences : :agences).', ['agence' => $agenceSaisie, 'agences' => $agences->pluck('nom')->join(', ')])
                    : __('Agence inconnue : « :agence » (aucune agence créée dans Paramètres).', ['agence' => $agenceSaisie]);
            }

            // Rôle portail
            $roleSaisi = in_array('role', $colonnes, true) ? $champ('role') : '';
            $role = self::ROLES[$this->cle($roleSaisi)] ?? null;
            if (! $role) {
                $erreurs[] = __('Rôle inconnu : « :role » (utilisateur, administrateur ou facturation).', ['role' => $roleSaisi]);
            }

            // Accès aux outils : « code:rôle » séparés par « | »
            $acces = [];
            $outilsSaisis = in_array('outils', $colonnes, true) ? $champ('outils') : '';
            foreach (array_filter(array_map('trim', preg_split('/[|\/]+/', $outilsSaisis))) as $paire) {
                [$codeOutil, $roleOutil] = array_map(fn ($x) => trim($x), array_pad(preg_split('/[:=]/', $paire, 2), 2, ''));
                $outil = $outils->first(fn (Outil $o) => $this->cle($o->code) === $this->cle($codeOutil) || $this->cle($o->nom) === $this->cle($codeOutil));
                $roleNormalise = Str::of($roleOutil)->ascii()->lower()->replace([' ', '-'], '_')->toString();
                if (! $outil) {
                    $erreurs[] = __('Outil « :outil » non inclus dans votre abonnement.', ['outil' => $codeOutil]);
                } elseif (! in_array($roleNormalise, $outil->roles_json ?? [], true)) {
                    $erreurs[] = __('Rôle « :role » inconnu dans :outil (:roles).', ['role' => $roleOutil, 'outil' => $outil->nom, 'roles' => implode(', ', $outil->roles_json ?? [])]);
                } else {
                    $acces[$outil->code] = $roleNormalise;
                }
            }

            $lignes[] = [
                'numero' => $numero,
                'prenom' => $prenom,
                'nom' => $nom,
                'email' => $email,
                'telephone' => $telephone ?: null,
                'agence_id' => $agence?->id,
                'agence' => $agence?->nom,
                'role_portail' => $role ?? 'utilisateur',
                'acces' => $acces,
                'erreurs' => $erreurs,
            ];
        }

        // Limite de l'abonnement : au-delà des places restantes, les lignes valides sont refusées
        $places = $this->placesRestantes($organisation);
        if ($places !== null) {
            $rang = 0;
            foreach ($lignes as &$ligne) {
                if (! $ligne['erreurs'] && ++$rang > $places) {
                    $ligne['erreurs'][] = __('Limite de l’abonnement atteinte (:places place(s) restante(s)).', ['places' => $places]);
                }
            }
            unset($ligne);
        }

        return ['lignes' => $lignes, 'erreurGlobale' => null];
    }

    /**
     * Invite chaque ligne valide. Une ligne qui échoue (ex. compte créé entre-temps) n'empêche pas les suivantes.
     *
     * @return array<int, array> lignes complétées de « resultat » (invite | erreur | ignoree) et « detail »
     */
    public function importer(Utilisateur $acteur, array $lignes): array
    {
        @set_time_limit(300);
        $resultats = [];

        foreach ($lignes as $ligne) {
            if ($ligne['erreurs']) {
                $resultats[] = $ligne + ['resultat' => 'ignoree', 'detail' => implode(' ', $ligne['erreurs'])];

                continue;
            }

            try {
                $this->invitations->inviter($acteur, [
                    'prenom' => $ligne['prenom'], 'nom' => $ligne['nom'], 'email' => $ligne['email'], 'telephone' => $ligne['telephone'],
                    'agence_id' => $ligne['agence_id'], 'role_portail' => $ligne['role_portail'], 'acces' => $ligne['acces'],
                ]);
                $resultats[] = $ligne + ['resultat' => 'invite', 'detail' => __('Invitation envoyée.')];
            } catch (ValidationException $e) {
                $resultats[] = $ligne + ['resultat' => 'erreur', 'detail' => collect($e->errors())->flatten()->first()];
            } catch (Throwable $e) {
                report($e);
                $resultats[] = $ligne + ['resultat' => 'erreur', 'detail' => __('Erreur technique : réessayez pour cette ligne.')];
            }
        }

        $compte = collect($resultats)->countBy('resultat');
        JournalAudit::consigner('utilisateurs_importes', $acteur, $acteur->organisation, apres: [
            'invites' => $compte['invite'] ?? 0, 'erreurs' => $compte['erreur'] ?? 0, 'ignorees' => $compte['ignoree'] ?? 0,
        ]);

        return $resultats;
    }

    public function placesRestantes(Organisation $organisation): ?int
    {
        $limite = $organisation->abonnementEnVigueur?->limiteUtilisateurs();
        if ($limite === null) {
            return null;
        }

        return max(0, $limite - Utilisateur::where('organisation_id', $organisation->id)->whereIn('statut', ['actif', 'invite'])->count());
    }

    /** « Prénom » → « prenom », « E-mail » → « email », « Rôle portail » → « roleportail ». */
    private function cle(string $texte): string
    {
        return preg_replace('/[^a-z0-9]/', '', Str::of($texte)->ascii()->lower()->toString());
    }

    private function separateur(string $entete): string
    {
        $compte = [';' => substr_count($entete, ';'), ',' => substr_count($entete, ','), "\t" => substr_count($entete, "\t")];
        arsort($compte);

        return reset($compte) > 0 ? (string) array_key_first($compte) : ';';
    }

    /** Retire le BOM et convertit depuis Windows-1252 si le fichier n'est pas en UTF-8 (fichier enregistré par Excel). */
    private function enUtf8(string $contenu): string
    {
        $contenu = preg_replace('/^\xEF\xBB\xBF/', '', $contenu);

        return mb_check_encoding($contenu, 'UTF-8') ? $contenu : mb_convert_encoding($contenu, 'UTF-8', 'Windows-1252');
    }
}
