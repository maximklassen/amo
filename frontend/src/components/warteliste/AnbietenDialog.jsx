import { useEffect, useRef, useState } from 'react';
import { Send } from 'lucide-react';
import { getParcels, offerParcel } from '@/api/api.js';
import Notice from '@/components/shared/Notice/Notice.jsx';
import Wunschliste from './Wunschliste.jsx';
import { formatDate, missingWishes } from './wishes.js';
import styles from './Warteliste.module.css';

/**
 * Vorstand: einem Bewerber eine freie Parzelle anbieten. Die Liste zeigt nur freie Parzellen, die noch
 * keinem anderen Bewerber angeboten sind; passende stehen oben. onOffered(entry) bekommt den aktualisierten Eintrag.
 *
 * @param entry          Wartelisten-Eintrag des Bewerbers
 * @param reservedIds    IDs der Parzellen, die gerade schon angeboten sind
 */
export default function AnbietenDialog({ entry, reservedIds, onOffered, onClose }) {
    const dialog = useRef(null);
    const [parcels, setParcels] = useState(null);
    const [selected, setSelected] = useState(null);
    const [error, setError] = useState('');
    const [sending, setSending] = useState(false);

    useEffect(() => {
        const element = dialog.current;
        if (element && !element.open) element.showModal();
    }, []);

    useEffect(() => {
        let cancelled = false;

        getParcels({ status: 'frei' })
            .then((list) => !cancelled && setParcels(list))
            .catch((err) => !cancelled && setError(err.message));

        return () => { cancelled = true; };
    }, []);

    const candidates = (parcels ?? [])
        .filter((parcel) => !reservedIds.includes(parcel.id))
        .map((parcel) => ({ parcel, missing: missingWishes(entry, parcel) }))
        .sort((a, b) => a.missing.length - b.missing.length || Number(a.parcel.number) - Number(b.parcel.number));

    const send = async () => {
        setSending(true);
        setError('');

        try {
            onOffered(await offerParcel(entry.id, selected));
        } catch (err) {
            setError(err.message);
            setSending(false);
        }
    };

    return (
        <dialog ref={dialog} className={styles.dialog} onClose={onClose} onCancel={onClose} aria-labelledby="offer-dialog-title">
            <h2 id="offer-dialog-title" className={styles.cardTitle}>Parzelle anbieten</h2>
            <p className={styles.lead}><strong>{entry.name || entry.email}</strong> wartet auf eine Parzelle (beworben am {formatDate(entry.applied_at)}).</p>
            <Wunschliste entry={entry} />

            {!parcels && !error && <p className={styles.muted}>Freie Parzellen werden geladen …</p>}
            {parcels && candidates.length === 0 && <p className={styles.muted}>Zurzeit ist keine freie Parzelle verfügbar.</p>}

            {candidates.length > 0 && (
                <fieldset className={styles.parcelList}>
                    <legend className={styles.legend}>Freie Parzelle wählen</legend>
                    {candidates.map(({ parcel, missing }) => (
                        <label key={parcel.id} className={`${styles.parcelOption} ${selected === parcel.id ? styles.parcelSelected : ''}`}>
                            <input type="radio" name="parcel" value={parcel.id} checked={selected === parcel.id} onChange={() => setSelected(parcel.id)} />
                            <span className={styles.parcelMain}>
                                <span><strong>Parzelle {parcel.number}</strong>, {parcel.size_m2} m²</span>
                                <span className={styles.parcelFeatures}>
                                    {[parcel.has_water && 'Wasser', parcel.has_power && 'Strom', parcel.has_hut && 'Laube'].filter(Boolean).join(' · ') || 'ohne Anschlüsse'}
                                </span>
                            </span>
                            <span className={missing.length === 0 ? styles.fit : styles.noFit}>
                                {missing.length === 0 ? 'passt' : missing.join(', ')}
                            </span>
                        </label>
                    ))}
                </fieldset>
            )}

            <Notice type="error">{error}</Notice>

            <div className={styles.actions}>
                <button type="button" className="btn btn--primary" disabled={selected === null || sending} onClick={send}>
                    <Send size={16} aria-hidden="true" /> {sending ? 'Wird gesendet …' : 'Angebot senden'}
                </button>
                <button type="button" className="btn btn--outline" onClick={() => dialog.current?.close()} disabled={sending}>Abbrechen</button>
            </div>
        </dialog>
    );
}
