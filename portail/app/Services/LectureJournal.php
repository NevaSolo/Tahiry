<?php

namespace App\Services;

use App\Models\Abonnement;
use App\Models\DemandeAbonnement;
use App\Models\DemandeDemo;
use App\Models\Facture;
use App\Models\JournalAudit;
use App\Models\Outil;
use App\Models\Utilisateur;
use Illuminate\Support\Collection;

/**
 * Rend le journal d'audit lisible : libellé de l'action, cible (« Rado Andriana », « FAC-2026-0011 »…)
 * et détail en français. Utilisé par l'écran Journal d'audit et par l'export CSV (F-50).
 */
class LectureJournal
{
    /** Libellés et catégories des actions (seule source pour l'écran, les filtres et l'export). */
    public const ACTIONS = [
        'connexion' => ['Connexion', 'acces'],
        'connexion_refusee' => ['Connexion refusée', 'securite'],
        'deconnexion' => ['Déconnexion', 'acces'],
        'deconnexion_sso' => ['Déconnexion (depuis un autre outil)', 'acces'],
        'ouverture_outil' => ['Ouverture d’un outil', 'acces'],
        'utilisateur_modifie' => ['Rôle ou accès modifié', 'utilisateurs'],
        'utilisateur_desactive' => ['Compte désactivé', 'utilisateurs'],
        'utilisateur_reactive' => ['Compte réactivé', 'utilisateurs'],
        'invitation_envoyee' => ['Invitation envoyée', 'utilisateurs'],
        'invitation_renvoyee' => ['Invitation renvoyée', 'utilisateurs'],
        'invitation_annulee' => ['Invitation annulée', 'utilisateurs'],
        'invitation_acceptee' => ['Invitation acceptée', 'utilisateurs'],
        'demande_demo' => ['Demande de démonstration', 'abonnement'],
        'demande_abonnement' => ['Demande d’évolution d’abonnement', 'abonnement'],
        'alerte_echeance' => ['Alerte d’échéance envoyée', 'abonnement'],
        'facture_payee' => ['Facture payée', 'abonnement'],
        'facture_annulee' => ['Facture annulée', 'abonnement'],
        'factures_generees' => ['Facturation du mois lancée', 'abonnement'],
        'abonnement_attribue' => ['Abonnement attribué', 'abonnement'],
        'abonnement_raccourci' => ['Abonnement arrêté (changement d’offre)', 'abonnement'],
        'abonnement_suspendu' => ['Abonnement suspendu', 'abonnement'],
        'abonnement_reactive' => ['Abonnement réactivé', 'abonnement'],
        'abonnement_annule' => ['Abonnement annulé', 'abonnement'],
        'demande_suivie' => ['Suivi d’une demande', 'abonnement'],
        'outil_cree' => ['Outil ajouté au catalogue', 'administration'],
        'maintenance_planifiee' => ['Maintenance planifiée', 'administration'],
        'annonce_publiee' => ['Annonce publiée', 'administration'],
        'article_aide_cree' => ['Article d’aide créé', 'administration'],
        'article_aide_modifie' => ['Article d’aide modifié', 'administration'],
        'article_aide_supprime' => ['Article d’aide supprimé', 'administration'],
        'annonce_modifiee' => ['Annonce modifiée', 'administration'],
        'annonce_retiree' => ['Annonce retirée', 'administration'],
        'maintenance_annulee' => ['Maintenance annulée', 'administration'],
        'agence_creee' => ['Agence créée', 'utilisateurs'],
        'utilisateurs_importes' => ['Import CSV d’utilisateurs', 'utilisateurs'],
        'ticket_support_cree' => ['Demande d’assistance envoyée', 'autre'],
        'ticket_support_suivi' => ['Suivi d’une demande d’assistance', 'autre'],
        'agence_modifiee' => ['Agence modifiée', 'utilisateurs'],
        'agence_supprimee' => ['Agence supprimée', 'utilisateurs'],
        'outil_modifie' => ['Outil modifié', 'administration'],
        'secret_webhook_renouvele' => ['Secret de webhook renouvelé', 'securite'],
        'webhook_teste' => ['Webhook testé', 'administration'],
        'webhooks_relances' => ['Webhooks relancés', 'administration'],
        'offre_creee' => ['Offre créée', 'administration'],
        'offre_modifiee' => ['Offre modifiée', 'administration'],
        'journal_exporte' => ['Journal exporté', 'securite'],
        'organisation_creee' => ['Organisation créée', 'administration'],
        'organisation_modifiee' => ['Organisation modifiée', 'administration'],
        'organisation_suspendue' => ['Organisation suspendue', 'administration'],
        'organisation_reactivee' => ['Organisation réactivée', 'administration'],
        'double_authentification_retiree' => ['Double authentification retirée', 'securite'],
        'double_authentification_reinitialisee' => ['Double authentification réinitialisée', 'securite'],
    ];

