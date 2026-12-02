import { Head, router } from '@inertiajs/react';
import Pagination from '../../Components/Pagination';
import TableauFactures, { ETATS_FACTURE } from '../../Components/TableauFactures';
import LayoutPortail from '../../Layouts/LayoutPortail';
import { formaterAriary } from '../../lib/format';
import { useTraduction } from '../../lib/traduction';

function Filtre({ libelle, valeur, options, onChange }) {
    const t = useTraduction();
    return (
        <label className="flex items-center gap-2 rounded-champ border border-bordure bg-white px-3 py-2 text-sm">
            <span className="text-secondaire">{libelle} :</span>
            <select value={valeur ?? ''} onChange={(e) => onChange(e.target.value)} className="bg-transparent font-medium text-encre focus:outline-none">
                <option value="">{t('Toutes')}</option>
                {options.map(([v, l]) => (
                    <option key={v} value={v}>{l}</option>
                ))}
            </select>
        </label>
    );
}

/** Écran Facturation : toutes les factures de l'organisation (F-32). */
export default function Factures({ factures, filtres, annees, synthese, editeurFictif }) {
    const t = useTraduction();
    const filtrer = (changements) => {
        const parametres = Object.fromEntries(Object.entries({ ...filtres, ...changements }).filter(([, v]) => v));
        router.get('/factures', parametres, { preserveState: true, preserveScroll: true, replace: true });
    };

    return (
        <LayoutPortail>
            <Head title={t('Facturation')} />

            <div className="mx-auto max-w-5xl">
                <h1 className="text-2xl font-bold text-encre">{t('Facturation')}</h1>
                <p className="mt-1 text-sm text-secondaire">{t("Vos factures d'abonnement Tahiry.")}</p>

                {editeurFictif && (
                    <p className="mt-4 rounded-carte bg-avertissement-clair px-4 py-3 text-sm font-medium text-avertissement">
                        {t("Factures de démonstration : les coordonnées de l'éditeur sont fictives. Elles ne valent pas facture.")}
                    </p>
                )}

                <div className="mt-6 grid gap-4 sm:grid-cols-2">
                    <section className="rounded-carte border border-bordure bg-white p-5">
                        <p className="text-xs text-secondaire">{t('Reste à régler')}</p>
                        <p className="montant mt-1 text-2xl font-bold text-encre">{formaterAriary(synthese.aReglerTtc)}</p>
                        <p className="text-xs text-secondaire">
                            {t(synthese.aReglerNombre > 1 ? ':n factures en attente de paiement' : ':n facture en attente de paiement', { n: synthese.aReglerNombre })}
                        </p>
                    </section>
                    <section className={`rounded-carte border p-5 ${synthese.enRetardNombre > 0 ? 'border-erreur/30 bg-erreur-clair/40' : 'border-bordure bg-white'}`}>
                        <p className="text-xs text-secondaire">{t('En retard')}</p>
                        <p className={`montant mt-1 text-2xl font-bold ${synthese.enRetardNombre > 0 ? 'text-erreur' : 'text-encre'}`}>{formaterAriary(synthese.enRetardTtc)}</p>
                        <p className="text-xs text-secondaire">
                            {synthese.enRetardNombre > 0
                                ? t(synthese.enRetardNombre > 1 ? ":n factures dont l'échéance est dépassée" : ":n facture dont l'échéance est dépassée", { n: synthese.enRetardNombre })
                                : t('Aucune facture en retard')}
                        </p>
                    </section>
                </div>

                <div className="mt-6 flex flex-wrap gap-2">
                    {annees.length > 1 && <Filtre libelle={t('Année')} valeur={filtres.annee} options={annees.map((a) => [String(a), String(a)])} onChange={(v) => filtrer({ annee: v })} />}
                    <Filtre
                        libelle={t('Statut')}
                        valeur={filtres.etat}
                        options={Object.entries(ETATS_FACTURE).map(([v, [l]]) => [v, t(l)])}
                        onChange={(v) => filtrer({ etat: v })}
                    />
                </div>

                <div className="mt-4">
                    <TableauFactures factures={factures.data} />
                    <Pagination pagination={factures} />
                </div>
            </div>
        </LayoutPortail>
    );
}
