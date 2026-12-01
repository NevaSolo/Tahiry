# Webhooks du portail vers les outils (F-73)

Le portail prévient les outils de certains événements par une requête `POST` JSON signée. L'outil Recouvrement
sert d'exemple d'implémentation : [WebhookTahiryController](../app-recouvrement/app/Http/Controllers/WebhookTahiryController.php).

## Brancher un outil

Depuis le back-office, écran **Catalogue** :

1. « Modifier » l'outil et renseigner l'**adresse du webhook** (ex. `https://recouvrement.tahiry.mg/api/webhooks/tahiry`).
2. « Générer le secret » : 48 caractères aléatoires, **stockés chiffrés**, **affichés une seule fois**. Les recopier côté
   outil (`TAHIRY_WEBHOOK_SECRET`). « Nouveau secret » invalide aussitôt l'ancien.
3. « Tester » : envoi immédiat d'un événement `ping` signé ; le résultat (HTTP 200, signature refusée, outil injoignable)
   s'affiche tout de suite.

Un outil sans adresse de webhook ne reçoit rien. Les envois abandonnés se consultent et se relancent dans l'écran
**Webhooks** (un par un, ou tous ceux d'un outil après une panne).

## Événements

| Événement | Quand | Outils prévenus | `donnees` |
|---|---|---|---|
| `user.disabled` | Compte désactivé dans le portail | Outils souscrits par l'organisation + outils de l'utilisateur | `utilisateur` |
| `user.enabled` | Compte réactivé | Idem | `utilisateur` |
| `user.access_changed` | Rôle modifié ou accès retiré dans un outil | Uniquement l'outil concerné | `utilisateur`, `role_avant`, `role` (`null` = accès retiré) |
| `subscription.expired` | Délai de grâce écoulé, outils fermés (vérification chaque nuit) | Outils de l'offre | `organisation`, `abonnement` |
| `ping` | Bouton « Tester » du catalogue | L'outil testé | `message`, `outil` : répondre 2xx sans rien faire |

Un événement inconnu doit être accepté (2xx) et ignoré : de nouveaux événements pourront être ajoutés.

`utilisateur` = `{ id, identifiant_keycloak, email, organisation, statut }`. Identifier l'utilisateur par
`identifiant_keycloak` (le `sub` du jeton).

## Format de la requête

```http
POST /api/webhooks/tahiry
Content-Type: application/json
X-Tahiry-Evenement: user.disabled
X-Tahiry-Livraison: 457b88fe-f5c2-4399-b9b9-74ddd7a19d3e
X-Tahiry-Horodatage: 1796130240
X-Tahiry-Signature: sha256=5f2b…

{"evenement":"user.disabled","livraison":"457b88fe-…","emis_le":"2026-12-01T16:03:59+03:00",
 "donnees":{"utilisateur":{"id":3,"identifiant_keycloak":"a6b3e358-…","email":"rado@exemple.mg","organisation":"imf-fanilo","statut":"desactive"}}}
```

## Ce que l'outil doit vérifier

1. **Signature** : `sha256=` + HMAC-SHA256 du texte `horodatage + "." + corps brut`, avec le secret. Comparer en temps constant (`hash_equals`).
2. **Horodatage** : refuser si l'écart avec l'heure actuelle dépasse 5 minutes (protection contre le rejeu).
3. **Doublons** : le même `X-Tahiry-Livraison` peut arriver plusieurs fois (nouvelle tentative) ; ne le traiter qu'une fois.
4. **Répondre vite** `2xx` (sous 10 s). Toute autre réponse, ou une absence de réponse, déclenche une nouvelle tentative.

```php
$attendue = 'sha256='.hash_hmac('sha256', $horodatage.'.'.$corpsBrut, $secret);
if (! hash_equals($attendue, $signatureRecue) || abs(time() - (int) $horodatage) > 300) {
    return response()->json(['message' => 'Refusé'], 401);
}
```

## Nouvelles tentatives et suivi

Chaque envoi est enregistré dans `envois_webhooks` (statut `en_attente`, `livre` ou `abandonne`, nombre de tentatives,
dernier code HTTP, dernière erreur). Nouvelles tentatives après 1 min, 5 min, 30 min, 2 h et 6 h, puis abandon tracé
dans les journaux. La livraison passe par la file d'attente : le travailleur de file doit tourner (`composer dev` le lance).

Les webhooks **complètent** la vérification des droits faite par chaque outil auprès du portail (`GET /api/me/apps`) :
ils permettent une coupure immédiate, même si le portail est momentanément injoignable.
