<?php

namespace App\Services;

use App\Models\Dossier;
use App\Models\Lettre;
use App\Support\Format;
use App\Support\NombreEnLettres;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lettres de relance en PDF (lot 3, cahier des charges section 4.6).
 *
 * - Trois modèles : 1re relance (amiable), 2e relance, mise en demeure (décision du 03/12/2026 : réservée aux
 *   superviseurs et aux administrateurs). Textes modifiables par organisation au lot 4 (paramètres).
 * - Chaque lettre imprimée est enregistrée (référence LR-AAAA-NNNNN, montants figés) et apparaît dans l'historique.
 * - Impression par lot : un seul PDF, une page par dossier.
 * - En-tête : coordonnées et logo de l'organisation, fournis par le portail.
 */
class ServiceLettres
{
    /** Délai laissé au client dans la 2e relance et la mise en demeure (jours). */
    public const DELAI_JOURS = 8;

    public const MODELES = [
        'relance_1' => [
            'libelle' => '1re relance',
            'objet' => 'Rappel : échéance impayée sur votre prêt n° :pret',
            'paragraphes' => [
                'Sauf erreur de notre part, votre prêt n° :pret présente à ce jour un montant impayé de :montant, dû depuis le :date_impaye (:jours jours de retard).',
                'Il s’agit peut-être d’un simple oubli. Nous vous invitons à régulariser cette situation dans les meilleurs délais auprès de votre agence (:agence).',
                'Si vous rencontrez des difficultés de remboursement, prenez contact avec nous dès maintenant : ensemble, nous rechercherons une solution adaptée à votre situation.',
                'Si ce paiement a été effectué entre-temps, nous vous prions de ne pas tenir compte de ce courrier.',
            ],
            'formule' => 'Nous vous prions d’agréer, Madame, Monsieur, nos salutations distinguées.',
            'mention' => null,
        ],
        'relance_2' => [
            'libelle' => '2e relance',
            'objet' => 'Deuxième rappel : impayé sur votre prêt n° :pret',
            'paragraphes' => [
                'Malgré notre précédent rappel, nous constatons que votre prêt n° :pret présente toujours un montant impayé de :montant, dû depuis le :date_impaye, soit :jours jours de retard.',
                'Nous vous demandons de régulariser cette situation dans un délai de :delai jours à compter de la réception de la présente, en vous présentant à votre agence (:agence).',
                'Faute de règlement ou de prise de contact dans ce délai, nous serons contraints de poursuivre le recouvrement par d’autres moyens, notamment une visite à votre domicile et l’envoi d’une mise en demeure.',
                'Si vous avez réglé cette somme entre-temps, merci de nous en présenter le justificatif.',
            ],
            'formule' => 'Nous vous prions d’agréer, Madame, Monsieur, nos salutations distinguées.',
            'mention' => null,
        ],
        'mise_en_demeure' => [
            'libelle' => 'Mise en demeure',
            'objet' => 'Mise en demeure de payer — prêt n° :pret',
            'paragraphes' => [
                'Malgré nos relances successives, votre prêt n° :pret reste impayé depuis le :date_impaye, soit :jours jours de retard.',
                'Par la présente, nous vous mettons en demeure de nous régler la somme de :montant_lettres (:montant), dans un délai de :delai jours à compter de la réception de cette lettre.',
                'À défaut de paiement intégral dans ce délai, nous nous réservons le droit d’engager, sans autre avis, toute procédure utile au recouvrement de notre créance, y compris par voie judiciaire, et de mettre en œuvre les garanties attachées à votre prêt. Les frais qui en résulteront pourront être mis à votre charge.',
                'Nous restons disposés à examiner toute proposition sérieuse de règlement, à condition que vous nous contactiez avant l’expiration de ce délai.',
            ],
            'formule' => 'Veuillez agréer, Madame, Monsieur, nos salutations distinguées.',
            'mention' => 'Lettre remise en main propre contre décharge ou envoyée par lettre recommandée avec accusé de réception.',
        ],
    ];

    public function __construct(private readonly Portail $portail, private readonly Parametres $parametres) {}

