import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { getMyWaitlistEntry } from '@/api/api.js';
import { useAuth } from '@/hooks/useAuth.js';
import Notice from '@/components/shared/Notice/Notice.jsx';
import BewerbungFormular from '@/components/warteliste/BewerbungFormular.jsx';
import MeineBewerbung from '@/components/warteliste/MeineBewerbung.jsx';
import VorstandWarteliste from '@/components/warteliste/VorstandWarteliste.jsx';
import styles from '@/components/warteliste/Warteliste.module.css';

/**
 * Warteliste, je nach Rolle:
 *   Gast      Erklärung und Link zur Anmeldung
 *   Bewerber  Bewerbungsformular, Stand der Bewerbung, Angebot annehmen / ablehnen
 *   Pächter   Hinweis (hat bereits eine Parzelle)
 *   Vorstand  Warteschlange mit "Anbieten"
 */
export default function WartelistePage() {
    const { user } = useAuth();

    return (
        <div className={styles.page}>
            <div className="container">
                <header className={styles.intro}>
                    <h1>Warteliste</h1>
                    <p>
                        {user?.role === 'vorstand'
                            ? 'Alle Bewerbungen um eine freie Parzelle. Der Bewerber, der am längsten wartet, steht oben.'
                            : 'Freie Parzellen werden der Reihe nach an Bewerber vergeben. Wer sich einträgt, wird benachrichtigt, sobald ein Angebot vorliegt.'}
                    </p>
                </header>

                {!user && <GastHinweis />}
                {user?.role === 'bewerber' && <BewerberBereich />}
                {user?.role === 'paechter' && <PaechterHinweis />}
                {user?.role === 'vorstand' && <VorstandWarteliste />}
            </div>
        </div>
    );
}

function GastHinweis() {
    return (
        <section className={styles.card}>
            <h2 className={styles.cardTitle}>Auf die Warteliste setzen</h2>
            <p className={styles.lead}>Um dich zu bewerben, brauchst du ein Konto. Danach trägst du hier deine Wünsche ein (Größe, Wasser, Strom, Laube).</p>
            <Link to="/login" className="btn btn--primary">Anmelden oder registrieren</Link>
        </section>
    );
}

function PaechterHinweis() {
    return (
        <section className={styles.card}>
            <h2 className={styles.cardTitle}>Du hast bereits eine Parzelle</h2>
            <p className={styles.lead}>Als Pächter musst du dich nicht auf die Warteliste setzen.</p>
            <Link to="/dashboard" className="btn btn--outline">Zu meinem Garten</Link>
        </section>
    );
}

function BewerberBereich() {
    const [entry, setEntry] = useState(undefined);   // undefined = lädt, null = noch keine Bewerbung
    const [error, setError] = useState('');

    useEffect(() => {
        let cancelled = false;

        getMyWaitlistEntry()
            .then((data) => !cancelled && setEntry(data))
            .catch((err) => !cancelled && setError(err.message));

        return () => { cancelled = true; };
    }, []);

    if (error) return <Notice type="error">{`Deine Bewerbung konnte nicht geladen werden: ${error}`}</Notice>;
    if (entry === undefined) return <p className={styles.muted}>Wird geladen …</p>;

    const open = entry && ['wartend', 'angeboten'].includes(entry.status);

    if (open) return <MeineBewerbung entry={entry} onChange={setEntry} />;

    return (
        <>
            {entry?.status === 'abgelehnt' && <Notice type="success">Du hast das Angebot abgelehnt. Du kannst dich jederzeit erneut bewerben.</Notice>}
            {entry?.status === 'zurueckgezogen' && <Notice type="success">Deine Bewerbung wurde zurückgezogen. Du kannst dich jederzeit erneut bewerben.</Notice>}
            <BewerbungFormular onApplied={setEntry} />
        </>
    );
}
