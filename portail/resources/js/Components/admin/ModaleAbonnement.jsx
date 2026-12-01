import { useForm } from '@inertiajs/react';
import { useMemo } from 'react';
import { formaterAriary, formaterDate } from '../../lib/format';
import Modale, { Champ, styleSaisie } from './Modale';

/** Fin = début + N mois − 1 jour (même calcul que le serveur). */
function finPeriode(debut, mois) {
    if (!debut) return null;
    const [a, m, j] = debut.split('-').map(Number);
    const cible = new Date(a, m - 1 + mois, 1);
    const dernierJour = new Date(cible.getFullYear(), cible.getMonth() + 1, 0).getDate();
    cible.setDate(Math.min(j, dernierJour));
    cible.setDate(cible.getDate() - 1);
    return cible.toLocaleDateString('sv-SE');
}

/**
 * Attribuer, renouveler ou changer l'abonnement d'une organisation (F-61).
 * `courant` : abonnement en cours (pour proposer le remplacement en cas de changement d'offre).
 */
export default function ModaleAbonnement({ organisation, offres, durees, prochainDebut, courant, offreInitiale, aTraiter = null, onFermer }) {
    // aTraiter : préremplissage pour répondre à une demande du client (la demande sera close à l'enregistrement)
    const { data, setData, post, processing, errors } = useForm({
        offre_id: aTraiter?.offre_id ?? offreInitiale ?? offres[0]?.id ?? '',
        debut_le: aTraiter?.debut_le ?? prochainDebut,
        duree_mois: 12,
        max_utilisateurs: aTraiter?.max_utilisateurs ?? '',
        jours_grace: 7,
        remplacer: aTraiter?.remplacer ?? false,
        facturer: true,
        demande_id: aTraiter?.demande_id ?? null,
    });

    const offre = offres.find((o) => o.id === Number(data.offre_id));
    const fin = finPeriode(data.debut_le, Number(data.duree_mois));
    const chevauche = courant && data.debut_le && data.debut_le <= courant.finLe;
    const commence = data.debut_le && data.debut_le <= new Date().toLocaleDateString('sv-SE');
    const total = useMemo(() => (offre ? offre.prixMensuel * Number(data.duree_mois) : 0), [offre, data.duree_mois]);

    return (
        <Modale
            titre={courant ? 'Renouveler ou changer l’abonnement' : 'Attribuer un abonnement'}
            sousTitre={organisation.nom}
            onFermer={onFermer}
            onValider={() =>
                post(`/admin/organisations/${organisation.id}/abonnements`, {
                    preserveScroll: true,
                    onSuccess: onFermer,
                    transform: (d) => ({ ...d, max_utilisateurs: d.max_utilisateurs || null, remplacer: Boolean(chevauche && d.remplacer), facturer: Boolean(commence && d.facturer) }),
                })
            }
            libelleValider="Enregistrer l’abonnement"
            enCours={processing}
        >
            {aTraiter && (
                <p className="rounded-carte border-l-4 border-accent bg-accent-clair px-4 py-3 text-sm text-accent-fonce">
                    <strong>Demande du client : </strong>
                    {aTraiter.rappel}
                    <span className="mt-1 block text-xs">À l’enregistrement, la demande est close et le demandeur prévenu par e-mail.</span>
                </p>
            )}
            {errors.demande_id && <p className="text-xs font-medium text-erreur">{errors.demande_id}</p>}

            <Champ id="ab-offre" libelle="Offre" erreur={errors.offre_id}>
                <select id="ab-offre" className={styleSaisie} value={data.offre_id} onChange={(e) => setData('offre_id', e.target.value)}>
                    {offres.map((o) => (
                        <option key={o.id} value={o.id}>
                            {o.nom} · {formaterAriary(o.prixMensuel)} HT / mois{o.cycle === 'annuel' ? ' (facturé à l’année)' : ''}
                        </option>
                    ))}
                </select>
            </Champ>
            {offre && (
                <p className="-mt-2 text-xs text-secondaire">
                    {offre.outils.join(', ')} · {offre.maxUtilisateurs ? `${offre.maxUtilisateurs} utilisateurs` : 'utilisateurs illimités'}
                </p>
            )}

            <div className="grid gap-3 sm:grid-cols-2">
                <Champ id="ab-debut" libelle="Début" erreur={errors.debut_le}>
                    <input id="ab-debut" type="date" className={styleSaisie} value={data.debut_le} onChange={(e) => setData('debut_le', e.target.value)} />
                </Champ>
                <Champ id="ab-duree" libelle="Durée" erreur={errors.duree_mois}>
                    <select id="ab-duree" className={styleSaisie} value={data.duree_mois} onChange={(e) => setData('duree_mois', Number(e.target.value))}>
                        {durees.map((d) => (
                            <option key={d} value={d}>{d} mois</option>
                        ))}
                    </select>
                </Champ>
            </div>

            <div className="rounded-carte bg-fond px-4 py-3 text-sm">
                Du <strong>{formaterDate(data.debut_le)}</strong> au <strong>{fin ? formaterDate(fin) : '…'}</strong>
                {offre && <span className="text-secondaire"> · {formaterAriary(total)} HT sur la période</span>}
            </div>

            {chevauche && (
                <label className="flex items-start gap-3 rounded-carte border border-accent/40 bg-accent-clair/50 px-4 py-3 text-sm">
                    <input type="checkbox" className="mt-0.5" checked={data.remplacer} onChange={(e) => setData('remplacer', e.target.checked)} />
                    <span>
                        <strong className="text-encre">Remplacer l’abonnement en cours</strong> ({courant.offre}, jusqu’au {formaterDate(courant.finLe)}) : il s’arrêtera la veille
                        du nouveau début. Sinon, choisissez un début après le {formaterDate(courant.finLe)}.
                    </span>
                </label>
            )}

            <div className="grid gap-3 sm:grid-cols-2">
                <Champ id="ab-max" libelle="Utilisateurs maximum" erreur={errors.max_utilisateurs} aide="Vide : limite de l’offre.">
                    <input id="ab-max" type="number" min="1" className={styleSaisie} value={data.max_utilisateurs} placeholder={offre?.maxUtilisateurs ?? 'illimité'} onChange={(e) => setData('max_utilisateurs', e.target.value)} />
                </Champ>
                <Champ id="ab-grace" libelle="Délai de grâce (jours)" erreur={errors.jours_grace} aide="Accès maintenu après la fin.">
                    <input id="ab-grace" type="number" min="0" max="60" className={styleSaisie} value={data.jours_grace} onChange={(e) => setData('jours_grace', e.target.value)} />
                </Champ>
            </div>

            {commence && (
                <label className="flex items-center gap-3 text-sm text-texte">
                    <input type="checkbox" checked={data.facturer} onChange={(e) => setData('facturer', e.target.checked)} />
                    Émettre tout de suite la première facture{offre?.cycle === 'annuel' ? ' (annuelle)' : ' (mois de début, au prorata)'} : sinon, le 1er du mois prochain
                </label>
            )}
        </Modale>
    );
}
