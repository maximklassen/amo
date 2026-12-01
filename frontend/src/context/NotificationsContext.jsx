import { createContext, useEffect, useState } from 'react';
import { getNotifications, readAllNotifications, readNotification } from '../api/api';
import { useAuth } from '@/hooks/useAuth.js';

export const NotificationsContext = createContext(null);

const EMPTY = { reminders: [], notifications: [] };
const ROLES = ['paechter', 'vorstand'];

export function NotificationsProvider({ children }) {
    const { user } = useAuth();
    const [data, setData] = useState(EMPTY);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');

    const allowed = ROLES.includes(user?.role);

    // Neu laden bei Login/Logout
    useEffect(() => {
        setData(EMPTY);
        if (!allowed) return;

        setLoading(true);
        setError('');
        getNotifications()
            .then(setData)
            .catch((err) => setError(err.message))
            .finally(() => setLoading(false));
    }, [user?.id, allowed]);

    function setRead(isTarget) {
        const now = new Date().toISOString();
        setData((current) => ({
            ...current,
            notifications: current.notifications.map((n) => (isTarget(n) && !n.read_at ? { ...n, read_at: now } : n)),
        }));
    }

    async function markRead(id) {
        await readNotification(id);
        setRead((n) => n.id === id);
    }

    async function markAllRead() {
        await readAllNotifications();
        setRead(() => true);
    }

    const unread = data.notifications.filter((n) => !n.read_at).length;

    const value = {
        ...data,
        loading,
        error,
        count: unread + data.reminders.length,
        markRead,
        markAllRead,
    };

    return <NotificationsContext.Provider value={value}>{children}</NotificationsContext.Provider>;
}
