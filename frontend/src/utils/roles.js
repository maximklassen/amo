// Rollen und ihre Startseiten. Bewerber dürfen nur Profil, Warteliste und
// Benachrichtigungen (plus öffentliche Seiten) nutzen.
export const MEMBER_ROLES = ['paechter', 'vorstand'];
export const ALL_ROLES = ['bewerber', 'paechter', 'vorstand'];

export function homePathFor(role) {
    return role === 'bewerber' ? '/warteliste' : '/mein-garten';
}
