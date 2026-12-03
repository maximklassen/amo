import { useEffect, useState } from 'react';
import { Gift } from 'lucide-react';
import { getWaitlist } from '@/api/api.js';
import Notice from '@/components/shared/Notice/Notice.jsx';
import AnbietenDialog from './AnbietenDialog.jsx';
import Wunschliste from './Wunschliste.jsx';
import { entryStatusLabel, formatDate } from './wishes.js';
import styles from './Warteliste.module.css';

const FILTERS = [
    { key: 'open', label: 'Offen', test: (entry) => ['wartend', 'angeboten'].includes(entry.status) },
    { key: 'all', label: 'Alle', test: () => true },
];

/** Vorstand: die Warteschlange (älteste Bewerbung zuerst) mit Wünschen, Status und "Anbieten". */
export default function VorstandWarteliste() {
    const [entries, setEntries] = useState(null);
    const [error, setError] = useState('');
    const [filter, setFilter] = useState('open');
    const [offering, setOffering] = useState(null);
    const [success, setSuccess] = useState('');

    useEffect(() => {
        let cancelled = false;

        getWaitlist()
            .then((list) => !cancelled && setEntries(list))
            .catch((err) => !cancelled && setError(err.message));

        return () => { cancelled = true; };
    }, []);

    if (error) return <Notice type="error">{`Die Warteliste konnte nicht geladen werden: ${error}`}</Notice>;
    if (!entries) return <p className={styles.muted}>Warteliste wird geladen …</p>;

    // Platz in der Schlange: Reihenfolge der wartenden Bewerber (die API liefert nach Bewerbungsdatum sortiert)
    const position = new Map(entries.filter((e) => e.status === 'wartend').map((e, index) => [e.id, index + 1]));
    const reservedIds = entries.filter((e) => e.status === 'angeboten' && e.offered_parcel).map((e) => e.offered_parcel.id);
    const visible = entries.filter(FILTERS.find((f) => f.key === filter).test);

    const handleOffered = (updated) => {
        setEntries((current) => current.map((entry) => (entry.id === updated.id ? updated : entry)));
        setSuccess(`Parzelle ${updated.offered_parcel.number} wurde ${updated.name || updated.email} angeboten. Der Bewerber wurde benachrichtigt.`);
        setOffering(null);
    };

    return (
        <section aria-label="Warteschlange">
            <div className={styles.toolbar}>
                <div className={styles.segments} role="group" aria-label="Filter">
                    {FILTERS.map((f) => (
                        <button key={f.key} type="button" aria-pressed={filter === f.key}
                            className={`${styles.segment} ${filter === f.key ? styles.segmentActive : ''}`} onClick={() => setFilter(f.key)}>
                            {f.label}
                        </button>
                    ))}
                </div>
                <span className={styles.muted}>{position.size} wartend</span>
            </div>

            <Notice type="success">{success}</Notice>

            {visible.length === 0 ? (
                <p className={styles.empty}>{filter === 'open' ? 'Zurzeit wartet niemand auf eine Parzelle.' : 'Es gibt noch keine Einträge.'}</p>
            ) : (
                <div className={styles.tableWrap}>
                    <table className={styles.table}>
                        <thead>
                            <tr><th>Platz</th><th>Bewerber</th><th>Beworben am</th><th>Wünsche</th><th>Status</th><th><span className={styles.srOnly}>Aktion</span></th></tr>
                        </thead>
                        <tbody>
                            {visible.map((entry) => (
                                <tr key={entry.id}>
                                    <td>{position.get(entry.id) ?? '–'}</td>
                                    <td><strong>{entry.name || '—'}</strong><br /><span className={styles.muted}>{entry.email}</span></td>
                                    <td>{formatDate(entry.applied_at)}</td>
                                    <td><Wunschliste entry={entry} /></td>
                                    <td>
                                        <span className={`${styles.badge} ${styles[`badge_${entry.status}`] ?? ''}`}>{entryStatusLabel(entry.status)}</span>
                                        {entry.offered_parcel && <><br /><span className={styles.muted}>Parzelle {entry.offered_parcel.number}</span></>}
                                    </td>
                                    <td>
                                        {entry.status === 'wartend' && (
                                            <button type="button" className="btn btn--primary btn--sm" onClick={() => { setSuccess(''); setOffering(entry); }}>
                                                <Gift size={16} aria-hidden="true" /> Anbieten
                                            </button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            {offering && (
                <AnbietenDialog entry={offering} reservedIds={reservedIds} onOffered={handleOffered} onClose={() => setOffering(null)} />
            )}
        </section>
    );
}
