import { useState } from 'react';
import { bookEquipment, cancelBooking, createEquipment, getEquipment, removeEquipment } from '@/api/api.js';
import { useApi } from '@/hooks/useApi.js';
import { useAuth } from '@/hooks/useAuth.js';
import ModalLayout from '@/components/ui/ModalLayout.jsx';
import styles from './GeraetePage.module.css';

// "2026-12-05" -> "05.12.2026" (ohne Date, damit keine Zeitzone dazwischenkommt)
const formatDay = (day) => day.split('-').reverse().join('.');
const today = () => new Date().toLocaleDateString('sv-SE'); // YYYY-MM-DD in lokaler Zeit
const formatRange = (b) => formatDay(b.starts_on) + (b.ends_on !== b.starts_on ? ` – ${formatDay(b.ends_on)}` : '');

function BookingForm({ equipment, onChange, onDone }) {
    const [from, setFrom] = useState('');
    const [to, setTo] = useState('');
    const [error, setError] = useState('');
    const [saving, setSaving] = useState(false);

    async function handleSubmit(event) {
        event.preventDefault();
        if (!from) {
            setError('Bitte ein Startdatum wählen.');
            return;
        }
        // Gleiche Prüfung wie im Backend, nur sofort sichtbar (Datumstexte YYYY-MM-DD lassen sich direkt vergleichen)
        const end = to || from;
        const clash = equipment.bookings.find((b) => b.starts_on <= end && b.ends_on >= from);
        if (clash) {
            setError(`Überschneidet sich mit der Buchung ${formatRange(clash)}.`);
            return;
        }

        setSaving(true);
        setError('');
        try {
            onChange(await bookEquipment(equipment.id, from, end));
            onDone();
        } catch (err) {
            setError(Object.values(err.errors)[0] ?? err.message);
            setSaving(false);
        }
    }

    return (
        <form className={styles.form} onSubmit={handleSubmit} noValidate>
            <p>
                {equipment.bookings.length > 0
                    ? `Belegt: ${equipment.bookings.map(formatRange).join(', ')}`
                    : 'Das Gerät ist bisher an keinem Tag gebucht.'}
            </p>
            <div className={styles.row}>
                <label>
                    von
                    <input className={styles.input} type="date" min={today()} value={from} onChange={(e) => setFrom(e.target.value)} />
                </label>
                <label>
                    bis
                    <input className={styles.input} type="date" min={from || today()} value={to} onChange={(e) => setTo(e.target.value)} />
                </label>
                <button className="btn btn--primary btn--sm" type="submit" disabled={saving}>
                    {saving ? 'Buchen …' : 'Buchen'}
                </button>
            </div>
            {error && <p className={styles.error}>{error}</p>}
        </form>
    );
}

function EquipmentCard({ equipment, isVorstand, onChange }) {
    const [error, setError] = useState('');
    const [bookingOpen, setBookingOpen] = useState(false);
    const busyToday = equipment.bookings.some((b) => b.starts_on <= today());

    async function run(action) {
        setError('');
        try {
            onChange(await action());
        } catch (err) {
            setError(err.message);
        }
    }

    function handleRemove() {
        if (window.confirm(`„${equipment.name}" entfernen? Künftige Buchungen werden gelöscht.`)) {
            run(() => removeEquipment(equipment.id));
        }
    }

    return (
        <article className={styles.card}>
            <header className={styles.cardHeader}>
                <h3>{equipment.name}</h3>
                <span className={`${styles.status} ${busyToday ? styles.busy : styles.free}`}>
                    {busyToday ? 'Heute verliehen' : 'Heute frei'}
                </span>
            </header>
            {equipment.description && <p>{equipment.description}</p>}

            <ul className={styles.bookings}>
                {equipment.bookings.length === 0 && <li>Keine Buchungen.</li>}
                {equipment.bookings.map((b) => (
                    <li key={b.id} className={b.mine ? styles.mine : ''}>
                        <span>
                            {formatRange(b)}
                            {b.mine ? ' · deine Buchung' : ' · belegt'}
                        </span>
                        {b.mine && (
                            <button className={styles.link} type="button" onClick={() => run(() => cancelBooking(b.id))}>
                                Stornieren
                            </button>
                        )}
                    </li>
                ))}
            </ul>
            {error && <p className={styles.error}>{error}</p>}

            <footer className={styles.actions}>
                {isVorstand && (
                    <button className={`${styles.link} ${styles.remove}`} type="button" onClick={handleRemove}>
                        Gerät entfernen
                    </button>
                )}
                <button className="btn btn--primary btn--sm" type="button" onClick={() => setBookingOpen(true)}>
                    Buchen
                </button>
            </footer>

            <ModalLayout isOpen={bookingOpen} onClose={() => setBookingOpen(false)} title={`${equipment.name} buchen`}>
                <BookingForm equipment={equipment} onChange={onChange} onDone={() => setBookingOpen(false)} />
            </ModalLayout>
        </article>
    );
}

