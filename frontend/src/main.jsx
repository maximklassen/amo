import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter } from 'react-router-dom';
import { AuthProvider } from '@/context/AuthContext.jsx';
import { NotificationsProvider } from '@/context/NotificationsContext.jsx';
import App from "./App.jsx";
import './styles/main.css';
import { ModalProvider } from './context/ModalContext.jsx';

// Einstiegspunkt: Router und globale Provider. Reihenfolge wichtig: Notifications braucht Auth (angemeldeter Benutzer).
createRoot(document.getElementById('root')).render(
    <StrictMode>
        <BrowserRouter>
            <AuthProvider>
                <NotificationsProvider>
                    <ModalProvider >
                        <App />
                    </ModalProvider>
                </NotificationsProvider>
            </AuthProvider>
        </BrowserRouter>
    </StrictMode>
);
