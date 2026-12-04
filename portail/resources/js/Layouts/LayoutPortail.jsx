import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import Cloche from '../Components/Cloche';
import DialogueConfirmation from '../Components/Confirmation';
import Icone from '../Components/Icone';
import IconeOutil from '../Components/IconeOutil';
import { useTraduction } from '../lib/traduction';

/**
 * Mise en page du portail (maquette 2) : en-tête, menu latéral selon le rôle, messages flash.
 * Les entrées « bientôt » correspondent aux écrans des prochains lots.
 */
function entreesMenu(utilisateur, espace, backOffice, t) {
    // Back-office éditeur (super-admin)
    if (espace === 'admin') {
        return [
            { libelle: t('Tableau de bord'), icone: 'grille', href: '/admin', exact: true },
            { libelle: t('Organisations'), icone: 'utilisateurs', href: '/admin/organisations' },
            { libelle: t('Factures'), icone: 'facture', href: '/admin/factures' },
            { libelle: t('Demandes'), icone: 'abonnement', href: '/admin/demandes', pastille: backOffice?.demandesNouvelles },
            { libelle: t('Support'), icone: 'aide', href: '/admin/support', pastille: backOffice?.supportEnAttente },
            { libelle: t('Catalogue'), icone: 'parametres', href: '/admin/catalogue' },
            { libelle: t('Annonces'), icone: 'cloche', href: '/admin/annonces' },
            { libelle: t('Aide en ligne'), icone: 'journal', href: '/admin/aide' },
            { libelle: t('Supervision'), icone: 'alerte', href: '/admin/supervision' },
            { libelle: t('Webhooks'), icone: 'journal', href: '/admin/webhooks' },
            { libelle: t('Retour au portail'), icone: 'accueil', href: '/', separe: true },
        ];
    }

    const admin = utilisateur.estAdminOrganisation;
    const facturation = admin || utilisateur.rolePortail === 'facturation';

    return [
        ...(utilisateur.estSuperAdmin ? [{ libelle: t('Back-office éditeur'), icone: 'parametres', href: '/admin', visible: true, separe: true }] : []),
        { libelle: t('Accueil'), icone: 'accueil', href: '/', visible: true },
        { libelle: t('Mes outils'), icone: 'grille', href: '/#outils', visible: true },
        { libelle: t('Utilisateurs'), icone: 'utilisateurs', href: '/utilisateurs', visible: admin },
        { libelle: t('Abonnements'), icone: 'abonnement', href: '/abonnements', visible: facturation },
        { libelle: t('Facturation'), icone: 'facture', href: '/factures', visible: facturation },
        { libelle: t("Journal d'audit"), icone: 'journal', href: '/journal', visible: admin },
        { libelle: t('Aide'), icone: 'recherche', href: '/aide', visible: true },
        { libelle: t('Support'), icone: 'aide', href: '/support', visible: true },
        { libelle: t('Paramètres'), icone: 'parametres', href: '/parametres', visible: admin },
    ].filter((e) => e.visible !== false);
}

function MessagesFlash() {
    const { flash } = usePage().props;
    const t = useTraduction();
    const [visible, setVisible] = useState(null);

    useEffect(() => {
        const message = flash.succes ? { type: 'succes', texte: flash.succes } : flash.erreur ? { type: 'erreur', texte: flash.erreur } : null;
        setVisible(message);
        if (message) {
            const minuterie = setTimeout(() => setVisible(null), 7000);
            return () => clearTimeout(minuterie);
        }
    }, [flash.succes, flash.erreur]);

    if (!visible) return null;

    const couleurs = visible.type === 'succes' ? 'bg-succes-clair text-succes border-succes' : 'bg-erreur-clair text-erreur border-erreur';

    return (
        <div role="status" className="fixed top-4 right-4 left-4 z-50 sm:left-auto sm:max-w-md">
            <div className={`flex items-start gap-3 rounded-carte border-l-4 px-4 py-3 text-sm font-medium shadow-lg ${couleurs}`}>
                <Icone nom={visible.type === 'succes' ? 'coche' : 'alerte'} className="mt-0.5 h-4 w-4 shrink-0" />
                <p className="flex-1">{visible.texte}</p>
                <button type="button" onClick={() => setVisible(null)} aria-label={t('Fermer le message')}>
                    <Icone nom="fermer" className="h-4 w-4" />
                </button>
            </div>
        </div>
    );
}

