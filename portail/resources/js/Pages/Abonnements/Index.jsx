import { Head, Link } from '@inertiajs/react';
import { useCallback, useState } from 'react';
import Badge from '../../Components/Badge';
import IconeOutil from '../../Components/IconeOutil';
import TableauFactures from '../../Components/TableauFactures';
import ModaleDemandeAbonnement, { TYPES_DEMANDE } from '../../Components/ModaleDemandeAbonnement';
import LayoutPortail from '../../Layouts/LayoutPortail';
import { formaterAriary, formaterDate, ilYa } from '../../lib/format';
import { useTraduction } from '../../lib/traduction';

const ETATS = {
    en_cours: ['En cours', 'succes'],
    a_venir: ['À venir', 'info'],
    expire: ['Terminé', 'neutre'],
    suspendu: ['Suspendu', 'erreur'],
    annule: ['Annulé', 'neutre'],
};

const STATUTS_DEMANDE = {
    nouvelle: ['Envoyée', 'info'],
    en_cours: ['En cours de traitement', 'avertissement'],
    traitee: ['Traitée', 'succes'],
    refusee: ['Refusée', 'neutre'],
};

function Carte({ children, className = '' }) {
    return <section className={`rounded-carte border border-bordure bg-white p-5 ${className}`}>{children}</section>;
}

function Barre({ valeur, couleur = 'bg-primaire' }) {
    return (
        <div className="h-2 overflow-hidden rounded-full bg-bordure" aria-hidden="true">
            <div className={`h-full rounded-full ${couleur}`} style={{ width: `${Math.max(2, Math.min(100, valeur))}%` }} />
        </div>
    );
}