    /** Modèles que cette personne peut imprimer. */
    public static function modelesPermis(Contexte $contexte): array
    {
        if (! $contexte->peutAgir()) {
            return [];
        }

        return array_filter(self::MODELES, fn ($m, $code) => $code !== 'mise_en_demeure' || $contexte->estAdministrateur() || $contexte->estSuperviseur(), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Enregistre les lettres et renvoie le PDF (une page par dossier).
     *
     * @param  Collection<int, Dossier>  $dossiers  déjà vérifiés dans la portée de la personne
     */
    public function imprimer(Collection $dossiers, string $modele, Contexte $contexte, ?string $jetonAcces): Response
    {
        // Une lettre seule arrive dans une collection simple : on la convertit pour charger les débiteurs d'un coup
        $dossiers = \Illuminate\Database\Eloquent\Collection::make($dossiers->all())->loadMissing('debiteur');
        $lot = $dossiers->count() > 1 ? (string) Str::uuid() : null;

        $lettres = DB::transaction(fn () => $dossiers->map(fn (Dossier $d) => Lettre::create([
            'organisation' => $contexte->organisation,
            'dossier_id' => $d->id,
            'modele' => $modele,
            'reference' => $this->prochaineReference($contexte->organisation),
            'lot' => $lot,
            'montant_impaye' => (int) $d->montant_impaye,
            'jours_retard' => $d->joursRetard(),
            'auteur_identifiant' => $contexte->identifiant,
            'auteur_nom' => $contexte->nom,
        ])));

        // La lettre compte comme une action sur le dossier (file du jour, « sans action depuis »)
        Dossier::whereIn('id', $dossiers->pluck('id'))->update(['derniere_action_le' => now()]);

        $pages = $dossiers->values()->map(fn (Dossier $d, int $i) => $this->page($d, $lettres[$i], $modele, $contexte));
        $texte = $this->parametres->modeleLettre($contexte->organisation, $modele);

        $pdf = Pdf::loadView('lettres.pdf', [
            'pages' => $pages,
            'organisation' => $contexte->nomOrganisation,
            'coordonnees' => $contexte->coordonnees,
            'logo' => $this->logo($contexte, $jetonAcces),
            'modele' => $texte,
        ])->setPaper('a4')
            // Seuls les caractères utilisés de la police sont intégrés : quelques dizaines de Ko au lieu de près d'1 Mo par PDF
            ->setOption('isFontSubsettingEnabled', true);

        $nom = Str::slug(self::MODELES[$modele]['libelle']).'-'.($dossiers->count() === 1 ? $dossiers->first()->numero_pret : $dossiers->count().'-dossiers').'.pdf';

        return $pdf->stream($nom);
    }

    /** Aperçu du modèle de l'organisation avec un client fictif (écran Paramètres) : rien n'est enregistré. */
    public function apercu(string $modele, Contexte $contexte, ?string $jetonAcces): Response
    {
        $dossier = new Dossier([
            'numero_pret' => '000123', 'agence' => $contexte->agence ?: 'Siège', 'montant_impaye' => 245000, 'impaye_capital' => 200000, 'impaye_interets' => 38000, 'impaye_penalites' => 7000,
            'date_premier_impaye' => now()->subDays(38)->startOfDay(), 'statut' => Dossier::EN_COURS,
        ]);
        $dossier->setRelation('debiteur', new \App\Models\Debiteur(['nom' => 'RAKOTO Jean (exemple)', 'numero_client' => 'C-000123',
            'adresse' => 'Lot II A 45, Antananarivo', 'telephone' => '034 00 000 00']));
        $lettre = new Lettre(['reference' => 'LR-'.now()->year.'-EXEMPLE']);
        $texte = $this->parametres->modeleLettre($contexte->organisation, $modele);

        return Pdf::loadView('lettres.pdf', [
            'pages' => collect([$this->page($dossier, $lettre, $modele, $contexte)]),
            'organisation' => $contexte->nomOrganisation,
            'coordonnees' => $contexte->coordonnees,
            'logo' => $this->logo($contexte, $jetonAcces),
            'modele' => $texte,
        ])->setPaper('a4')->setOption('isFontSubsettingEnabled', true)->stream('apercu-'.$modele.'.pdf');
    }

    /** Texte d'une page, champs remplacés (montants et dates au format malgache, montant en lettres). Public : vérifié par les tests. */
    public function page(Dossier $d, Lettre $lettre, string $modele, Contexte $contexte): array
    {
        $champs = [
            ':montant_lettres' => NombreEnLettres::convertir((int) $d->montant_impaye).' ariary',
            ':montant' => Format::ariary((int) $d->montant_impaye),
            ':date_impaye' => Format::date($d->date_premier_impaye),
            ':jours' => (string) $d->joursRetard(),
            ':pret' => $d->numero_pret,
            ':client' => (string) $d->debiteur?->nom,
            ':agence' => $d->agence ?: $contexte->nomOrganisation,
            ':delai' => (string) self::DELAI_JOURS,
        ];
        $remplir = fn (string $texte) => strtr($texte, $champs);
        $texte = $this->parametres->modeleLettre($contexte->organisation, $modele);

        return [
            'reference' => $lettre->reference,
            'date' => Format::date(now()),
            'dossier' => $d,
            'objet' => $remplir($texte['objet']),
            'paragraphes' => array_map($remplir, $texte['paragraphes']),
            'signataire' => $contexte->nom,
            'qualite' => $contexte->libelleRole(),
        ];
    }

    /** Référence continue par organisation et par année : LR-2026-00042. */
    private function prochaineReference(string $organisation): string
    {
        $annee = now()->year;
        $prefixe = "LR-{$annee}-";
        $dernier = Lettre::where('organisation', $organisation)->where('reference', 'like', $prefixe.'%')->lockForUpdate()->max('reference');
        $numero = $dernier ? (int) substr($dernier, strlen($prefixe)) + 1 : 1;

        return $prefixe.str_pad((string) $numero, 5, '0', STR_PAD_LEFT);
    }

    /** Logo de l'organisation en image intégrée (PNG ou JPEG : formats sûrs pour le PDF), gardé quelques heures. */
    public function logo(Contexte $contexte, ?string $jetonAcces): ?string
    {
        if (empty($contexte->coordonnees['logo']) || ! $jetonAcces) {
            return null;
        }

        $logo = Cache::remember("lettres:logo:{$contexte->organisation}", now()->addHours(6), function () use ($jetonAcces) {
            $image = $this->portail->logo($jetonAcces);
            if (! $image) {
                return '';
            }
            // WebP converti en PNG : le moteur PDF ne le lit pas partout
            if ($image['type'] === 'image/webp' && ($gd = @imagecreatefromstring($image['contenu']))) {
                ob_start();
                imagepng($gd);
                $image = ['type' => 'image/png', 'contenu' => (string) ob_get_clean()];
            }

            return 'data:'.$image['type'].';base64,'.base64_encode($image['contenu']);
        });

        return $logo ?: null;
    }
}
