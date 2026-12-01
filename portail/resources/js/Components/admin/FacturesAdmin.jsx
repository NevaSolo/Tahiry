import { Link, useForm } from '@inertiajs/react';
import { useCallback, useState } from 'react';
import { formaterAriary, formaterDate } from '../../lib/format';
import Badge from '../Badge';
import { ETATS_FACTURE, MOYENS_PAIEMENT } from '../TableauFactures';
import Modale, { Champ, styleSaisie } from './Modale';

const aujourdhui = () => new Date().toLocaleDateString('sv-SE'); // AAAA-MM-JJ, heure locale

function ModalePaiement({ facture, moyens, onFermer }) {
    const { data, setData, post, processing, errors } = useForm({ moyen: 'virement', reference: '', payee_le: aujourdhui() });

    return (
        <Modale
            titre={`Paiement de ${facture.numero}`}
            sousTitre={`${facture.organisation ?? ''} · ${formaterAriary(facture.montantTtc)} TTC`}
            onFermer={onFermer}
            onValider={() => post(`/admin/factures/${facture.numero}/paiement`, { preserveScroll: true, onSuccess: onFermer })}
            libelleValider="Enregistrer le paiement"
            enCours={processing}
        >
            <Champ id="pa-moyen" libelle="Moyen de paiement" erreur={errors.moyen}>
                <select id="pa-moyen" className={styleSaisie} value={data.moyen} onChange={(e) => setData('moyen', e.target.value)}>
                    {moyens.map((m) => (
                        <option key={m} value={m}>{MOYENS_PAIEMENT[m] ?? m}</option>
                    ))}
                </select>
            </Champ>
            <Champ id="pa-ref" libelle="Référence (facultatif)" erreur={errors.reference} aide="N° de transaction MVola / Orange Money, référence du virement, n° de chèque…">
                <input id="pa-ref" className={styleSaisie} value={data.reference} onChange={(e) => setData('reference', e.target.value)} maxLength={100} />
            </Champ>
            <Champ id="pa-date" libelle="Date du paiement" erreur={errors.payee_le}>
                <input id="pa-date" type="date" className={styleSaisie} value={data.payee_le} max={aujourdhui()} onChange={(e) => setData('payee_le', e.target.value)} />
            </Champ>
        </Modale>
    );
}

function ModaleAnnulation({ facture, onFermer }) {
    const { data, setData, post, processing, errors } = useForm({ motif: '' });

    return (
        <Modale
            titre={`Annuler ${facture.numero} ?`}
            sousTitre="Le numéro reste attribué (pas de trou dans la numérotation) et la facture porte la mention « annulée »."
            onFermer={onFermer}
            onValider={() => post(`/admin/factures/${facture.numero}/annulation`, { preserveScroll: true, onSuccess: onFermer })}
            libelleValider="Annuler la facture"
            enCours={processing}
            danger
        >
            <Champ id="an-motif" libelle="Motif" erreur={errors.motif}>
                <textarea id="an-motif" rows={3} className={`${styleSaisie} h-auto py-2`} value={data.motif} onChange={(e) => setData('motif', e.target.value)} maxLength={255} placeholder="Ex. erreur d’offre, changement d’offre au 15/12…" />
            </Champ>
        </Modale>
    );
}

function Etat({ f }) {
    const [libelle, type] = ETATS_FACTURE[f.etat] ?? [f.etat, 'neutre'];
    let detail = null;
    if (f.etat === 'payee') detail = `le ${formaterDate(f.payeeLe)} · ${MOYENS_PAIEMENT[f.moyenPaiement] ?? f.moyenPaiement ?? ''}${f.referencePaiement ? ` · ${f.referencePaiement}` : ''}`;
    else if (f.etat === 'annulee') detail = f.motifAnnulation;
    else detail = `échéance ${formaterDate(f.echeanceLe)}`;

    return (
        <span className="flex flex-col items-start gap-0.5">
            <Badge type={type}>{libelle}</Badge>
            {detail && <span className={`max-w-44 truncate text-xs ${f.etat === 'en_retard' ? 'font-semibold text-erreur' : 'text-secondaire'}`} title={detail}>{detail}</span>}
        </span>
    );
}

/** Factures avec actions (paiement, annulation, PDF). */
export default function FacturesAdmin({ factures, moyens, avecOrganisation = true }) {
    const [action, setAction] = useState(null); // { type: 'paiement' | 'annulation', facture }
    const fermer = useCallback(() => setAction(null), []);

    if (factures.length === 0) {
        return <p className="rounded-carte border border-dashed border-bordure p-6 text-center text-sm text-secondaire">Aucune facture.</p>;
    }

    return (
        <>
            <div className="overflow-x-auto rounded-carte border border-bordure">
                <table className="w-full min-w-[720px] text-left text-sm">
                    <thead className="bg-fond text-xs font-semibold text-secondaire">
                        <tr>
                            <th className="px-4 py-3">N° facture</th>
                            {avecOrganisation && <th className="px-4 py-3">Organisation</th>}
                            <th className="px-4 py-3">Émise le</th>
                            <th className="px-4 py-3 text-right">Montant TTC</th>
                            <th className="px-4 py-3">Statut</th>
                            <th className="px-4 py-3 text-right"><span className="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-bordure bg-white">
                        {factures.map((f) => (
                            <tr key={f.id} className="align-top">
                                <td className="px-4 py-3">
                                    <span className={`block font-semibold ${f.etat === 'annulee' ? 'text-secondaire line-through' : 'text-encre'}`}>{f.numero}</span>
                                    <span className="block max-w-48 truncate text-xs text-secondaire" title={f.libelle}>{f.libelle}</span>
                                </td>
                                {avecOrganisation && (
                                    <td className="px-4 py-3">
                                        <Link href={`/admin/organisations/${f.organisationId}`} className="font-medium text-encre hover:text-primaire">{f.organisation}</Link>
                                    </td>
                                )}
                                <td className="whitespace-nowrap px-4 py-3">{formaterDate(f.emiseLe)}</td>
                                <td className="montant whitespace-nowrap px-4 py-3 text-right font-medium text-encre">{formaterAriary(f.montantTtc)}</td>
                                <td className="px-4 py-3"><Etat f={f} /></td>
                                <td className="whitespace-nowrap px-4 py-3 text-right">
                                    <span className="inline-flex gap-1.5">
                                        {(f.etat === 'en_attente' || f.etat === 'en_retard') && (
                                            <>
                                                <button type="button" onClick={() => setAction({ type: 'paiement', facture: f })} className="rounded-champ bg-primaire px-2.5 py-1 text-xs font-semibold text-white hover:bg-primaire-fonce">
                                                    Payée…
                                                </button>
                                                <button type="button" onClick={() => setAction({ type: 'annulation', facture: f })} className="rounded-champ border border-bordure px-2.5 py-1 text-xs font-semibold text-erreur hover:bg-erreur-clair">
                                                    Annuler…
                                                </button>
                                            </>
                                        )}
                                        <a href={`/factures/${f.numero}/pdf`} target="_blank" rel="noopener" className="rounded-champ border border-bordure px-2.5 py-1 text-xs font-semibold text-primaire hover:bg-primaire-clair">
                                            PDF
                                        </a>
                                    </span>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {action?.type === 'paiement' && <ModalePaiement facture={action.facture} moyens={moyens} onFermer={fermer} />}
            {action?.type === 'annulation' && <ModaleAnnulation facture={action.facture} onFermer={fermer} />}
        </>
    );
}