/** Écran Abonnements (maquette 5). */
export default function Abonnements({ abonnement, historique, demandes, factures, outilsNonSouscrits, offres, paiement, tauxTva }) {
    const [demande, setDemande] = useState(null); // type de demande ouvert, ou null
    const fermer = useCallback(() => setDemande(null), []);
    const t = useTraduction();
    const a = abonnement;
    const alerte = a && (a.enDelaiDeGrace || a.joursRestants <= 30);

    return (
        <LayoutPortail>
            <Head title={t('Abonnements')} />

            <div className="mx-auto max-w-5xl">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold text-encre">{t('Abonnement')}</h1>
                        <p className="mt-1 text-sm text-secondaire">{t("Votre offre, vos outils et vos demandes d'évolution.")}</p>
                    </div>
                    <button
                        type="button"
                        onClick={() => setDemande(a ? 'renouvellement' : 'changement_offre')}
                        className="rounded-champ bg-primaire px-4 py-2.5 text-sm font-semibold text-white hover:bg-primaire-fonce"
                    >
                        {t('Faire évoluer mon abonnement')}
                    </button>
                </div>

                {!a ? (
                    <Carte className="mt-6 text-center">
                        <h2 className="text-lg font-bold text-encre">{t('Aucun abonnement en cours')}</h2>
                        <p className="mt-2 text-sm text-secondaire">
                            {t("Votre organisation n'a pas d'abonnement actif : les outils sont fermés. Demandez une offre pour les ouvrir.")}
                        </p>
                        <button type="button" onClick={() => setDemande('changement_offre')} className="mt-4 rounded-champ border border-primaire px-4 py-2 text-sm font-semibold text-primaire hover:bg-primaire-clair">
                            {t('Choisir une offre')}
                        </button>
                    </Carte>
                ) : (
                    <>
                        {alerte && (
                            <div className="mt-6 flex flex-wrap items-center justify-between gap-2 rounded-carte bg-accent-clair px-4 py-3 text-sm text-accent-fonce">
                                <span>
                                    {a.enDelaiDeGrace
                                        ? t("Votre abonnement a pris fin le :fin. Vos outils restent ouverts jusqu'au :acces (délai de grâce).", { fin: formaterDate(a.finLe), acces: formaterDate(a.finAcces) })
                                        : t(a.joursRestants > 1 ? 'Votre abonnement prend fin dans :jours jours, le :date.' : 'Votre abonnement prend fin dans :jours jour, le :date.', { jours: a.joursRestants, date: formaterDate(a.finLe) })}
                                </span>
                                <button type="button" onClick={() => setDemande('renouvellement')} className="font-bold underline-offset-2 hover:underline">
                                    {t('Demander le renouvellement →')}
                                </button>
                            </div>
                        )}

                        <div className="mt-6 grid gap-4 lg:grid-cols-3">
                            {/* Offre en cours */}
                            <Carte className="relative overflow-hidden lg:col-span-2">
                                <span className="absolute inset-y-0 left-0 w-1 bg-primaire" aria-hidden="true" />
                                <div className="flex flex-wrap items-center gap-3">
                                    <h2 className="text-xl font-bold text-encre">{a.offre}</h2>
                                    <Badge type={a.enDelaiDeGrace ? 'avertissement' : 'succes'}>{a.enDelaiDeGrace ? t('Délai de grâce') : t('Actif')}</Badge>
                                </div>
                                <p className="montant mt-2 text-sm text-texte">
                                    <strong className="text-encre">{formaterAriary(a.prixHt)}</strong> {t('HT / mois')} · {t(':prix TTC (TVA :taux %)', { prix: formaterAriary(a.prixTtc), taux: tauxTva })} ·{' '}
                                    {{ mensuel: t('facturation mensuelle'), annuel: t('facturation annuelle') }[a.cycle] ?? a.cycle}
                                </p>
                                <p className="mt-1 text-xs text-secondaire">
                                    {t('Du :debut au :fin', { debut: formaterDate(a.debutLe), fin: formaterDate(a.finLe) })} · {t('délai de grâce de :jours jours', { jours: a.joursGrace })}
                                </p>

                                <div className="mt-5">
                                    <Barre valeur={a.progression} couleur={alerte ? 'bg-accent' : 'bg-primaire'} />
                                    <div className="mt-1.5 flex justify-between text-xs">
                                        <span className="text-secondaire">{t(':pourcentage % de la période écoulée', { pourcentage: a.progression })}</span>
                                        <span className={`font-semibold ${alerte ? 'text-accent-fonce' : 'text-texte'}`}>
                                            {a.enDelaiDeGrace ? t('Terminé') : t(a.joursRestants > 1 ? ':jours jours restants' : ':jours jour restant', { jours: a.joursRestants })}
                                        </span>
                                    </div>
                                </div>

                                <h3 className="mt-6 text-xs font-semibold uppercase tracking-wide text-secondaire">{t('Outils inclus')}</h3>
                                <ul className="mt-2 grid gap-2 sm:grid-cols-2">
                                    {a.outils.map((o) => (
                                        <li key={o.code} className="flex items-center gap-2.5 rounded-carte bg-fond p-2.5">
                                            <IconeOutil code={o.sigle} couleur={o.couleur} taille={30} />
                                            <span className="min-w-0">
                                                <span className="block truncate text-sm font-semibold text-encre">{o.nom}</span>
                                                <span className="block truncate text-xs text-secondaire">{o.description}</span>
                                            </span>
                                        </li>
                                    ))}
                                </ul>

                                <div className="mt-5 flex flex-wrap gap-2">
                                    <button type="button" onClick={() => setDemande('renouvellement')} className="rounded-champ bg-primaire px-3.5 py-2 text-sm font-semibold text-white hover:bg-primaire-fonce">
                                        {t('Renouveler')}
                                    </button>
                                    <button type="button" onClick={() => setDemande('ajout_outil')} className="rounded-champ border border-bordure px-3.5 py-2 text-sm font-semibold text-encre hover:bg-fond">
                                        {t('Ajouter un outil')}
                                    </button>
                                    <button type="button" onClick={() => setDemande('changement_offre')} className="rounded-champ border border-bordure px-3.5 py-2 text-sm font-semibold text-encre hover:bg-fond">
                                        {t("Changer d'offre")}
                                    </button>
                                </div>
                            </Carte>

                            {/* Échéance et utilisateurs */}
                            <div className="space-y-4">
                                <Carte>
                                    <p className="text-xs text-secondaire">{t('Prochaine échéance')}</p>
                                    <p className="mt-1 text-xl font-bold text-encre">{formaterDate(a.finLe)}</p>
                                    <p className="montant mt-1 text-sm text-texte">{t('Montant : :prix TTC', { prix: formaterAriary(a.prixTtc) })}</p>

                                    <p className="mt-4 text-xs text-secondaire">{t('Moyens de paiement')}</p>
                                    <ul className="mt-1 space-y-1 text-sm text-texte">
                                        <li>
                                            {t('Virement :')} <span className="font-medium">{paiement.virement.banque}</span>
                                            <span className="block text-xs text-secondaire">RIB {paiement.virement.rib}</span>
                                        </li>
                                        <li>MVola : <span className="font-medium">{paiement.mvola}</span></li>
                                        <li>Orange Money : <span className="font-medium">{paiement.orangeMoney}</span></li>
                                    </ul>
                                    {paiement.fictif && (
                                        <p className="mt-3 rounded-champ bg-avertissement-clair px-2.5 py-1.5 text-xs font-medium text-avertissement">
                                            {t('Coordonnées de démonstration : ne pas utiliser pour un paiement réel.')}
                                        </p>
                                    )}
                                </Carte>

                                <Carte>
                                    <p className="text-xs text-secondaire">{t('Utilisateurs')}</p>
                                    <p className="mt-1 text-xl font-bold text-encre">
                                        {a.utilisateursOccupes}
                                        {a.utilisateursMax ? <span className="text-base font-semibold text-secondaire"> / {a.utilisateursMax}</span> : ''}
                                    </p>
                                    <p className="text-xs text-secondaire">{t('comptes actifs et invitations en attente')}</p>
                                    {a.utilisateursMax && (
                                        <div className="mt-3">
                                            <Barre valeur={(a.utilisateursOccupes / a.utilisateursMax) * 100} couleur={a.utilisateursOccupes >= a.utilisateursMax ? 'bg-accent' : 'bg-info'} />
                                        </div>
                                    )}
                                    <button type="button" onClick={() => setDemande('utilisateurs_supplementaires')} className="mt-3 text-sm font-semibold text-primaire hover:underline">
                                        {t('Ajouter des utilisateurs')}
                                    </button>
                                </Carte>
                            </div>
                        </div>
                    </>
                )}

                {/* Demandes */}
                {demandes.length > 0 && (
                    <Carte className="mt-6">
                        <h2 className="text-base font-bold text-encre">{t('Vos demandes')}</h2>
                        <ul className="mt-3 divide-y divide-bordure">
                            {demandes.map((d) => (
                                <li key={d.id} className="flex flex-wrap items-center justify-between gap-2 py-3 text-sm">
                                    <span>
                                        <span className="font-semibold text-encre">{TYPES_DEMANDE[d.type] ? t(TYPES_DEMANDE[d.type].libelle) : d.type}</span>
                                        {d.outil && <span className="text-texte"> · {d.outil}</span>}
                                        {d.offre && <span className="text-texte"> · {d.offre}</span>}
                                        {d.nombreUtilisateurs && <span className="text-texte"> · {t('+:n utilisateurs', { n: d.nombreUtilisateurs })}</span>}
                                        <span className="block text-xs text-secondaire">
                                            {d.auteur ? `${d.auteur} · ` : ''}
                                            {ilYa(d.creeLe, t.langue)}
                                        </span>
                                        {d.reponse && (
                                            <span className="mt-2 block rounded-champ border-l-4 border-primaire bg-primaire-clair/60 px-3 py-2 text-xs whitespace-pre-line text-texte">
                                                <span className="font-semibold text-primaire-fonce">{t('Réponse de Tahiry :')} </span>
                                                {d.reponse}
                                            </span>
                                        )}
                                    </span>
                                    <Badge type={STATUTS_DEMANDE[d.statut]?.[1] ?? 'neutre'}>{STATUTS_DEMANDE[d.statut] ? t(STATUTS_DEMANDE[d.statut][0]) : d.statut}</Badge>
                                </li>
                            ))}
                        </ul>
                    </Carte>
                )}

                {/* Historique */}
                <Carte className="mt-6">
                    <h2 className="text-base font-bold text-encre">{t('Historique des abonnements')}</h2>
                    {historique.length === 0 ? (
                        <p className="mt-3 text-sm text-secondaire">{t('Aucun abonnement pour le moment.')}</p>
                    ) : (
                        <ul className="mt-3 divide-y divide-bordure">
                            {historique.map((h) => (
                                <li key={h.id} className="flex flex-wrap items-center justify-between gap-2 py-3 text-sm">
                                    <span>
                                        <span className="font-semibold text-encre">{h.offre}</span>
                                        <span className="block text-xs text-secondaire">
                                            {t('Du :debut au :fin', { debut: formaterDate(h.debutLe), fin: formaterDate(h.finLe) })}
                                        </span>
                                    </span>
                                    <Badge type={ETATS[h.etat]?.[1] ?? 'neutre'}>{ETATS[h.etat] ? t(ETATS[h.etat][0]) : h.etat}</Badge>
                                </li>
                            ))}
                        </ul>
                    )}
                </Carte>

                {/* Dernières factures */}
                <section className="mt-6">
                    <div className="mb-3 flex items-baseline justify-between">
                        <h2 className="text-base font-bold text-encre">{t('Dernières factures')}</h2>
                        <Link href="/factures" className="text-sm font-semibold text-primaire hover:underline">
                            {t('Toutes les factures →')}
                        </Link>
                    </div>
                    <TableauFactures factures={factures} />
                </section>
            </div>

            {demande && <ModaleDemandeAbonnement typeInitial={demande} outilsNonSouscrits={outilsNonSouscrits} offres={offres} onFermer={fermer} />}
        </LayoutPortail>
    );
}
