import { Head, Link, router, useForm } from '@inertiajs/react';
import axios from 'axios';
import { useCallback, useEffect, useState } from 'react';
import Modale, { Champ, styleSaisie } from '../../../Components/admin/Modale';
import Badge from '../../../Components/Badge';
import { confirmer } from '../../../Components/Confirmation';
import LayoutPortail from '../../../Layouts/LayoutPortail';
import { formaterDate } from '../../../lib/format';

/** Aperçu du Markdown, rendu par le serveur exactement comme pour les clients. */
function Apercu({ contenu }) {
    const [html, setHtml] = useState('');
    useEffect(() => {
        const minuterie = setTimeout(() => axios.post('/admin/aide/apercu', { contenu }).then((r) => setHtml(r.data.html)).catch(() => {}), 400);
        return () => clearTimeout(minuterie);
    }, [contenu]);

    return <div className="contenu-article max-h-[28rem] overflow-y-auto rounded-champ border border-bordure bg-white p-4" dangerouslySetInnerHTML={{ __html: html || '<p style="color:#94a3b8">L’aperçu s’affiche ici.</p>' }} />;
}

function ModaleArticle({ article, categories, outils, onFermer }) {
    const creation = !article;
    const [langue, setLangue] = useState('fr');
    const { data, setData, post, patch, processing, errors } = useForm({
        categorie: article?.categorie ?? 'premiers_pas',
        outil_id: article?.outilId ?? '',
        titre: article?.titre ?? '',
        resume: article?.resume ?? '',
        contenu: article?.contenu ?? '',
        titre_mg: article?.titreMg ?? '',
        resume_mg: article?.resumeMg ?? '',
        contenu_mg: article?.contenuMg ?? '',
        ordre: article?.ordre ?? 100,
        publie: article?.publie ?? false,
    });
    const s = langue === 'mg' ? '_mg' : '';
    const options = { preserveScroll: true, onSuccess: onFermer, transform: (d) => ({ ...d, outil_id: d.outil_id || null }) };

    return (
        <Modale
            titre={creation ? 'Nouvel article d’aide' : `Modifier « ${article.titre} »`}
            sousTitre="Markdown simple : **gras**, listes « - » ou « 1. », titres « ## », liens [texte](/page)."
            onFermer={onFermer}
            onValider={() => (creation ? post('/admin/aide', options) : patch(`/admin/aide/${article.id}`, options))}
            libelleValider={data.publie ? 'Enregistrer et publier' : 'Enregistrer le brouillon'}
            enCours={processing}
            largeur="max-w-5xl"
        >
            <div className="grid gap-3 sm:grid-cols-3">
                <Champ id="ai-categorie" libelle="Rubrique" erreur={errors.categorie}>
                    <select id="ai-categorie" className={styleSaisie} value={data.categorie} onChange={(e) => setData('categorie', e.target.value)}>
                        {Object.entries(categories).map(([c, l]) => <option key={c} value={c}>{l}</option>)}
                    </select>
                </Champ>
                <Champ id="ai-outil" libelle="Outil concerné" erreur={errors.outil_id}>
                    <select id="ai-outil" className={styleSaisie} value={data.outil_id} onChange={(e) => setData('outil_id', e.target.value)}>
                        <option value="">Aucun (portail)</option>
                        {outils.map((o) => <option key={o.id} value={o.id}>{o.nom}</option>)}
                    </select>
                </Champ>
                <Champ id="ai-ordre" libelle="Ordre dans la rubrique" erreur={errors.ordre}>
                    <input id="ai-ordre" type="number" min="0" max="999" className={styleSaisie} value={data.ordre} onChange={(e) => setData('ordre', e.target.value)} />
                </Champ>
            </div>

            <div className="flex gap-1 border-b border-bordure" role="tablist">
                {[['fr', 'Français'], ['mg', 'Malagasy (facultatif)']].map(([code, libelle]) => (
                    <button key={code} type="button" role="tab" aria-selected={langue === code} onClick={() => setLangue(code)}
                        className={`-mb-px border-b-2 px-4 py-2 text-sm font-semibold ${langue === code ? 'border-primaire text-primaire-fonce' : 'border-transparent text-secondaire'}`}>
                        {libelle}{code === 'mg' && data.contenu_mg ? ' ✓' : ''}
                    </button>
                ))}
            </div>
            {langue === 'mg' && <p className="text-xs text-secondaire">Sans version malagasy, les personnes qui ont choisi le malagasy voient l’article en français. Faites relire la traduction par une personne de langue maternelle.</p>}

            <Champ id="ai-titre" libelle="Titre" erreur={errors[`titre${s}`]}>
                <input id="ai-titre" className={styleSaisie} value={data[`titre${s}`]} maxLength={150} onChange={(e) => setData(`titre${s}`, e.target.value)} />
            </Champ>
            <Champ id="ai-resume" libelle="Résumé (affiché dans la liste et les résultats de recherche)" erreur={errors[`resume${s}`]}>
                <input id="ai-resume" className={styleSaisie} value={data[`resume${s}`]} maxLength={300} onChange={(e) => setData(`resume${s}`, e.target.value)} />
            </Champ>
            <div className="grid gap-3 lg:grid-cols-2">
                <Champ id="ai-contenu" libelle="Contenu" erreur={errors[`contenu${s}`]}>
                    <textarea id="ai-contenu" rows={16} className={`${styleSaisie} h-auto py-2 font-mono text-[13px]`} value={data[`contenu${s}`]} onChange={(e) => setData(`contenu${s}`, e.target.value)} />
                </Champ>
                <div>
                    <p className="text-xs font-semibold text-texte">Aperçu</p>
                    <div className="mt-1"><Apercu contenu={data[`contenu${s}`]} /></div>
                </div>
            </div>

            <label className="flex items-center gap-2 text-sm text-texte">
                <input type="checkbox" checked={data.publie} onChange={(e) => setData('publie', e.target.checked)} />
                Publié (visible dans l’Aide des clients et proposé dans le Support)
            </label>
        </Modale>
    );
}

