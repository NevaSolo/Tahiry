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

## Réalisé ensuite

- ✅ **Écran Utilisateurs** (F-20, F-22, F-23, maquette 4) : liste, filtres, rôle portail et rôles par outil,
  désactivation et réactivation, règles (dernier administrateur, limite de l'abonnement), 16 tests.
- ✅ **Invitations** (F-21) : création du compte local « invité » et du compte Keycloak sans mot de passe, e-mail
  Keycloak « choisir mon mot de passe » valable 72 h, renvoi, annulation, activation à la première connexion,
  14 tests. Nouveau client Keycloak technique `portail-admin` (gestion des utilisateurs uniquement).

- ✅ **Synchronisation portail → Keycloak** (F-23) : rôles portés par des groupes Keycloak, tâche en file d'attente
  à chaque modification et connexion, désactivation = compte Keycloak désactivé + sessions fermées, commande
  `tahiry:synchroniser-keycloak`, revendication `groupes` (chemins complets) dans les jetons, 13 tests.

- ✅ **Sélecteur d'applications commun** (F-72, maquette 6) : composant web `<tahiry-selecteur>` sans dépendance
  (`ui-commune/`), publié par le portail sous `/ui/`, utilisé par le portail (React) et l'outil Recouvrement (Blade).
  Ouvertures d'outils toujours via le portail (journal d'audit). Clavier, mobile, contrôle des URL reçues.

- ✅ **Tests de l'outil Recouvrement** : 22 tests (connexion, retour Keycloak, jeton expiré, droits confirmés par le
  portail, portail en erreur ou injoignable, déconnexions, CSRF, sélecteur). Défaut corrigé : portail arrêté → erreur
  500 brute au lieu de la page « Portail Tahiry injoignable ».

## Priorité 1 : prochaine séance

| # | Tâche | Exigences | Remarque |
|---|---|---|---|
| 2 bis | **E-mail d'invitation aux couleurs Tahiry** (thème d'e-mail Keycloak) | F-21 | L'e-mail actuel est le modèle Keycloak par défaut : objet « Mettre à jour votre compte » |
| 2 ter | **Comptes de démo sans compte Keycloak** (Fara, Nirina, Mamy) : leur envoyer une invitation, ou une commande pour créer les comptes manquants | — | Ils n'existent que dans le portail |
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
