import { Head } from '@inertiajs/react';
import IconeOutil from '../../Components/IconeOutil';

/** Affichée quand la connexion est impossible (compte inconnu, désactivé…) ou après une déconnexion forcée. */
export default function ConnexionRefusee({ message }) {
    return (
        <>
            <Head title="Connexion impossible" />
            <main className="flex min-h-screen items-center justify-center p-4">
                <div className="w-full max-w-md rounded-modale border border-bordure bg-white p-8 text-center shadow-sm">
                    <div className="flex justify-center">
                        <IconeOutil code="T" couleur="#0f766e" taille={44} />
                    </div>
                    <h1 className="mt-5 text-xl font-bold text-encre">Accès au portail</h1>

                    <p className="mt-4 rounded-carte bg-accent-clair px-4 py-3 text-sm font-medium text-accent-fonce">
                        {message}
                    </p>

                    {/* Lien classique (pas Inertia) : la connexion passe par Keycloak, sur un autre domaine */}
                    <a
                        href="/connexion"
                        className="mt-6 inline-block w-full rounded-champ bg-primaire px-4 py-2.5 text-sm font-semibold text-white hover:bg-primaire-fonce"
                    >
                        Se connecter
                    </a>
                    <p className="mt-4 text-xs text-secondaire">
                        Besoin d'aide ? Contactez l'administrateur de votre organisation ou le support Tahiry.
                    </p>
                </div>
            </main>
        </>
    );
}
