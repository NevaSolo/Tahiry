# Pilote avec une IMF : mise en route et liste de contrôle

Ce guide sert à l'équipe Tahiry pour accueillir la première institution réelle sur l'outil Recouvrement, puis la suivre pendant quatre semaines. Il suppose la plateforme installée et contrôlée ([MISE_EN_SERVICE.md](MISE_EN_SERVICE.md)).

## 1. Avant la première réunion

À demander à l'IMF :

- [ ] **Raison sociale, NIF, STAT, adresse, téléphone, e-mail de contact et logo.** Le logo est un PNG ou JPG, il figure en tête des lettres et des échéanciers.
- [ ] **Liste des agences** (nom, région).
- [ ] **Liste des personnes à inviter** : prénom, nom, e-mail professionnel, mobile, agence, rôle. Prévoir :
  - un **administrateur d'organisation**, qui gère les comptes ;
  - au moins un **superviseur** recouvrement ;
  - les **agents**.
- [ ] **Un export récent des impayés** depuis leur logiciel bancaire (Excel ou CSV). Il faut au minimum :
  - le numéro de prêt ;
  - le nom du client ;
  - le montant impayé ;
  - les jours de retard, ou la date du premier impayé.

  Les colonnes sont reconnues sous leurs noms usuels : n° prêt, CRD, encours, chargé de prêt… Le modèle se télécharge dans *Imports > Télécharger le modèle*.
- [ ] **Leurs règles actuelles** :
  - délais de relance ;
  - tranches de retard suivies ;
  - quand ils envoient une mise en demeure ;
  - texte de leurs lettres, s'ils en ont.
- [ ] **Accord écrit sur les données personnelles.** L'IMF reste responsable de ses données clients. Tahiry les héberge et ne les utilise pas à d'autres fins. Les pièces des dossiers régularisés sont effacées après 90 jours.

## 2. Ouverture du compte (équipe Tahiry, 30 min)

Dans le portail, en super-admin :

1. **Back-office > Organisations > + Nouvelle organisation** : coordonnées et logo de l'IMF, puis ses agences.
2. Sur la fiche de l'organisation, **attribuer un abonnement**. Pour le pilote : offre « Recouvrement », gratuit pendant la durée convenue, avec une date de fin.
3. **Inviter l'administrateur d'organisation.** Il reçoit l'e-mail « choisir mon mot de passe », valable 72 h. À sa première connexion, Keycloak lui demande la double authentification : prévoir son téléphone avec Google Authenticator, Microsoft Authenticator ou FreeOTP.
4. Avec lui, en visio ou sur place, **inviter les superviseurs et les agents**, rôle Recouvrement inclus.

> Si une invitation n'arrive pas : vérifier les indésirables, puis *Utilisateurs > Renvoyer l'invitation*. Côté serveur, voir « Invitations non reçues » dans MISE_EN_SERVICE.md.

## 3. Réglage de l'outil (avec le superviseur, 1 h)

Dans l'outil Recouvrement, en administrateur :

1. **Paramètres > Règles** : reporter leurs délais (promesse, relance), leurs tranches de retard et leur escalade (appel, relance 1, relance 2, mise en demeure, signalement).
2. **Paramètres > Lettres** : adapter le texte de chaque modèle et vérifier l'**aperçu PDF** (logo, coordonnées, signature).
3. **Imports** : charger leur export d'impayés.
   - Relire l'aperçu : lignes rejetées, agents ou agences inconnus.
   - Corriger le fichier si besoin, puis valider.
4. **Affecter les dossiers** aux agents, ou laisser la colonne « agent » de l'import le faire.
5. Ouvrir trois dossiers au hasard avec le superviseur et comparer avec leur logiciel :
   - montant impayé ;
   - jours de retard ;
   - tranche ;
   - échéancier.

## 4. Formation des agents (1 h 30, sur place de préférence)

Sur leurs propres dossiers, chaque agent fait au moins une fois :

- [ ] se connecter depuis le portail et ouvrir l'outil Recouvrement ;
- [ ] parcourir la **file du jour** : comprendre pourquoi chaque dossier y est ;
- [ ] noter un **appel** et son résultat ;
- [ ] enregistrer une **promesse de paiement** ;
- [ ] noter une **visite**, photo comprise ;
- [ ] **imprimer une lettre** de relance ;
- [ ] **imprimer l'échéancier** à remettre au client ;
- [ ] suivre l'**action proposée** sur la fiche d'un dossier ;
- [ ] lire l'**e-mail du matin**, reçu vers 06:30.

Le superviseur, en plus :

- [ ] lit le **tableau de bord** ;
- [ ] réaffecte un dossier ;
- [ ] relance un import mis à jour ;
- [ ] contrôle les promesses rompues.

## 5. Suivi pendant le pilote (4 semaines)

**Rythme d'import** : convenir avec l'IMF d'un import au moins hebdomadaire, idéalement quotidien. Les paiements et régularisations ne sont constatés qu'à l'import suivant.

| Quand | Quoi | Qui |
|---|---|---|
| Chaque matin, semaine 1 | `recouvrement:verifier-installation` sans erreur. L'e-mail du matin est arrivé chez un agent témoin. | Tahiry |
| Fin de semaine 1 | Point de 30 min : blocages, vocabulaire, règles à ajuster | Tahiry + superviseur |
| Chaque semaine | Nouvel import. Comparer le total des impayés avec leur logiciel (écart attendu : 0). | Superviseur |
| Semaines 2 et 3 | Relever les demandes et défauts dans le back-office (*Support*). Corriger, puis déployer avec `deployer.sh`. | Tahiry |
| Fin de semaine 4 | Bilan (§ 6) et décision de poursuite | Tahiry + direction de l'IMF |

**Indicateurs à relever chaque semaine** (tableau de bord de l'outil) :

- nombre de dossiers ;
- montant impayé ;
- part des dossiers « jamais relancés » ;
- promesses tenues et rompues ;
- montant régularisé ;
- nombre d'agents actifs.

## 6. Critères de réussite du pilote

- [ ] Tous les agents se connectent sans aide, double authentification comprise.
- [ ] Les montants de l'outil correspondent à ceux du logiciel bancaire après chaque import.
- [ ] L'e-mail du matin arrive tous les jours ouvrés. Les tâches de nuit n'ont manqué aucun jour.
- [ ] Moins de 10 % des dossiers restent « jamais relancés » après deux semaines.
- [ ] Au moins une lettre et un échéancier imprimés ont été remis à de vrais clients sans correction à la main.
- [ ] Aucune perte de données. Une restauration de sauvegarde a été testée.
- [ ] Le superviseur juge l'outil plus rapide que leur méthode actuelle (tableur, cahier).

## 7. Liste de contrôle « jour J »

À cocher la veille de l'ouverture aux agents :

- [ ] Les deux commandes `verifier-installation` passent sans erreur, avec `--email`.
- [ ] Les cinq derniers jours de sauvegarde sont présents. Une copie existe hors du serveur.
- [ ] L'e-mail de test de Keycloak arrive (*Realm settings > Email > Test connection*).
- [ ] Le webhook Recouvrement répond « reçu » (*Back-office > Catalogue > Tester*).
- [ ] Le logo, les coordonnées et les lettres de l'IMF sont validés par le superviseur.
- [ ] L'import initial est validé et les dossiers sont affectés.
- [ ] Les comptes sont créés, et les invitations acceptées ou renvoyées.
- [ ] Le canal de support est connu de l'IMF : formulaire *Support* du portail et numéro de téléphone de l'équipe.
- [ ] Les comptes de démo sont absents de Keycloak (le realm de production n'en contient pas).
