import { Head, Link, router } from '@inertiajs/react';
import { IconeNotification } from '../../Components/Cloche';
import Pagination from '../../Components/Pagination';
import LayoutPortail from '../../Layouts/LayoutPortail';
import { ilYa } from '../../lib/format';

/** Historique des notifications (F-40). */
export default function Notifications({ notifications, nonLuesSeulement, notificationsNonLues }) {
    const filtrer = (non_lues) => router.get('/notifications', non_lues ? { non_lues: 1 } : {}, { preserveScroll: true, replace: true });

    return (
        <LayoutPortail>
            <Head title="Notifications" />
            <div className="mx-auto max-w-3xl">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold text-encre">Notifications</h1>
                        <p className="mt-1 text-sm text-secondaire">Échéances, factures, réponses du support et activité de votre organisation.</p>
                    </div>
                    {notificationsNonLues > 0 && (
                        <button type="button" onClick={() => router.post('/notifications/lues', {}, { preserveScroll: true })} className="rounded-champ border border-bordure px-4 py-2.5 text-sm font-semibold text-primaire hover:bg-primaire-clair">
                            Tout marquer comme lu
                        </button>
                    )}
                </div>

                <div className="mt-6 flex gap-1" role="tablist">
                    {[[false, 'Toutes'], [true, `Non lues (${notificationsNonLues})`]].map(([valeur, libelle]) => (
                        <button
                            key={libelle}
                            type="button"
                            role="tab"
                            aria-selected={nonLuesSeulement === valeur}
                            onClick={() => filtrer(valeur)}
                            className={`rounded-full px-3.5 py-1.5 text-sm font-semibold ${nonLuesSeulement === valeur ? 'bg-primaire text-white' : 'text-texte hover:bg-fond'}`}
                        >
                            {libelle}
                        </button>
                    ))}
                </div>

                {notifications.data.length === 0 ? (
                    <p className="mt-4 rounded-carte border border-dashed border-bordure p-8 text-center text-sm text-secondaire">
                        {nonLuesSeulement ? 'Tout est lu.' : 'Aucune notification pour l’instant.'}
                    </p>
                ) : (
                    <ul className="mt-4 divide-y divide-bordure overflow-hidden rounded-carte border border-bordure bg-white">
                        {notifications.data.map((n) => (
                            <li key={n.id}>
                                <Link href={`/notifications/${n.id}`} className={`flex gap-3 px-4 py-3.5 hover:bg-fond ${n.lue ? '' : 'bg-primaire-clair/30'}`}>
                                    <IconeNotification type={n.type} />
                                    <span className="min-w-0 flex-1">
                                        <span className={`block text-sm ${n.lue ? 'text-texte' : 'font-semibold text-encre'}`}>{n.titre}</span>
                                        {n.texte && <span className="mt-0.5 block text-sm text-secondaire">{n.texte}</span>}
                                        <span className="mt-1 block text-xs text-secondaire" title={new Date(n.creeLe).toLocaleString('fr-FR')}>{ilYa(n.creeLe)}</span>
                                    </span>
                                    {!n.lue && <span className="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-primaire" aria-label="non lue" />}
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
                <Pagination pagination={notifications} />
            </div>
        </LayoutPortail>
    );
}

