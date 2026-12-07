import { useContext } from 'react';
import { NotificationsContext } from '@/context/NotificationsContext.jsx';

/** Zugriff auf den NotificationsContext (Benachrichtigungen und Erinnerungen des angemeldeten Benutzers). */
export function useNotifications() {
    return useContext(NotificationsContext);
}