    private const MOTIFS_REFUS = [
        'compte_inconnu' => 'compte inconnu',
        'compte_desactive' => 'compte désactivé',
        'organisation_suspendue' => 'organisation suspendue',
        'organisation_incoherente' => 'organisation incohérente',
        'identite_differente' => 'identité différente',
        'invitation_expiree' => 'invitation expirée',
    ];

    private const TYPES_DEMANDE = [
        'renouvellement' => 'renouvellement',
        'ajout_outil' => 'ajout d’outil',
        'changement_offre' => 'changement d’offre',
        'utilisateurs_supplementaires' => 'ajout d’utilisateurs',
    ];

    private const MOYENS_PAIEMENT = [
        'virement' => 'Virement', 'mvola' => 'MVola', 'orange_money' => 'Orange Money', 'especes' => 'Espèces', 'cheque' => 'Chèque',
    ];

    private const ROLES = [
        'admin_organisation' => 'Administrateur', 'facturation' => 'Facturation', 'utilisateur' => 'Utilisateur', 'super_admin' => 'Super-admin',
    ];

    /**
     * @param  Collection<int, JournalAudit>  $lignes  (relation « utilisateur » chargée)
     * @return array<int, array<string, mixed>>
     */
    public function presenter(Collection $lignes): array
    {
        $cibles = $this->chargerCibles($lignes);

        return $lignes->map(function (JournalAudit $l) use ($cibles) {
            [$libelle, $categorie] = self::ACTIONS[$l->action] ?? [$l->action, 'autre'];

            return [
                'id' => $l->id,
                'date' => $l->cree_le?->toIso8601String(),
                'auteur' => $l->utilisateur?->nom_complet ?? ($l->utilisateur_id ? 'Compte supprimé' : 'Système'),
                'auteurEmail' => $l->utilisateur?->email,
                'action' => $l->action,
                'libelle' => $libelle,
                'categorie' => $categorie,
                'cible' => $l->entite ? ($cibles[$l->entite][$l->entite_id] ?? "#{$l->entite_id} (supprimé)") : null,
                'detail' => $this->detail($l),
                'ip' => $l->ip,
                'navigateur' => $l->navigateur,
            ];
        })->all();
    }

