import { Head, Link } from '@inertiajs/react';
import { useCallback, useState } from 'react';
import Badge from '../../Components/Badge';
import IconeOutil from '../../Components/IconeOutil';
import TableauFactures from '../../Components/TableauFactures';
import ModaleDemandeAbonnement, { TYPES_DEMANDE } from '../../Components/ModaleDemandeAbonnement';
import LayoutPortail from '../../Layouts/LayoutPortail';
import { formaterAriary, formaterDate, ilYa } from '../../lib/format';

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
    const a = abonnement;
    const alerte = a && (a.enDelaiDeGrace || a.joursRestants <= 30);

    return (
        <LayoutPortail>
            <Head title="Abonnements" />

            <div className="mx-auto max-w-5xl">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold text-encre">Abonnement</h1>
                        <p className="mt-1 text-sm text-secondaire">Votre offre, vos outils et vos demandes d'évolution.</p>
                    </div>
                    <button
                        type="button"
                        onClick={() => setDemande(a ? 'renouvellement' : 'changement_offre')}
                        className="rounded-champ bg-primaire px-4 py-2.5 text-sm font-semibold text-white hover:bg-primaire-fonce"
                    >
                        Faire évoluer mon abonnement
                    </button>
                </div>

                {!a ? (
                    <Carte className="mt-6 text-center">
                        <h2 className="text-lg font-bold text-encre">Aucun abonnement en cours</h2>
                        <p className="mt-2 text-sm text-secondaire">
                            Votre organisation n'a pas d'abonnement actif : les outils sont fermés. Demandez une offre pour les ouvrir.
                        </p>
                        <button type="button" onClick={() => setDemande('changement_offre')} className="mt-4 rounded-champ border border-primaire px-4 py-2 text-sm font-semibold text-primaire hover:bg-primaire-clair">
                            Choisir une offre
                        </button>
                    </Carte>
                ) : (
                    <>
                        {alerte && (
                            <div className="mt-6 flex flex-wrap items-center justify-between gap-2 rounded-carte bg-accent-clair px-4 py-3 text-sm text-accent-fonce">
                                <span>
                                    {a.enDelaiDeGrace
                                        ? `Votre abonnement a pris fin le ${formaterDate(a.finLe)}. Vos outils restent ouverts jusqu'au ${formaterDate(a.finAcces)} (délai de grâce).`
                                        : `Votre abonnement prend fin dans ${a.joursRestants} jour${a.joursRestants > 1 ? 's' : ''}, le ${formaterDate(a.finLe)}.`}
                                </span>
                                <button type="button" onClick={() => setDemande('renouvellement')} className="font-bold underline-offset-2 hover:underline">
                                    Demander le renouvellement →
                                </button>
                            </div>
                        )}

                        <div className="mt-6 grid gap-4 lg:grid-cols-3">
                            {/* Offre en cours */}
                            <Carte className="relative overflow-hidden lg:col-span-2">
                                <span className="absolute inset-y-0 left-0 w-1 bg-primaire" aria-hidden="true" />
                                <div className="flex flex-wrap items-center gap-3">
                                    <h2 className="text-xl font-bold text-encre">{a.offre}</h2>
                                    <Badge type={a.enDelaiDeGrace ? 'avertissement' : 'succes'}>{a.enDelaiDeGrace ? 'Délai de grâce' : 'Actif'}</Badge>
                                </div>
                                <p className="montant mt-2 text-sm text-texte">
                                    <strong className="text-encre">{formaterAriary(a.prixHt)}</strong> HT / mois · {formaterAriary(a.prixTtc)} TTC (TVA {tauxTva} %) · facturation{' '}
                                    {{ mensuel: 'mensuelle', annuel: 'annuelle' }[a.cycle] ?? a.cycle}
                                </p>
                                <p className="mt-1 text-xs text-secondaire">
                                    Du {formaterDate(a.debutLe)} au {formaterDate(a.finLe)} · délai de grâce de {a.joursGrace} jours
                                </p>

                                <div className="mt-5">
                                    <Barre valeur={a.progression} couleur={alerte ? 'bg-accent' : 'bg-primaire'} />
                                    <div className="mt-1.5 flex justify-between text-xs">
                                        <span className="text-secondaire">{a.progression} % de la période écoulée</span>
                                        <span className={`font-semibold ${alerte ? 'text-accent-fonce' : 'text-texte'}`}>
                                            {a.enDelaiDeGrace ? 'Terminé' : `${a.joursRestants} jour${a.joursRestants > 1 ? 's' : ''} restant${a.joursRestants > 1 ? 's' : ''}`}
                                        </span>
                                    </div>
                                </div>

                                <h3 className="mt-6 text-xs font-semibold uppercase tracking-wide text-secondaire">Outils inclus</h3>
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
                                        Renouveler
                                    </button>
                                    <button type="button" onClick={() => setDemande('ajout_outil')} className="rounded-champ border border-bordure px-3.5 py-2 text-sm font-semibold text-encre hover:bg-fond">
                                        Ajouter un outil
                                    </button>
                                    <button type="button" onClick={() => setDemande('changement_offre')} className="rounded-champ border border-bordure px-3.5 py-2 text-sm font-semibold text-encre hover:bg-fond">
                                        Changer d'offre
                                    </button>
                                </div>
                            </Carte>

                            {/* Échéance et utilisateurs */}
                            <div className="space-y-4">
                                <Carte>
                                    <p className="text-xs text-secondaire">Prochaine échéance</p>
                                    <p className="mt-1 text-xl font-bold text-encre">{formaterDate(a.finLe)}</p>
                                    <p className="montant mt-1 text-sm text-texte">Montant : {formaterAriary(a.prixTtc)} TTC</p>

                                    <p className="mt-4 text-xs text-secondaire">Moyens de paiement</p>
                                    <ul className="mt-1 space-y-1 text-sm text-texte">
                                        <li>
                                            Virement : <span className="font-medium">{paiement.virement.banque}</span>
                                            <span className="block text-xs text-secondaire">RIB {paiement.virement.rib}</span>
                                        </li>
                                        <li>MVola : <span className="font-medium">{paiement.mvola}</span></li>
                                        <li>Orange Money : <span className="font-medium">{paiement.orangeMoney}</span></li>
                                    </ul>
                                    {paiement.fictif && (
                                        <p className="mt-3 rounded-champ bg-avertissement-clair px-2.5 py-1.5 text-xs font-medium text-avertissement">
                                            Coordonnées de démonstration : ne pas utiliser pour un paiement réel.
                                        </p>
                                    )}
                                </Carte>

                                <Carte>
                                    <p className="text-xs text-secondaire">Utilisateurs</p>
                                    <p className="mt-1 text-xl font-bold text-encre">
                                        {a.utilisateursOccupes}
                                        {a.utilisateursMax ? <span className="text-base font-semibold text-secondaire"> / {a.utilisateursMax}</span> : ''}
                                    </p>
                                    <p className="text-xs text-secondaire">comptes actifs et invitations en attente</p>
                                    {a.utilisateursMax && (
                                        <div className="mt-3">
                                            <Barre valeur={(a.utilisateursOccupes / a.utilisateursMax) * 100} couleur={a.utilisateursOccupes >= a.utilisateursMax ? 'bg-accent' : 'bg-info'} />
                                        </div>
                                    )}
                                    <button type="button" onClick={() => setDemande('utilisateurs_supplementaires')} className="mt-3 text-sm font-semibold text-primaire hover:underline">
                                        Ajouter des utilisateurs
                                    </button>
                                </Carte>
                            </div>
                        </div>
                    </>
                )}

                {/* Demandes */}
                {demandes.length > 0 && (
                    <Carte className="mt-6">
                        <h2 className="text-base font-bold text-encre">Vos demandes</h2>
                        <ul className="mt-3 divide-y divide-bordure">
                            {demandes.map((d) => (
                                <li key={d.id} className="flex flex-wrap items-center justify-between gap-2 py-3 text-sm">
                                    <span>
                                        <span className="font-semibold text-encre">{TYPES_DEMANDE[d.type]?.libelle ?? d.type}</span>
                                        {d.outil && <span className="text-texte"> · {d.outil}</span>}
                                        {d.offre && <span className="text-texte"> · {d.offre}</span>}
                                        {d.nombreUtilisateurs && <span className="text-texte"> · +{d.nombreUtilisateurs} utilisateurs</span>}
                                        <span className="block text-xs text-secondaire">
                                            {d.auteur ? `${d.auteur} · ` : ''}
                                            {ilYa(d.creeLe)}
                                        </span>
                                        {d.reponse && (
                                            <span className="mt-2 block rounded-champ border-l-4 border-primaire bg-primaire-clair/60 px-3 py-2 text-xs whitespace-pre-line text-texte">
                                                <span className="font-semibold text-primaire-fonce">Réponse de Tahiry : </span>
                                                {d.reponse}
                                            </span>
                                        )}
                                    </span>
                                    <Badge type={STATUTS_DEMANDE[d.statut]?.[1] ?? 'neutre'}>{STATUTS_DEMANDE[d.statut]?.[0] ?? d.statut}</Badge>
                                </li>
                            ))}
                        </ul>
                    </Carte>
                )}

                {/* Historique */}
                <Carte className="mt-6">
                    <h2 className="text-base font-bold text-encre">Historique des abonnements</h2>
                    {historique.length === 0 ? (
                        <p className="mt-3 text-sm text-secondaire">Aucun abonnement pour le moment.</p>
                    ) : (
                        <ul className="mt-3 divide-y divide-bordure">
                            {historique.map((h) => (
                                <li key={h.id} className="flex flex-wrap items-center justify-between gap-2 py-3 text-sm">
                                    <span>
                                        <span className="font-semibold text-encre">{h.offre}</span>
                                        <span className="block text-xs text-secondaire">
                                            Du {formaterDate(h.debutLe)} au {formaterDate(h.finLe)}
                                        </span>
                                    </span>
                                    <Badge type={ETATS[h.etat]?.[1] ?? 'neutre'}>{ETATS[h.etat]?.[0] ?? h.etat}</Badge>
                                </li>
                            ))}
                        </ul>
                    )}
                </Carte>

                {/* Dernières factures */}
                <section className="mt-6">
                    <div className="mb-3 flex items-baseline justify-between">
                        <h2 className="text-base font-bold text-encre">Dernières factures</h2>
                        <Link href="/factures" className="text-sm font-semibold text-primaire hover:underline">
                            Toutes les factures →
                        </Link>
                    </div>
                    <TableauFactures factures={factures} />
                </section>
            </div>

            {demande && <ModaleDemandeAbonnement typeInitial={demande} outilsNonSouscrits={outilsNonSouscrits} offres={offres} onFermer={fermer} />}
        </LayoutPortail>
    );
}
