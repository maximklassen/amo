import { useContext } from "react";
import { AuthContext } from '@/context/AuthContext.jsx';

/** Zugriff auf den AuthContext: { user, login, logout, register, setCurrentUser }. user ist null für Gäste. */
export function useAuth() {
    return useContext(AuthContext);
}