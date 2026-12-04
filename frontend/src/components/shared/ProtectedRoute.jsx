import { Navigate, Outlet, useLocation } from "react-router-dom";
import { useAuth } from "@/hooks/useAuth.js";
import { mustAcceptRules } from "@/pages/regeln/rules.js";
import { homePathFor } from "@/utils/roles.js";

export default function ProtectedRoute({ roles }) {
    const { user, loading } = useAuth();
    const location = useLocation();

    if (loading) return <p>Laden…</p>; //TODO: Подумать как можно по другому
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
