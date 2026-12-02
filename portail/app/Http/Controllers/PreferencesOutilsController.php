<?php

namespace App\Http\Controllers;

use App\Models\Outil;
use App\Models\PreferenceOutil;
use App\Services\OutilsUtilisateur;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Favoris et ordre personnel des outils du lanceur (F-13). Préférences propres à chaque utilisateur. */
class PreferencesOutilsController extends Controller
{
    /** Épingle ou désépingle un outil que l'utilisateur peut utiliser. */
    public function epingler(Request $requete, Outil $outil, OutilsUtilisateur $outils): RedirectResponse
    {
        $u = $requete->user();
        $ligne = collect($outils->lister($u))->firstWhere('code', $outil->code);
        abort_unless($ligne && $ligne['etat'] === 'actif', 404);

        $preference = PreferenceOutil::firstOrNew(['utilisateur_id' => $u->id, 'outil_id' => $outil->id]);
        $preference->epingle = ! $preference->epingle;
        $preference->save();

        return back()->with('succes', __($preference->epingle ? '« :outil » ajouté à vos favoris.' : '« :outil » retiré de vos favoris.', ['outil' => $outil->nom]));
    }

    /** Enregistre l'ordre choisi (liste complète des codes, dans l'ordre affiché). */
    public function ordonner(Request $requete, OutilsUtilisateur $outils): RedirectResponse
    {
        $u = $requete->user();
        $visibles = collect($outils->lister($u))->pluck('code');

        $codes = collect($requete->validate([
            'codes' => ['required', 'array', 'max:100'],
            'codes.*' => ['string', 'distinct'],
        ])['codes'])->filter(fn ($c) => $visibles->contains($c))->values();

        $ids = Outil::whereIn('code', $codes)->pluck('id', 'code');

        DB::transaction(function () use ($codes, $ids, $u) {
            foreach ($codes as $position => $code) {
                PreferenceOutil::updateOrCreate(['utilisateur_id' => $u->id, 'outil_id' => $ids[$code]], ['position' => $position]);
            }
        });

        return back();
    }

    /** Revient à l'ordre du catalogue (les favoris sont conservés). */
    public function reinitialiser(Request $requete): RedirectResponse
    {
        PreferenceOutil::where('utilisateur_id', $requete->user()->id)->update(['position' => null]);

        return back()->with('succes', __('Ordre par défaut rétabli.'));
    }
}