function MenuUtilisateur({ utilisateur }) {
    const [ouvert, setOuvert] = useState(false);
    const t = useTraduction();
    const { langues } = usePage().props.application;
    const ref = useRef(null);

    useEffect(() => {
        const fermer = (e) => ref.current && !ref.current.contains(e.target) && setOuvert(false);
        document.addEventListener('mousedown', fermer);
        return () => document.removeEventListener('mousedown', fermer);
    }, []);

    return (
        <div className="relative" ref={ref}>
            <button
                type="button"
                onClick={() => setOuvert(!ouvert)}
                className="flex h-9 w-9 items-center justify-center rounded-full bg-primaire text-xs font-bold text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-primaire focus-visible:ring-offset-2"
                aria-label={t('Menu du compte')}
                aria-expanded={ouvert}
            >
                {utilisateur.initiales}
            </button>
            {ouvert && (
                <div className="absolute right-0 z-40 mt-2 w-64 rounded-carte border border-bordure bg-white py-2 shadow-lg">
                    <div className="border-b border-bordure px-4 pb-2">
                        <p className="text-sm font-semibold text-encre">{utilisateur.nomComplet}</p>
                        <p className="truncate text-xs text-secondaire">{utilisateur.email}</p>
                    </div>
                    <Link href="/compte/securite" className="mt-1 flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-texte hover:bg-fond">
                        <Icone nom="journal" className="h-4 w-4" />
                        {t('Sécurité du compte')}
                    </Link>
                    {/* Langue de l'interface (F-80) : enregistrée sur le compte ; masquée s'il n'y a qu'une langue proposée */}
                    {Object.keys(langues).length > 1 && (
                    <div className="mt-1 border-t border-bordure px-4 pt-2 pb-1">
                        <p className="text-xs font-semibold text-secondaire">{t('Langue')}</p>
                        <div className="mt-1.5 flex gap-1.5" role="group" aria-label={t('Langue')}>
                            {Object.entries(langues).map(([code, nom]) => (
                                <button
                                    key={code}
                                    type="button"
                                    lang={code}
                                    aria-pressed={t.langue === code}
                                    onClick={() => t.langue !== code && router.patch('/compte/langue', { langue: code }, { preserveScroll: true, onSuccess: () => setOuvert(false) })}
                                    className={`flex-1 rounded-champ border px-2 py-1 text-xs font-semibold ${t.langue === code ? 'border-primaire bg-primaire-clair text-primaire-fonce' : 'border-bordure text-texte hover:bg-fond'}`}
                                >
                                    {nom}
                                </button>
                            ))}
                        </div>
                    </div>
                    )}
                    <button
                        type="button"
                        onClick={() => router.post('/deconnexion')}
                        className="mt-1 flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-texte hover:bg-fond"
                    >
                        <Icone nom="sortie" className="h-4 w-4" />
                        {t('Se déconnecter')}
                    </button>
                </div>
            )}
        </div>
    );
}

