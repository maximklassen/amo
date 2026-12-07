// Pächter müssen die Gartenordnung einmal bestätigen (users.rules_accepted_at), bevor sie geschützte Seiten sehen.
// Bewerber und Vorstand sind davon ausgenommen. Wird von ProtectedRoute und RegelnPage genutzt.
export const mustAcceptRules = (user) => user?.role === 'paechter' && !user.rules_accepted_at;