    /** Noms lisibles des cibles, chargés en une requête par type d'élément. */
    private function chargerCibles(Collection $lignes): array
    {
        $parTable = $lignes->whereNotNull('entite')->groupBy('entite')->map(fn ($g) => $g->pluck('entite_id')->unique()->filter()->values());
        $cibles = [];

        foreach ($parTable as $table => $ids) {
            $cibles[$table] = match ($table) {
                'utilisateurs' => Utilisateur::whereIn('id', $ids)->get()->mapWithKeys(fn ($u) => [$u->id => $u->nom_complet]),
                'outils' => Outil::whereIn('id', $ids)->pluck('nom', 'id'),
                'factures' => Facture::whereIn('id', $ids)->pluck('numero', 'id'),
                'abonnements' => Abonnement::with('offre:id,nom')->whereIn('id', $ids)->get()
                    ->mapWithKeys(fn ($a) => [$a->id => "Abonnement {$a->offre->nom} (fin le {$a->fin_le->format('d/m/Y')})"]),
                'demandes_demo' => DemandeDemo::with('outil:id,nom')->whereIn('id', $ids)->get()
                    ->mapWithKeys(fn ($d) => [$d->id => 'Démonstration '.($d->outil?->nom ?? '')]),
                'demandes_abonnement' => DemandeAbonnement::whereIn('id', $ids)->get()
                    ->mapWithKeys(fn ($d) => [$d->id => 'Demande de '.(self::TYPES_DEMANDE[$d->type] ?? $d->type)]),
                default => collect(),
            };
            $cibles[$table] = collect($cibles[$table])->all();
        }

        return $cibles;
    }

