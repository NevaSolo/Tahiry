import { Head, Link } from '@inertiajs/react';
import LayoutPortail from '../../Layouts/LayoutPortail';
import { formaterAriary, formaterDate } from '../../lib/format';

function Indicateur({ libelle, valeur, detail, alerte = false, lien }) {
    const contenu = (
        <>
            <p className="text-xs text-secondaire">{libelle}</p>
            <p className={`montant mt-1 text-2xl font-bold ${alerte ? 'text-erreur' : 'text-encre'}`}>{valeur}</p>
            {detail && <p className={`mt-0.5 text-xs ${alerte ? 'font-semibold text-erreur' : 'text-secondaire'}`}>{detail}</p>}
        </>
    );
    const classes = `block rounded-carte border p-4 ${alerte ? 'border-erreur/30 bg-erreur-clair/40' : 'border-bordure bg-white'}`;
    return lien ? (
        <Link href={lien} className={`${classes} hover:border-primaire`}>
            {contenu}
        </Link>
    ) : (
        <section className={classes}>{contenu}</section>
    );
}

/** Tableau de bord du back-office éditeur (F-63, maquette 8). */
export default function TableauDeBord({ indicateurs: i }) {
    return (
        <LayoutPortail espace="admin">
            <Head title="Back-office" />

            <div className="mx-auto max-w-6xl">
                <h1 className="text-2xl font-bold text-encre">Tableau de bord</h1>
                <p className="mt-1 text-sm text-secondaire">Vue d'ensemble de la plateforme (organisations clientes, hors équipe Tahiry).</p>

                <div className="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <Indicateur
                        libelle="Organisations actives"
                        valeur={i.organisations.actives}
                        detail={`${i.organisations.avecAbonnement} avec abonnement${i.organisations.suspendues ? ` · ${i.organisations.suspendues} suspendue(s)` : ''}`}
                        lien="/admin/organisations"
                    />
                    <Indicateur libelle="Utilisateurs actifs" valeur={i.utilisateurs.actifs} detail={`${i.utilisateurs.connexions7Jours} connecté(s) ces 7 jours · ${i.utilisateurs.invites} invitation(s)`} />
                    <Indicateur libelle="Revenu mensuel récurrent" valeur={formaterAriary(i.revenuMensuelHt)} detail="HT, abonnements en vigueur" />
                    <Indicateur libelle="À encaisser" valeur={formaterAriary(i.aEncaisserTtc)} detail="TTC, factures en attente" />
                    <Indicateur
                        libelle="Factures en retard"
                        valeur={i.facturesEnRetard.nombre}
                        detail={i.facturesEnRetard.nombre ? `${formaterAriary(i.facturesEnRetard.ttc)} TTC` : 'Aucune'}
                        alerte={i.facturesEnRetard.nombre > 0}
                    />
                    <Indicateur libelle="Abonnements à renouveler" valeur={i.renouvellements.length} detail="fin dans 30 jours ou moins" alerte={i.renouvellements.length > 0} />
                    <Indicateur libelle="Demandes ouvertes" valeur={i.demandesOuvertes} detail="démonstrations et évolutions" lien="/admin/demandes" />
                    <Indicateur libelle="Webhooks en échec" valeur={i.webhooksEnEchec} detail="abandonnés ces 30 jours" alerte={i.webhooksEnEchec > 0} lien="/admin/webhooks" />
                </div>

                <div className="mt-8 grid gap-6 lg:grid-cols-2">
                    <section>
                        <h2 className="text-base font-bold text-encre">Renouvellements à venir</h2>
                        {i.renouvellements.length === 0 ? (
                            <p className="mt-3 text-sm text-secondaire">Aucun abonnement ne se termine dans les 30 prochains jours.</p>
                        ) : (
                            <ul className="mt-3 divide-y divide-bordure rounded-carte border border-bordure bg-white">
                                {i.renouvellements.map((r) => (
                                    <li key={r.organisationId}>
                                        <Link href={`/admin/organisations/${r.organisationId}`} className="flex items-center justify-between gap-3 px-4 py-3 text-sm hover:bg-fond">
                                            <span>
                                                <span className="block font-semibold text-encre">{r.organisation}</span>
                                                <span className="text-xs text-secondaire">{r.offre} · fin le {formaterDate(r.finLe)}</span>
                                            </span>
                                            <span className={`text-xs font-semibold ${r.joursRestants <= 7 ? 'text-erreur' : 'text-accent-fonce'}`}>
                                                {r.joursRestants < 0 ? 'délai de grâce' : `J-${r.joursRestants}`}
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    <section>
                        <h2 className="text-base font-bold text-encre">Factures en retard</h2>
                        {i.retards.length === 0 ? (
                            <p className="mt-3 text-sm text-secondaire">Aucune facture en retard.</p>
                        ) : (
                            <ul className="mt-3 divide-y divide-bordure rounded-carte border border-bordure bg-white">
                                {i.retards.map((f) => (
                                    <li key={f.numero}>
                                        <Link href={`/admin/organisations/${f.organisationId}`} className="flex items-center justify-between gap-3 px-4 py-3 text-sm hover:bg-fond">
                                            <span>
                                                <span className="block font-semibold text-encre">{f.organisation}</span>
                                                <span className="text-xs text-secondaire">{f.numero} · échéance {formaterDate(f.echeanceLe)}</span>
                                            </span>
                                            <span className="montant font-semibold text-erreur">{formaterAriary(f.montantTtc)}</span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                </div>
            </div>
        </LayoutPortail>
    );
}
