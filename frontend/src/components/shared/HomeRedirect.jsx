import { Navigate } from "react-router-dom";
import { useAuth } from "@/hooks/useAuth.js";
import { homePathFor } from "@/utils/roles.js";

// Ziel von /dashboard: führt jede Rolle auf ihre eigene Startseite.
export default function HomeRedirect() {
    const { user } = useAuth();
    return <Navigate to={homePathFor(user?.role)} replace />;
}
