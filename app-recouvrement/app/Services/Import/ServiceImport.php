<?php

namespace App\Services\Import;

use App\Models\Affectation;
use App\Models\Agent;
use App\Models\Debiteur;
use App\Models\Dossier;
use App\Models\EtatDossier;
use App\Models\Import;
use App\Models\Modification;
use App\Models\Paiement;
use App\Services\Contexte;
use App\Services\ServicePromesses;
use App\Support\Format;
use App\Support\Lecture;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Import de l'état des impayés (cahier des charges Recouvrement, section 4.1).
 *
 * 1. preparer() lit le fichier, reconnaît les colonnes, contrôle chaque ligne et calcule l'aperçu : rien n'est modifié.
 * 2. valider() applique les lignes valides (les lignes en erreur sont ignorées) :
 *    - nouveau prêt → dossier créé ; prêt connu → montants mis à jour, historique conservé ;
 *    - impayé en baisse → « paiement constaté » de la différence ;
 *    - dossier importé absent du nouveau fichier → « régularisé » ;
 *    - un dossier créé à la main est repris par l'import s'il y figure (l'import fait foi pour les montants).
 */
class ServiceImport
{
    /** Noms de colonnes reconnus (comparés sans accents, espaces ni ponctuation). */
    public const COLONNES = [
        'numero_pret' => ['numeropret', 'numpret', 'nopret', 'npret', 'ndepret', 'numerodepret', 'numerodupret', 'pret', 'refpret',
            'referencepret', 'numerocredit', 'numcredit', 'nocredit', 'ncredit', 'numerodecredit', 'numerocontrat', 'contrat', 'ndossier', 'numerodossier'],
        'numero_client' => ['numeroclient', 'numclient', 'noclient', 'nclient', 'numeroduclient', 'codeclient', 'idclient', 'identifiantclient', 'matricule', 'matriculeclient'],
        'nom' => ['nom', 'nomclient', 'nomduclient', 'client', 'nomprenom', 'nometprenom', 'nometprenoms', 'nomprenoms', 'raisonsociale', 'debiteur', 'emprunteur', 'beneficiaire'],
        'agence' => ['agence', 'nomagence', 'agencenom', 'codeagence', 'guichet', 'succursale', 'pointdeservice'],
        'montant_impaye' => ['montantimpaye', 'montantimpayes', 'totalimpaye', 'totalimpayes', 'impayetotal', 'impaye', 'impayes', 'montantenretard',
            'arrieres', 'arriere', 'montantarriere', 'montantdesarrieres', 'totaldu', 'montantdu', 'totalarrieres'],
        'impaye_capital' => ['capitalimpaye', 'impayecapital', 'capitalechu', 'capitalenretard', 'capitalechuimpaye', 'principalimpaye'],
        'impaye_interets' => ['interetsimpayes', 'interetimpaye', 'impayeinterets', 'interets', 'interet', 'interetsechus', 'interetsenretard'],
        'impaye_penalites' => ['penalites', 'penalite', 'penalitesimpayees', 'penalitesderetard', 'interetsderetard', 'interetsmoratoires'],
        'date_premier_impaye' => ['datepremierimpaye', 'datedupremierimpaye', 'premierimpaye', 'dateimpaye', 'datepremiereecheanceimpayee',
            'plusancienneecheance', 'plusancienneecheanceimpayee', 'datepremiereecheance', 'dateecheanceimpayee', 'echeanceimpayee', 'datedebutimpaye'],
        'jours_retard' => ['joursderetard', 'joursretard', 'nbjoursretard', 'nombredejoursderetard', 'nbjoursderetard', 'retard', 'retardjours', 'jours'],
        'telephone' => ['telephone', 'tel', 'numerotelephone', 'numerodetelephone', 'telephoneclient', 'contact', 'mobile', 'portable', 'numtel'],
        'adresse' => ['adresse', 'adresseclient', 'domicile', 'quartier', 'lieu', 'localisation'],
        'produit' => ['produit', 'typedepret', 'typepret', 'typecredit', 'typedecredit', 'produitcredit', 'nomproduit'],
        'date_deblocage' => ['datedeblocage', 'deblocage', 'datedecaissement', 'datedemiseenplace', 'dateoctroi', 'datedoctroi', 'datedebut'],
        'montant_prete' => ['montantprete', 'montantdupret', 'montantoctroye', 'montantdebloque', 'montantinitial', 'capitalinitial', 'montantaccorde', 'montantcredit'],
        'capital_restant_du' => ['capitalrestantdu', 'crd', 'encours', 'capitalrestant', 'encourscapital', 'soldecapital', 'soldeduprincipal', 'restantdu'],
        'agent' => ['agent', 'agentderecouvrement', 'agentrecouvrement', 'chargedeprets', 'chargedepret', 'chargedecredit', 'gestionnaire', 'agentcredit', 'conseiller', 'emailagent'],
    ];

    public const LIBELLES = [
        'numero_pret' => 'N° de prêt', 'numero_client' => 'N° client', 'nom' => 'Nom du client', 'agence' => 'Agence',
        'montant_impaye' => 'Total impayé', 'impaye_capital' => 'Capital impayé', 'impaye_interets' => 'Intérêts impayés',
        'impaye_penalites' => 'Pénalités', 'date_premier_impaye' => 'Date du premier impayé', 'jours_retard' => 'Jours de retard',
        'telephone' => 'Téléphone', 'adresse' => 'Adresse', 'produit' => 'Produit', 'date_deblocage' => 'Date de déblocage',
        'montant_prete' => 'Montant prêté', 'capital_restant_du' => 'Capital restant dû', 'agent' => 'Agent',
    ];

    public function __construct(private readonly LecteurTableur $lecteur, private readonly ServicePromesses $promesses) {}

    /**
     * Lit et contrôle le fichier, puis enregistre l'aperçu.
     *
     * @throws RuntimeException fichier inexploitable (message pour l'utilisateur)
     */
    public function preparer(UploadedFile $fichier, Contexte $contexte): Import
    {
        $lignes = $this->lecteur->lire($fichier->getRealPath(), $fichier->getClientOriginalExtension());
        [$colonnes, $indexEntete] = $this->reconnaitreColonnes($lignes);

        $agences = collect($contexte->agences)->keyBy(fn ($a) => Lecture::cle($a));
        $agents = Agent::where('organisation', $contexte->organisation)->get();
        $valides = [];
        $erreurs = [];
        $vus = [];
        $total = 0;

        // Prêts gérés avec un échéancier : l'outil en calcule lui-même l'impayé, l'import ne les touche pas
        $geres = Dossier::where('organisation', $contexte->organisation)->where('avec_echeancier', true)->pluck('numero_pret')->flip();

        foreach (array_slice($lignes, $indexEntete + 1, preserve_keys: true) as $index => $cellules) {
            if (implode('', $cellules) === '') {
                continue;
            }
            $total++;
            $numeroLigne = $index + 1; // numéro de ligne dans le tableur
            $valeur = fn (string $champ) => isset($colonnes[$champ]) ? trim($cellules[$colonnes[$champ]] ?? '') : '';
            $numeroPret = $valeur('numero_pret');
            $probleme = fn (string $message, string $niveau = 'erreur') => ['ligne' => $numeroLigne, 'numero_pret' => $numeroPret ?: null, 'message' => $message, 'niveau' => $niveau];

            $ligne = ['numero_pret' => $numeroPret, 'numero_client' => $valeur('numero_client'), 'nom' => $valeur('nom'), 'ligne' => $numeroLigne];
            $messages = [];

            foreach (['numero_pret', 'numero_client', 'nom', 'agence'] as $champ) {
                if ($valeur($champ) === '') {
                    $messages[] = self::LIBELLES[$champ].' manquant.';
                }
            }
            if (mb_strlen($numeroPret) > 40 || mb_strlen($ligne['numero_client']) > 40) {
                $messages[] = 'Numéro trop long (40 caractères au maximum).';
            }

            if ($numeroPret !== '' && isset($geres[$numeroPret])) {
                $messages[] = 'Ce prêt est géré avec un échéancier dans l’outil (impayé calculé à partir de ses paiements) : retirez-le du fichier.';
            }
            if ($numeroPret !== '' && isset($vus[$numeroPret])) {
                $messages[] = "Numéro de prêt en double (déjà à la ligne {$vus[$numeroPret]}).";
            } elseif ($numeroPret !== '') {
                $vus[$numeroPret] = $numeroLigne;
            }

            if ($valeur('agence') !== '') {
                $agence = $agences->get(Lecture::cle($valeur('agence')));
                if ($agence) {
                    $ligne['agence'] = $agence;
                } else {
                    $messages[] = "Agence inconnue : « {$valeur('agence')} ». Agences de l'organisation : ".implode(', ', $contexte->agences).'.';
                }
            }

            // Montants : au moins le total, ou le détail capital / intérêts / pénalités
            foreach (['montant_impaye', 'impaye_capital', 'impaye_interets', 'impaye_penalites', 'montant_prete', 'capital_restant_du'] as $champ) {
                $montant = Lecture::montant($valeur($champ));
                if ($montant === false) {
                    $messages[] = self::LIBELLES[$champ]." illisible : « {$valeur($champ)} ».";
                    $montant = null;
                }
                $ligne[$champ] = $montant;
            }
            $somme = ($ligne['impaye_capital'] ?? 0) + ($ligne['impaye_interets'] ?? 0) + ($ligne['impaye_penalites'] ?? 0);
            $ligne['montant_impaye'] ??= $somme ?: null;
            if ($ligne['montant_impaye'] === null && ! array_filter($messages, fn ($m) => str_contains($m, 'illisible'))) {
                $messages[] = 'Montant impayé manquant (total, ou capital, intérêts et pénalités).';
            } elseif ($ligne['montant_impaye'] === 0) {
                $messages[] = 'Montant impayé nul : la ligne est ignorée (le prêt sera considéré comme régularisé).';
            }

            // Ancienneté : date du premier impayé, ou à défaut nombre de jours de retard
            $date = Lecture::date($valeur('date_premier_impaye'));
            if ($date === false) {
                $messages[] = "Date du premier impayé illisible : « {$valeur('date_premier_impaye')} » (format attendu : jj/mm/aaaa).";
            } elseif ($date === null && ctype_digit($valeur('jours_retard'))) {
                $date = CarbonImmutable::today()->subDays((int) $valeur('jours_retard'));
            } elseif ($date === null) {
                $messages[] = 'Date du premier impayé manquante.';
            }
            if ($date && $date->isFuture()) {
                $messages[] = 'Date du premier impayé dans le futur : '.Format::date($date).'.';
            }
            $ligne['date_premier_impaye'] = $date ? $date->toDateString() : null;

            $deblocage = Lecture::date($valeur('date_deblocage'));
            $ligne['date_deblocage'] = $deblocage ? $deblocage->toDateString() : null;
            foreach (['telephone' => 40, 'adresse' => 255, 'produit' => 255] as $champ => $max) {
                $ligne[$champ] = mb_substr($valeur($champ), 0, $max) ?: null;
            }

            if ($messages) {
                foreach ($messages as $message) {
                    $erreurs[] = $probleme($message);
                }

                continue;
            }

            // Agent (facultatif) : reconnu par son e-mail ou son nom ; un e-mail inconnu attend la première connexion
            if (($nomAgent = $valeur('agent')) !== '') {
                $cle = Lecture::cle($nomAgent);
                $agent = $agents->first(fn (Agent $a) => mb_strtolower((string) $a->email) === mb_strtolower($nomAgent) || Lecture::cle($a->nom) === $cle);
                if ($agent) {
                    $ligne['agent'] = ['identifiant' => $agent->identifiant, 'nom' => $agent->nom];
                } elseif (filter_var($nomAgent, FILTER_VALIDATE_EMAIL)) {
                    $ligne['agent'] = ['identifiant' => Agent::PREFIXE_EN_ATTENTE.mb_strtolower($nomAgent), 'nom' => $nomAgent, 'email' => mb_strtolower($nomAgent)];
                    $erreurs[] = $probleme("{$nomAgent} ne s'est pas encore connecté à l'outil : les dossiers lui seront attribués à sa première connexion.", 'avertissement');
                } else {
                    $erreurs[] = $probleme("Agent inconnu : « {$nomAgent} ». Le dossier est importé sans agent (indiquez plutôt son e-mail).", 'avertissement');
                }
            }

            $valides[] = $ligne;
        }

        if ($total === 0) {
            throw new RuntimeException('Le fichier ne contient aucune ligne de données sous la ligne des titres.');
        }

        return Import::create([
            'organisation' => $contexte->organisation,
            'nom_fichier' => mb_substr($fichier->getClientOriginalName(), 0, 255),
            'statut' => Import::APERCU,
            'auteur_identifiant' => $contexte->identifiant,
            'auteur_nom' => $contexte->nom,
            'lignes_total' => $total,
            'lignes_erreur' => count(array_unique(array_column(array_filter($erreurs, fn ($e) => $e['niveau'] === 'erreur'), 'ligne'))),
            'resume' => $this->resumer($valides, $contexte->organisation) + ['colonnes' => array_keys($colonnes)],
            'lignes' => json_encode($valides, JSON_UNESCAPED_UNICODE),
            'erreurs' => $erreurs,
        ]);
    }

    /**
     * Repère la ligne des titres (parmi les 10 premières) et la position de chaque colonne connue.
     *
     * @return array{0: array<string, int>, 1: int}
     */
    public function reconnaitreColonnes(array $lignes): array
    {
        $synonymes = [];
        foreach (self::COLONNES as $champ => $noms) {
            foreach ($noms as $nom) {
                $synonymes[$nom] ??= $champ;
            }
        }

        foreach (array_slice($lignes, 0, 10, true) as $index => $cellules) {
            $colonnes = [];
            foreach ($cellules as $position => $titre) {
                $champ = $synonymes[Lecture::cle($titre)] ?? null;
                if ($champ && ! isset($colonnes[$champ])) {
                    $colonnes[$champ] = $position;
                }
            }
            if (isset($colonnes['numero_pret']) && count($colonnes) >= 3) {
                $manquantes = array_filter(['numero_client', 'nom', 'agence'], fn ($c) => ! isset($colonnes[$c]));
                if (! isset($colonnes['montant_impaye']) && ! isset($colonnes['impaye_capital'])) {
                    $manquantes[] = 'montant_impaye';
                }
                if (! isset($colonnes['date_premier_impaye']) && ! isset($colonnes['jours_retard'])) {
                    $manquantes[] = 'date_premier_impaye';
                }
                if ($manquantes) {
                    throw new RuntimeException('Colonnes obligatoires introuvables : '
                        .implode(', ', array_map(fn ($c) => self::LIBELLES[$c], $manquantes)).'. Téléchargez le modèle pour voir les noms reconnus.');
                }

                return [$colonnes, $index];
            }
        }

        throw new RuntimeException('Ligne des titres introuvable : la colonne « N° de prêt » est obligatoire. Téléchargez le modèle pour voir les noms reconnus.');
    }

    /** Ce que la validation changerait, d'après l'état actuel des dossiers. */
    public function resumer(array $lignes, string $organisation): array
    {
        $existants = Dossier::where('organisation', $organisation)
            ->get(['id', 'numero_pret', 'montant_impaye', 'statut', 'origine'])->keyBy('numero_pret');
        $resume = ['nouveaux' => 0, 'mis_a_jour' => 0, 'rouverts' => 0, 'repris' => 0, 'paiements_constates' => 0,
            'montant_constate' => 0, 'montant_total' => 0, 'regularises' => 0];

        foreach ($lignes as $ligne) {
            $resume['montant_total'] += $ligne['montant_impaye'];
            $dossier = $existants->get($ligne['numero_pret']);
            if (! $dossier) {
                $resume['nouveaux']++;

                continue;
            }
            $resume['mis_a_jour']++;
            if ($dossier->statut === Dossier::REGULARISE) {
                $resume['rouverts']++;
            } elseif ($ligne['montant_impaye'] < $dossier->montant_impaye) {
                $resume['paiements_constates']++;
                $resume['montant_constate'] += $dossier->montant_impaye - $ligne['montant_impaye'];
            }
            if ($dossier->origine === Dossier::ORIGINE_MANUELLE) {
                $resume['repris']++;
            }
        }

        $dansLeFichier = array_flip(array_column($lignes, 'numero_pret'));
        $resume['regularises'] = $existants->filter(fn ($d) => $d->statut === Dossier::EN_COURS
            && $d->origine === Dossier::ORIGINE_IMPORT && ! isset($dansLeFichier[$d->numero_pret]))->count();

        return $resume;
    }

    /** Applique un import en aperçu. Tout ou rien (transaction). */
    public function valider(Import $import, Contexte $contexte): Import
    {
        return DB::transaction(function () use ($import, $contexte) {
            $import = Import::whereKey($import->id)->lockForUpdate()->first();
            if ($import->statut !== Import::APERCU) {
                throw new RuntimeException('Cet import a déjà été validé ou annulé.');
            }

            $lignes = $import->lignesAnalysees();
            $organisation = $import->organisation;
            $resume = $this->resumer($lignes, $organisation); // recalculé : les dossiers ont pu changer depuis l'aperçu
            $maintenant = now();
            $aujourdhui = CarbonImmutable::today();
            $existants = Dossier::where('organisation', $organisation)->get()->keyBy('numero_pret');
            // Un prêt passé en gestion avec échéancier depuis l'aperçu reste hors de l'import
            $lignes = array_values(array_filter($lignes, fn ($l) => ! ($existants[$l['numero_pret']] ?? null)?->avec_echeancier));

            foreach ($lignes as $ligne) {
                $debiteur = Debiteur::firstOrNew(['organisation' => $organisation, 'numero_client' => $ligne['numero_client']]);
                $debiteur->nom = $ligne['nom'];
                $debiteur->telephone = $ligne['telephone'] ?? $debiteur->telephone;
                $debiteur->adresse = $ligne['adresse'] ?? $debiteur->adresse;
                $debiteur->save();

                $montants = [
                    'impaye_capital' => $ligne['impaye_capital'] ?? 0,
                    'impaye_interets' => $ligne['impaye_interets'] ?? 0,
                    'impaye_penalites' => $ligne['impaye_penalites'] ?? 0,
                    'montant_impaye' => $ligne['montant_impaye'],
                ];
                $champsPret = array_filter([
                    'produit' => $ligne['produit'] ?? null,
                    'date_deblocage' => $ligne['date_deblocage'] ?? null,
                    'montant_prete' => $ligne['montant_prete'] ?? null,
                    'capital_restant_du' => $ligne['capital_restant_du'] ?? null,
                ], fn ($v) => $v !== null);

                $dossier = $existants->get($ligne['numero_pret']);

                if (! $dossier) {
                    $dossier = Dossier::create($montants + $champsPret + [
                        'organisation' => $organisation,
                        'debiteur_id' => $debiteur->id,
                        'numero_pret' => $ligne['numero_pret'],
                        'agence' => $ligne['agence'],
                        'date_premier_impaye' => $ligne['date_premier_impaye'],
                        'origine' => Dossier::ORIGINE_IMPORT,
                        'import_id' => $import->id,
                        'agent_identifiant' => $ligne['agent']['identifiant'] ?? null,
                        'agent_nom' => $ligne['agent']['nom'] ?? null,
                        'cree_par_nom' => $contexte->nom,
                    ]);
                    if (isset($ligne['agent'])) {
                        $this->enregistrerAgentEnAttente($ligne['agent'], $organisation, $ligne['agence']);
                        Affectation::create(['dossier_id' => $dossier->id, 'agent_identifiant' => $ligne['agent']['identifiant'],
                            'agent_nom' => $ligne['agent']['nom'], 'par_nom' => 'Import du '.Format::date($maintenant)]);
                    }
                } else {
                    $journal = fn (string $champ, $avant, $apres) => Modification::create(['dossier_id' => $dossier->id, 'champ' => $champ,
                        'ancienne_valeur' => $avant, 'nouvelle_valeur' => $apres, 'auteur_nom' => 'Import « '.$import->nom_fichier.' »']);

                    if ($dossier->statut === Dossier::EN_COURS && $ligne['montant_impaye'] < $dossier->montant_impaye) {
                        Paiement::create([
                            'dossier_id' => $dossier->id,
                            'montant' => $dossier->montant_impaye - $ligne['montant_impaye'],
                            'date_paiement' => $aujourdhui->toDateString(),
                            'source' => 'import',
                            'import_id' => $import->id,
                            'auteur_nom' => 'Import « '.$import->nom_fichier.' »',
                        ]);
                    }
                    if ($dossier->statut === Dossier::REGULARISE) {
                        $journal('statut', 'Régularisé', 'En cours (de nouveau dans l\'état des impayés)');
                    }
                    if ($dossier->origine === Dossier::ORIGINE_MANUELLE) {
                        $journal('origine', 'Créé à la main', 'Repris par l\'import : les montants suivent désormais le fichier');
                    }
                    if ($dossier->agence !== $ligne['agence']) {
                        $journal('agence', $dossier->agence, $ligne['agence']);
                    }
                    if (isset($ligne['agent']) && $ligne['agent']['identifiant'] !== $dossier->agent_identifiant) {
                        $this->enregistrerAgentEnAttente($ligne['agent'], $organisation, $ligne['agence']);
                        Affectation::create(['dossier_id' => $dossier->id, 'agent_identifiant' => $ligne['agent']['identifiant'],
                            'agent_nom' => $ligne['agent']['nom'], 'par_nom' => 'Import du '.Format::date($maintenant)]);
                        $dossier->agent_identifiant = $ligne['agent']['identifiant'];
                        $dossier->agent_nom = $ligne['agent']['nom'];
                    }

                    $dossier->fill($montants + $champsPret + [
                        'debiteur_id' => $debiteur->id,
                        'agence' => $ligne['agence'],
                        'date_premier_impaye' => $ligne['date_premier_impaye'],
                        'statut' => Dossier::EN_COURS,
                        'regularise_le' => null,
                        'origine' => Dossier::ORIGINE_IMPORT,
                        'import_id' => $import->id,
                    ])->save();
                }

                EtatDossier::create([
                    'dossier_id' => $dossier->id,
                    'import_id' => $import->id,
                    'montant_impaye' => $dossier->montant_impaye,
                    'jours_retard' => $dossier->joursRetard(),
                ]);
            }

            // Dossiers importés absents du nouveau fichier : régularisés (les dossiers créés à la main ne sont pas concernés)
            $dansLeFichier = array_flip(array_column($lignes, 'numero_pret'));
            $existants->filter(fn (Dossier $d) => $d->statut === Dossier::EN_COURS && $d->origine === Dossier::ORIGINE_IMPORT && ! isset($dansLeFichier[$d->numero_pret]))
                ->each(function (Dossier $dossier) use ($import, $maintenant) {
                    $dossier->update(['statut' => Dossier::REGULARISE, 'regularise_le' => $maintenant]);
                    Modification::create(['dossier_id' => $dossier->id, 'champ' => 'statut', 'ancienne_valeur' => 'En cours',
                        'nouvelle_valeur' => 'Régularisé (absent de l\'état des impayés)', 'auteur_nom' => 'Import « '.$import->nom_fichier.' »']);
                });

            // Paiements constatés : promesses tenues ; délais passés : promesses rompues
            $this->promesses->evaluerOrganisation($organisation);

            $import->update([
                'statut' => Import::VALIDE,
                'valide_le' => $maintenant,
                'resume' => $resume + ['colonnes' => $import->resume['colonnes'] ?? []],
                'lignes' => null,
            ]);

            return $import;
        });
    }

    private function enregistrerAgentEnAttente(array $agent, string $organisation, string $agence): void
    {
        if (isset($agent['email']) && str_starts_with($agent['identifiant'], Agent::PREFIXE_EN_ATTENTE)) {
            Agent::firstOrCreate(['organisation' => $organisation, 'identifiant' => $agent['identifiant']],
                ['nom' => $agent['nom'], 'email' => $agent['email'], 'agence' => $agence, 'role' => 'agent']);
        }
    }
}
