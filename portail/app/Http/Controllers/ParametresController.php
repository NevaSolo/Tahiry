<?php

namespace App\Http\Controllers;

use App\Models\Agence;
use App\Models\JournalAudit;
use App\Models\Organisation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Paramètres de l'organisation (F-20, F-24), réservés à ses administrateurs :
 * profil (raison sociale, identifiants fiscaux, contacts, fuseau horaire, logo) et agences.
 * Le code et le type de l'organisation relèvent de l'éditeur (back-office).
 */
class ParametresController extends Controller
{
    public const FUSEAUX = [
        'Indian/Antananarivo' => 'Madagascar (UTC+3)',
        'Indian/Comoro' => 'Comores (UTC+3)',
        'Indian/Mayotte' => 'Mayotte (UTC+3)',
        'Indian/Reunion' => 'La Réunion (UTC+4)',
        'Indian/Mauritius' => 'Maurice (UTC+4)',
        'Africa/Nairobi' => 'Afrique de l’Est (UTC+3)',
        'Europe/Paris' => 'France (UTC+1 / +2)',
        'UTC' => 'UTC',
    ];

    /** 1 Mo, bornée par la limite d'envoi du serveur. */
    public static function tailleLogoKo(): int
    {
        return \App\Support\LimiteEnvoi::ko(1024);
    }

    public function index(Request $requete): Response
    {
        $organisation = $this->organisation($requete);

        return Inertia::render('Parametres/Index', [
            'organisation' => [
                'code' => $organisation->code,
                'nom' => $organisation->nom,
                'type' => $organisation->type,
                'nif' => $organisation->nif,
                'stat' => $organisation->stat,
                'adresse' => $organisation->adresse,
                'telephone' => $organisation->telephone,
                'email' => $organisation->email,
                'fuseauHoraire' => $organisation->fuseau_horaire,
                'logo' => $organisation->chemin_logo ? route('organisation.logo', ['v' => $organisation->modifie_le?->timestamp]) : null,
            ],
            'agences' => $organisation->agences()->withCount('utilisateurs')->orderBy('nom')->get()
                ->map(fn (Agence $a) => ['id' => $a->id, 'nom' => $a->nom, 'region' => $a->region, 'utilisateurs' => $a->utilisateurs_count]),
            'fuseaux' => self::FUSEAUX,
            'tailleLogoKo' => self::tailleLogoKo(),
        ]);
    }

    public function profil(Request $requete): RedirectResponse
    {
        $organisation = $this->organisation($requete);
        $donnees = $requete->validate([
            'nom' => ['required', 'string', 'max:150'],
            'nif' => ['nullable', 'string', 'max:30', 'regex:/^[0-9 ]*$/'],
            'stat' => ['nullable', 'string', 'max:30', 'regex:/^[0-9 ]*$/'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ]{6,}$/'],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'fuseau_horaire' => ['required', Rule::in(array_keys(self::FUSEAUX))],
        ], [
            'nom.required' => __('Indiquez la raison sociale.'),
            'nif.regex' => __('Le NIF ne contient que des chiffres.'),
            'stat.regex' => __('Le numéro STAT ne contient que des chiffres.'),
            'telephone.regex' => __('Numéro invalide (ex. +261 34 00 000 00).'),
            'email.email' => __('Adresse e-mail invalide.'),
        ]);

        $avant = $organisation->only(array_keys($donnees));
        $organisation->update($donnees);
        $modifies = array_keys(array_filter($donnees, fn ($v, $k) => $v !== $avant[$k], ARRAY_FILTER_USE_BOTH));

        if ($modifies) {
            JournalAudit::consigner('organisation_modifiee', $requete->user(), $organisation,
                array_intersect_key($avant, array_flip($modifies)), array_intersect_key($organisation->only($modifies), array_flip($modifies)));
        }

        return back()->with('succes', __('Profil de l’organisation enregistré. Les prochaines factures reprendront ces informations.'));
    }

