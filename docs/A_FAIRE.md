# Tâches à venir

Point au 1er décembre 2026, fin de la journée 1. Référence des exigences : [CDC_Portail_Tahiry.pdf](CDC_Portail_Tahiry.pdf).

## Réalisé le 1er décembre 2026

- Environnement Docker de développement (MySQL, PostgreSQL, Keycloak, Redis, Mailpit, Adminer).
- Realm Keycloak `tahiry` versionné : clients `portail` et `app-recouvrement`, rôles, comptes de test.
- Thème de connexion Keycloak aux couleurs Tahiry (maquette 1).
- Portail : base de données en français, connexion SSO, déconnexion globale, lanceur (maquettes 2 et 3),
  demandes de démo, API `/api/me` et `/api/me/apps` protégée par jeton Keycloak, 25 tests automatiques.
- Outil Recouvrement minimal : connexion SSO sans ressaisie, vérification des droits auprès du portail,
  sélecteur d'applications (maquette 6).

## Priorité 1 : demain

| # | Tâche | Exigences | Remarque |
|---|---|---|---|
| 1 | **Écran Utilisateurs** : liste, invitation par e-mail (lien 72 h, Mailpit), rôle portail et rôle par outil, désactivation | F-20 à F-23, maquette 4 | Crée aussi le compte dans Keycloak (API d'administration) |
| 2 | **Synchronisation portail → Keycloak** des accès aux outils (rôles des clients) | — | Aujourd'hui les rôles d'outil existent à deux endroits (`acces_outils` et Keycloak) : le portail doit devenir la seule source |
| 3 | **Composant `ui-commune`** : sélecteur d'applications en Web Component, chargé par le portail et tous les outils | F-72 | Remplace la version Blade de l'outil Recouvrement |
| 4 | **Tests automatiques de l'outil Recouvrement** (connexion, refus d'accès, déconnexion SSO) | — | Seul le scénario navigateur le couvre aujourd'hui |

## Priorité 2 : cette semaine

| # | Tâche | Exigences |
|---|---|---|
| 5 | Écran Abonnements et factures (PDF avec NIF / STAT, alertes J-30, J-7, J-1) | F-30 à F-34, maquette 5 |
| 6 | Écran Journal d'audit (filtres, export CSV) | F-50 |
| 7 | Double authentification obligatoire pour les administrateurs (Keycloak) | F-03 |
| 8 | Webhooks portail → outils (utilisateur désactivé, abonnement expiré) | F-73 |
| 9 | Back-office éditeur : organisations, catalogue, offres, demandes de démo | F-60 à F-64, maquette 8 |

## Points relevés pendant la journée

- Une carte « Bientôt disponible » ne réagit pas au clic, et le lien `?outil=<code>` n'ouvre aucune fiche pour un
  outil déjà actif : à revoir quand les outils correspondants existeront.
- Synchroniser la fin de session : si la session Keycloak expire seule, le portail garde la sienne jusqu'à sa propre
  expiration (2 h dans les deux cas aujourd'hui).
- Thème Keycloak : langue malgache (traduction d'environ 150 textes), vrai lien d'aide WhatsApp (`lienAide`),
  connexion par code SMS (extension et fournisseur à choisir).
- Passer à PHP 8.3+ (recommandé par le cahier des charges ; PHP 8.2 installé aujourd'hui).
- Avant toute mise en recette : remplacer les secrets `_dev_a_changer`, ajouter Traefik et HTTPS, sauvegardes.
- Taille du JavaScript du portail : 154 Ko compressé (objectif < 300 Ko) : surveiller avec l'ajout des écrans.
