import { Link } from '@inertiajs/react';
import { useTraduction } from '../lib/traduction';

/** Pagination d'une liste Laravel (paginate()->withQueryString()). */
export default function Pagination({ pagination }) {
    const t = useTraduction();
    if (pagination.last_page <= 1) return null;

    return (
        <nav className="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm" aria-label={t('Pagination')}>
            <p className="text-secondaire">
                {t(':from–:to sur :total', { from: pagination.from, to: pagination.to, total: pagination.total })}
            </p>
            <div className="flex gap-1">
                {pagination.links.map((lien, i) => {
                    const libelle = lien.label.includes('Previous') || lien.label.includes('&laquo;') ? '‹' : lien.label.includes('Next') || lien.label.includes('&raquo;') ? '›' : lien.label;
                    const classes = `min-w-9 rounded-champ border px-3 py-1.5 text-center ${
                        lien.active ? 'border-primaire bg-primaire text-white' : 'border-bordure bg-white text-texte hover:bg-fond'
                    }`;
                    return lien.url ? (
                        <Link key={i} href={lien.url} preserveScroll preserveState className={classes}>
                            {libelle}
                        </Link>
                    ) : (
                        <span key={i} className={`${classes} opacity-40`}>
                            {libelle}
                        </span>
                    );
                })}
            </div>
        </nav>
    );
}
