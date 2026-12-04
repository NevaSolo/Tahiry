<?php

/*
 * Paramètres propres à la plateforme Tahiry.
 *
 * ⚠ COORDONNÉES FICTIVES : à remplacer par les vraies informations légales de l'éditeur (variables
 * d'environnement TAHIRY_EDITEUR_*) avant d'émettre la moindre facture réelle. Tant que « fictif » vaut
 * true, les écrans et documents le signalent.
 */
return [

    'editeur' => [
        'fictif' => (bool) env('TAHIRY_EDITEUR_FICTIF', true),
        'raison_sociale' => env('TAHIRY_EDITEUR_RAISON_SOCIALE', 'Tahiry SARL (fictif)'),
        'nif' => env('TAHIRY_EDITEUR_NIF', '0000000000'),
        'stat' => env('TAHIRY_EDITEUR_STAT', '00000 00 0000 0 00000'),
        'rcs' => env('TAHIRY_EDITEUR_RCS', 'RCS Antananarivo 0000 B 00000'),
        'adresse' => env('TAHIRY_EDITEUR_ADRESSE', 'Lot 00 XXX, Antananarivo 101, Madagascar'),
        'telephone' => env('TAHIRY_EDITEUR_TELEPHONE', '+261 20 00 000 00'),
        'email' => env('TAHIRY_EDITEUR_EMAIL', 'facturation@tahiry.local'),
    ],

    // Moyens de paiement affichés aux clients (F-30, F-35)
    'paiement' => [
        'virement' => [
            'banque' => env('TAHIRY_PAIEMENT_BANQUE', 'Banque fictive de Madagascar'),
            'rib' => env('TAHIRY_PAIEMENT_RIB', '00000 00000 00000000000 00'),
        ],
        'mvola' => env('TAHIRY_PAIEMENT_MVOLA', '034 00 000 00'),
        'orange_money' => env('TAHIRY_PAIEMENT_ORANGE_MONEY', '032 00 000 00'),
    ],

    // Coordonnées de l'assistance (F-41), affichées dans l'écran Support : FICTIVES tant que editeur.fictif vaut true
    'support' => [
        'whatsapp' => env('TAHIRY_SUPPORT_WHATSAPP', '+261 34 00 000 00'),
        'telephone' => env('TAHIRY_SUPPORT_TELEPHONE', '+261 20 00 000 00'),
        'email' => env('TAHIRY_SUPPORT_EMAIL', 'support@tahiry.local'),
        'horaires' => env('TAHIRY_SUPPORT_HORAIRES', 'Du lundi au vendredi, de 8 h à 17 h (heure de Madagascar)'),
    ],

    // Langues de l'interface (F-80). Le français est la langue source : un texte sans traduction reste en français.
    // Traductions : lang/<code>.json, clé = texte français (même fichier pour __() côté PHP et t() côté React).
    // Décision du 04/12/2026 : malagasy masqué (la clientèle cible parle français). Le code et les traductions restent :
    // TAHIRY_LANGUES=fr,mg le réactive (choix dans le menu du compte, page de connexion Keycloak à rouvrir au malagasy).
    'langues' => array_intersect_key(
        ['fr' => 'Français', 'mg' => 'Malagasy'],
        array_flip(array_merge(['fr'], array_map('trim', explode(',', (string) env('TAHIRY_LANGUES', 'fr')))))
    ),

    // Taux de TVA appliqué aux factures (Madagascar : 20 %)
    'taux_tva' => (float) env('TAHIRY_TAUX_TVA', 20),

];
