import { Head, Link, router, useForm } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import Badge from '../../../Components/Badge';
import Icone from '../../../Components/Icone';
import Pagination from '../../../Components/Pagination';
import LayoutPortail from '../../../Layouts/LayoutPortail';
import { formaterDate } from '../../../lib/format';

export const LIBELLES_TYPES = { imf: 'Microfinance (IMF)', banque: 'Banque', pme: 'PME', cabinet: 'Cabinet comptable', ecole: 'École', editeur: 'Éditeur' };

export function ChampTexte({ id, libelle, erreur, aide, ...props }) {
    return (
        <div>
            <label htmlFor={id} className="block text-xs font-semibold text-texte">
                {libelle}
            </label>
            <input
                id={id}
                {...props}
                className={`mt-1 h-10 w-full rounded-champ border px-3 text-sm text-encre focus:outline-none ${erreur ? 'border-erreur' : 'border-bordure focus:border-primaire'}`}
            />
            {aide && !erreur && <p className="mt-1 text-xs text-secondaire">{aide}</p>}
            {erreur && <p className="mt-1 text-xs font-medium text-erreur">{erreur}</p>}
        </div>
    );
}

/** Code proposé à partir du nom : « IMF Soa Mahery » → « imf-soa-mahery ». */
const codeDepuisNom = (nom) =>
    nom.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 60);

function ModaleCreation({ types, onFermer }) {
    const { data, setData, post, processing, errors } = useForm({ nom: '', code: '', type: 'imf', nif: '', stat: '', adresse: '', telephone: '', email: '' });
    const [codeModifie, setCodeModifie] = useState(false);
    const premier = useRef(null);

    useEffect(() => {
        premier.current?.focus();
        const echap = (e) => e.key === 'Escape' && onFermer();
        document.addEventListener('keydown', echap);
        return () => document.removeEventListener('keydown', echap);
    }, [onFermer]);

    return (
        <div className="fixed inset-0 z-50" role="dialog" aria-modal="true" aria-labelledby="titre-creation">
            <div className="absolute inset-0 bg-encre/40" onClick={onFermer} />
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    post('/admin/organisations');
                }}
                noValidate
                className="absolute inset-y-0 right-0 flex w-full max-w-md flex-col bg-white shadow-2xl"
            >
                <div className="flex items-start justify-between gap-3 border-b border-bordure p-5">
                    <div>
                        <h2 id="titre-creation" className="text-lg font-bold text-encre">Nouvelle organisation</h2>
                        <p className="mt-1 text-sm text-secondaire">Un client de la plateforme : IMF, banque, PME, cabinet…</p>
                    </div>
                    <button type="button" onClick={onFermer} className="text-secondaire hover:text-encre" aria-label="Fermer">
                        <Icone nom="fermer" className="h-5 w-5" />
                    </button>
                </div>
                <div className="flex-1 space-y-4 overflow-y-auto p-5">
                    <ChampTexte
                        id="org-nom"
                        libelle="Nom"
                        ref={premier}
                        value={data.nom}
                        erreur={errors.nom}
                        onChange={(e) => {
                            setData((d) => ({ ...d, nom: e.target.value, code: codeModifie ? d.code : codeDepuisNom(e.target.value) }));
                        }}
                    />
                    <ChampTexte
                        id="org-code"
                        libelle="Code"
                        value={data.code}
                        erreur={errors.code}
                        aide="Identifiant technique (groupe de connexion, jetons) : minuscules, chiffres, tirets. Ne peut plus être modifié."
                        onChange={(e) => {
                            setCodeModifie(true);
                            setData('code', e.target.value);
                        }}
                    />
                    <div>
                        <label htmlFor="org-type" className="block text-xs font-semibold text-texte">Type</label>
                        <select id="org-type" value={data.type} onChange={(e) => setData('type', e.target.value)} className="mt-1 h-10 w-full rounded-champ border border-bordure bg-white px-3 text-sm text-encre">
                            {types.filter((t) => t !== 'editeur').map((t) => (
                                <option key={t} value={t}>{LIBELLES_TYPES[t]}</option>
                            ))}
                        </select>
                    </div>
                    <div className="grid grid-cols-2 gap-3">
                        <ChampTexte id="org-nif" libelle="NIF" value={data.nif} erreur={errors.nif} onChange={(e) => setData('nif', e.target.value)} />
                        <ChampTexte id="org-stat" libelle="STAT" value={data.stat} erreur={errors.stat} onChange={(e) => setData('stat', e.target.value)} />
                    </div>
                    <ChampTexte id="org-adresse" libelle="Adresse" value={data.adresse} erreur={errors.adresse} onChange={(e) => setData('adresse', e.target.value)} />
                    <div className="grid grid-cols-2 gap-3">
                        <ChampTexte id="org-tel" libelle="Téléphone" value={data.telephone} erreur={errors.telephone} onChange={(e) => setData('telephone', e.target.value)} />
                        <ChampTexte id="org-email" libelle="E-mail" type="email" value={data.email} erreur={errors.email} onChange={(e) => setData('email', e.target.value)} />
                    </div>
                </div>
                <div className="flex gap-2 border-t border-bordure p-4">
                    <button type="submit" disabled={processing} className="flex-1 rounded-champ bg-primaire px-4 py-2.5 text-sm font-semibold text-white hover:bg-primaire-fonce disabled:opacity-60">
                        {processing ? 'Création…' : 'Créer l’organisation'}
                    </button>
                    <button type="button" onClick={onFermer} className="rounded-champ border border-bordure px-4 py-2.5 text-sm font-semibold text-encre hover:bg-fond">
                        Annuler
                    </button>
                </div>
            </form>
        </div>
    );
}

