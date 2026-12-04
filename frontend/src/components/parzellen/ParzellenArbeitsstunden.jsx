import { useEffect, useId, useState } from 'react';
import { Save } from 'lucide-react';
import { getParcelWorkHours, setParcelWorkHours } from '@/api/api.js';
import Notice from '@/components/shared/Notice/Notice.jsx';
import styles from './ParzellenArbeitsstunden.module.css';

const numberFormat = new Intl.NumberFormat('de-DE', { maximumFractionDigits: 2 });

/**
 * Vorstand: geleistete Pflichtstunden des Pächters im laufenden Jahr eintragen.
 * Gespeichert wird die Summe (kein Addieren). Wird mit key={parcel.id} eingebunden.
 */
export default function ParzellenArbeitsstunden({ parcel }) {
    const id = useId();
    const [data, setData] = useState(null);
    const [value, setValue] = useState('');
    const [error, setError] = useState('');
    const [saved, setSaved] = useState(false);
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        getParcelWorkHours(parcel.id)
            .then((result) => {
                setData(result);
                setValue(numberFormat.format(result.hours));
            })
            .catch((err) => setError(err.message));
    }, [parcel.id]);

    async function handleSubmit(event) {
        event.preventDefault();
        // "2,5" wie in der Anzeige erlauben
        const hours = Number(value.trim().replace(',', '.'));
        if (value.trim() === '' || !Number.isFinite(hours) || hours < 0) {
            setError('Bitte eine Zahl ab 0 angeben.');
            return;
        }

        setSaving(true);
        setError('');
        try {
            const result = await setParcelWorkHours(parcel.id, hours);
            setData(result);
            setValue(numberFormat.format(result.hours));
            setSaved(true);
        } catch (err) {
            setError(Object.values(err.errors ?? {})[0] ?? err.message);
        } finally {
            setSaving(false);
        }
    }

    if (!data) return error ? <Notice type="error">{error}</Notice> : null;

    return (
        <form className={styles.wrapper} onSubmit={handleSubmit} noValidate>
            <label htmlFor={id} className={styles.label}>
                Pflichtstunden {data.year}
            </label>
            <div className={styles.row}>
                <input
                    id={id}
                    className={styles.input}
                    inputMode="decimal"
                    value={value}
                    onChange={(e) => {
                        setValue(e.target.value);
                        setSaved(false);
                    }}
                    disabled={saving}
                    aria-invalid={error ? 'true' : undefined}
                />
                <span>/ {numberFormat.format(data.required)} Stunden</span>
                <button type="submit" className="btn btn--primary btn--sm" disabled={saving}>
                    <Save size={16} aria-hidden="true" /> {saving ? 'Speichern …' : 'Speichern'}
                </button>
            </div>
            <Notice type="error">{error}</Notice>
            <Notice type="success">{saved ? 'Stunden gespeichert.' : ''}</Notice>
        </form>
    );
}
