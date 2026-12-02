import { Link, router, usePage } from '@inertiajs/react';
import axios from 'axios';
import { useCallback, useEffect, useRef, useState } from 'react';
import { ilYa } from '../lib/format';
import { useTraduction } from '../lib/traduction';
import Icone from './Icone';

/** Icône et couleur de chaque type de notification. */
export const TYPES_NOTIFICATION = {
    echeance: ['abonnement', 'bg-accent-clair text-accent-fonce'],
    facture: ['facture', 'bg-info-clair text-info'],
    support: ['aide', 'bg-primaire-clair text-primaire'],
    demande: ['journal', 'bg-primaire-clair text-primaire'],
    invitation: ['utilisateurs', 'bg-succes-clair text-succes'],
    equipe: ['parametres', 'bg-fond text-texte'],
    maintenance: ['alerte', 'bg-avertissement-clair text-avertissement'],
    annonce: ['cloche', 'bg-accent-clair text-accent-fonce'],
};

export function IconeNotification({ type }) {
    const [icone, couleurs] = TYPES_NOTIFICATION[type] ?? ['cloche', 'bg-fond text-texte'];
    return (
        <span className={`flex h-8 w-8 shrink-0 items-center justify-center rounded-full ${couleurs}`}>
            <Icone nom={icone} className="h-4 w-4" />
        </span>
    );
}

const INTERVALLE_MS = 60000;

/** Cloche de l'en-tête (F-40) : pastille des non lues, dernières notifications, lien vers l'historique. */
export default function Cloche() {
    const { notificationsNonLues } = usePage().props;
    const [nonLues, setNonLues] = useState(notificationsNonLues ?? 0);
    const [ouvert, setOuvert] = useState(false);
    const [liste, setListe] = useState(null);
    const zone = useRef(null);
    const t = useTraduction();

    // Le compteur partagé par Inertia fait foi à chaque changement de page
    useEffect(() => setNonLues(notificationsNonLues ?? 0), [notificationsNonLues]);

    // Rafraîchissement discret, seulement quand l'onglet est visible
    useEffect(() => {
        const rafraichir = () => document.visibilityState === 'visible' && axios.get('/notifications/compteur').then((r) => setNonLues(r.data.nonLues)).catch(() => {});
        const minuterie = setInterval(rafraichir, INTERVALLE_MS);
        return () => clearInterval(minuterie);
    }, []);

    const charger = useCallback(() => {
        axios.get('/notifications/recentes').then((r) => {
            setListe(r.data.notifications);
            setNonLues(r.data.nonLues);
        }).catch(() => setListe([]));
    }, []);

    useEffect(() => {
        if (!ouvert) return;
        charger();
        const fermer = (e) => zone.current && !zone.current.contains(e.target) && setOuvert(false);
        const echap = (e) => e.key === 'Escape' && setOuvert(false);
        document.addEventListener('mousedown', fermer);
        document.addEventListener('keydown', echap);
        return () => {
            document.removeEventListener('mousedown', fermer);
            document.removeEventListener('keydown', echap);
        };
    }, [ouvert, charger]);

    const toutLire = () =>
        axios.post('/notifications/lues', {}, { headers: { Accept: 'application/json' } }).then(() => {
            setNonLues(0);
            setListe((l) => l?.map((n) => ({ ...n, lue: true })));
            router.reload({ only: ['notificationsNonLues'] });
        });

    return (
        <div className="relative" ref={zone}>
            <button
                type="button"
                onClick={() => setOuvert(!ouvert)}
                className="relative flex h-9 w-9 items-center justify-center rounded-full text-secondaire hover:bg-fond hover:text-encre"
                aria-label={nonLues ? t('Notifications : :n non lue(s)', { n: nonLues }) : t('Notifications')}
                aria-expanded={ouvert}
            >
                <Icone nom="cloche" className="h-5 w-5" />
                {nonLues > 0 && (
                    <span className="absolute top-0.5 right-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-erreur px-1 text-[10px] font-bold text-white">
                        {nonLues > 99 ? '99+' : nonLues}
                    </span>
                )}
            </button>

            {ouvert && (
                <div className="absolute right-0 z-40 mt-2 w-[22rem] max-w-[calc(100vw-2rem)] overflow-hidden rounded-carte border border-bordure bg-white shadow-xl" role="dialog" aria-label={t('Notifications')}>
                    <div className="flex items-center justify-between border-b border-bordure px-4 py-3">
                        <span className="text-sm font-bold text-encre">{t('Notifications')}</span>
                        {nonLues > 0 && (
                            <button type="button" onClick={toutLire} className="text-xs font-semibold text-primaire hover:underline">
                                {t('Tout marquer comme lu')}
                            </button>
                        )}
                    </div>
                    <div className="max-h-[26rem] overflow-y-auto">
                        {liste === null ? (
                            <p className="p-6 text-center text-sm text-secondaire">{t('Chargement…')}</p>
                        ) : liste.length === 0 ? (
                            <p className="p-6 text-center text-sm text-secondaire">{t('Aucune notification pour l’instant.')}</p>
                        ) : (
                            <ul className="divide-y divide-bordure">
                                {liste.map((n) => (
                                    <li key={n.id}>
                                        <Link href={`/notifications/${n.id}`} onClick={() => setOuvert(false)} className={`flex gap-3 px-4 py-3 hover:bg-fond ${n.lue ? '' : 'bg-primaire-clair/30'}`}>
                                            <IconeNotification type={n.type} />
                                            <span className="min-w-0 flex-1">
                                                <span className={`block text-sm ${n.lue ? 'text-texte' : 'font-semibold text-encre'}`}>{n.titre}</span>
                                                {n.texte && <span className="mt-0.5 line-clamp-2 block text-xs text-secondaire">{n.texte}</span>}
                                                <span className="mt-1 block text-[11px] text-secondaire">{ilYa(n.creeLe, t.langue)}</span>
                                            </span>
                                            {!n.lue && <span className="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-primaire" aria-label={t('non lue')} />}
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                    <Link href="/notifications" onClick={() => setOuvert(false)} className="block border-t border-bordure px-4 py-2.5 text-center text-sm font-semibold text-primaire hover:bg-fond">
                        {t('Voir tout l’historique')}
                    </Link>
                </div>
            )}
        </div>
    );
}
