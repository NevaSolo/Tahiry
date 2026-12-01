import { Head, router } from '@inertiajs/react';
import { confirmer } from '../../../Components/Confirmation';
import Badge from '../../../Components/Badge';
import IconeOutil from '../../../Components/IconeOutil';
import Pagination from '../../../Components/Pagination';
import LayoutPortail from '../../../Layouts/LayoutPortail';
import { ilYa } from '../../../lib/format';

const STATUTS = { abandonne: ['Abandonné', 'erreur'], en_attente: ['En attente', 'avertissement'], livre: ['Livré', 'succes'] };
const styleFiltre = 'h-10 rounded-champ border border-bordure bg-white px-3 text-sm text-encre focus:border-primaire focus:outline-none';

function Total({ libelle, valeur, alerte }) {
    return (
        <div className={`rounded-carte border p-4 ${alerte ? 'border-erreur/30 bg-erreur-clair/40' : 'border-bordure bg-white'}`}>
            <p className="text-xs text-secondaire">{libelle}</p>
            <p className={`mt-1 text-xl font-bold ${alerte ? 'text-erreur' : 'text-encre'}`}>{valeur}</p>
        </div>
    );
}

/** Back-office : webhooks envoyés aux outils (F-73) — échecs et relance. */
export default function Webhooks({ envois, filtres, totaux, outils, evenements }) {
    const filtrer = (changements) => {
        const p = Object.fromEntries(Object.entries({ ...filtres, ...changements }).filter(([, v]) => v));
        router.get('/admin/webhooks', p, { preserveState: true, preserveScroll: true, replace: true });
    };
    const relancerTout = async () => {
        const cible = outils.find((o) => o.id === Number(filtres.outil));
        const ok = await confirmer({
            titre: `Relancer les envois abandonnés${cible ? ` vers ${cible.nom}` : ''} ?`,
            message: 'Ils repartent dans l’ordre d’origine. Faites-le une fois l’outil de nouveau joignable ; il ignore ceux qu’il a déjà traités.',
            libelle: 'Relancer',
        });
        if (ok) {
            router.post('/admin/webhooks/relancer', { outil: filtres.outil || null }, { preserveScroll: true });
        }
    };

    return (
        <LayoutPortail espace="admin">
            <Head title="Webhooks" />
            <div className="mx-auto max-w-6xl">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold text-encre">Webhooks</h1>
                        <p className="mt-1 text-sm text-secondaire">Événements envoyés aux outils (comptes désactivés, accès modifiés, abonnements expirés). 6 tentatives sur environ 9 h avant abandon.</p>
                    </div>
                    {totaux.abandonnes > 0 && (
                        <button type="button" onClick={relancerTout} className="rounded-champ bg-primaire px-4 py-2.5 text-sm font-semibold text-white hover:bg-primaire-fonce">
                            Relancer les envois abandonnés
                        </button>
                    )}
                </div>

                <div className="mt-6 grid gap-3 sm:grid-cols-3">
                    <Total libelle="Abandonnés" valeur={totaux.abandonnes} alerte={totaux.abandonnes > 0} />
                    <Total libelle="En attente (nouvelles tentatives)" valeur={totaux.enAttente} />
                    <Total libelle="Livrés ces dernières 24 h" valeur={totaux.livres24h} />
                </div>

                <div className="mt-6 flex flex-wrap gap-2">
                    <select value={filtres.statut} onChange={(e) => filtrer({ statut: e.target.value })} className={styleFiltre} aria-label="Statut">
                        <option value="abandonne">Abandonnés</option>
                        <option value="en_attente">En attente</option>
                        <option value="livre">Livrés</option>
                        <option value="tous">Tous</option>
                    </select>
                    <select value={filtres.outil ?? ''} onChange={(e) => filtrer({ outil: e.target.value })} className={styleFiltre} aria-label="Outil">
                        <option value="">Tous les outils</option>
                        {outils.map((o) => (
                            <option key={o.id} value={o.id}>{o.nom}</option>
                        ))}
                    </select>
                    <select value={filtres.evenement ?? ''} onChange={(e) => filtrer({ evenement: e.target.value })} className={styleFiltre} aria-label="Événement">
                        <option value="">Tous les événements</option>
                        {evenements.map((e) => (
                            <option key={e} value={e}>{e}</option>
                        ))}
                    </select>
                </div>

                <p className="mt-4 mb-3 text-sm text-secondaire">{envois.total} envoi(s)</p>
                {envois.data.length === 0 ? (
                    <p className="rounded-carte border border-dashed border-bordure p-8 text-center text-sm text-secondaire">
                        {filtres.statut === 'abandonne' ? 'Aucun envoi abandonné : tous les outils reçoivent leurs événements.' : 'Aucun envoi pour ces critères.'}
                    </p>
                ) : (
                    <div className="overflow-x-auto rounded-carte border border-bordure">
                        <table className="w-full min-w-[820px] text-left text-sm">
                            <thead className="bg-fond text-xs font-semibold text-secondaire">
                                <tr>
                                    <th className="px-4 py-3">Événement</th>
                                    <th className="px-4 py-3">Outil</th>
                                    <th className="px-4 py-3">Statut</th>
                                    <th className="px-4 py-3">Dernière réponse</th>
                                    <th className="px-4 py-3"><span className="sr-only">Actions</span></th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-bordure bg-white align-top">
                                {envois.data.map((e) => (
                                    <tr key={e.id}>
                                        <td className="px-4 py-3">
                                            <span className="block font-mono text-xs font-semibold text-encre">{e.evenement}</span>
                                            <span className="block text-xs text-texte">{e.concerne}</span>
                                            <span className="text-xs text-secondaire" title={e.identifiant}>{ilYa(e.creeLe)}</span>
                                        </td>
                                        <td className="px-4 py-3">
                                            {e.outil && (
                                                <span className="flex items-center gap-2">
                                                    <IconeOutil code={e.outil.sigle} couleur={e.outil.couleur} taille={22} />
                                                    {e.outil.nom}
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge type={STATUTS[e.statut]?.[1] ?? 'neutre'}>{STATUTS[e.statut]?.[0] ?? e.statut}</Badge>
                                            <span className="block text-xs text-secondaire">{e.livreLe ? `livré ${ilYa(e.livreLe)}` : `${e.tentatives} tentative(s)`}</span>
                                        </td>
                                        <td className="max-w-72 px-4 py-3 text-xs">
                                            {e.codeHttp ? <span className="font-semibold text-encre">HTTP {e.codeHttp}</span> : e.statut !== 'livre' && <span className="font-semibold text-erreur">Injoignable</span>}
                                            {e.erreur && <span className="block truncate text-secondaire" title={e.erreur}>{e.erreur}</span>}
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            {e.statut === 'abandonne' && e.evenement !== 'ping' && (
                                                <button type="button" onClick={() => router.post(`/admin/webhooks/${e.id}/relancer`, {}, { preserveScroll: true })} className="rounded-champ border border-bordure px-2.5 py-1 text-xs font-semibold text-primaire hover:bg-primaire-clair">
                                                    Relancer
                                                </button>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                <Pagination pagination={envois} />
            </div>
        </LayoutPortail>
    );
}
