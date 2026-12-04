<?php

namespace App\Services;

use App\Mail\RecapitulatifEcheancesMail;
use App\Models\Agent;
use App\Models\Dossier;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * E-mail du matin aux agents (décision du 03/12/2026) : leurs échéances à encaisser aujourd'hui, celles à rappeler
 * dans les prochains jours et celles en retard, pour les prêts avec échéancier qui leur sont affectés.
 *
 * - Envoyé seulement s'il y a quelque chose à faire, et une seule fois par jour (table recapitulatifs_envoyes).
 * - Destinataires : personnes connues de l'outil (déjà connectées) avec une adresse e-mail et des prêts affectés.
 * - Lancé chaque matin après le recalcul des échéanciers (retards et pénalités du jour).
 */
class RecapitulatifEcheances
{
    /** Nombre d'échéances détaillées par rubrique dans l'e-mail (le reste est résumé). */
    public const LIGNES_MAX = 20;

    /** @return array{envoyes: int, ignores: int, erreurs: int} */
    public function envoyer(?string $organisation = null): array
    {
        $bilan = ['envoyes' => 0, 'ignores' => 0, 'erreurs' => 0];
        $aujourdhui = CarbonImmutable::today();

        // Personnes qui ont au moins un prêt avec échéancier non soldé
        $personnes = Dossier::query()->where('avec_echeancier', true)->where('statut', '!=', Dossier::REGULARISE)
            ->whereNotNull('agent_identifiant')->when($organisation, fn ($q) => $q->where('organisation', $organisation))
            ->select('organisation', 'agent_identifiant')->distinct()->get();

        foreach ($personnes as $p) {
            $agent = Agent::where('organisation', $p->organisation)->where('identifiant', $p->agent_identifiant)->first();
            if (! $agent || ! $agent->email || $agent->estEnAttente()) {
                $bilan['ignores']++;

                continue;
            }
            $deja = DB::table('recapitulatifs_envoyes')->where('organisation', $p->organisation)->where('identifiant', $agent->identifiant)
                ->whereDate('jour', $aujourdhui->toDateString())->exists();
            if ($deja) {
                $bilan['ignores']++;

                continue;
            }

            $contenu = $this->contenu($agent);
            if ($contenu['aujourdhui']->isEmpty() && $contenu['aVenir']->isEmpty() && $contenu['enRetard']->isEmpty()) {
                $bilan['ignores']++;

                continue;
            }

            try {
                // La ligne est posée avant l'envoi : deux tâches lancées en même temps n'envoient pas deux fois
                DB::table('recapitulatifs_envoyes')->insert([
                    'organisation' => $p->organisation, 'identifiant' => $agent->identifiant, 'email' => $agent->email,
                    'jour' => $aujourdhui->toDateString(), 'aujourdhui' => $contenu['aujourdhui']->count(),
                    'a_venir' => $contenu['aVenir']->count(), 'en_retard' => $contenu['enRetard']->count(), 'envoye_le' => now(),
                ]);
            } catch (QueryException) {
                $bilan['ignores']++;

                continue;
            }

            try {
                Mail::to($agent->email, $agent->nom)->locale(in_array($agent->langue, config('recouvrement.langues'), true) ? $agent->langue : 'fr')->send(new RecapitulatifEcheancesMail($agent, $contenu));
                $bilan['envoyes']++;
            } catch (\Throwable $e) {
                // Échec d'envoi : la ligne est retirée pour retenter au prochain passage
                DB::table('recapitulatifs_envoyes')->where('organisation', $p->organisation)->where('identifiant', $agent->identifiant)
                    ->whereDate('jour', $aujourdhui->toDateString())->delete();
                Log::warning('Récapitulatif des échéances non envoyé', ['agent' => $agent->identifiant, 'erreur' => $e->getMessage()]);
                $bilan['erreurs']++;
            }
        }

        return $bilan;
    }

    /** Échéances de la personne : aujourd'hui, prochains jours, en retard (portée « agent » : ses prêts). */
    public function contenu(Agent $agent): array
    {
        $contexte = new Contexte($agent->organisation, '', $agent->identifiant, $agent->nom, $agent->email, 'agent', $agent->agence, []);
        $aujourdhui = CarbonImmutable::today();
        $jours = (int) $contexte->parametre('echeances_rappel_jours');

        return [
            'aujourdhui' => ServiceEcheancier::echeances($contexte, $aujourdhui, $aujourdhui)->get(),
            'aVenir' => ServiceEcheancier::echeances($contexte, $aujourdhui->addDay(), $aujourdhui->addDays($jours))->get(),
            'enRetard' => ServiceEcheancier::echeances($contexte, null, $aujourdhui->subDay())->get(),
            'jours' => $jours,
        ];
    }
}
