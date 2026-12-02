<?php

namespace App\Http\Controllers;

use App\Models\NotificationUtilisateur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Centre de notifications (F-40) : cloche de l'en-tête et page d'historique. Chacun ne voit que les siennes. */
class NotificationController extends Controller
{
    /** Dernières notifications pour le menu de la cloche. */
    public function recentes(Request $requete): JsonResponse
    {
        $u = $requete->user();

        return response()->json([
            'notifications' => NotificationUtilisateur::where('utilisateur_id', $u->id)->latest('cree_le')->latest('id')->limit(8)->get()
                ->map->resume()->values(),
            'nonLues' => NotificationUtilisateur::where('utilisateur_id', $u->id)->nonLues()->count(),
        ]);
    }

    /** Nombre de non lues : interrogé régulièrement par la cloche. */
    public function compteur(Request $requete): JsonResponse
    {
        return response()->json(['nonLues' => NotificationUtilisateur::where('utilisateur_id', $requete->user()->id)->nonLues()->count()]);
    }

    public function index(Request $requete): Response
    {
        $u = $requete->user();
        $nonLuesSeulement = $requete->boolean('non_lues');

        return Inertia::render('Notifications/Index', [
            'notifications' => NotificationUtilisateur::where('utilisateur_id', $u->id)
                ->when($nonLuesSeulement, fn ($q) => $q->nonLues())
                ->latest('cree_le')->latest('id')
                ->paginate(20)->withQueryString()
                ->through(fn (NotificationUtilisateur $n) => $n->resume()),
            'nonLuesSeulement' => $nonLuesSeulement,
        ]);
    }

    /** Marque comme lue et ouvre la page concernée. */
    public function ouvrir(Request $requete, NotificationUtilisateur $notification): RedirectResponse
    {
        abort_unless($notification->utilisateur_id === $requete->user()->id, 404);

        if (! $notification->lue_le) {
            $notification->update(['lue_le' => now()]);
        }

        // Lien interne uniquement (jamais de redirection vers un autre site)
        $lien = $notification->lien;

        return redirect(is_string($lien) && str_starts_with($lien, '/') && ! str_starts_with($lien, '//') ? $lien : route('notifications.index'));
    }

    public function toutLire(Request $requete): RedirectResponse|JsonResponse
    {
        NotificationUtilisateur::where('utilisateur_id', $requete->user()->id)->nonLues()->update(['lue_le' => now()]);

        return $requete->expectsJson() && ! $requete->header('X-Inertia')
            ? response()->json(['nonLues' => 0])
            : back()->with('succes', __('Toutes les notifications sont marquées comme lues.'));
    }
}
