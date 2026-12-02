<?php

/*
 * Messages de validation en malgache (F-80). Seules les règles utilisées par les écrans clients sont traduites :
 * une règle absente d'ici s'affiche en français (APP_FALLBACK_LOCALE=fr), jamais sous forme de clé brute.
 * Traduction à faire relire par une personne de langue maternelle malgache.
 */
return [

    'accepted' => 'Tsy maintsy ekenao ny « :attribute ».',
    'after' => 'Tsy maintsy daty aorian’ny :date ny « :attribute ».',
    'after_or_equal' => 'Tsy maintsy daty mitovy na aorian’ny :date ny « :attribute ».',
    'array' => 'Tsy maintsy lisitra ny « :attribute ».',
    'before' => 'Tsy maintsy daty alohan’ny :date ny « :attribute ».',
    'boolean' => 'Tsy maintsy eny na tsia ny « :attribute ».',
    'confirmed' => 'Tsy mifanaraka ny fanamafisana ny « :attribute ».',
    'date' => 'Tsy daty marina ny « :attribute ».',
    'date_format' => 'Tsy manaraka ny endrika andrasana (:format) ny « :attribute ».',
    'dimensions' => 'Tsy mety ny haben’ny sary « :attribute ».',
    'email' => 'Tsy maintsy adiresy mailaka marina ny « :attribute ».',
    'exists' => 'Tsy misy ny sanda nofidina ho an’ny « :attribute ».',
    'file' => 'Tsy maintsy rakitra ny « :attribute ».',
    'image' => 'Tsy maintsy sary ny « :attribute ».',
    'in' => 'Tsy mety ny sanda nofidina ho an’ny « :attribute ».',
    'integer' => 'Tsy maintsy isa feno ny « :attribute ».',
    'max' => [
        'array' => 'Tsy tokony hihoatra ny singa :max ny « :attribute ».',
        'file' => 'Tsy tokony hihoatra ny :max Ko ny « :attribute ».',
        'numeric' => 'Tsy tokony hihoatra ny :max ny « :attribute ».',
        'string' => 'Tsy tokony hihoatra ny litera :max ny « :attribute ».',
    ],
    'mimes' => 'Tsy maintsy rakitra karazana : :values ny « :attribute ».',
    'mimetypes' => 'Tsy maintsy rakitra karazana : :values ny « :attribute ».',
    'min' => [
        'array' => 'Tsy maintsy misy singa :min farafahakeliny ny « :attribute ».',
        'file' => 'Tsy maintsy :min Ko farafahakeliny ny « :attribute ».',
        'numeric' => 'Tsy maintsy :min farafahakeliny ny « :attribute ».',
        'string' => 'Tsy maintsy misy litera :min farafahakeliny ny « :attribute ».',
    ],
    'not_in' => 'Tsy mety ny sanda nofidina ho an’ny « :attribute ».',
    'numeric' => 'Tsy maintsy isa ny « :attribute ».',
    'regex' => 'Tsy mety ny endriky ny « :attribute ».',
    'required' => 'Tsy maintsy fenoina ny « :attribute ».',
    'required_if' => 'Tsy maintsy fenoina ny « :attribute » rehefa :value ny « :other ».',
    'required_with' => 'Tsy maintsy fenoina ny « :attribute » rehefa feno ny « :values ».',
    'string' => 'Tsy maintsy soratra ny « :attribute ».',
    'unique' => 'Efa ampiasaina io sandan’ny « :attribute » io.',
    'uploaded' => 'Tsy lasa ny « :attribute » : azo inoana fa mavesatra loatra ho an’ny mpizara ny rakitra, na tapaka ny fandefasana. Andramo amin’ny rakitra maivana kokoa.',
    'url' => 'Tsy maintsy adiresy tranonkala marina (http na https) ny « :attribute ».',

    /* Anaran'ny saha aseho ao amin'ny hafatra */
    'attributes' => [
        'adresse' => 'adiresy',
        'agence_id' => 'sampana',
        'categorie' => 'sokajy',
        'corps' => 'hafatra',
        'description' => 'fanazavana',
        'email' => 'adiresy mailaka',
        'fichier' => 'rakitra',
        'fuseau_horaire' => 'faritra ora',
        'logo' => 'logo',
        'message' => 'hafatra',
        'nom' => 'anarana',
        'nombre_utilisateurs' => 'isan’ny mpampiasa',
        'offre' => 'tolotra',
        'outil' => 'fitaovana',
        'outil_id' => 'fitaovana',
        'piece' => 'rakitra miaraka',
        'prenom' => 'fanampin’anarana',
        'region' => 'faritra',
        'role_portail' => 'anjara',
        'statut' => 'sata',
        'sujet' => 'lohahevitra',
        'telephone' => 'telefaonina',
        'type' => 'karazana',
    ],

];
