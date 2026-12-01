import { Head, router } from '@inertiajs/react';
import { useMemo } from 'react';
import Badge from '../../Components/Badge';
import Icone from '../../Components/Icone';
import Pagination from '../../Components/Pagination';
import LayoutPortail from '../../Layouts/LayoutPortail';

const CATEGORIES = {
    acces: ['Accès', 'info'],
    utilisateurs: ['Utilisateurs', 'succes'],
    abonnement: ['Abonnement', 'accent'],
    securite: ['Sécurité', 'erreur'],
    administration: ['Administration', 'neutre'],
    autre: ['Autre', 'neutre'],
};

function dateHeure(iso) {
    const d = new Date(iso);
    return {
        date: d.toLocaleDateString('fr-FR'),
        heure: d.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' }),
    };
}

function ChampFiltre({ libelle, children }) {
    return (
        <label className="flex flex-col gap-1 text-xs font-semibold text-texte">
            {libelle}
            {children}
        </label>
    );
}

const styleChamp = 'h-10 rounded-champ border border-bordure bg-white px-3 text-sm font-normal text-encre focus:border-primaire focus:outline-none';

/** Journal d'audit de l'organisation (F-50). */
export default function Journal({ lignes, filtres, actions, personnes, conservationMois }) {
    const filtrer = (changements) => {
        const parametres = Object.fromEntries(Object.entries({ ...filtres, ...changements }).filter(([, v]) => v !== null && v !== ''));
        router.get('/journal', parametres, { preserveState: true, preserveScroll: true, replace: true });
    };

    const actif = Object.values(filtres).some((v) => v !== null && v !== '');
    const lienExport = useMemo(() => {
        const p = new URLSearchParams(Object.entries(filtres).filter(([, v]) => v !== null && v !== ''));
        return `/journal/export${p.toString() ? `?${p}` : ''}`;
    }, [filtres]);

    const actionsParCategorie = useMemo(
        () => Object.entries(CATEGORIES).map(([cat, [libelle]]) => [libelle, actions.filter((a) => a.categorie === cat)]).filter(([, liste]) => liste.length),
        [actions],
    );

    return (
        <LayoutPortail>
            <Head title="Journal d'audit" />

            <div className="mx-auto max-w-6xl">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold text-encre">Journal d'audit</h1>
                        <p className="mt-1 text-sm text-secondaire">
                            Connexions, ouvertures d'outils, changements de droits et opérations sur l'abonnement. Conservation : {conservationMois} mois.
                        </p>
                    </div>
                    <a
                        href={lienExport}
                        className="flex items-center gap-2 rounded-champ border border-bordure bg-white px-4 py-2.5 text-sm font-semibold text-encre hover:bg-fond"
                        title="Télécharger les lignes affichées (filtres appliqués) au format CSV"
                    >
                        <Icone nom="facture" className="h-4 w-4" />
                        Exporter (CSV)
                    </a>
                </div>

                {/* Filtres */}
                <div className="mt-6 grid gap-3 rounded-carte border border-bordure bg-fond p-4 sm:grid-cols-2 lg:grid-cols-5">
                    <ChampFiltre libelle="Personne">
                        <select className={styleChamp} value={filtres.personne ?? ''} onChange={(e) => filtrer({ personne: e.target.value })}>
                            <option value="">Toutes</option>
                            {personnes.map((p) => (
                                <option key={p.id} value={p.id}>{p.nom}</option>
                            ))}
                        </select>
                    </ChampFiltre>
                    <ChampFiltre libelle="Action">
                        <select className={styleChamp} value={filtres.action ?? ''} onChange={(e) => filtrer({ action: e.target.value })}>
                            <option value="">Toutes</option>
                            {actionsParCategorie.map(([categorie, liste]) => (
                                <optgroup key={categorie} label={categorie}>
                                    {liste.map((a) => (
                                        <option key={a.code} value={a.code}>{a.libelle}</option>
                                    ))}
                                </optgroup>
                            ))}
                        </select>
                    </ChampFiltre>
                    <ChampFiltre libelle="Du">
                        <input type="date" className={styleChamp} value={filtres.du ?? ''} onChange={(e) => filtrer({ du: e.target.value })} />
                    </ChampFiltre>
                    <ChampFiltre libelle="Au">
                        <input type="date" className={styleChamp} value={filtres.au ?? ''} min={filtres.du ?? undefined} onChange={(e) => filtrer({ au: e.target.value })} />
                    </ChampFiltre>
                    <div className="flex items-end">
                        {actif && (
                            <button type="button" onClick={() => router.get('/journal', {}, { replace: true })} className="h-10 px-2 text-sm font-semibold text-primaire">
                                Effacer les filtres
                            </button>
                        )}
                    </div>
                </div>

                <p className="mt-4 text-sm text-secondaire">
                    {lignes.total} entrée{lignes.total > 1 ? 's' : ''}
                </p>

                {lignes.data.length === 0 ? (
                    <p className="mt-3 rounded-carte border border-dashed border-bordure p-8 text-center text-sm text-secondaire">Aucune entrée pour ces critères.</p>
                ) : (
                    <>
                        {/* Tableau (grand écran) */}
                        <div className="mt-3 hidden overflow-hidden rounded-carte border border-bordure md:block">
                            <table className="w-full text-left text-sm">
                                <thead className="bg-fond text-xs font-semibold text-secondaire">
                                    <tr>
                                        <th className="px-4 py-3">Date</th>
                                        <th className="px-4 py-3">Auteur</th>
                                        <th className="px-4 py-3">Action</th>
                                        <th className="px-4 py-3">Cible et détail</th>
                                        <th className="px-4 py-3">Adresse IP</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-bordure bg-white align-top">
                                    {lignes.data.map((l) => {
                                        const { date, heure } = dateHeure(l.date);
                                        const [nomCategorie, type] = CATEGORIES[l.categorie] ?? CATEGORIES.autre;
                                        return (
                                            <tr key={l.id}>
                                                <td className="whitespace-nowrap px-4 py-3">
                                                    <span className="block text-encre">{date}</span>
                                                    <span className="text-xs text-secondaire">{heure}</span>
                                                </td>
                                                <td className="px-4 py-3">
                                                    <span className={`block ${l.auteur === 'Système' ? 'italic text-secondaire' : 'font-medium text-encre'}`}>{l.auteur}</span>
                                                    {l.auteurEmail && <span className="text-xs text-secondaire">{l.auteurEmail}</span>}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <span className="block font-medium text-encre">{l.libelle}</span>
                                                    <Badge type={type}>{nomCategorie}</Badge>
                                                </td>
                                                <td className="px-4 py-3">
                                                    {l.cible && <span className="block text-encre">{l.cible}</span>}
                                                    {l.detail && <span className="text-xs text-secondaire">{l.detail}</span>}
                                                    {!l.cible && !l.detail && <span className="text-secondaire">—</span>}
                                                </td>
                                                <td className="whitespace-nowrap px-4 py-3 text-xs text-secondaire">{l.ip ?? '—'}</td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>

                        {/* Cartes (mobile) */}
                        <ul className="mt-3 space-y-3 md:hidden">
                            {lignes.data.map((l) => {
                                const { date, heure } = dateHeure(l.date);
                                const [nomCategorie, type] = CATEGORIES[l.categorie] ?? CATEGORIES.autre;
                                return (
                                    <li key={l.id} className="rounded-carte border border-bordure bg-white p-4 text-sm">
                                        <div className="flex items-start justify-between gap-2">
                                            <span className="font-semibold text-encre">{l.libelle}</span>
                                            <Badge type={type}>{nomCategorie}</Badge>
                                        </div>
                                        <p className="mt-1 text-xs text-secondaire">
                                            {date} à {heure} · {l.auteur}
                                        </p>
                                        {l.cible && <p className="mt-2 text-encre">{l.cible}</p>}
                                        {l.detail && <p className="text-xs text-secondaire">{l.detail}</p>}
                                    </li>
                                );
                            })}
                        </ul>

                        <Pagination pagination={lignes} />
                    </>
                )}
            </div>
        </LayoutPortail>
    );
}
