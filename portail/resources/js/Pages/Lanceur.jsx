import { Head, Link, usePage } from '@inertiajs/react';
import { useCallback, useState } from 'react';
import BandeauAnnonces from '../Components/BandeauAnnonces';
import GrilleOutils from '../Components/GrilleOutils';
import FicheOutil from '../Components/FicheOutil';
import LayoutPortail from '../Layouts/LayoutPortail';
import { formaterDate, ilYa, jusqua, periode } from '../lib/format';
import { useTraduction } from '../lib/traduction';

/** Lanceur d'outils : page d'accueil du portail (maquette 2). */
export default function Lanceur({ outils, annonces, abonnement, abonnementExpire, activite, outilDemande }) {
    const { utilisateur } = usePage().props.auth;
    const t = useTraduction();
    const [recherche, setRecherche] = useState('');
    const [fiche, setFiche] = useState(() => {
        // Ouverture directe d'une fiche (lien « ?outil=kyc » depuis le sélecteur d'un outil)
        const o = outils.find((x) => x.code === outilDemande);
        return o && o.etat !== 'actif' ? o : null;
    });
    const fermerFiche = useCallback(() => setFiche(null), []);


    const nbActifs = outils.filter((o) => o.etat === 'actif').length;
    const afficherAlerte = abonnement && (abonnement.enDelaiDeGrace || abonnement.joursRestants <= 30);
    // Maintenances en cours ou prochaines des outils que l'utilisateur peut ouvrir (F-14)
    const maintenances = outils.filter((o) => o.etat === 'actif' && o.maintenance);

    return (
        <LayoutPortail recherche={recherche} onRecherche={setRecherche}>
            <Head title={t('Accueil')} />

            <div className="mx-auto max-w-5xl">
                <h1 className="text-2xl font-bold text-encre">{t('Bonjour, :prenom', { prenom: utilisateur.prenom })}</h1>
                <p className="mt-1 text-sm text-secondaire">
                    {abonnement ? t('Voici vos outils et l’état de votre abonnement.') : t('Voici vos outils.')}
                </p>

                <BandeauAnnonces annonces={annonces} />

                {afficherAlerte && (
                    <div className="mt-5 flex flex-col gap-1 rounded-carte bg-accent-clair px-4 py-3 text-sm text-accent-fonce sm:flex-row sm:items-center sm:justify-between">
                        <p className="flex items-center gap-2">
                            <span className="h-2.5 w-2.5 shrink-0 rounded-full bg-accent" />
                            {abonnement.enDelaiDeGrace
                                ? t('Votre abonnement « :offre » a expiré le :date. Vos accès seront bientôt suspendus.', { offre: abonnement.offre, date: formaterDate(abonnement.finLe) })
                                : t(abonnement.joursRestants > 1 ? 'Votre abonnement « :offre » expire dans :jours jours (le :date).' : 'Votre abonnement « :offre » expire dans :jours jour (le :date).', { offre: abonnement.offre, jours: abonnement.joursRestants, date: formaterDate(abonnement.finLe) })}
                        </p>
                        <Link href="/abonnements" className="font-bold underline-offset-2 hover:underline">
                            {t('Renouveler →')}
                        </Link>
                    </div>
                )}

                {maintenances.map((o) => (
                    <div key={o.code} role="status" className={`mt-5 flex items-start gap-3 rounded-carte px-4 py-3 text-sm ${o.maintenance.enCours ? 'border-l-4 border-avertissement bg-avertissement-clair text-avertissement' : 'bg-info-clair text-info'}`}>
                        <span className="mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full bg-current" />
                        <p>
                            <strong>
                                {o.maintenance.enCours
                                    ? t(':outil est en maintenance :jusqua.', { outil: o.nom, jusqua: jusqua(o.maintenance.finLe, t.langue) })
                                    : t('Maintenance prévue de :outil :periode.', { outil: o.nom, periode: periode(o.maintenance.debutLe, o.maintenance.finLe, t.langue) })}
                            </strong>{' '}
                            {o.maintenance.message}
                        </p>
                    </div>
                ))}

                {abonnementExpire && (
                    <div role="alert" className="mt-5 rounded-carte border-l-4 border-erreur bg-erreur-clair px-4 py-3 text-sm text-erreur">
                        <p className="font-semibold">{t('Les outils de votre organisation sont fermés.')}</p>
                        <p className="mt-1">
                            {t('L’abonnement « :offre » a pris fin le :fin et le délai de grâce s’est terminé le :acces. Vos données sont conservées.', {
                                offre: abonnementExpire.offre, fin: formaterDate(abonnementExpire.finLe), acces: formaterDate(abonnementExpire.finAcces),
                            })}{' '}
                            {abonnementExpire.peutRenouveler ? (
                                <Link href="/abonnements" className="font-bold underline">
                                    {t('Renouveler l’abonnement →')}
                                </Link>
                            ) : (
                                t('Contactez l’administrateur de votre organisation pour le renouveler.')
                            )}
                        </p>
                    </div>
                )}

                <section id="outils" className="mt-8" aria-labelledby="titre-outils">
                    <div className="flex items-baseline justify-between">
                        <h2 id="titre-outils" className="text-base font-bold text-encre">
                            {t('Vos outils')}
                        </h2>
                        <span className="text-xs text-secondaire">
                            {t(nbActifs > 1 ? ':actifs actifs sur :total' : ':actifs actif sur :total', { actifs: nbActifs, total: outils.length })}
                        </span>
                    </div>

                    {/* Recherche sur mobile (sur grand écran, elle est dans l'en-tête) */}
                    <input
                        type="search"
                        value={recherche}
                        onChange={(e) => setRecherche(e.target.value)}
                        placeholder={t('Rechercher un outil…')}
                        className="mt-3 w-full rounded-full border border-bordure bg-fond px-4 py-2 text-sm md:hidden"
                    />

                    <GrilleOutils outils={outils} recherche={recherche} onOuvrirFiche={setFiche} />
                </section>

                <section className="mt-10" aria-labelledby="titre-activite">
                    <h2 id="titre-activite" className="text-base font-bold text-encre">
                        {t('Activité récente')}
                    </h2>
                    {activite.length > 0 ? (
                        <ul className="mt-3 space-y-2">
                            {activite.map((a) => (
                                <li key={a.id} className="flex items-center gap-3 text-sm text-texte">
                                    <span className="h-2 w-2 shrink-0 rounded-full bg-primaire" />
                                    <span>
                                        <span className="font-semibold">{a.auteur}</span> {a.texte}
                                        <span className="text-secondaire"> · {ilYa(a.date, t.langue)}</span>
                                    </span>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="mt-3 text-sm text-secondaire">{t('Aucune activité pour le moment.')}</p>
                    )}
                </section>
            </div>

            {fiche && <FicheOutil outil={fiche} onFermer={fermerFiche} />}
        </LayoutPortail>
    );
}
