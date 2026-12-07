import { Navigate, Outlet, useLocation } from "react-router-dom";
import { useAuth } from "@/hooks/useAuth.js";
import { mustAcceptRules } from "@/pages/regeln/rules.js";
import { homePathFor } from "@/utils/roles.js";

/**
 * Schützt verschachtelte Routen (<Outlet />):
 * 1. nicht angemeldet            → /login (die Zielseite steht in state.from)
 * 2. Gartenordnung nicht bestätigt → /regeln
 * 3. Rolle nicht in `roles`       → Startseite der eigenen Rolle
 * Der AuthProvider rendert erst, wenn GET /auth/me fertig ist; ein eigener Ladezustand ist daher nicht nötig.
 *
 * @param {{ roles?: string[] }} props erlaubte Rollen; ohne Angabe genügt die Anmeldung
 */
export default function ProtectedRoute({ roles }) {
    const { user } = useAuth();
    const location = useLocation();

    if (!user) {
        return <Navigate to="/login" replace state={{ from: location }} />;
    }

    if (mustAcceptRules(user)) {
        return <Navigate to="/regeln" replace state={{ from: location }} />;
    }

    if (roles && !roles.includes(user.role)) {
        return <Navigate to={homePathFor(user.role)} replace state={{ forbidden: true }} />;
    }

    return <Outlet />;
}
