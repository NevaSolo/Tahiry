import { Head, router, useForm } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import FacturesAdmin from '../../../Components/admin/FacturesAdmin';
import Modale, { Champ, styleSaisie } from '../../../Components/admin/Modale';
import Pagination from '../../../Components/Pagination';
import LayoutPortail from '../../../Layouts/LayoutPortail';
import { formaterAriary } from '../../../lib/format';

function ModaleGeneration({ moisCourant, editeurFictif, onFermer }) {
    const { data, setData, post, processing, errors } = useForm({ mois: moisCourant });

    return (
        <Modale
            titre="Lancer la facturation"
            sousTitre="Émet les factures du mois pour tous les abonnements actifs, comme la tâche automatique du 1er. Sans doublon : une facture déjà émise n’est pas recréée."
            onFermer={onFermer}
            onValider={() => post('/admin/factures/generer', { preserveScroll: true, onSuccess: onFermer })}
            libelleValider="Émettre les factures"
            enCours={processing}
        >
            <Champ id="ge-mois" libelle="Mois" erreur={errors.mois}>
                <input id="ge-mois" type="month" className={styleSaisie} value={data.mois} max={moisCourant} onChange={(e) => setData('mois', e.target.value)} />
            </Champ>
            {editeurFictif && (
                <p className="rounded-carte border-l-4 border-accent bg-accent-clair px-4 py-3 text-xs font-medium text-accent-fonce">
                    Coordonnées de l’éditeur fictives (config/tahiry.php) : les factures portent le filigrane « démonstration ». Ne pas les envoyer à un client.
                </p>
            )}
        </Modale>
    );
}

function Total({ libelle, montant, alerte }) {
    return (
        <div className={`rounded-carte border p-4 ${alerte ? 'border-erreur/30 bg-erreur-clair/40' : 'border-bordure bg-white'}`}>
            <p className="text-xs text-secondaire">{libelle}</p>
            <p className={`montant mt-1 text-xl font-bold ${alerte ? 'text-erreur' : 'text-encre'}`}>{formaterAriary(montant)}</p>
        </div>
    );
}

const styleFiltre = 'h-10 rounded-champ border border-bordure bg-white px-3 text-sm';

/** Back-office : factures de toutes les organisations (F-62). */
export default function FacturesBackOffice({ factures, filtres, totaux, organisations, moyensPaiement, moisCourant, editeurFictif }) {
    const [generation, setGeneration] = useState(false);
    const fermer = useCallback(() => setGeneration(false), []);
    const [numero, setNumero] = useState(filtres.numero ?? '');
    const premier = useRef(true);

    const filtrer = (changements) => {
        const p = Object.fromEntries(Object.entries({ ...filtres, ...changements }).filter(([, v]) => v));
        router.get('/admin/factures', p, { preserveState: true, preserveScroll: true, replace: true });
    };

    useEffect(() => {
        if (premier.current) {
            premier.current = false;
            return;
        }
        const m = setTimeout(() => filtrer({ numero }), 350);
        return () => clearTimeout(m);
    }, [numero]); // eslint-disable-line react-hooks/exhaustive-deps

    const actif = Object.values(filtres).some(Boolean);

    return (
        <LayoutPortail espace="admin">
            <Head title="Factures" />
            <div className="mx-auto max-w-6xl">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold text-encre">Factures</h1>
                        <p className="mt-1 text-sm text-secondaire">Toutes les organisations · paiements et annulations</p>
                    </div>
                    <button type="button" onClick={() => setGeneration(true)} className="rounded-champ bg-primaire px-4 py-2.5 text-sm font-semibold text-white hover:bg-primaire-fonce">
                        Lancer la facturation du mois
                    </button>
                </div>

                <div className="mt-6 grid gap-3 sm:grid-cols-3">
                    <Total libelle="À encaisser (TTC)" montant={totaux.aEncaisserTtc} />
                    <Total libelle="Dont en retard" montant={totaux.enRetardTtc} alerte={totaux.enRetardTtc > 0} />
                    <Total libelle="Encaissé ce mois-ci" montant={totaux.encaisseMoisTtc} />
                </div>

                <div className="mt-6 flex flex-wrap items-center gap-2">
                    <input type="search" value={numero} onChange={(e) => setNumero(e.target.value)} placeholder="N° de facture" className={`${styleFiltre} w-44`} />
                    <select value={filtres.organisation ?? ''} onChange={(e) => filtrer({ organisation: e.target.value })} className={styleFiltre}>
                        <option value="">Toutes les organisations</option>
                        {organisations.map((o) => (
                            <option key={o.id} value={o.id}>{o.nom}</option>
                        ))}
                    </select>
                    <select value={filtres.etat ?? ''} onChange={(e) => filtrer({ etat: e.target.value })} className={styleFiltre}>
                        <option value="">Tous les statuts</option>
                        <option value="a_regler">À régler (en attente + en retard)</option>
                        <option value="en_retard">En retard</option>
                        <option value="en_attente">En attente (non échues)</option>
                        <option value="payee">Payées</option>
                        <option value="annulee">Annulées</option>
                    </select>
                    <input type="month" value={filtres.mois ?? ''} max={moisCourant} onChange={(e) => filtrer({ mois: e.target.value })} className={styleFiltre} aria-label="Mois d’émission" />
                    {actif && (
                        <button type="button" onClick={() => router.get('/admin/factures', {}, { replace: true })} className="px-2 text-sm font-semibold text-primaire">
                            Effacer les filtres
                        </button>
                    )}
                </div>

                <p className="mt-4 mb-3 text-sm text-secondaire">{factures.total} facture(s)</p>
                <FacturesAdmin factures={factures.data} moyens={moyensPaiement} />
                <Pagination pagination={factures} />
            </div>
            {generation && <ModaleGeneration moisCourant={moisCourant} editeurFictif={editeurFictif} onFermer={fermer} />}
        </LayoutPortail>
    );
}
