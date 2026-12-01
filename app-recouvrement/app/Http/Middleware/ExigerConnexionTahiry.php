<?php

namespace App\Http\Middleware;

use App\Services\Portail;
use App\Services\Revocations;
use Closure;
use Illuminate\Http\Request;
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
            $session->forget(['utilisateur', 'keycloak']);

            return response()->view('erreur', [
                'titre' => 'Accès désactivé',
                'message' => "Votre accès à l'outil Recouvrement a été désactivé par l'administrateur de votre organisation.",
            ], 403);
        }

        if (! $session->has('utilisateur') || $session->get('keycloak.expire_le', 0) <= time() + 10) {
            // Jeton absent ou expiré (5 min) : on repasse par Keycloak, sans formulaire si la session SSO est active
            $session->forget(['utilisateur', 'keycloak']);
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
            $session->forget(['utilisateur', 'keycloak']);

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

        // Disponibles pour les vues : liste des outils (sélecteur) et rôle confirmé par le portail
        $requete->attributes->set('outils_tahiry', $outils);
        $requete->attributes->set('organisation_tahiry', $this->portail->organisation);
        $requete->attributes->set('role_portail_outil', $cetOutil['role'] ?? null);

        return $suite($requete);
    }
}