// Nur Vorstand: alle laufenden und künftigen Buchungen, jede kann gelöscht werden
function AllBookings({ equipment, onChange }) {
    const [error, setError] = useState('');
    const rows = equipment
        .flatMap((e) => e.bookings.map((b) => ({ ...b, equipment: e.name })))
        .sort((a, b) => a.starts_on.localeCompare(b.starts_on));

    async function handleDelete(booking) {
        if (!window.confirm(`Buchung von ${booking.user_name} (${booking.equipment}, ${formatRange(booking)}) löschen?`)) return;

        setError('');
        try {
            onChange(await cancelBooking(booking.id));
        } catch (err) {
            setError(err.message);
        }
    }

    if (rows.length === 0) return <p>Keine Buchungen.</p>;

    return (
        <>
            {error && <p className={styles.error}>{error}</p>}
            <table className={styles.table}>
                <thead>
                    <tr>
                        <th>Gerät</th>
                        <th>Zeitraum</th>
                        <th>Pächter</th>
                        <th aria-label="Aktion" />
                    </tr>
                </thead>
                <tbody>
                    {rows.map((b) => (
                        <tr key={b.id}>
                            <td>{b.equipment}</td>
                            <td>{formatRange(b)}</td>
                            <td>{b.user_name}</td>
                            <td>
                                <button className={`${styles.link} ${styles.remove}`} type="button" onClick={() => handleDelete(b)}>
                                    Löschen
                                </button>
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </>
    );
}

function AddEquipmentForm({ onChange }) {
    const [name, setName] = useState('');
    const [description, setDescription] = useState('');
    const [error, setError] = useState('');

    async function handleSubmit(event) {
        event.preventDefault();
        setError('');
        try {
            onChange(await createEquipment(name, description));
            setName('');
            setDescription('');
        } catch (err) {
            setError(Object.values(err.errors)[0] ?? err.message);
        }
    }

    return (
        <form className={`${styles.card} ${styles.form}`} onSubmit={handleSubmit} noValidate>
            <h3>Neues Gerät</h3>
            <div className={styles.row}>
                <input className={styles.input} placeholder="Name" value={name} onChange={(e) => setName(e.target.value)} />
                <input
                    className={`${styles.input} ${styles.wide}`}
                    placeholder="Beschreibung (optional)"
                    value={description}
                    onChange={(e) => setDescription(e.target.value)}
                />
                <button className="btn btn--primary btn--sm" type="submit">
                    Hinzufügen
                </button>
            </div>
            {error && <p className={styles.error}>{error}</p>}
        </form>
    );
}

export default function GeraetePage() {
    const { user } = useAuth();
    const { data: equipment = [], setData, loading, error } = useApi(getEquipment);
    const isVorstand = user.role === 'vorstand';
    const [allOpen, setAllOpen] = useState(false);

    return (
        <div className={styles.page}>
            <header className={styles.pageHeader}>
                <div>
                    <h1 className={styles.title}>Geräteverleih</h1>
                    <p>Vereinsgeräte kostenlos ausleihen, tageweise und bis zu 14 Tage am Stück.</p>
                </div>
                {isVorstand && (
                    <button className="btn btn--outline btn--sm" type="button" onClick={() => setAllOpen(true)}>
                        Alle Buchungen
                    </button>
                )}
            </header>

            {isVorstand && (
                <ModalLayout isOpen={allOpen} onClose={() => setAllOpen(false)} title="Alle Buchungen">
                    <AllBookings equipment={equipment} onChange={setData} />
                </ModalLayout>
            )}

            {isVorstand && <AddEquipmentForm onChange={setData} />}

            {loading && <p>Lade Geräte …</p>}
            {error && <p className={styles.error}>{error}</p>}
            {!loading && !error && equipment.length === 0 && <p>Noch keine Geräte vorhanden.</p>}

            <div className={styles.grid}>
                {equipment.map((e) => (
                    <EquipmentCard key={e.id} equipment={e} isVorstand={isVorstand} onChange={setData} />
                ))}
            </div>
        </div>
    );
}
