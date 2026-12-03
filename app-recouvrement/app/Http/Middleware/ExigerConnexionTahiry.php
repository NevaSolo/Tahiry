<?php

namespace App\Http\Middleware;

use App\Models\Agent;
use App\Services\Contexte;
use App\Services\Portail;
use App\Services\Revocations;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protège les pages de l'outil :
 * 1. l'utilisateur doit être connecté (sinon connexion unique Keycloak, transparente s'il l'est déjà au portail) ;
 * 2. son jeton doit être encore valide (sinon reconnexion silencieuse) ;
 * 3. le portail doit confirmer que cet outil est souscrit ET attribué à l'utilisateur.
 */
class ExigerConnexionTahiry
{
    public function __construct(private readonly Portail $portail, private readonly Revocations $revocations) {}

    public function handle(Request $requete, Closure $suite): Response
    {
        $session = $requete->session();

        // Accès coupé par un webhook du portail (désactivation, accès retiré) : immédiat, sans attendre le portail
        $sub = $session->get('utilisateur.identifiant');
        if ($sub && $this->revocations->revocation($sub)) {
            $session->forget(['utilisateur', 'keycloak', 'profil']);

            return response()->view('erreur', [
                'titre' => 'Accès désactivé',
                'message' => "Votre accès à l'outil Recouvrement a été désactivé par l'administrateur de votre organisation.",
            ], 403);
        }

        if (! $session->has('utilisateur') || $session->get('keycloak.expire_le', 0) <= time() + 10) {
            // Jeton absent ou expiré (5 min) : on repasse par Keycloak, sans formulaire si la session SSO est active
            $session->forget(['utilisateur', 'keycloak', 'profil']);
            $session->put('url.intended', $requete->fullUrl());

            return redirect()->route('connexion');
        }

        try {
            $outils = $this->portail->outils($session->get('keycloak.access_token'));
        } catch (RuntimeException) {
            return response()->view('erreur', [
                'titre' => 'Portail Tahiry injoignable',
                'message' => 'Impossible de vérifier vos droits pour le moment. Réessayez dans quelques instants.',
            ], 503);
        }

        if ($outils === null) {
            $session->forget(['utilisateur', 'keycloak', 'profil']);

            return redirect()->route('connexion');
        }

        $cetOutil = $this->portail->cetOutil($outils);

        if (($cetOutil['etat'] ?? null) !== 'actif') {
            return response()->view('erreur', [
                'titre' => 'Accès non autorisé',
                'message' => ($cetOutil['etat'] ?? null) === 'non_souscrit'
                    ? "L'outil Recouvrement n'est pas inclus dans l'abonnement de votre organisation."
                    : "L'outil Recouvrement ne vous a pas été attribué. Demandez l'accès à l'administrateur de votre organisation.",
            ], 403);
        }

        // Profil (organisation, agences, agence de la personne) : relu auprès du portail toutes les 10 minutes
        $profil = $session->get('profil');
        if (! $profil || ($profil['lu_le'] ?? 0) < time() - self::DUREE_PROFIL) {
            try {
                $donnees = $this->portail->profil($session->get('keycloak.access_token'));
            } catch (RuntimeException) {
                return response()->view('erreur', [
                    'titre' => 'Portail Tahiry injoignable',
                    'message' => 'Impossible de vérifier vos droits pour le moment. Réessayez dans quelques instants.',
                ], 503);
            }
            if ($donnees === null) {
                $session->forget(['utilisateur', 'keycloak', 'profil']);

                return redirect()->route('connexion');
            }
            $profil = [
                'organisation' => $donnees['organisation']['code'] ?? '',
                'nom_organisation' => $donnees['organisation']['nom'] ?? '',
                'agences' => array_values($donnees['organisation']['agences'] ?? []),
                'agence' => $donnees['agence'] ?? null,
                // Langue choisie dans le portail (menu du compte) : l'outil s'affiche dans la même langue
                'langue' => in_array($donnees['langue'] ?? null, self::LANGUES, true) ? $donnees['langue'] : 'fr',
                // Coordonnées de l'organisation (en-tête des lettres de relance)
                'coordonnees' => array_intersect_key($donnees['organisation'] ?? [], array_flip(['adresse', 'telephone', 'email', 'nif', 'stat', 'logo'])),
                'lu_le' => time(),
            ];
            $session->put('profil', $profil);
            $rafraichi = true;
        }

        if ($profil['organisation'] === '') {
            return response()->view('erreur', [
                'titre' => 'Accès non autorisé',
                'message' => "Votre compte n'est rattaché à aucune organisation.",
            ], 403);
        }

        $contexte = new Contexte(
            organisation: $profil['organisation'],
            nomOrganisation: $this->portail->organisation ?? $profil['nom_organisation'],
            identifiant: $session->get('utilisateur.identifiant'),
            nom: $session->get('utilisateur.nom') ?: ($session->get('utilisateur.email') ?? ''),
            email: $session->get('utilisateur.email'),
            role: $cetOutil['role'] ?? null, // rôle confirmé par le portail
            agence: $profil['agence'],
            agences: $profil['agences'],
            coordonnees: $profil['coordonnees'] ?? [],
            langue: $profil['langue'] ?? 'fr',
        );
        app()->instance(Contexte::class, $contexte);
        app()->setLocale($contexte->langue);
        \Carbon\Carbon::setLocale($contexte->langue);
        \Carbon\CarbonImmutable::setLocale($contexte->langue);

        if (isset($rafraichi)) {
            Agent::rattacher($contexte);
        }

        // Disponibles pour toutes les vues : sélecteur d'applications et personne connectée
        $requete->attributes->set('outils_tahiry', $outils);
        $requete->attributes->set('organisation_tahiry', $contexte->nomOrganisation);
        $requete->attributes->set('role_portail_outil', $contexte->role);
        View::share(['outils' => $outils, 'organisation' => $contexte->nomOrganisation, 'contexte' => $contexte]);

        return $suite($requete);
    }

    private const DUREE_PROFIL = 600;

    /** Langues de l'interface (le portail propose le français et le malagasy). */
    private const LANGUES = ['fr', 'mg'];
}
