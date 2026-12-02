<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EtatOutil;
use App\Models\IncidentOutil;
use App\Models\JournalAudit;
use App\Models\Maintenance;
use App\Models\Organisation;
use App\Models\Outil;
use App\Models\Utilisateur;
use App\Notifications\MaintenancePlanifiee;
use App\Services\SanteOutils;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Supervision des outils (F-14) : état, incidents, maintenances planifiées. */
class SupervisionController extends Controller
{
    public function index(SanteOutils $sante): Response
    {
        $etats = EtatOutil::all()->keyBy('outil_id');
        $maintenances = $sante->maintenancesParOutil();

        return Inertia::render('Admin/Supervision/Index', [
            'outils' => Outil::where('statut', '!=', 'inactif')->orderBy('ordre')->orderBy('nom')->get()->map(function (Outil $o) use ($etats, $maintenances) {
                $etat = $etats->get($o->id);

                return [
                    'id' => $o->id, 'code' => $o->code, 'nom' => $o->nom, 'sigle' => $o->sigle, 'couleur' => $o->couleur,
                    'statutCatalogue' => $o->statut, 'urlSante' => $o->url_sante,
                    'etat' => SanteOutils::etatAffiche($o, $etat, $maintenances->get($o->id)),
                    'depuisLe' => $etat?->depuis_le?->toIso8601String(),
                    'verifieLe' => $etat?->verifie_le?->toIso8601String(),
                    'dureeMs' => $etat?->duree_ms,
                    'erreur' => $etat?->erreur,
                    'disponibilite30j' => $o->url_sante ? SanteOutils::disponibilite($o) : null,
                ];
            }),
            'incidents' => IncidentOutil::with('outil:id,nom')->where('debut_le', '>=', now()->subDays(30))->latest('debut_le')->limit(20)->get()
                ->map(fn (IncidentOutil $i) => [
                    'id' => $i->id, 'outil' => $i->outil?->nom, 'debutLe' => $i->debut_le->toIso8601String(),
                    'finLe' => $i->fin_le?->toIso8601String(), 'minutes' => $i->minutes(), 'cause' => $i->cause,
                ]),
            'maintenances' => Maintenance::with('outil:id,nom')->where(fn ($q) => $q->where('fin_le', '>', now()->subDays(30)))->orderByDesc('debut_le')->limit(30)->get()
                ->map(fn (Maintenance $m) => $m->resume() + [
                    'outil' => $m->outil?->nom,
                    'statut' => $m->annulee_le ? 'annulee' : ($m->estEnCours() ? 'en_cours' : ($m->fin_le->isPast() ? 'terminee' : 'a_venir')),
                ]),
        ]);
    }

    /** Contrôle immédiat d'un outil. */
    public function verifier(Outil $outil, SanteOutils $sante): RedirectResponse
    {
        if (! $outil->url_sante) {
            return back()->with('erreur', "Renseignez l’adresse de santé de « {$outil->nom} » dans le catalogue.");
        }

        $etat = $sante->verifier($outil);

        return $etat->erreur
            ? back()->with('erreur', "{$outil->nom} : échec du contrôle ({$etat->erreur})".($etat->etat === 'hors_ligne' ? '.' : ' — un second échec le déclarera indisponible.'))
            : back()->with('succes', "{$outil->nom} répond (HTTP {$etat->code_http}, {$etat->duree_ms} ms).");
    }

    public function planifier(Request $requete): RedirectResponse
    {
        $donnees = $requete->validate([
            'outil_id' => ['required', 'integer', 'exists:outils,id'],
            'debut_le' => ['required', 'date', 'after_or_equal:'.now()->subMinutes(5)->toDateTimeString()],
            'fin_le' => ['required', 'date', 'after:debut_le', 'before_or_equal:'.Carbon::parse($requete->input('debut_le', now()))->addDays(7)->toDateTimeString()],
            'message' => ['required', 'string', 'min:10', 'max:500'],
            'prevenir' => ['boolean'],
        ], [
            'debut_le.after_or_equal' => 'Une maintenance ne peut pas commencer dans le passé.',
            'fin_le.after' => 'La fin doit être après le début.',
            'fin_le.before_or_equal' => 'Une maintenance dure au plus 7 jours.',
            'message.required' => 'Expliquez aux utilisateurs ce qui se passe (affiché sur le portail).',
        ]);

        $debut = Carbon::parse($donnees['debut_le']);
        $fin = Carbon::parse($donnees['fin_le']);
        $chevauche = Maintenance::where('outil_id', $donnees['outil_id'])->whereNull('annulee_le')
            ->where('debut_le', '<', $fin)->where('fin_le', '>', $debut)->exists();
        if ($chevauche) {
            throw ValidationException::withMessages(['debut_le' => 'Une maintenance est déjà prévue pour cet outil sur cette période.']);
        }

        $maintenance = Maintenance::create([
            'outil_id' => $donnees['outil_id'], 'debut_le' => $debut, 'fin_le' => $fin,
            'message' => $donnees['message'], 'cree_par' => $requete->user()->id,
        ])->load('outil');
        JournalAudit::consigner('maintenance_planifiee', $requete->user(), $maintenance->outil, apres: [
            'outil' => $maintenance->outil->code, 'debut_le' => $debut->toDateTimeString(), 'fin_le' => $fin->toDateTimeString(),
        ]);

        $prevenus = 0;
        if ($donnees['prevenir'] ?? true) {
            $destinataires = $this->administrateursConcernes($maintenance->outil);
            $prevenus = $destinataires->count();
            if ($prevenus) {
                Notification::send($destinataires, new MaintenancePlanifiee($maintenance));
            }
        }

        return back()->with('succes', "Maintenance de {$maintenance->outil->nom} planifiée.".($prevenus ? " {$prevenus} administrateur(s) prévenu(s) par e-mail et dans la cloche." : ''));
    }

    public function annuler(Request $requete, Maintenance $maintenance): RedirectResponse
    {
        if ($maintenance->annulee_le || $maintenance->fin_le->isPast()) {
            return back()->with('erreur', 'Cette maintenance est déjà terminée ou annulée.');
        }

        $maintenance->update(['annulee_le' => now()]);
        JournalAudit::consigner('maintenance_annulee', $requete->user(), $maintenance->outil, apres: ['outil' => $maintenance->outil->code]);

        return back()->with('succes', "Maintenance de {$maintenance->outil->nom} annulée : l’outil s’ouvre de nouveau normalement.");
    }

    /** Administrateurs des organisations actives dont l'abonnement en vigueur inclut l'outil. */
    private function administrateursConcernes(Outil $outil)
    {
        $organisations = Organisation::where('statut', 'actif')->with('abonnementEnVigueur.offre.outils:id')->get()
            ->filter(fn (Organisation $o) => $o->abonnementEnVigueur?->offre->outils->contains('id', $outil->id))
            ->pluck('id');

        return Utilisateur::whereIn('organisation_id', $organisations)->where('statut', 'actif')
            ->where('role_portail', Utilisateur::ROLE_ADMIN_ORGANISATION)->get();
    }
}
