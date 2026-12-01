<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\LivrerWebhook;
use App\Models\EnvoiWebhook;
use App\Models\JournalAudit;
use App\Models\Outil;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Suivi des webhooks envoyés aux outils (F-73) : échecs, relance. */
class WebhookController extends Controller
{
    public function index(Request $requete): Response
    {
        $filtres = $requete->validate([
            'statut' => ['nullable', 'in:abandonne,en_attente,livre,tous'],
            'outil' => ['nullable', 'integer'],
            'evenement' => ['nullable', 'string', 'max:50'],
        ]);
        $statut = $filtres['statut'] ?? 'abandonne';

        $envois = EnvoiWebhook::with('outil:id,nom,sigle,couleur')
            ->when($statut !== 'tous', fn ($q) => $q->where('statut', $statut))
            ->when($filtres['outil'] ?? null, fn ($q, $id) => $q->where('outil_id', $id))
            ->when($filtres['evenement'] ?? null, fn ($q, $e) => $q->where('evenement', $e))
            ->orderByDesc('cree_le')->orderByDesc('id')
            ->paginate(30)
            ->withQueryString()
            ->through(fn (EnvoiWebhook $e) => [
                'id' => $e->id,
                'identifiant' => $e->identifiant,
                'outil' => $e->outil ? ['nom' => $e->outil->nom, 'sigle' => $e->outil->sigle, 'couleur' => $e->outil->couleur] : null,
                'evenement' => $e->evenement,
                'concerne' => $e->donnees_json['utilisateur']['email'] ?? $e->donnees_json['organisation']['nom'] ?? $e->donnees_json['message'] ?? null,
                'statut' => $e->statut,
                'tentatives' => $e->tentatives,
                'codeHttp' => $e->dernier_code_http,
                'erreur' => $e->derniere_erreur,
                'creeLe' => $e->cree_le?->toIso8601String(),
                'livreLe' => $e->livre_le?->toIso8601String(),
            ]);

        return Inertia::render('Admin/Webhooks/Index', [
            'envois' => $envois,
            'filtres' => ['statut' => $statut, 'outil' => $filtres['outil'] ?? null, 'evenement' => $filtres['evenement'] ?? null],
            'totaux' => [
                'abandonnes' => EnvoiWebhook::where('statut', 'abandonne')->where('evenement', '!=', 'ping')->count(), // hors tests
                'enAttente' => EnvoiWebhook::where('statut', 'en_attente')->count(),
                'livres24h' => EnvoiWebhook::where('statut', 'livre')->where('livre_le', '>=', now()->subDay())->count(),
            ],
            'outils' => Outil::whereNotNull('url_webhook')->orderBy('nom')->get(['id', 'nom']),
            'evenements' => EnvoiWebhook::query()->distinct()->orderBy('evenement')->pluck('evenement'),
        ]);
    }

    /** Nouvelle série de tentatives (même identifiant de livraison : l'outil ignore un doublon déjà traité). */
    public function relancer(Request $requete, EnvoiWebhook $envoi): RedirectResponse
    {
        if ($envoi->statut !== 'abandonne' || $envoi->evenement === 'ping') {
            return back()->with('erreur', 'Seul un envoi abandonné peut être relancé (un test se refait depuis le catalogue).');
        }

        $this->remettreEnFile($envoi);
        JournalAudit::consigner('webhooks_relances', $requete->user(), apres: ['nombre' => 1, 'evenement' => $envoi->evenement]);

        return back()->with('succes', "Envoi « {$envoi->evenement} » relancé vers {$envoi->outil?->nom}.");
    }

    /** Relance tous les envois abandonnés (d'un outil, ou de tous) : typiquement après une panne de l'outil. */
    public function relancerTout(Request $requete): RedirectResponse
    {
        $outilId = $requete->validate(['outil' => ['nullable', 'integer']])['outil'] ?? null;
        $envois = EnvoiWebhook::where('statut', 'abandonne')->where('evenement', '!=', 'ping')
            ->when($outilId, fn ($q) => $q->where('outil_id', $outilId))
            ->orderBy('id')->limit(500)->get();

        $envois->each(fn (EnvoiWebhook $e) => $this->remettreEnFile($e));
        JournalAudit::consigner('webhooks_relances', $requete->user(), apres: ['nombre' => $envois->count(), 'outil' => $outilId]);

        return back()->with('succes', $envois->isEmpty() ? 'Aucun envoi abandonné à relancer.' : "{$envois->count()} envoi(s) relancé(s), dans l’ordre d’origine.");
    }

    private function remettreEnFile(EnvoiWebhook $envoi): void
    {
        $envoi->update(['statut' => 'en_attente', 'tentatives' => 0]);
        LivrerWebhook::dispatch($envoi->id);
    }
}
