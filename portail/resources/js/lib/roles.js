/** Libellés affichés pour les rôles portail et les rôles d'outils. */
export const LIBELLES_ROLES_PORTAIL = {
    super_admin: 'Super-admin',
    admin_organisation: 'Administrateur',
    facturation: 'Facturation',
    utilisateur: 'Utilisateur',
};

export const DESCRIPTIONS_ROLES_PORTAIL = {
    admin_organisation: 'Gère les utilisateurs, les accès et voit l’abonnement.',
    facturation: 'Voit l’abonnement et les factures, sans gérer les utilisateurs.',
    utilisateur: 'Accède seulement aux outils qui lui sont attribués.',
};

export const LIBELLES_ROLES_OUTILS = {
    administrateur: 'Administrateur',
    superviseur: 'Superviseur',
    agent: 'Agent',
    lecture: 'Lecture seule',
    analyste: 'Analyste',
    comite: 'Comité',
    comptable: 'Comptable',
    conformite: 'Conformité',
    gestionnaire_paie: 'Gestionnaire de paie',
};

export const LIBELLES_STATUTS = {
    actif: 'Actif',
    invite: 'Invité',
    desactive: 'Désactivé',
};

/** Libellé d'un rôle d'outil, traduit si une fonction t() est fournie (F-80). */
export const libelleRoleOutil = (role, t = (texte) => texte) => (LIBELLES_ROLES_OUTILS[role] ? t(LIBELLES_ROLES_OUTILS[role]) : role);
