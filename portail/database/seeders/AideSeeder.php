<?php

namespace Database\Seeders;

use App\Models\ArticleAide;
use App\Models\Outil;
use Illuminate\Database\Seeder;

/**
 * Articles d'aide de départ (F-42), en français. Créés seulement s'ils n'existent pas :
 * un article déjà modifié dans le back-office n'est jamais écrasé.
 */
class AideSeeder extends Seeder
{
    public function run(): void
    {
        $recouvrement = Outil::where('code', 'recouvrement')->value('id');

        foreach ($this->articles($recouvrement) as $ordre => $article) {
            ArticleAide::firstOrCreate(['slug' => $article['slug']], $article + ['publie' => true, 'ordre' => ($ordre + 1) * 10]);
        }
    }

    private function articles(?int $recouvrement): array
    {
        return [
            [
                'slug' => 'premiere-connexion',
                'categorie' => 'premiers_pas',
                'titre' => 'Se connecter pour la première fois',
                'resume' => 'Activer votre compte à partir de l’e-mail d’invitation et choisir votre mot de passe.',
                'contenu' => <<<'MD'
Votre administrateur vous a invité : vous avez reçu un e-mail **« Activez votre accès à Tahiry »**.

1. Ouvrez l’e-mail et cliquez sur **Choisir mon mot de passe**. Le lien est valable **72 heures**.
2. Choisissez un mot de passe d’au moins 10 caractères.
3. Vous arrivez sur l’accueil du portail : vos outils s’affichent sous forme de cartes.

**Le lien a expiré ?** Demandez à votre administrateur de vous renvoyer l’invitation (écran Utilisateurs, « Renvoyer »).

**Vous n’avez rien reçu ?** Regardez dans les courriers indésirables, puis vérifiez avec votre administrateur l’adresse e-mail saisie.
MD,
            ],
            [
                'slug' => 'ouvrir-un-outil',
                'categorie' => 'premiers_pas',
                'titre' => 'Ouvrir un outil et passer de l’un à l’autre',
                'resume' => 'Les cartes de l’accueil, les favoris et le sélecteur d’applications en haut de chaque outil.',
                'contenu' => <<<'MD'
Sur l’**accueil**, chaque carte est un outil :

- **Ouvrir** : vous entrez directement dans l’outil, sans vous reconnecter.
- **Accès non attribué** : l’outil est souscrit par votre organisation, mais votre administrateur ne vous l’a pas ouvert.
- **Non souscrit** : cliquez sur la carte pour découvrir l’outil et demander une démonstration.

Cliquez sur l’**étoile** d’un outil pour l’épingler en tête de liste, et sur **Réorganiser** pour choisir l’ordre des cartes.

Dans chaque outil, le bouton à **neuf points** en haut à droite affiche vos autres outils : un clic suffit pour changer.
MD,
            ],
            [
                'slug' => 'double-authentification',
                'categorie' => 'compte',
                'titre' => 'Activer la double authentification',
                'resume' => 'Protéger votre compte avec un code à 6 chiffres sur votre téléphone (obligatoire pour les administrateurs).',
                'contenu' => <<<'MD'
La double authentification ajoute un **code à 6 chiffres**, affiché par une application de votre téléphone, en plus du mot de passe.

1. Installez une application d’authentification : **Google Authenticator**, **Microsoft Authenticator** ou **FreeOTP**.
2. Dans le portail : menu de votre compte (vos initiales, en haut à droite) › **Sécurité du compte** › **Activer**.
3. Scannez le code affiché avec l’application, puis saisissez le code à 6 chiffres.

Elle est **obligatoire pour les administrateurs** : elle vous est demandée à la connexion.

**Téléphone perdu ou changé ?** Un administrateur de votre organisation peut la réinitialiser depuis l’écran Utilisateurs ; vous la configurerez de nouveau à la prochaine connexion.
MD,
            ],
            [
                'slug' => 'inviter-un-utilisateur',
                'categorie' => 'utilisateurs',
                'titre' => 'Inviter un utilisateur et lui donner accès aux outils',
                'resume' => 'Créer le compte d’un collègue, choisir son rôle et les outils qu’il pourra ouvrir.',
                'contenu' => <<<'MD'
Réservé aux **administrateurs** de l’organisation.

1. Menu **Utilisateurs** › **Inviter un utilisateur**.
2. Saisissez le prénom, le nom, l’adresse e-mail et, si besoin, l’agence.
3. Choisissez le **rôle dans le portail** : utilisateur, facturation ou administrateur.
4. Cochez les **outils** auxquels il aura accès, avec son rôle dans chacun.

La personne reçoit un e-mail pour choisir son mot de passe (lien valable 72 heures). Le nombre d’utilisateurs dépend de votre abonnement : les invitations en attente comptent.

Pour inviter plusieurs personnes d’un coup, utilisez **Importer (CSV)** (voir l’article sur l’import).
MD,
            ],
            [
                'slug' => 'importer-des-utilisateurs',
                'categorie' => 'utilisateurs',
                'titre' => 'Importer des utilisateurs depuis Excel',
                'resume' => 'Inviter toute une équipe à partir d’un fichier CSV, avec vérification ligne par ligne.',
                'contenu' => <<<'MD'
1. Menu **Utilisateurs** › **Importer (CSV)** › **Télécharger le modèle**.
2. Remplissez une ligne par personne : `prenom`, `nom`, `email` (obligatoires), puis `telephone`, `agence`, `role`, `outils`.
3. Dans Excel : **Fichier › Enregistrer sous › CSV UTF-8**.
4. Déposez le fichier : chaque ligne est vérifiée **avant tout envoi** (adresse invalide ou déjà utilisée, agence inconnue, limite de l’abonnement…).
5. Cliquez sur **Inviter** : seules les lignes prêtes reçoivent une invitation. Téléchargez le rapport pour corriger les autres.

Exemple de colonne `outils` : `recouvrement:agent|credit:analyste`.
MD,
            ],
            [
                'slug' => 'abonnement-et-factures',
                'categorie' => 'abonnement',
                'titre' => 'Suivre l’abonnement et payer une facture',
                'resume' => 'Date de fin, outils inclus, demandes d’évolution, téléchargement des factures et moyens de paiement.',
                'contenu' => <<<'MD'
Réservé aux **administrateurs** et au rôle **facturation**.

- **Abonnements** : offre, outils inclus, nombre d’utilisateurs, date de fin. Le bouton **Faire évoluer** permet de demander un renouvellement, un outil de plus, des utilisateurs supplémentaires ou un changement d’offre.
- **Facturation** : toutes vos factures, à télécharger en **PDF**.

Pour payer : virement, **MVola** ou **Orange Money**, aux coordonnées indiquées sur la facture. Indiquez le **numéro de facture** en référence du paiement.

Vous êtes prévenu par e-mail **30, 7 et 1 jours** avant la fin de l’abonnement. Après la date de fin, les outils restent ouverts pendant le délai de grâce, puis se ferment ; vos données sont conservées.
MD,
            ],
            [
                'slug' => 'contacter-le-support',
                'categorie' => 'premiers_pas',
                'titre' => 'Obtenir de l’aide auprès de l’équipe Tahiry',
                'resume' => 'Ouvrir une demande d’assistance avec une capture d’écran, ou nous écrire sur WhatsApp.',
                'contenu' => <<<'MD'
Menu **Support** › **Nouvelle demande** :

- choisissez la catégorie et l’outil concerné ;
- décrivez ce que vous faisiez et ce qui s’est passé ;
- joignez une **capture d’écran** : bouton « Joindre », ou **Ctrl+V** directement dans la description ;
- cochez **« m’empêche de travailler »** si vous êtes bloqué : la demande est traitée en priorité.

Vous recevez la réponse **par e-mail et dans la cloche** du portail. Pour une urgence, utilisez aussi le lien **WhatsApp** de l’écran Support.
MD,
            ],
            [
                'slug' => 'recouvrement-importer-les-impayes',
                'categorie' => 'outils',
                'outil_id' => $recouvrement,
                'titre' => 'Recouvrement : importer l’état des impayés',
                'resume' => 'Mettre à jour les dossiers à partir de l’export de votre logiciel bancaire (CSV ou Excel).',
                'contenu' => <<<'MD'
Réservé aux **administrateurs** de l’outil Recouvrement.

1. Dans l’outil : **Import** › téléchargez le **modèle** pour voir les colonnes attendues.
2. Exportez l’état des impayés de votre logiciel (CSV ou Excel `.xlsx`) : les noms de colonnes peuvent varier, l’outil les reconnaît.
3. Déposez le fichier : un **aperçu** montre les nouveaux dossiers, les montants mis à jour et les erreurs, **sans rien modifier**.
4. Validez : les dossiers sont créés ou mis à jour. Un impayé qui baisse est noté « paiement constaté » ; un prêt absent du fichier est considéré comme régularisé.

Importez chaque jour ou chaque semaine, toujours avec l’état **complet** du portefeuille.
MD,
            ],
        ];
    }
}
