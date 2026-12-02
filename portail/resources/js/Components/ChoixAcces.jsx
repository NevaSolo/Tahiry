import { libelleRoleOutil } from '../lib/roles';
import { useTraduction } from '../lib/traduction';
import IconeOutil from './IconeOutil';

/** Rôle proposé par défaut quand on coche un outil : « agent » s'il existe, sinon le rôle le plus restreint. */
const roleParDefaut = (outil) => (outil.roles.includes('agent') ? 'agent' : outil.roles[outil.roles.length - 1]);

/** Premier message d'erreur concernant les accès (clé « acces » ou « acces.<code> »). */
export function erreurAcces(erreurs) {
    const cle = Object.keys(erreurs).find((k) => k === 'acces' || k.startsWith('acces.'));
    return cle ? erreurs[cle] : null;
}

/**
 * Accès aux outils souscrits : une case à cocher et un rôle par outil.
 * valeur = { "recouvrement": "agent", … }
 */
export default function ChoixAcces({ outilsSouscrits, valeur, onChange, erreur, prefixeId = 'acces' }) {
    const t = useTraduction();
    const basculer = (outil, coche) => {
        const acces = { ...valeur };
        if (coche) acces[outil.code] = roleParDefaut(outil);
        else delete acces[outil.code];
        onChange(acces);
    };

    return (
        <fieldset>
            <legend className="text-sm font-bold text-encre">{t('Accès aux outils')}</legend>
            <p className="mt-1 text-xs text-secondaire">{t('Seuls les outils inclus dans votre abonnement sont proposés.')}</p>

            {outilsSouscrits.length === 0 ? (
                <p className="mt-3 rounded-carte bg-fond p-3 text-sm text-secondaire">{t('Aucun outil souscrit pour le moment.')}</p>
            ) : (
                <ul className="mt-3 divide-y divide-bordure rounded-carte border border-bordure">
                    {outilsSouscrits.map((outil) => {
                        const coche = outil.code in valeur;
                        const id = `${prefixeId}-${outil.code}`;
                        return (
                            <li key={outil.code} className="flex items-center gap-3 p-3">
                                <input id={id} type="checkbox" checked={coche} onChange={(e) => basculer(outil, e.target.checked)} className="h-4 w-4 accent-primaire" />
                                <label htmlFor={id} className="flex min-w-0 flex-1 cursor-pointer items-center gap-2.5">
                                    <IconeOutil code={outil.sigle} couleur={outil.couleur} taille={28} attenue={!coche} />
                                    <span className={`truncate text-sm font-medium ${coche ? 'text-encre' : 'text-secondaire'}`}>{outil.nom}</span>
                                </label>
                                <select
                                    aria-label={t('Rôle dans :outil', { outil: outil.nom })}
                                    disabled={!coche}
                                    value={valeur[outil.code] ?? ''}
                                    onChange={(e) => onChange({ ...valeur, [outil.code]: e.target.value })}
                                    className="rounded-champ border border-bordure bg-white px-2 py-1.5 text-sm text-encre disabled:bg-fond disabled:text-secondaire"
                                >
                                    {!coche && <option value="">—</option>}
                                    {outil.roles.map((r) => (
                                        <option key={r} value={r}>{libelleRoleOutil(r, t)}</option>
                                    ))}
                                </select>
                            </li>
                        );
                    })}
                </ul>
            )}
            {erreur && <p className="mt-2 text-xs font-medium text-erreur">{erreur}</p>}
        </fieldset>
    );
}