/** Back-office : organisations clientes (F-60). */
export default function Organisations({ organisations, filtres, types }) {
    const [creation, setCreation] = useState(false);
    const [recherche, setRecherche] = useState(filtres.recherche ?? '');
    const fermer = useCallback(() => setCreation(false), []);
    const premierRendu = useRef(true);

    const filtrer = (changements) => {
        const p = Object.fromEntries(Object.entries({ ...filtres, ...changements }).filter(([, v]) => v));
        router.get('/admin/organisations', p, { preserveState: true, preserveScroll: true, replace: true });
    };

    useEffect(() => {
        if (premierRendu.current) {
            premierRendu.current = false;
            return;
        }
        const m = setTimeout(() => filtrer({ recherche }), 350);
        return () => clearTimeout(m);
    }, [recherche]); // eslint-disable-line react-hooks/exhaustive-deps

    return (
        <LayoutPortail espace="admin">
            <Head title="Organisations" />
            <div className="mx-auto max-w-6xl">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold text-encre">Organisations</h1>
                        <p className="mt-1 text-sm text-secondaire">{organisations.total} organisation(s)</p>
                    </div>
                    <button type="button" onClick={() => setCreation(true)} className="rounded-champ bg-primaire px-4 py-2.5 text-sm font-semibold text-white hover:bg-primaire-fonce">
                        + Nouvelle organisation
                    </button>
                </div>

                <div className="mt-6 flex flex-wrap gap-2">
                    <input
                        type="search"
                        value={recherche}
                        onChange={(e) => setRecherche(e.target.value)}
                        placeholder="Nom ou code"
                        className="h-10 min-w-60 rounded-champ border border-bordure bg-white px-3 text-sm"
                    />
                    <select value={filtres.type ?? ''} onChange={(e) => filtrer({ type: e.target.value })} className="h-10 rounded-champ border border-bordure bg-white px-3 text-sm">
                        <option value="">Tous les types</option>
                        {types.map((t) => (
                            <option key={t} value={t}>{LIBELLES_TYPES[t]}</option>
                        ))}
                    </select>
                    <select value={filtres.statut ?? ''} onChange={(e) => filtrer({ statut: e.target.value })} className="h-10 rounded-champ border border-bordure bg-white px-3 text-sm">
                        <option value="">Tous les statuts</option>
                        <option value="actif">Actives</option>
                        <option value="suspendu">Suspendues</option>
                    </select>
                </div>

                <div className="mt-4 overflow-x-auto rounded-carte border border-bordure">
                    <table className="w-full min-w-[720px] text-left text-sm">
                        <thead className="bg-fond text-xs font-semibold text-secondaire">
                            <tr>
                                <th className="px-4 py-3">Organisation</th>
                                <th className="px-4 py-3">Type</th>
                                <th className="px-4 py-3">Abonnement</th>
                                <th className="px-4 py-3 text-right">Utilisateurs</th>
                                <th className="px-4 py-3">Statut</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-bordure bg-white">
                            {organisations.data.map((o) => (
                                <tr key={o.id} className="hover:bg-fond">
                                    <td className="px-4 py-3">
                                        <Link href={`/admin/organisations/${o.id}`} className="font-semibold text-encre hover:text-primaire">{o.nom}</Link>
                                        <span className="block text-xs text-secondaire">{o.code}</span>
                                    </td>
                                    <td className="px-4 py-3">{LIBELLES_TYPES[o.type] ?? o.type}</td>
                                    <td className="px-4 py-3">
                                        {o.offre ? (
                                            <>
                                                <span className="block text-encre">{o.offre}</span>
                                                <span className={`text-xs ${o.joursRestants <= 30 ? 'font-semibold text-accent-fonce' : 'text-secondaire'}`}>fin le {formaterDate(o.finLe)}</span>
                                            </>
                                        ) : (
                                            <span className="text-secondaire">Aucun</span>
                                        )}
                                    </td>
                                    <td className="px-4 py-3 text-right">{o.utilisateurs}</td>
                                    <td className="px-4 py-3">
                                        <Badge type={o.statut === 'actif' ? 'succes' : 'erreur'}>{o.statut === 'actif' ? 'Active' : 'Suspendue'}</Badge>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <Pagination pagination={organisations} />
            </div>
            {creation && <ModaleCreation types={types} onFermer={fermer} />}
        </LayoutPortail>
    );
}
