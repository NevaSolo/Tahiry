import { Link, router } from '@inertiajs/react';
import { useTraduction } from '../lib/traduction';
import Icone from './Icone';

export const NIVEAUX_ANNONCE = {
    information: { libelle: 'Information', classes: 'border-info/30 bg-info-clair text-info', icone: 'aide' },
    nouveaute: { libelle: 'Nouveauté', classes: 'border-primaire/30 bg-primaire-clair text-primaire-fonce', icone: 'cloche' },
    important: { libelle: 'Important', classes: 'border-erreur/30 bg-erreur-clair text-erreur', icone: 'alerte' },
};

/** Une annonce (aussi utilisée pour l'aperçu dans le back-office). */
export function Annonce({ annonce, onFermer }) {
    const t = useTraduction();
    const niveau = NIVEAUX_ANNONCE[annonce.niveau] ?? NIVEAUX_ANNONCE.information;
    const classesLien = 'mt-1 inline-block text-sm font-bold underline-offset-2 hover:underline';

    return (
        <div role={annonce.niveau === 'important' ? 'alert' : 'status'} className={`flex items-start gap-3 rounded-carte border px-4 py-3 ${niveau.classes}`}>
            <Icone nom={niveau.icone} className="mt-0.5 h-5 w-5 shrink-0" />
            <div className="min-w-0 flex-1">
                <p className="text-sm">
                    <span className="mr-2 text-[11px] font-bold tracking-wide uppercase opacity-80">{t(niveau.libelle)}</span>
                    <strong>{annonce.titre}</strong>
                </p>
                <p className="mt-0.5 text-sm whitespace-pre-line text-texte">{annonce.texte}</p>
                {annonce.lien && (annonce.lienExterne ? (
                    <a href={annonce.lien} target="_blank" rel="noopener noreferrer" className={classesLien}>{annonce.libelleLien} ↗</a>
                ) : (
                    <Link href={annonce.lien} className={classesLien}>{annonce.libelleLien} →</Link>
                ))}
            </div>
            {onFermer && (
                <button type="button" onClick={onFermer} className="shrink-0 rounded-full p-1 opacity-70 hover:bg-white/60 hover:opacity-100" aria-label={t('Masquer l’annonce « :titre »', { titre: annonce.titre })} title={t('Masquer')}>
                    <Icone nom="fermer" className="h-4 w-4" />
                </button>
            )}
        </div>
    );
}

/** Annonces de l'équipe Tahiry sur le lanceur (F-15) ; chacun peut masquer celles qu'il a lues. */
export default function BandeauAnnonces({ annonces }) {
    if (!annonces?.length) return null;

    return (
        <div className="mt-5 space-y-3">
            {annonces.map((a) => (
                <Annonce key={a.id} annonce={a} onFermer={() => router.post(`/annonces/${a.id}/fermer`, {}, { preserveScroll: true, preserveState: true, only: ['annonces'] })} />
            ))}
        </div>
    );
}
