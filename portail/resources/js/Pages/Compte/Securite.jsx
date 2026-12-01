import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import Badge from '../../Components/Badge';
import LayoutPortail from '../../Layouts/LayoutPortail';
import { formaterDate } from '../../lib/format';

function Carte({ titre, children }) {
    return (
        <section className="rounded-carte border border-bordure bg-white p-5">
            <h2 className="text-base font-bold text-encre">{titre}</h2>
            <div className="mt-2">{children}</div>
        </section>
    );
}

/** Bouton qui demande une confirmation avant d'agir. */
function BoutonConfirme({ libelle, confirmation, onConfirmer, danger = false }) {
    const [demande, setDemande] = useState(false);
    const style = danger ? 'border-erreur text-erreur hover:bg-erreur-clair' : 'border-bordure text-encre hover:bg-fond';

    return demande ? (
        <span className="flex flex-wrap items-center gap-2">
            <span className="text-xs font-semibold text-texte">{confirmation}</span>
            <button type="button" onClick={onConfirmer} className={`rounded-champ px-3 py-1.5 text-sm font-semibold text-white ${danger ? 'bg-erreur' : 'bg-primaire'}`}>
                Confirmer
            </button>
            <button type="button" onClick={() => setDemande(false)} className="px-2 text-sm font-semibold text-secondaire">
                Annuler
            </button>
        </span>
    ) : (
        <button type="button" onClick={() => setDemande(true)} className={`rounded-champ border px-3.5 py-2 text-sm font-semibold ${style}`}>
            {libelle}
        </button>
    );
}

/** Sécurité du compte : double authentification et mot de passe (F-03). */
export default function Securite({ deuxFacteurs }) {
    const { utilisateur } = usePage().props.auth;
    const d = deuxFacteurs;

    return (
        <LayoutPortail>
            <Head title="Sécurité du compte" />

            <div className="mx-auto max-w-3xl space-y-4">
                <div>
                    <h1 className="text-2xl font-bold text-encre">Sécurité du compte</h1>
                    <p className="mt-1 text-sm text-secondaire">{utilisateur.email}</p>
                </div>

                <Carte titre="Double authentification">
                    {!d ? (
                        <p className="text-sm text-erreur">Le service de connexion ne répond pas pour le moment. Réessayez dans quelques instants.</p>
                    ) : (
                        <>
                            <div className="flex flex-wrap items-center gap-2">
                                <Badge type={d.active ? 'succes' : 'neutre'}>{d.active ? 'Activée' : 'Non activée'}</Badge>
                                {d.obligatoire && <Badge type="info">Obligatoire pour votre rôle</Badge>}
                            </div>
                            <p className="mt-3 text-sm text-texte">
                                En plus du mot de passe, un code à 6 chiffres affiché par une application de votre téléphone (Google Authenticator,
                                Microsoft Authenticator, FreeOTP…) est demandé à chaque connexion. Même si votre mot de passe est volé, personne ne peut
                                se connecter sans votre téléphone.
                            </p>

                            {d.appareils.length > 0 && (
                                <ul className="mt-4 divide-y divide-bordure rounded-carte border border-bordure text-sm">
                                    {d.appareils.map((a, i) => (
                                        <li key={i} className="flex justify-between gap-3 px-4 py-2.5">
                                            <span className="font-medium text-encre">{a.nom}</span>
                                            {a.ajouteLe && <span className="text-secondaire">ajouté le {formaterDate(a.ajouteLe)}</span>}
                                        </li>
                                    ))}
                                </ul>
                            )}

                            {!d.active && d.obligatoire && (
                                <p className="mt-4 rounded-champ bg-avertissement-clair px-3 py-2 text-sm text-avertissement">
                                    Votre double authentification a été réinitialisée : elle vous sera demandée à votre prochaine connexion. Vous pouvez la configurer dès maintenant.
                                </p>
                            )}

                            <div className="mt-4 flex flex-wrap gap-2">
                                {!d.active && (
                                    <a href="/compte/securite/activer" className="rounded-champ bg-primaire px-3.5 py-2 text-sm font-semibold text-white hover:bg-primaire-fonce">
                                        Activer la double authentification
                                    </a>
                                )}
                                {d.active && (
                                    <BoutonConfirme
                                        libelle="Remplacer mon appareil"
                                        confirmation="L’appareil actuel ne fonctionnera plus. Continuer ?"
                                        onConfirmer={() => router.post('/compte/securite/remplacer')}
                                    />
                                )}
                                {d.active && !d.obligatoire && (
                                    <BoutonConfirme
                                        danger
                                        libelle="Retirer la double authentification"
                                        confirmation="Votre compte sera moins protégé. Retirer ?"
                                        onConfirmer={() => router.delete('/compte/securite/double-authentification', { preserveScroll: true })}
                                    />
                                )}
                            </div>
                        </>
                    )}
                </Carte>

                <Carte titre="Mot de passe">
                    <p className="text-sm text-texte">Le mot de passe se change sur la page de connexion sécurisée Tahiry : le portail ne le voit jamais.</p>
                    <a href="/compte/securite/mot-de-passe" className="mt-4 inline-block rounded-champ border border-bordure px-3.5 py-2 text-sm font-semibold text-encre hover:bg-fond">
                        Changer mon mot de passe
                    </a>
                </Carte>
            </div>
        </LayoutPortail>
    );
}
