import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { getNotifications, readAllNotifications, readNotification } from '../../api/api.js';
import DashboardPageHeader from './components/DashboardPageHeader.jsx';

const dateFormat = new Intl.DateTimeFormat('de-DE');

export default function BenachrichtigungenPage() {
    const [reminders, setReminders] = useState([]);
    const [notifications, setNotifications] = useState([]);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const navigate = useNavigate();

    useEffect(() => {
        getNotifications()
            .then((data) => {
                setReminders(data.reminders);
                setNotifications(data.notifications);
            })
            .catch((err) => setError(err.message))
            .finally(() => setLoading(false));
    }, []);

    const hasUnread = notifications.some((n) => !n.read_at);

    function markRead(ids) {
        const now = new Date().toISOString();
        setNotifications((current) =>
            current.map((n) => (ids.includes(n.id) && !n.read_at ? { ...n, read_at: now } : n)),
        );
    }

    async function handleOpen(notification) {
        if (!notification.read_at) {
            await readNotification(notification.id);
            markRead([notification.id]);
        }
        if (notification.link) navigate(notification.link);
    }

    async function handleReadAll() {
        await readAllNotifications();
        markRead(notifications.map((n) => n.id));
    }

    return (
        <>
            <DashboardPageHeader title="Benachrichtigungen" subtitle="Erinnerungen und Neuigkeiten zu deinem Garten.">
                {hasUnread && (
                    <button className="btn btn--outline btn--sm" type="button" onClick={handleReadAll}>
                        Alle als gelesen markieren
                    </button>
                )}
            </DashboardPageHeader>

            {loading && <p>Lade Benachrichtigungen …</p>}
            {error && <p className="reading-form__error">{error}</p>}

            {reminders.length > 0 && (
                <section className="notifications">
                    <h3>Erinnerungen</h3>
                    {reminders.map((reminder, i) => (
                        <button
                            key={i}
                            type="button"
                            className={`reminder ${reminder.urgent ? 'reminder--urgent' : ''}`}
                            onClick={() => reminder.link && navigate(reminder.link)}
                        >
                            <strong>{reminder.title}</strong>
                            <span>{reminder.body}</span>
                        </button>
                    ))}
                </section>
            )}

            {!loading && !error && (
                <section className="notifications">
                    <h3>Verlauf</h3>
                    {notifications.length === 0 && <p>Keine Benachrichtigungen.</p>}
                    {notifications.map((n) => (
                        <button
                            key={n.id}
                            type="button"
                            className={`notification ${n.read_at ? '' : 'notification--unread'}`}
                            onClick={() => handleOpen(n)}
                        >
                            <span className="notification__text">
                                <strong>{n.title}</strong>
                                {n.body && <span>{n.body}</span>}
                            </span>
                            <time dateTime={n.created_at}>{dateFormat.format(new Date(n.created_at))}</time>
                        </button>
                    ))}
                </section>
            )}
        </>
    );
}
