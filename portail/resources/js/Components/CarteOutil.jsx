import { jusqua, periode } from '../lib/format';
import { libelleRoleOutil } from '../lib/roles';
import Badge from './Badge';
import Icone from './Icone';
import IconeOutil from './IconeOutil';

/**
 * Carte d'un outil dans le lanceur.
 * - ouvrable : lien vers l'outil (passage par le portail pour le journal d'audit) ;
 * - actif mais pas encore disponible : badge « Bientôt disponible » ;
 * - sans accès ou non souscrit : carte grisée, le clic ouvre la fiche de l'outil.
 */
/** État technique d'un outil ouvrable (F-14) : en ligne, indisponible, ou simplement actif sans contrôle de santé. */
function EtatTechnique({ sante }) {
    if (sante === 'hors_ligne') {
        return (
            <span className="inline-flex items-center gap-1.5 text-[11px] font-semibold text-erreur" title="L’outil ne répond pas au contrôle de santé : il est peut-être momentanément inaccessible.">
                <span className="h-2 w-2 rounded-full bg-erreur" /> Indisponible
            </span>
        );
    }
    if (sante === 'en_ligne') {
        return (
            <span className="inline-flex items-center gap-1.5 text-[11px] font-semibold text-succes">
                <span className="relative flex h-2 w-2"><span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-succes opacity-40" /><span className="relative h-2 w-2 rounded-full bg-succes" /></span>
                En ligne
            </span>
        );
    }
    return <Badge type="succes">Actif</Badge>;
}

export default function CarteOutil({ outil, onOuvrirFiche }) {
    const grisee = outil.etat !== 'actif';

    const contenu = (
        <>
            <div className="flex items-start justify-between">
                <IconeOutil code={outil.sigle} couleur={outil.couleur} taille={40} attenue={grisee} />
                {grisee && <Icone nom="cadenas" className="h-4 w-4 text-secondaire" />}
            </div>
            <h3 className={`mt-3 font-bold ${grisee ? 'text-secondaire' : 'text-encre'}`}>{outil.nom}</h3>
            <p className="mt-1 line-clamp-2 min-h-[2.5rem] text-xs text-secondaire">{outil.description}</p>

            <div className="mt-3 flex items-center justify-between gap-2">
                {outil.etat === 'actif' && outil.ouvrable && <EtatTechnique sante={outil.sante} />}
                {outil.etat === 'actif' && !outil.ouvrable && outil.maintenance?.enCours && (
                    <Badge type="avertissement">Maintenance {jusqua(outil.maintenance.finLe)}</Badge>
                )}
                {outil.etat === 'actif' && !outil.ouvrable && !outil.maintenance?.enCours && (
                    <Badge type={outil.statutCatalogue === 'maintenance' ? 'avertissement' : 'info'}>
                        {outil.statutCatalogue === 'maintenance' ? 'En maintenance' : 'Bientôt disponible'}
                    </Badge>
                )}
                {outil.etat === 'sans_acces' && <Badge>Accès non attribué</Badge>}
                {outil.etat === 'non_souscrit' && <Badge>Non souscrit</Badge>}

                {outil.ouvrable && (
                    <span className="flex items-center gap-1 text-xs font-bold text-primaire">
                        Ouvrir <Icone nom="fleche" className="h-3.5 w-3.5" />
                    </span>
                )}
                {outil.etat === 'non_souscrit' && <span className="text-xs font-bold text-accent">Découvrir</span>}
                {outil.etat === 'sans_acces' && <span className="text-xs font-bold text-secondaire">Détails</span>}
            </div>

            {outil.etat === 'actif' && outil.maintenance && !outil.maintenance.enCours && (
                <p className="mt-2 text-[11px] font-medium text-info">Maintenance prévue {periode(outil.maintenance.debutLe, outil.maintenance.finLe)}</p>
            )}

            {outil.role && (
                <p className="mt-2 text-[11px] text-secondaire">Votre rôle : {libelleRoleOutil(outil.role)}</p>
            )}
        </>
    );

    const classes = `block h-full rounded-carte border border-bordure p-4 text-left transition ${
        grisee ? 'bg-fond' : 'bg-white'
    }`;

    if (outil.ouvrable) {
        // Lien classique (pas Inertia) : l'outil est une autre application
        return (
            <a href={outil.urlOuverture} className={`${classes} hover:border-primaire hover:shadow-md focus:outline-none focus-visible:ring-2 focus-visible:ring-primaire`}>
                {contenu}
            </a>
        );
    }

    if (outil.etat !== 'actif') {
        return (
            <button
                type="button"
                onClick={() => onOuvrirFiche(outil)}
                className={`${classes} w-full hover:border-accent focus:outline-none focus-visible:ring-2 focus-visible:ring-accent`}
            >
                {contenu}
            </button>
        );
    }

    return <div className={`${classes} cursor-default`}>{contenu}</div>;
}
