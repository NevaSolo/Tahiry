import { Head, Link, router } from '@inertiajs/react';
import IconeOutil from '../../Components/IconeOutil';
import LayoutPortail from '../../Layouts/LayoutPortail';
import { formaterDate } from '../../lib/format';
import { useTraduction } from '../../lib/traduction';

/** Article d'aide (F-42). Le contenu est du Markdown rendu par le serveur (HTML brut retiré). */
export default function ArticleAide({ article, monVote, voisins, categories }) {
    const t = useTraduction();
    const voter = (utile) => router.post(`/aide/${article.slug}/vote`, { utile }, { preserveScroll: true });

    return (
        <LayoutPortail>
            <Head title={article.titre} />
            <div className="mx-auto grid max-w-5xl gap-8 lg:grid-cols-3">
                <article className="lg:col-span-2">
                    <nav className="text-sm" aria-label={t('Fil d’Ariane')}>
                        <Link href="/aide" className="font-semibold text-primaire">{t('Aide')}</Link>
                        <span className="text-secondaire"> › {t(categories[article.categorie] ?? '')}</span>
                    </nav>
                    <h1 className="mt-3 text-2xl font-bold text-encre">{article.titre}</h1>
                    <p className="mt-2 flex flex-wrap items-center gap-2 text-xs text-secondaire">
                        {article.outil && (
                            <span className="inline-flex items-center gap-1.5 rounded-full bg-fond px-2 py-0.5 font-semibold text-texte">
                                <IconeOutil code={article.outil.sigle} couleur={article.outil.couleur} taille={16} /> {article.outil.nom}
                            </span>
                        )}
                        {article.modifieLe && <span>{t('Mis à jour le :date', { date: formaterDate(article.modifieLe) })}</span>}
                    </p>
                    {article.enFrancais && <p className="mt-3 rounded-carte bg-info-clair px-4 py-2 text-sm text-info">{t('Cet article n’est pas encore traduit en malagasy.')}</p>}

                    <div className="contenu-article mt-6" dangerouslySetInnerHTML={{ __html: article.html }} />

                    <section className="mt-10 flex flex-wrap items-center gap-3 rounded-carte border border-bordure bg-white px-5 py-4" aria-label={t('Votre avis')}>
                        {monVote === null || monVote === undefined ? (
                            <>
                                <span className="text-sm font-semibold text-encre">{t('Cet article vous a-t-il aidé ?')}</span>
                                <button type="button" onClick={() => voter(true)} className="rounded-champ border border-bordure px-4 py-1.5 text-sm font-semibold text-succes hover:bg-succes-clair">{t('Oui')}</button>
                                <button type="button" onClick={() => voter(false)} className="rounded-champ border border-bordure px-4 py-1.5 text-sm font-semibold text-texte hover:bg-fond">{t('Non')}</button>
                            </>
                        ) : monVote ? (
                            <span className="text-sm text-succes">{t('Merci ! Ravi que cet article vous ait aidé.')}</span>
                        ) : (
                            <span className="text-sm text-texte">
                                {t('Merci pour votre retour.')}{' '}
                                <Link href="/support" className="font-semibold text-primaire underline">{t('Décrivez votre problème au support')}</Link>
                            </span>
                        )}
                    </section>
                </article>

                <aside className="space-y-4">
                    {voisins.length > 0 && (
                        <section className="rounded-carte border border-bordure bg-white p-5">
                            <h2 className="text-sm font-bold text-encre">{t('Dans la même rubrique')}</h2>
                            <ul className="mt-3 space-y-2 text-sm">
                                {voisins.map((v) => (
                                    <li key={v.slug}><Link href={`/aide/${v.slug}`} className="text-primaire hover:underline">{v.titre}</Link></li>
                                ))}
                            </ul>
                        </section>
                    )}
                    <section className="rounded-carte bg-primaire-clair/50 p-5">
                        <h2 className="text-sm font-bold text-encre">{t('Toujours bloqué ?')}</h2>
                        <p className="mt-1 text-sm text-texte">{t('L’équipe Tahiry vous répond sous 24 h ouvrées.')}</p>
                        <Link href="/support" className="mt-3 inline-block rounded-champ bg-primaire px-4 py-2 text-sm font-semibold text-white hover:bg-primaire-fonce">{t('Contacter le support')}</Link>
                    </section>
                </aside>
            </div>
        </LayoutPortail>
    );
}
