import { useContext } from 'react';
import { NotificationsContext } from '@/context/NotificationsContext.jsx';

export function useNotifications() {
    return useContext(NotificationsContext);
}