    /** Détail de l'action en une phrase. */
    private function detail(JournalAudit $l): ?string
    {
        $avant = $l->avant_json ?? [];
        $apres = $l->apres_json ?? [];

        return match ($l->action) {
            'connexion' => ! empty($apres['premiere_connexion']) ? 'Première connexion' : null,
            'connexion_refusee' => 'Motif : '.(self::MOTIFS_REFUS[$apres['motif'] ?? ''] ?? ($apres['motif'] ?? 'inconnu')),
            'utilisateur_modifie' => $this->differences($avant, $apres),
            'invitation_envoyee' => trim(($apres['email'] ?? '').' · rôle '.(self::ROLES[$apres['role_portail'] ?? ''] ?? '').$this->listeAcces($apres['acces'] ?? [])),
            'invitation_renvoyee' => isset($apres['envoi']) ? "Envoi n° {$apres['envoi']}" : null,
            'invitation_annulee' => $avant['email'] ?? null,
            'demande_abonnement' => isset($apres['type']) ? 'Type : '.(self::TYPES_DEMANDE[$apres['type']] ?? $apres['type']) : null,
            'demande_demo' => isset($apres['outil']) ? "Outil : {$apres['outil']}" : null,
            'alerte_echeance' => isset($apres['jours_restants'])
                ? "Fin dans {$apres['jours_restants']} jour(s) · ".count($apres['destinataires'] ?? []).' destinataire(s)'
                : null,
            'facture_payee' => trim((self::MOYENS_PAIEMENT[$apres['moyen'] ?? ''] ?? ($apres['moyen'] ?? '')).(! empty($apres['reference']) ? ' · réf. '.$apres['reference'] : '')),
            'facture_annulee' => isset($apres['motif']) ? "Motif : {$apres['motif']}" : null,
            'factures_generees' => isset($apres['mois']) ? "{$apres['mois']} : {$apres['emises']} facture(s) émise(s)" : null,
            'abonnement_attribue' => isset($apres['offre']) ? "{$apres['offre']} du ".self::date($apres['debut_le']).' au '.self::date($apres['fin_le']) : null,
            'abonnement_raccourci' => isset($apres['fin_le']) ? ($apres['offre'] ?? '').' : fin le '.self::date($apres['fin_le']) : null,
            'abonnement_suspendu' => trim(($apres['offre'] ?? '').(isset($apres['motif']) ? " · motif : {$apres['motif']}" : '')),
            'abonnement_reactive', 'abonnement_annule' => $apres['offre'] ?? null,
            'outil_modifie', 'offre_modifiee' => 'Champs : '.implode(', ', array_keys(array_filter($apres, fn ($v, $k) => ($avant[$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH))),
            'webhook_teste' => ($apres['resultat'] ?? '') === 'livre' ? 'Reçu par l’outil' : 'Échec'.(isset($apres['code_http']) ? " (HTTP {$apres['code_http']})" : ''),
            'ticket_support_cree' => trim(($apres['reference'] ?? '').' · '.(\App\Models\TicketSupport::CATEGORIES[$apres['categorie'] ?? ''] ?? '')),
            'ticket_support_suivi' => ($apres['reference'] ?? '').(($avant['statut'] ?? null) !== ($apres['statut'] ?? null) ? ' · statut : '.($apres['statut'] ?? '') : ' · prise en charge'),
            'utilisateurs_importes' => ($apres['invites'] ?? 0).' invité(s), '.(($apres['erreurs'] ?? 0) + ($apres['ignorees'] ?? 0)).' ligne(s) non importée(s)',
            'agence_creee', 'agence_supprimee' => $apres['nom'] ?? null,
            'agence_modifiee' => trim(($avant['nom'] ?? '').' → '.($apres['nom'] ?? '')),
            'maintenance_planifiee' => isset($apres['debut_le']) ? ($apres['outil'] ?? '').' : du '.\Illuminate\Support\Carbon::parse($apres['debut_le'])->format('d/m/Y H:i').' au '.\Illuminate\Support\Carbon::parse($apres['fin_le'])->format('d/m/Y H:i') : null,
            'maintenance_annulee' => $apres['outil'] ?? null,
            'annonce_publiee', 'annonce_modifiee', 'annonce_retiree', 'article_aide_cree', 'article_aide_modifie', 'article_aide_supprime' => $apres['titre'] ?? null,
            'webhooks_relances' => ($apres['nombre'] ?? 0).' envoi(s)',
            'demande_suivie' => ($avant['statut'] ?? null) !== ($apres['statut'] ?? null)
                ? 'Statut : '.(self::STATUTS_DEMANDE[$avant['statut'] ?? ''] ?? ($avant['statut'] ?? '?')).' → '.(self::STATUTS_DEMANDE[$apres['statut'] ?? ''] ?? ($apres['statut'] ?? '?'))
                : 'Prise en charge par l’équipe Tahiry',
            'journal_exporte' => isset($apres['lignes']) ? "{$apres['lignes']} ligne(s) exportée(s)" : null,
            default => null,
        };
    }

    private const STATUTS_DEMANDE = [
        'nouvelle' => 'nouvelle', 'contactee' => 'contactée', 'demo_faite' => 'démo faite', 'gagnee' => 'gagnée', 'perdue' => 'perdue',
        'en_cours' => 'en cours', 'traitee' => 'traitée', 'refusee' => 'refusée',
    ];

    /** « 2026-12-24 » → « 24/12/2026 ». */
    private static function date(?string $iso): string
    {
        return $iso ? \Illuminate\Support\Carbon::parse($iso)->format('d/m/Y') : '?';
    }

    private function differences(array $avant, array $apres): ?string
    {
        $parties = [];

        if (($avant['role_portail'] ?? null) !== ($apres['role_portail'] ?? null)) {
            $parties[] = 'rôle : '.(self::ROLES[$avant['role_portail'] ?? ''] ?? '—').' → '.(self::ROLES[$apres['role_portail'] ?? ''] ?? '—');
        }

        $accesAvant = $avant['acces'] ?? [];
        $accesApres = $apres['acces'] ?? [];

        foreach (array_unique([...array_keys($accesAvant), ...array_keys($accesApres)]) as $outil) {
            $a = $accesAvant[$outil] ?? null;
            $b = $accesApres[$outil] ?? null;
            if ($a !== $b) {
                $parties[] = match (true) {
                    $a === null => "{$outil} : accès ajouté ({$b})",
                    $b === null => "{$outil} : accès retiré",
                    default => "{$outil} : {$a} → {$b}",
                };
            }
        }

        return $parties ? ucfirst(implode(' · ', $parties)) : null;
    }

    private function listeAcces(array $acces): string
    {
        return $acces ? ' · outils : '.collect($acces)->map(fn ($role, $outil) => "{$outil} ({$role})")->join(', ') : '';
    }
}
