import { formaterAriary, formaterDate } from '../lib/format';
import { useTraduction } from '../lib/traduction';
import Badge from './Badge';
import Icone from './Icone';

export const ETATS_FACTURE = {
    en_attente: ['En attente', 'avertissement'],
    en_retard: ['En retard', 'erreur'],
    payee: ['Payée', 'succes'],
    annulee: ['Annulée', 'neutre'],
};

export const MOYENS_PAIEMENT = {
    virement: 'Virement',
    mvola: 'MVola',
    orange_money: 'Orange Money',
    especes: 'Espèces',
    cheque: 'Chèque',
};

/** Lien vers le PDF (ouvert dans un nouvel onglet ; lien classique, pas Inertia). */
function LienPdf({ facture }) {
    const t = useTraduction();
    return (
        <a
            href={`/factures/${facture.numero}/pdf`}
            target="_blank"
            rel="noopener"
            className="inline-flex items-center gap-1 rounded-champ border border-bordure px-2 py-1 text-xs font-semibold text-primaire hover:bg-primaire-clair"
            title={t('Ouvrir la facture :numero en PDF', { numero: facture.numero })}
        >
            <Icone nom="facture" className="h-3.5 w-3.5" />
            PDF
        </a>
    );
}

function Etat({ facture }) {
    const t = useTraduction();
    const [libelle, type] = ETATS_FACTURE[facture.etat] ?? [facture.etat, 'neutre'];
    return <Badge type={type}>{ETATS_FACTURE[facture.etat] ? t(libelle) : libelle}</Badge>;
}

function Detail({ facture }) {
    const t = useTraduction();
    if (facture.etat === 'payee') {
        return (
            <span className="text-xs text-secondaire">
                {t('le :date', { date: formaterDate(facture.payeeLe) })}
                {facture.moyenPaiement ? ` · ${MOYENS_PAIEMENT[facture.moyenPaiement] ? t(MOYENS_PAIEMENT[facture.moyenPaiement]) : facture.moyenPaiement}` : ''}
            </span>
        );
    }
    if (facture.etat === 'en_attente' || facture.etat === 'en_retard') {
        return <span className={`text-xs ${facture.etat === 'en_retard' ? 'font-semibold text-erreur' : 'text-secondaire'}`}>{t('échéance :date', { date: formaterDate(facture.echeanceLe) })}</span>;
    }
    return null;
}

/** Liste de factures : tableau sur grand écran, cartes sur mobile. */
export default function TableauFactures({ factures }) {
    const t = useTraduction();
    if (factures.length === 0) {
        return <p className="rounded-carte border border-dashed border-bordure p-6 text-center text-sm text-secondaire">{t('Aucune facture.')}</p>;
    }

    return (
        <>
            <div className="hidden overflow-hidden rounded-carte border border-bordure md:block">
                <table className="w-full text-left text-sm">
                    <thead className="bg-fond text-xs font-semibold text-secondaire">
                        <tr>
                            <th className="px-4 py-3">{t('N° facture')}</th>
                            <th className="px-4 py-3">{t('Émise le')}</th>
                            <th className="px-4 py-3">{t('Période')}</th>
                            <th className="px-4 py-3 text-right">{t('Montant TTC')}</th>
                            <th className="px-4 py-3">{t('Statut')}</th>
                            <th className="px-4 py-3"><span className="sr-only">{t('Document')}</span></th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-bordure bg-white">
                        {factures.map((f) => (
                            <tr key={f.id} className={f.etat === 'annulee' ? 'text-secondaire line-through decoration-1' : ''}>
                                <td className="px-4 py-3 font-semibold text-encre">{f.numero}</td>
                                <td className="px-4 py-3">{formaterDate(f.emiseLe)}</td>
                                <td className="px-4 py-3">
                                    {formaterDate(f.periodeDebut)} – {formaterDate(f.periodeFin)}
                                </td>
                                <td className="montant px-4 py-3 text-right font-medium text-encre">{formaterAriary(f.montantTtc)}</td>
                                <td className="px-4 py-3">
                                    <span className="flex flex-col items-start gap-0.5">
                                        <Etat facture={f} />
                                        <Detail facture={f} />
                                    </span>
                                </td>
                                <td className="px-4 py-3 text-right">
                                    <LienPdf facture={f} />
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <ul className="space-y-3 md:hidden">
                {factures.map((f) => (
                    <li key={f.id} className="rounded-carte border border-bordure bg-white p-4">
                        <div className="flex items-center justify-between gap-2">
                            <span className="font-semibold text-encre">{f.numero}</span>
                            <Etat facture={f} />
                        </div>
                        <p className="mt-1 text-xs text-secondaire">
                            {formaterDate(f.periodeDebut)} – {formaterDate(f.periodeFin)}
                        </p>
                        <div className="mt-2 flex items-center justify-between">
                            <span className="montant font-medium text-encre">{t(':prix TTC', { prix: formaterAriary(f.montantTtc) })}</span>
                            <Detail facture={f} />
                        </div>
                        <div className="mt-3">
                            <LienPdf facture={f} />
                        </div>
                    </li>
                ))}
            </ul>
        </>
    );
}
