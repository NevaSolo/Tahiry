import { Head, Link } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import Icone from '../../Components/Icone';
import LayoutPortail from '../../Layouts/LayoutPortail';
import { chercherArticles } from '../../lib/format';
import { useTraduction } from '../../lib/traduction';

function CarteArticle({ article }) {
    return (
        <li>
            <Link href={`/aide/${article.slug}`} className="block h-full rounded-carte border border-bordure bg-white p-4 hover:border-primaire hover:shadow-sm">
                <span className="block font-semibold text-encre">{article.titre}</span>
                <span className="mt-1 block text-sm text-secondaire">{article.resume}</span>
                {article.outil && <span className="mt-2 inline-block rounded-full bg-fond px-2 py-0.5 text-[11px] font-semibold text-texte">{article.outil}</span>}
            </Link>
        </li>
    );
}

/** Aide en ligne (F-42) : FAQ et guides, recherche instantanée. */
export default function Aide({ articles, categories }) {
    const t = useTraduction();
    const [recherche, setRecherche] = useState('');
    const [outil, setOutil] = useState('');

    const outils = useMemo(() => [...new Set(articles.map((a) => a.outil).filter(Boolean))], [articles]);
    const resultats = useMemo(() => chercherArticles(articles.filter((a) => !outil || a.outil === outil), recherche), [articles, recherche, outil]);
    const enRecherche = recherche.trim().length >= 2;

    return (
        <LayoutPortail>
            <Head title={t('Aide')} />
            <div className="mx-auto max-w-5xl">
                <h1 className="text-2xl font-bold text-encre">{t('Aide')}</h1>
                <p className="mt-1 text-sm text-secondaire">{t('Guides et réponses aux questions fréquentes.')}</p>

                <label className="mt-6 flex items-center gap-3 rounded-full border border-bordure bg-white px-5 py-3 shadow-sm focus-within:border-primaire">
                    <Icone nom="recherche" className="h-5 w-5 text-secondaire" />
                    <span className="sr-only">{t('Rechercher dans l’aide')}</span>
                    <input
                        type="search"
                        value={recherche}
                        onChange={(e) => setRecherche(e.target.value)}
                        placeholder={t('Que cherchez-vous ? Ex. mot de passe, facture, importer…')}
                        className="w-full bg-transparent text-base text-encre placeholder:text-secondaire focus:outline-none"
                        autoFocus
                    />
                </label>

                {outils.length > 0 && (
                    <div className="mt-4 flex flex-wrap gap-2" role="group" aria-label={t('Filtrer par outil')}>
                        {[['', t('Tout')], ...outils.map((o) => [o, o])].map(([valeur, libelle]) => (
                            <button key={valeur || 'tout'} type="button" onClick={() => setOutil(valeur)} aria-pressed={outil === valeur}
                                className={`rounded-full px-3.5 py-1.5 text-sm font-semibold ${outil === valeur ? 'bg-primaire text-white' : 'bg-fond text-texte hover:bg-bordure'}`}>
                                {libelle}
                            </button>
                        ))}
                    </div>
                )}

                {enRecherche ? (
                    <section className="mt-6" aria-live="polite">
                        <h2 className="text-sm font-semibold text-secondaire">{t(':nombre résultat(s)', { nombre: resultats.length })}</h2>
                        {resultats.length > 0 ? (
                            <ul className="mt-3 grid gap-3 sm:grid-cols-2">{resultats.map((a) => <CarteArticle key={a.slug} article={a} />)}</ul>
                        ) : (
                            <p className="mt-3 rounded-carte border border-dashed border-bordure p-6 text-center text-sm text-secondaire">{t('Aucun article ne correspond à votre recherche.')}</p>
                        )}
                    </section>
                ) : (
                    Object.entries(categories).map(([code, libelle]) => {
                        const liste = resultats.filter((a) => a.categorie === code);
                        return liste.length === 0 ? null : (
                            <section key={code} className="mt-8">
                                <h2 className="text-base font-bold text-encre">{t(libelle)}</h2>
                                <ul className="mt-3 grid gap-3 sm:grid-cols-2">{liste.map((a) => <CarteArticle key={a.slug} article={a} />)}</ul>
                            </section>
                        );
                    })
                )}

                {articles.length === 0 && <p className="mt-6 rounded-carte border border-dashed border-bordure p-6 text-center text-sm text-secondaire">{t('L’aide en ligne arrive bientôt.')}</p>}

                <div className="mt-10 flex flex-wrap items-center justify-between gap-3 rounded-carte bg-primaire-clair/50 px-5 py-4">
                    <p className="text-sm text-texte">{t('Vous ne trouvez pas la réponse ?')}</p>
                    <Link href="/support" className="rounded-champ bg-primaire px-4 py-2 text-sm font-semibold text-white hover:bg-primaire-fonce">{t('Contacter le support')}</Link>
                </div>
            </div>
        </LayoutPortail>
    );
}
