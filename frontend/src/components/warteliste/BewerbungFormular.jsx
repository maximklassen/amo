import { useId, useState } from 'react';
import { ClipboardList } from 'lucide-react';
import { applyToWaitlist } from '@/api/api.js';
import Notice from '@/components/shared/Notice/Notice.jsx';
import styles from './Warteliste.module.css';

const EMPTY = { pref_min_size: '', pref_max_size: '', wants_water: false, wants_power: false, wants_hut: false };

const isSize = (value) => value === '' || (/^\d+$/.test(value) && Number(value) >= 1 && Number(value) <= 10000);

/** Bewerber: sich mit Wünschen auf die Warteliste setzen. onApplied(entry) bekommt den neuen Eintrag. */
export default function BewerbungFormular({ onApplied }) {
    const id = useId();
    const [form, setForm] = useState(EMPTY);
    const [errors, setErrors] = useState({});
    const [error, setError] = useState('');
    const [sending, setSending] = useState(false);

    const change = (event) => {
        const { name, type, checked, value } = event.target;
        setForm((current) => ({ ...current, [name]: type === 'checkbox' ? checked : value.trim() }));
        setErrors((current) => ({ ...current, [name]: undefined }));
    };

    const validate = () => {
        const found = {};

        if (!isSize(form.pref_min_size)) found.pref_min_size = 'Bitte eine ganze Zahl von 1 bis 10000 angeben.';
        if (!isSize(form.pref_max_size)) found.pref_max_size = 'Bitte eine ganze Zahl von 1 bis 10000 angeben.';

        if (!found.pref_min_size && !found.pref_max_size && form.pref_min_size !== '' && form.pref_max_size !== ''
            && Number(form.pref_max_size) < Number(form.pref_min_size)) {
            found.pref_max_size = 'Die maximale Größe darf nicht kleiner als die minimale sein.';
        }

        return found;
    };

    const submit = async (event) => {
        event.preventDefault();
        setError('');

        const found = validate();
        setErrors(found);
        if (Object.keys(found).length > 0) return;

        setSending(true);

        try {
            const entry = await applyToWaitlist({
                pref_min_size: form.pref_min_size === '' ? null : Number(form.pref_min_size),
                pref_max_size: form.pref_max_size === '' ? null : Number(form.pref_max_size),
                wants_water: form.wants_water,
                wants_power: form.wants_power,
                wants_hut: form.wants_hut,
            });
            onApplied(entry);
        } catch (err) {
            if (err.errors && Object.keys(err.errors).length > 0) setErrors(err.errors);
            else setError(err.message);
        } finally {
            setSending(false);
        }
    };

    return (
        <form className={styles.card} onSubmit={submit} noValidate>
            <h2 className={styles.cardTitle}>Auf die Warteliste setzen</h2>
            <p className={styles.lead}>
                Sobald eine Parzelle frei wird, bietet der Vorstand sie dem Bewerber an, der am längsten wartet.
                Deine Wünsche helfen bei der Auswahl, sind aber nicht verbindlich.
            </p>

            <fieldset className={styles.fieldset}>
                <legend className={styles.legend}>Gewünschte Größe (m²)</legend>
                <div className={styles.sizeFields}>
                    <div>
                        <label htmlFor={`${id}-min`} className={styles.label}>von</label>
                        <input id={`${id}-min`} name="pref_min_size" inputMode="numeric" value={form.pref_min_size} onChange={change}
                            placeholder="egal" aria-invalid={errors.pref_min_size ? 'true' : undefined}
                            className={`${styles.input} ${errors.pref_min_size ? styles.inputError : ''}`} />
                    </div>
                    <div>
                        <label htmlFor={`${id}-max`} className={styles.label}>bis</label>
                        <input id={`${id}-max`} name="pref_max_size" inputMode="numeric" value={form.pref_max_size} onChange={change}
                            placeholder="egal" aria-invalid={errors.pref_max_size ? 'true' : undefined}
                            className={`${styles.input} ${errors.pref_max_size ? styles.inputError : ''}`} />
                    </div>
                </div>
                {errors.pref_min_size && <p className={styles.fieldError} role="alert">{errors.pref_min_size}</p>}
                {errors.pref_max_size && <p className={styles.fieldError} role="alert">{errors.pref_max_size}</p>}
            </fieldset>

            <fieldset className={styles.fieldset}>
                <legend className={styles.legend}>Ausstattung</legend>
                <label className={styles.check}><input type="checkbox" name="wants_water" checked={form.wants_water} onChange={change} /> Wasseranschluss</label>
                <label className={styles.check}><input type="checkbox" name="wants_power" checked={form.wants_power} onChange={change} /> Stromanschluss</label>
                <label className={styles.check}><input type="checkbox" name="wants_hut" checked={form.wants_hut} onChange={change} /> Laube</label>
            </fieldset>

            <Notice type="error">{error}</Notice>

            <button type="submit" className="btn btn--primary" disabled={sending}>
                <ClipboardList size={16} aria-hidden="true" /> {sending ? 'Wird gesendet …' : 'Auf die Warteliste setzen'}
            </button>
        </form>
    );
}
