<?php

// Règles du recouvrement (modifiables par organisation dans les paramètres : lot 4)
return [
    // Une promesse est tenue si le montant promis est payé au plus tard N jours après la date promise
    'tolerance_promesses' => (int) env('RECOUVREMENT_TOLERANCE_PROMESSES', 3),

    // Pièces jointes : taille maximale (Ko) et formats acceptés
    'pieces_taille_max' => 5120,
    'pieces_mimes' => ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'],

    // File du jour : un dossier sans action depuis N jours revient dans la file
    'file_sans_action_jours' => 7,
];
