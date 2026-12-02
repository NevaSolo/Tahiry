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
| ✅ | **E-mails aux couleurs Tahiry** (invitation, mot de passe oublié) et lien « mot de passe oublié » porté à 30 min | F-21 | Thème d'e-mail Keycloak `tahiry` |
| ✅ | **Comptes de démo Fara, Nirina, Mamy** créés dans Keycloak (realm versionné) et synchronisés | — | Mamy est désactivée, comme dans le portail |
| 3 | **Composant `ui-commune`** : sélecteur d'applications en Web Component, chargé par le portail et tous les outils | F-72 | Remplace la version Blade de l'outil Recouvrement |
| 4 | **Tests automatiques de l'outil Recouvrement** (connexion, refus d'accès, déconnexion SSO) | — | Seul le scénario navigateur le couvre aujourd'hui |

## Priorité 2 : cette semaine

| # | Tâche | Exigences |
|---|---|---|
| 5 | ✅ Écran Abonnements (offre, outils, période, utilisateurs, historique, demandes d'évolution) · ✅ Factures (numérotation continue FAC-AAAA-NNNN, prorata, TVA, factures figées, génération mensuelle planifiée, écran Facturation, paiement en ligne de commande) · ✅ Factures en PDF (montant en lettres, tampon payée/annulée, filigrane de démonstration) · ✅ Alertes d'échéance J-30/J-7/J-1 par e-mail (sans doublon, rattrapage, ignorées si renouvellement enregistré) et message de fermeture dans le lanceur | F-30 à F-34, maquette 5 |
| 6 | ✅ Écran Journal d'audit (filtres personne / action / période, lignes lisibles en français, export CSV compatible Excel, purge automatique après 12 mois) | F-50 |
| 7 | ✅ Double authentification : obligatoire pour les administrateurs (parcours Keycloak `navigateur-tahiry`), facultative sinon, page « Sécurité du compte » (activer, remplacer, retirer, changer de mot de passe), réinitialisation par un administrateur | F-03 |
| 8 | ✅ Webhooks portail → outils : user.disabled / user.enabled / user.access_changed / subscription.expired, signés HMAC-SHA256, horodatés, nouvelles tentatives, réception et coupure immédiate dans l'outil Recouvrement ([docs/WEBHOOKS.md](WEBHOOKS.md)) | F-73 |
| 9 | Back-office éditeur (`/admin`, super-admin uniquement) : ✅ lot 1 tableau de bord (organisations, utilisateurs, revenu mensuel, à encaisser, retards, renouvellements, demandes, webhooks en échec) et organisations (liste, création avec groupe Keycloak, fiche, modification, suspension / réactivation, invitation du premier administrateur) · ✅ lot 2 abonnements (attribuer, renouveler à la suite, changer d'offre en cours de période, suspendre / réactiver, annuler s'il n'est pas facturé ; jamais deux abonnements actifs qui se chevauchent) et factures (toutes organisations, filtres, saisie des paiements, annulation motivée, facturation du mois sans doublon, PDF) · ✅ lot 3 demandes (écran « Demandes » avec pastille des nouvelles, e-mail à l'équipe à chaque demande, prise en charge, statuts, note interne jamais montrée au client, réponse au client affichée dans son espace et envoyée par e-mail, formulaire d'abonnement prérempli depuis la demande et clôture automatique à l'enregistrement) · ✅ lot 4 catalogue (outils : ajout, modification, rôles avec création des groupes Keycloak, rôle attribué non supprimable, secret de webhook généré et affiché une fois, test immédiat ; offres : prix, cycle, limite, outils inclus, retrait) et écran Webhooks (abandonnés, en attente, livrés, relance unitaire ou par outil) | F-60 à F-64, maquette 8 |
| 10 | ✅ Support (F-41) : demandes d'assistance (catégorie, outil, « bloquant », capture jointe ou collée avec Ctrl+V, PDF), fil d'échange, clôture et réouverture par le client, lien WhatsApp / téléphone / e-mail ; côté équipe : écran Support du back-office (pastille, bloquantes d'abord, prise en charge, statuts, notes internes invisibles du client), e-mails dans les deux sens · ✅ Paramètres (F-20, F-24) : profil de l'organisation (raison sociale, NIF, STAT, contacts, fuseau horaire transmis aux outils), logo affiché dans l'en-tête (stockage privé), agences (création, renommage, suppression refusée si des utilisateurs y sont rattachés) | F-20, F-24, F-41 |
| 11 | ✅ F-71 API de droits `GET /api/organizations/{code}/entitlements` (jeton utilisateur limité à son organisation, ou compte de service d'un outil limité à cet outil ; `acces_ouvert`, abonnement, limites ; [docs/API_OUTILS.md](API_OUTILS.md)) · ✅ F-40 Centre de notifications (cloche avec pastille et menu, historique, alimentée par : échéances, nouvelles factures, réponses du support, demandes traitées, invitations acceptées ; côté équipe : nouvelles demandes et messages du support ; purge mensuelle) | F-40, F-71 |
| 12 | ✅ F-14 État des outils (contrôle de santé chaque minute, indisponible après 2 échecs, incidents et alertes à l'équipe par e-mail et cloche, disponibilité sur 30 jours ; maintenances planifiées depuis l'écran Supervision : administrateurs prévenus, bandeau 72 h avant, outil bloqué pendant la fenêtre ; pastille En ligne / Indisponible / Maintenance sur les cartes) | F-14 |
| 13 | ✅ F-13 Favoris et réorganisation (étoile sur les outils utilisables, section « Favoris » en tête, mode « Réorganiser » par glisser-déposer ou flèches ↑ ↓, ordre mémorisé par utilisateur et repris par le sélecteur d'applications des outils, retour à l'ordre par défaut) | F-13 |
| 14 | ✅ F-25 Import CSV des utilisateurs (modèle prérempli, séparateur « ; » ou « , », fichiers Excel Windows-1252, en-têtes souples ; aperçu ligne par ligne sans effet : e-mail invalide, en double ou déjà utilisé, agence, rôle ou outil inconnu, limite de l'abonnement ; invitations des lignes valides avec les règles habituelles, rapport CSV ; 100 lignes par fichier) | F-25 |
| 15 | ✅ F-15 Annonces (écran « Annonces » du back-office : niveau information / nouveauté / important, lien interne ou https, période d'affichage, ciblage par organisations et par rôles, aperçu ; bandeau sur le lanceur que chacun peut masquer ; envoi dans la cloche au début de l'affichage, y compris pour une annonce programmée, sans doublon ; retrait) | F-15 |
| 16 | ✅ SMS, pilote « journal » (F-21, F-31) : envoi indépendant du fournisseur (`SMS_PILOTE`), en développement les SMS sont écrits dans `storage/logs/sms.log` (numéro, texte, nombre de SMS facturés, encodage) ; numéros mobiles malgaches normalisés (032, 033, 034, 037, 038, 039 → +261…), fixes ignorés ; SMS d'invitation et de renvoi (« ouvrez l'e-mail envoyé à t***@… », le lien reste dans l'e-mail Keycloak) ; alertes d'échéance J-30 / J-7 / J-1 aussi par SMS aux destinataires qui ont un mobile ; textes limités à un seul SMS (160 caractères GSM) | F-21, F-31 |
| 17 | ⏸️ Fournisseur SMS réel : **abandonné le 02/12/2026** (pas de fournisseur gratuit ; coût par SMS non retenu). Les SMS restent écrits dans `storage/logs/sms.log` par le pilote « journal », sans envoi réel. Pour reprendre : une classe qui implémente `App\Sms\Expediteur`, déclarée dans `AppServiceProvider` (pistes : API SMS Orange Madagascar, agrégateur, ou téléphone Android passerelle) | F-21, F-31 |
| 18 | ✅ F-80 malgache, lot 1 : choix de la langue par utilisateur (menu du compte, colonne `langue`, recopiée dans l'attribut `locale` de Keycloak), dictionnaire `portail/lang/mg.json` (clé = texte français, même fichier pour `__()` en PHP et `t()` en React ; un texte non traduit reste en français), menu, en-tête, cloche, lanceur et fiches d'outils traduits ; page de connexion Keycloak et e-mails d'invitation / mot de passe oublié en malagasy (`messages_mg.properties`, 113 + 21 textes) ; un test vérifie que chaque texte passé à `t()` a sa traduction et garde ses paramètres | F-80 |
| 19 | ✅ F-80 malgache, lot 2 : écrans Utilisateurs (liste, panneau, invitation, import CSV), Abonnements (dont la fenêtre de demande d'évolution), Factures et Support ; messages du serveur côté client (succès et erreurs, validations propres aux écrans, erreurs de l'import, catégories de support) et règles génériques `lang/mg/validation.php` (une règle non traduite s'affiche en français) ; les tests vérifient aussi chaque `__()` du serveur et les libellés passés par variable | F-80 |
| 19 bis | F-80 lot 3 : écrans Paramètres, Notifications, Journal, Sécurité du compte ; lignes du journal d'audit, titres des notifications, e-mails Laravel, factures PDF ; sélecteur d'applications `ui-commune` ; back-office (peut rester en français) | F-80 |
| 20 | Faire relire toutes les traductions malgaches par une personne de langue maternelle (portail et Keycloak) avant la mise en production | F-80 |
| 21 | Suite du tableau : F-42 FAQ · F-35 paiement en ligne | F-42, F-35 |
| 22 | Diagnostic d'un utilisateur dans le back-office (remplace F-65) : pour une personne donnée, rôle portail, rôles par outil, outils qu'elle peut ouvrir et pourquoi (abonnement, maintenance, compte désactivé), dernière connexion, double authentification ; en lecture seule | F-65 |
| — | ~~F-65 emprunt d'identité~~ : **écarté le 02/12/2026**. Risqué pour des institutions financières (accès aux données du client dans les outils, audit, Keycloak) pour un gain faible : le diagnostic (ligne 22) et les captures jointes au support suffisent | F-65 |

## Points relevés pendant la journée

- Une carte « Bientôt disponible » ne réagit pas au clic, et le lien `?outil=<code>` n'ouvre aucune fiche pour un
  outil déjà actif : à revoir quand les outils correspondants existeront.
- Synchroniser la fin de session : si la session Keycloak expire seule, le portail garde la sienne jusqu'à sa propre
  expiration (2 h dans les deux cas aujourd'hui).
- Thème Keycloak : vrai lien d'aide WhatsApp (`lienAide`),
  connexion par code SMS (extension et fournisseur à choisir), y compris comme alternative à l'application d'authentification pour la 2FA.
- Passer à PHP 8.3+ (recommandé par le cahier des charges ; PHP 8.2 installé aujourd'hui).
- Avant toute mise en recette : remplacer les secrets `_dev_a_changer`, ajouter Traefik et HTTPS, sauvegardes.
- Production : lancer le planificateur (`php artisan schedule:work` ou cron `schedule:run` ; en développement, `composer dev` le lance désormais) — indispensable aussi au contrôle de santé des outils chaque minute — pour la génération des factures le 1er du mois et les alertes d'échéance chaque matin à 7 h (et la purge du journal le 2 du mois, la vérification des abonnements expirés chaque nuit). `composer dev` ne le lance pas.
- Avoirs pour les factures payées à rectifier (une facture payée ne peut pas être annulée). Changement d'offre en cours de mois : le back-office signale la facture à revoir, il faut l'annuler puis relancer la facturation du mois (deux factures au prorata) ; à automatiser si c'est fréquent.
- Suspension d'un abonnement : les outils se ferment par l'API du portail (vérifiée à chaque ouverture), sans webhook dédié ; ajouter un événement `subscription.suspended` si un outil doit couper les sessions déjà ouvertes.
- Demandes : relance automatique si une demande reste « nouvelle » plus de 24 h ouvrées (engagement affiché au client), et historique des échanges (aujourd'hui : une seule note interne par demande). Les demandes de démonstration n'ont pas de réponse visible côté client.
- Les e-mails (alertes, demandes, invitations de synchronisation) et les webhooks passent par la file d'attente : en développement, lancer le portail avec `composer dev` (inclut `queue:listen`), sinon rien ne part.
- Support : pas encore de délai de réponse mesuré ni de relance si une demande « à traiter » dépasse 24 h ouvrées ; FAQ et guides (F-42) à écrire ; les réponses arrivent aussi dans la cloche (F-40). Coordonnées du support fictives (`TAHIRY_SUPPORT_*`).
- Paramètres : le logo n'apparaît pas encore sur les factures PDF ni dans les outils ; contacts multiples (direction, facturation) à prévoir si besoin. Le test navigateur a laissé chez IMF Fanilo un logo de démonstration, l'agence « Toamasina » et la demande d'assistance SUP-00001 (résolue).
- Taille des fichiers envoyés : PHP limite aujourd'hui à 2 Mo (`upload_max_filesize = 2M` dans le php.ini de WAMP). Le portail s'aligne automatiquement (pièces jointes du support annoncées à 2 Mo au lieu de 5 Mo). En recette et en production : `upload_max_filesize = 8M`, `post_max_size = 10M` (et `client_max_body_size 10m` si Nginx).
- Supervision : renseigner l'adresse de santé (`/up` pour un outil Laravel) de chaque nouvel outil dans le catalogue ; les outils sans adresse apparaissent « Non surveillé ». Page de statut publique (status.tahiry.mg) envisageable plus tard.
- Envoi des factures par e-mail au client (aujourd'hui : consultables et téléchargeables dans le portail seulement).
- Centre de notifications dans le portail (cloche, F-40) : les alertes d'échéance n'y apparaissent pas encore (e-mail uniquement).
- ✅ Pages d'erreur 403 / 404 / 419 / 429 / 500 / 503 en français et en malagasy aux couleurs Tahiry (`portail/resources/views/errors`, autonomes : sans JavaScript ni base de données). Pendant une navigation Inertia : rechargement en pleine page (lecture) ou retour à l'écran avec un message (formulaire). En production, garder `APP_DEBUG=false` (sinon l'erreur 500 affiche le détail technique). Outil Recouvrement : mêmes pages en français aux couleurs de l'outil, avec « Retour au portail » ; les webhooks (`api/*`) gardent des erreurs JSON.
- Coordonnées de l'éditeur et moyens de paiement fictifs dans `portail/config/tahiry.php` : à remplacer (variables `TAHIRY_EDITEUR_*`, `TAHIRY_PAIEMENT_*`) avant toute facture réelle.
- Nouvel outil : son client de connexion (OIDC) se déclare encore à la main dans Keycloak ; le compte technique du portail n'a volontairement pas le droit de gérer les clients. Pas de suppression d'outil ni d'offre (statut « inactif » / offre retirée). Le test du lot 4 a laissé l'outil inactif « Outil de test E2E » (`test-e2e`) et ses groupes Keycloak.
- Taille du JavaScript du portail : 182 Ko compressé (objectif < 300 Ko) : surveiller avec l'ajout des écrans (découpage par page possible avec `import()`).
- Journal d'audit : une action concernant une organisation est rangée dans le journal de cette organisation (même faite par le super-admin), sinon dans celui de l'auteur. Le super-admin n'a pas encore de vue du journal de toutes les organisations.
- Organisation de démo « IMF Soa Mahery » créée par les tests navigateur du back-office : invitation de Lova, abonnement Pack Entreprise du 01/12/2026 au 30/11/2027, facture FAC-2026-0013 marquée payée (MVola fictif). Le test du lot 3 a aussi laissé chez IMF Fanilo une demande de démo KYC (contactée) et une demande « +5 utilisateurs » traitée. À garder comme exemple ou à supprimer (pas encore de suppression d'organisation dans l'écran ; une facture ne se supprime jamais, elle s'annule).
- SMS : le portail ne peut pas mettre le lien d'activation dans le SMS d'invitation (Keycloak le crée et l'envoie par e-mail seulement) ; une invitation sans adresse e-mail demanderait une extension Keycloak. Le téléphone saisi n'est pas validé : un numéro fixe ou mal saisi est accepté mais ne reçoit pas de SMS (à signaler dans le formulaire si besoin). Pas encore de choix « recevoir les SMS » par utilisateur.
- Langues : un Keycloak déjà installé ne relit pas le realm ; pour ajouter le malagasy sans le réimporter : `kcadm.sh update realms/tahiry -s 'supportedLocales=["fr","en","mg"]'` (fait sur le poste de développement le 02/12/2026). La langue choisie sur la page de connexion Keycloak n'est pas reprise par le portail : c'est le choix fait dans le portail qui fait foi et qui est recopié dans Keycloak. Dates en chiffres (24/12/2026) identiques dans les deux langues ; temps relatif (« 5 minitra lasa ») et périodes de maintenance traduits à la main dans `format.js`.
