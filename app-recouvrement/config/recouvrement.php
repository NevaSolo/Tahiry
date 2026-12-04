<?php

// Règles du recouvrement (modifiables par organisation dans les paramètres : lot 4)
return [
    // Une promesse est tenue si le montant promis est payé au plus tard N jours après la date promise
    'tolerance_promesses' => (int) env('RECOUVREMENT_TOLERANCE_PROMESSES', 3),

    // Pièces jointes : taille maximale (Ko) et formats acceptés
    'pieces_taille_max' => 5120,
    'pieces_mimes' => ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'],
    // Photos : nombre de pixels maximal (largeur × hauteur). Une photo est décodée en entier en mémoire pour être
    // réduite (environ 5 octets par pixel) : 50 Mpx ≈ 250 Mo. Au-delà, refusée avec un message (téléphones 200 Mpx).
    'pieces_pixels_max' => 50_000_000,
    // Mémoire que le serveur s'autorise au plus pendant la réduction d'une photo
    'pieces_memoire_max' => '512M',

    // Prêts avec échéancier : taux de pénalité proposé à la saisie (% par mois de retard, calculé au jour près)
    // et délai de grâce avant que les pénalités ne courent (jours après la date de l'échéance)
    'echeancier_penalite_defaut' => (float) env('RECOUVREMENT_PENALITE_DEFAUT', 2),
    'echeancier_jours_grace' => (int) env('RECOUVREMENT_JOURS_GRACE', 0),
    // Durées proposées dans le formulaire (mois) ; toute durée de 1 à 120 mois est acceptée
    'echeancier_durees' => [3, 6, 9, 12, 18, 24, 36, 48, 60],

    // Échéances à rappeler au client : « Ma file » montre celles d'aujourd'hui et des N jours suivants
    'echeances_rappel_jours' => (int) env('RECOUVREMENT_RAPPEL_ECHEANCES', 3),

    // Pièces jointes et photos effacées N jours après la régularisation du dossier (décision du 03/12/2026)
    'pieces_conservation_jours' => (int) env('RECOUVREMENT_CONSERVATION_PIECES', 90),

    // Langues proposées (décision du 04/12/2026 : malagasy masqué, la clientèle cible parle français).
    // Les traductions (lang/mg.json) restent : RECOUVREMENT_LANGUES=fr,mg les réactive (langue reprise du portail,
    // e-mail du matin dans la langue de l'agent, échéancier PDF « En malagasy »).
    'langues' => array_values(array_unique(array_merge(['fr'], array_map('trim', explode(',', (string) env('RECOUVREMENT_LANGUES', 'fr')))))),

    // File du jour : un dossier sans action depuis N jours revient dans la file
    'file_sans_action_jours' => 7,
];
