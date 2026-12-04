export const mustAcceptRules = (user) => user?.role === 'paechter' && !user.rules_accepted_at;
