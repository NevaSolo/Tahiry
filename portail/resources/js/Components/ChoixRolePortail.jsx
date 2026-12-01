import { DESCRIPTIONS_ROLES_PORTAIL, LIBELLES_ROLES_PORTAIL } from '../lib/roles';

/** Choix du rôle dans le portail (Administrateur, Facturation, Utilisateur), avec explication. */
export default function ChoixRolePortail({ roles, valeur, onChange, erreur }) {
    return (
        <fieldset>
            <legend className="text-sm font-bold text-encre">Rôle dans le portail</legend>
            <div className="mt-3 space-y-2">
                {roles.map((role) => (
                    <label
                        key={role}
                        className={`flex cursor-pointer gap-3 rounded-carte border p-3 ${
                            valeur === role ? 'border-primaire bg-primaire-clair/40' : 'border-bordure hover:bg-fond'
                        }`}
                    >
                        <input type="radio" name="role_portail" value={role} checked={valeur === role} onChange={() => onChange(role)} className="mt-0.5 accent-primaire" />
                        <span>
                            <span className="block text-sm font-semibold text-encre">{LIBELLES_ROLES_PORTAIL[role]}</span>
                            <span className="block text-xs text-secondaire">{DESCRIPTIONS_ROLES_PORTAIL[role]}</span>
                        </span>
                    </label>
                ))}
            </div>
            {erreur && <p className="mt-2 text-xs font-medium text-erreur">{erreur}</p>}
        </fieldset>
    );
}