    public function logo(Request $requete): RedirectResponse
    {
        $organisation = $this->organisation($requete);
        $requete->validate([
            // SVG exclu : il peut contenir du script
            'logo' => ['required', 'file', 'mimes:png,jpg,jpeg,webp', 'max:'.self::tailleLogoKo(), 'dimensions:min_width=64,min_height=64,max_width=2000,max_height=2000'],
        ], [
            'logo.mimes' => __('Format accepté : PNG, JPEG ou WebP.'),
            'logo.max' => __('Le logo ne doit pas dépasser :taille.', ['taille' => \App\Support\Taille::lisible(self::tailleLogoKo())]),
            'logo.uploaded' => __('Le logo n’a pas pu être envoyé : il dépasse probablement la taille autorisée (:taille). Réduisez l’image ou exportez-la en PNG ou WebP.', ['taille' => \App\Support\Taille::lisible(self::tailleLogoKo())]),
            'logo.dimensions' => __('Le logo doit mesurer entre 64 et 2 000 pixels de côté.'),
        ]);

        $ancien = $organisation->chemin_logo;
        $chemin = $requete->file('logo')->store("logos/{$organisation->code}", 'local');
        $organisation->update(['chemin_logo' => $chemin]);
        if ($ancien && $ancien !== $chemin) {
            Storage::disk('local')->delete($ancien);
        }

        JournalAudit::consigner('organisation_modifiee', $requete->user(), $organisation, apres: ['logo' => 'remplacé']);

        return back()->with('succes', __('Logo enregistré.'));
    }

    public function supprimerLogo(Request $requete): RedirectResponse
    {
        $organisation = $this->organisation($requete);

        if ($organisation->chemin_logo) {
            Storage::disk('local')->delete($organisation->chemin_logo);
            $organisation->update(['chemin_logo' => null]);
            JournalAudit::consigner('organisation_modifiee', $requete->user(), $organisation, apres: ['logo' => 'retiré']);
        }

        return back()->with('succes', __('Logo retiré.'));
    }

    /** Logo de l'organisation de la personne connectée (stockage privé : pas de lien public). */
    public function afficherLogo(Request $requete): StreamedResponse
    {
        $chemin = $requete->user()->organisation->chemin_logo;
        abort_unless($chemin && Storage::disk('local')->exists($chemin), 404);

        return Storage::disk('local')->response($chemin, null, [
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    // --- Agences (F-24) ---

    public function creerAgence(Request $requete): RedirectResponse
    {
        $organisation = $this->organisation($requete);
        $agence = $organisation->agences()->create($this->validerAgence($requete, $organisation));
        JournalAudit::consigner('agence_creee', $requete->user(), $agence, apres: ['nom' => $agence->nom]);

        return back()->with('succes', __('Agence « :agence » créée. Rattachez-y les utilisateurs depuis l’écran Utilisateurs.', ['agence' => $agence->nom]));
    }

    public function modifierAgence(Request $requete, Agence $agence): RedirectResponse
    {
        $organisation = $this->organisation($requete);
        abort_unless($agence->organisation_id === $organisation->id, 404);

        $donnees = $this->validerAgence($requete, $organisation, $agence);
        $avant = $agence->only(['nom', 'region']);
        $agence->update($donnees);
        JournalAudit::consigner('agence_modifiee', $requete->user(), $agence, $avant, $agence->only(['nom', 'region']));

        return back()->with('succes', __('Agence « :agence » enregistrée. Les outils afficheront le nouveau nom à la prochaine connexion.', ['agence' => $agence->nom]));
    }

    public function supprimerAgence(Request $requete, Agence $agence): RedirectResponse
    {
        $organisation = $this->organisation($requete);
        abort_unless($agence->organisation_id === $organisation->id, 404);

        $rattaches = $agence->utilisateurs()->count();
        if ($rattaches > 0) {
            return back()->with('erreur', __('L’agence « :agence » compte encore :n utilisateur(s) : rattachez-les à une autre agence avant de la supprimer.', ['agence' => $agence->nom, 'n' => $rattaches]));
        }

        $agence->delete();
        JournalAudit::consigner('agence_supprimee', $requete->user(), $organisation, apres: ['nom' => $agence->nom]);

        return back()->with('succes', __('Agence « :agence » supprimée.', ['agence' => $agence->nom]));
    }

    private function validerAgence(Request $requete, Organisation $organisation, ?Agence $agence = null): array
    {
        return $requete->validate([
            'nom' => ['required', 'string', 'max:100', Rule::unique('agences', 'nom')->where('organisation_id', $organisation->id)->ignore($agence?->id)],
            'region' => ['nullable', 'string', 'max:60'],
        ], [
            'nom.required' => __('Indiquez le nom de l’agence.'),
            'nom.unique' => __('Une agence porte déjà ce nom.'),
        ]);
    }

    private function organisation(Request $requete): Organisation
    {
        abort_unless($requete->user()->estAdminOrganisation(), 403, 'Réservé aux administrateurs de l’organisation.');

        return $requete->user()->organisation;
    }
}
