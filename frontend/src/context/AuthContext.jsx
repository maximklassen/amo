import { createContext, useEffect, useState } from 'react';
import { me, login as apiLogin, logout as apiLogout, register as apiRegister } from '@/api/api.js';


/**
 * Angemeldeter Benutzer für die ganze App.
 * Beim Start fragt der Provider GET /api/auth/me ab (gültige Session?) und rendert erst danach die App,
 * damit geschützte Routen nicht kurz zur Login-Seite springen.
 */
export const AuthContext = createContext(null);

export function AuthProvider({ children }) {
    const [user, setUser] = useState(null);
    const [loading, setLoading] = useState(true);

    // Beim Start prüfen, ob die Session noch aktiv ist
    useEffect(() => {
        me()
            .then(setUser)
            .catch(() => setUser(null))
            .finally(() => setLoading(false));
    }, []);

    const login = async (email, password) => {
        const userData = await apiLogin({ email, password: password });
        setUser(userData);
        return userData;
    }

    const logout = async () => {
        await apiLogout();
        setUser(null);
    }

    const register = async (userData) => {
        const result = await apiRegister(userData);
        setUser(result);
        return result;
    }

    if (loading) return null;

    return (
        <AuthContext.Provider value={{ user, login, logout, register, setCurrentUser: setUser }}>
            { children }
        </AuthContext.Provider>
    );
}