/** Back-office : rédaction de l'aide en ligne (F-42). */
export default function AideBackOffice({ articles, categories, outils }) {
    const [edition, setEdition] = useState(undefined);
    const fermer = useCallback(() => setEdition(undefined), []);

    return (
        <LayoutPortail espace="admin">
            <Head title="Aide en ligne" />
            <div className="mx-auto max-w-6xl">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold text-encre">Aide en ligne</h1>
                        <p className="mt-1 text-sm text-secondaire">FAQ et guides affichés dans l’écran Aide des clients, et proposés pendant la rédaction d’une demande au Support.</p>
                    </div>
                    <button type="button" onClick={() => setEdition(null)} className="rounded-champ bg-primaire px-4 py-2.5 text-sm font-semibold text-white hover:bg-primaire-fonce">+ Nouvel article</button>
                </div>

                <div className="mt-6 overflow-x-auto rounded-carte border border-bordure">
                    <table className="w-full min-w-[820px] text-left text-sm">
                        <thead className="bg-fond text-xs font-semibold text-secondaire">
                            <tr>
                                <th className="px-4 py-3">Article</th>
                                <th className="px-4 py-3">Rubrique</th>
                                <th className="px-4 py-3">État</th>
                                <th className="px-4 py-3 text-right">Lectures</th>
                                <th className="px-4 py-3 text-right">Utile</th>
                                <th className="px-4 py-3"><span className="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-bordure bg-white align-top">
                            {articles.map((a) => {
                                const votes = a.votesUtiles + a.votesInutiles;
                                return (
                                    <tr key={a.id}>
                                        <td className="px-4 py-3">
                                            <span className="block font-semibold text-encre">{a.titre}</span>
                                            <span className="text-xs text-secondaire">{a.outil ? `${a.outil} · ` : ''}{a.contenuMg ? 'FR + MG' : 'FR'}{a.modifieLe ? ` · modifié le ${formaterDate(a.modifieLe)}` : ''}</span>
                                        </td>
                                        <td className="px-4 py-3 text-xs text-texte">{categories[a.categorie]}</td>
                                        <td className="px-4 py-3"><Badge type={a.publie ? 'succes' : 'neutre'}>{a.publie ? 'Publié' : 'Brouillon'}</Badge></td>
                                        <td className="px-4 py-3 text-right">{a.vues}</td>
                                        <td className="px-4 py-3 text-right text-xs">
                                            {votes ? <span className={a.votesInutiles > a.votesUtiles ? 'font-semibold text-erreur' : 'text-texte'}>{Math.round((a.votesUtiles / votes) * 100)} % ({votes})</span> : <span className="text-secondaire">—</span>}
                                        </td>
                                        <td className="px-4 py-3 text-right whitespace-nowrap">
                                            <span className="inline-flex gap-1.5">
                                                {a.publie && <Link href={`/aide/${a.slug}`} className="rounded-champ border border-bordure px-2.5 py-1 text-xs font-semibold text-texte hover:bg-fond">Voir</Link>}
                                                <button type="button" onClick={() => setEdition(a)} className="rounded-champ border border-bordure px-2.5 py-1 text-xs font-semibold text-primaire hover:bg-primaire-clair">Modifier</button>
                                                <button type="button"
                                                    onClick={async () => (await confirmer({ titre: `Supprimer « ${a.titre} » ?`, message: 'L’article disparaît de l’aide. Pour le masquer sans le perdre, décochez plutôt « Publié ».', libelle: 'Supprimer l’article', danger: true })) && router.delete(`/admin/aide/${a.id}`, { preserveScroll: true })}
                                                    className="rounded-champ border border-bordure px-2.5 py-1 text-xs font-semibold text-erreur hover:bg-erreur-clair">
                                                    Supprimer
                                                </button>
                                            </span>
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            </div>
            {edition !== undefined && <ModaleArticle article={edition} categories={categories} outils={outils} onFermer={fermer} />}
        </LayoutPortail>
    );
}
