import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Clock, Gift, Droplets, Zap, Home, Check, X } from 'lucide-react';
import { acceptOffer, declineOffer, withdrawApplication } from '@/api/api.js';
import { useAuth } from '@/hooks/useAuth.js';
import Notice from '@/components/shared/Notice/Notice.jsx';
import Wunschliste from './Wunschliste.jsx';
import { formatDate } from './wishes.js';
import styles from './Warteliste.module.css';

/**
 * Bewerber mit offenem Eintrag: wartend (Platz in der Schlange, Zurückziehen) oder
 * Angebot offen (Parzelle, Annehmen / Ablehnen). onChange(entry) meldet den neuen Zustand der Seite.
 * "Annehmen" macht den Benutzer zum Pächter; der Server liefert ihn mit neuer Rolle zurück.
 */
export default function MeineBewerbung({ entry, onChange }) {
    const navigate = useNavigate();
    const { setCurrentUser } = useAuth();
    const [confirm, setConfirm] = useState(null);   // 'accept' | 'decline' | 'withdraw'
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');

    const run = async (action) => {
        setBusy(true);
        setError('');

        try {
            if (action === 'accept') {
                const result = await acceptOffer(entry.id);
                setCurrentUser(result.user);
                navigate('/dashboard');
                return;
            }

            const updated = action === 'decline' ? await declineOffer(entry.id) : await withdrawApplication(entry.id);
            setConfirm(null);
            onChange(updated);
        } catch (err) {
            setError(err.message);
            setConfirm(null);
        } finally {
            setBusy(false);
        }
    };

    if (entry.status === 'angeboten' && entry.offered_parcel) {
        const parcel = entry.offered_parcel;

        return (
            <section className={`${styles.card} ${styles.offer}`} aria-labelledby="offer-title">
                <p className={styles.kicker}><Gift size={14} aria-hidden="true" /> Angebot vom Vorstand</p>
                <h2 id="offer-title" className={styles.offerTitle}>Parzelle {parcel.number}</h2>
                <p className={styles.lead}>Der Vorstand bietet dir diese Parzelle an. Mit „Annehmen“ wird ein Pachtvertrag angelegt und du wirst Pächter.</p>

                <dl className={styles.facts}>
                    <div><dt>Größe</dt><dd>{parcel.size_m2} m²</dd></div>
                    <div><dt><Droplets size={14} aria-hidden="true" /> Wasser</dt><dd>{parcel.has_water ? 'Ja' : 'Nein'}</dd></div>
                    <div><dt><Zap size={14} aria-hidden="true" /> Strom</dt><dd>{parcel.has_power ? 'Ja' : 'Nein'}</dd></div>
                    <div><dt><Home size={14} aria-hidden="true" /> Laube</dt><dd>{parcel.has_hut ? 'Ja' : 'Nein'}</dd></div>
                </dl>

                <Notice type="error">{error}</Notice>

                {confirm === null ? (
                    <div className={styles.actions}>
                        <button type="button" className="btn btn--primary" onClick={() => setConfirm('accept')}><Check size={16} aria-hidden="true" /> Annehmen</button>
                        <button type="button" className="btn btn--outline" onClick={() => setConfirm('decline')}><X size={16} aria-hidden="true" /> Ablehnen</button>
                    </div>
                ) : (
                    <div className={styles.confirm} role="alertdialog" aria-label="Bitte bestätigen">
                        <p>
                            {confirm === 'accept'
                                ? `Parzelle ${parcel.number} verbindlich annehmen? Ein Pachtvertrag wird angelegt.`
                                : 'Angebot wirklich ablehnen? Du kannst dich danach erneut bewerben, stehst dann aber wieder am Ende der Warteliste.'}
                        </p>
                        <div className={styles.actions}>
                            <button type="button" className={`btn ${confirm === 'accept' ? 'btn--primary' : 'btn--outline'}`} disabled={busy} onClick={() => run(confirm)}>
                                {busy ? 'Einen Moment …' : confirm === 'accept' ? 'Ja, annehmen' : 'Ja, ablehnen'}
                            </button>
                            <button type="button" className="btn btn--outline" disabled={busy} onClick={() => setConfirm(null)}>Zurück</button>
                        </div>
                    </div>
                )}
            </section>
        );
    }

    return (
        <section className={styles.card} aria-labelledby="wait-title">
            <p className={styles.kicker}><Clock size={14} aria-hidden="true" /> Deine Bewerbung</p>
            <h2 id="wait-title" className={styles.cardTitle}>Du stehst auf der Warteliste</h2>

            <dl className={styles.facts}>
                <div><dt>Platz</dt><dd>{entry.queue_position ?? '–'}</dd></div>
                <div><dt>Beworben am</dt><dd>{formatDate(entry.applied_at)}</dd></div>
            </dl>

            <p className={styles.label}>Deine Wünsche</p>
            <Wunschliste entry={entry} />

            <p className={styles.lead}>Sobald eine Parzelle für dich frei ist, bekommst du eine Benachrichtigung und das Angebot erscheint hier.</p>

            <Notice type="error">{error}</Notice>

            {confirm === 'withdraw' ? (
                <div className={styles.confirm} role="alertdialog" aria-label="Bitte bestätigen">
                    <p>Bewerbung wirklich zurückziehen? Dein Platz in der Warteschlange geht verloren.</p>
                    <div className={styles.actions}>
                        <button type="button" className="btn btn--outline" disabled={busy} onClick={() => run('withdraw')}>{busy ? 'Einen Moment …' : 'Ja, zurückziehen'}</button>
                        <button type="button" className="btn btn--outline" disabled={busy} onClick={() => setConfirm(null)}>Zurück</button>
                    </div>
                </div>
            ) : (
                <button type="button" className="btn btn--outline btn--sm" onClick={() => setConfirm('withdraw')}>Bewerbung zurückziehen</button>
            )}
        </section>
    );
}
