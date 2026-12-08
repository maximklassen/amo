import { createContext, useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { getNotifications, readAllNotifications, readNotification } from '@/api/api.js';
import { useAuth } from '@/hooks/useAuth.js';

export const NotificationsContext = createContext(null);

const EMPTY = { reminders: [], notifications: [] };
const ROLES = ['paechter', 'vorstand'];

// Erinnerungen haben keine id. Ändert sich der Text (z. B. "bald fällig" -> "überfällig"), gelten sie wieder als neu.
const reminderKey = (reminder) => `${reminder.title}|${reminder.body}`;

export function NotificationsProvider({ children }) {
    const { user } = useAuth();
    const navigate = useNavigate();
    const [data, setData] = useState(EMPTY);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    const [seen, setSeen] = useState([]);

    const storageKey = `seen-reminders-${user?.id}`;
    const allowed = ROLES.includes(user?.role);

    // Neu laden bei Login/Logout
    useEffect(() => {
        setData(EMPTY);
        setSeen(JSON.parse(localStorage.getItem(storageKey)) ?? []);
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

    // Erinnerungen werden nicht in der DB gespeichert, deshalb merkt sich der Browser die gelesenen.
    // Nur aktuelle behalten, damit die Liste nicht wächst.
    function markRemindersRead(isTarget) {
        const keys = data.reminders.filter((r) => isTarget(r) || seen.includes(reminderKey(r))).map(reminderKey);
        localStorage.setItem(storageKey, JSON.stringify(keys));
        setSeen(keys);
    }

    async function markAllRead() {
        markRemindersRead(() => true);
        await readAllNotifications();
        setRead(() => true);
    }

    // Nicht auf den Server warten: schlägt das Markieren fehl, bleibt der Eintrag nur ungelesen.
    function openItem(item) {
        if (!item.id) markRemindersRead((r) => reminderKey(r) === reminderKey(item));
        else if (!item.read_at) markRead(item.id).catch(console.warn);

        if (item.link) navigate(item.link);
    }

    const reminders = data.reminders.map((r) => ({ ...r, read: seen.includes(reminderKey(r)) }));

    const value = {
        ...data,
        reminders,
        loading,
        error,
        count: reminders.filter((r) => !r.read).length + data.notifications.filter((n) => !n.read_at).length,
        openItem,
        markAllRead,
    };

    return <NotificationsContext.Provider value={value}>{children}</NotificationsContext.Provider>;
}