export default function LayoutPortail({ children, recherche, onRecherche, espace = 'portail' }) {
    const { props, url } = usePage();
    const utilisateur = props.auth.utilisateur;
    const [menuMobile, setMenuMobile] = useState(false);
    const t = useTraduction();
    // Langue du document (lecteurs d'écran, césure) : suit le choix fait sans rechargement complet
    useEffect(() => {
        document.documentElement.lang = t.langue;
    }, [t.langue]);
    const cheminActuel = url.split('?')[0].split('#')[0];

    const menu = (
        <nav className="space-y-1 p-3" aria-label={t('Menu principal')}>
            {entreesMenu(utilisateur, espace, props.backOffice, t).map((e) => {
                // « Mes outils » est une ancre de l'accueil : seule l'entrée « Accueil » est surlignée sur « / »
                const actif =
                    e.href && !e.href.includes('#') && (e.href === '/' || e.exact ? cheminActuel === e.href : cheminActuel.startsWith(e.href));
                const classes = `flex w-full items-center gap-3 rounded-champ px-3 py-2 text-sm ${
                    actif ? 'bg-primaire-clair font-semibold text-primaire-fonce' : 'text-texte'
                } ${e.separe ? 'mt-3 border-t border-bordure pt-3' : ''}`;

                return e.bientot ? (
                    <span key={e.libelle} className={`${classes} cursor-default opacity-60`} title={t('Disponible prochainement')}>
                        <Icone nom={e.icone} className="h-[18px] w-[18px]" />
                        <span className="flex-1">{e.libelle}</span>
                        <span className="text-[10px] font-medium text-secondaire">{t('bientôt')}</span>
                    </span>
                ) : (
                    <Link key={e.libelle} href={e.href} className={`${classes} hover:bg-white`} onClick={() => setMenuMobile(false)}>
                        <Icone nom={e.icone} className="h-[18px] w-[18px]" />
                        <span className="flex-1">{e.libelle}</span>
                        {e.pastille > 0 && (
                            <span className="rounded-full bg-accent px-1.5 py-0.5 text-[10px] font-bold text-white" title={t(':n nouvelle(s) demande(s)', { n: e.pastille })}>{e.pastille}</span>
                        )}
                    </Link>
                );
            })}
        </nav>
    );

    return (
        <div className="min-h-screen bg-white">
            <MessagesFlash />
            <DialogueConfirmation />

            {/* En-tête */}
            <header className="sticky top-0 z-30 flex h-16 items-center gap-3 border-b border-bordure bg-white px-4 lg:px-6">
                <button type="button" className="text-texte lg:hidden" onClick={() => setMenuMobile(!menuMobile)} aria-label={t('Ouvrir le menu')}>
                    <Icone nom="menu" className="h-6 w-6" />
                </button>
                <Link href="/" className="flex items-center gap-2.5">
                    <IconeOutil code="T" couleur="#0f766e" taille={32} />
                    <span className="text-lg font-bold text-encre">Tahiry</span>
                    {espace === 'admin' && (
                        <span className="rounded-full bg-accent-clair px-2.5 py-0.5 text-[11px] font-semibold text-accent-fonce">Back-office</span>
                    )}
                </Link>

                {onRecherche && (
                    <label className="mx-auto hidden w-full max-w-md items-center gap-2 rounded-full border border-bordure bg-fond px-4 py-2 md:flex">
                        <Icone nom="recherche" className="h-4 w-4 text-secondaire" />
                        <input
                            type="search"
                            value={recherche}
                            onChange={(e) => onRecherche(e.target.value)}
                            placeholder={t('Rechercher un outil…')}
                            className="w-full bg-transparent text-sm text-encre placeholder:text-secondaire focus:outline-none"
                        />
                    </label>
                )}

                <div className="ml-auto flex items-center gap-4">
                    {/* Sélecteur d'applications commun (ui-commune), le même que dans chaque outil */}
                    {props.selecteur && (
                        <tahiry-selecteur
                            organisation={props.selecteur.organisation}
                            portail="/"
                            donnees={JSON.stringify(props.selecteur.outils)}
                        />
                    )}
                    <Cloche />
                    <span className="hidden items-center gap-2 text-sm font-semibold text-encre sm:flex">
                        {utilisateur.organisation.logo && <img src={utilisateur.organisation.logo} alt="" className="h-7 max-w-24 object-contain" />}
                        {utilisateur.organisation.nom}
                    </span>
                    <MenuUtilisateur utilisateur={utilisateur} />
                </div>
            </header>

            <div className="flex">
                {/* Menu latéral : fixe sur grand écran, tiroir sur mobile */}
                <aside className="hidden min-h-[calc(100vh-4rem)] w-60 shrink-0 border-r border-bordure bg-fond lg:block">{menu}</aside>
                {menuMobile && (
                    <div className="fixed inset-0 z-40 lg:hidden">
                        <div className="absolute inset-0 bg-encre/40" onClick={() => setMenuMobile(false)} />
                        <aside className="relative h-full w-64 bg-fond shadow-xl">
                            <div className="flex h-16 items-center justify-between border-b border-bordure px-4">
                                <span className="font-bold text-encre">{t('Menu')}</span>
                                <button type="button" onClick={() => setMenuMobile(false)} aria-label={t('Fermer le menu')}>
                                    <Icone nom="fermer" className="h-5 w-5" />
                                </button>
                            </div>
                            {menu}
                        </aside>
                    </div>
                )}

                <main className="min-w-0 flex-1 px-4 py-6 lg:px-8">{children}</main>
            </div>
        </div>
    );
}
