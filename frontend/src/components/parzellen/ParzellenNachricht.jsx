import { useId, useState } from 'react';
import { Bell, Send } from 'lucide-react';
import { sendParcelNotification } from '@/api/api.js';
import Notice from '@/components/shared/Notice/Notice.jsx';
import styles from './ParzellenNachricht.module.css';

// Werte wie im Backend (notifications.type)
export const NOTIFICATION_TYPES = [
    { value: 'info', label: 'Information' },
    { value: 'hinweis', label: 'Hinweis' },
    { value: 'zahlung', label: 'Zahlung' },
    { value: 'termin', label: 'Termin' },
    { value: 'dringend', label: 'Dringend' },
];

const EMPTY = { type: 'info', title: '', body: '' };

/**
 * Vorstand: Benachrichtigung an den Pächter einer Parzelle (landet in dessen Benachrichtigungen).
 * Zuerst nur ein Button; er klappt die kleine Form darunter auf.
 */
export default function ParzellenNachricht({ parcel }) {
    const id = useId();
    const [open, setOpen] = useState(false);
    const [form, setForm] = useState(EMPTY);
    const [errors, setErrors] = useState({});
    const [error, setError] = useState('');
    const [success, setSuccess] = useState('');
    const [sending, setSending] = useState(false);

    const tenant = parcel.tenant;

    const handleChange = (event) => {
        const { name, value } = event.target;
        setForm((current) => ({ ...current, [name]: value }));
        setErrors((current) => ({ ...current, [name]: undefined }));
    };

    const handleSubmit = async (event) => {
        event.preventDefault();
        setError('');
        setSuccess('');

        if (!form.title.trim()) {
            setErrors({ title: 'Bitte einen Betreff eingeben.' });
            return;
        }

        setSending(true);

        try {
            await sendParcelNotification(parcel.id, {
                type: form.type,
                title: form.title,
                body: form.body,
            });
            setSuccess(`Benachrichtigung an ${tenant.name} gesendet.`);
            setForm(EMPTY);
            setOpen(false);
        } catch (err) {
            // Feldfehler (400) unter das Feld, alles andere (409, 403, Netz) als Meldung
            if (err.errors && Object.keys(err.errors).length > 0) {
                setErrors(err.errors);
            } else {
                setError(err.message);
            }
        } finally {
            setSending(false);
        }
    };

    if (!tenant) return null; // ohne Pächter gibt es keinen Empfänger

    return (
        <div className={styles.wrapper}>
            <Notice type="success">{success}</Notice>

            {!open && (
                <button type="button" className="btn btn--outline btn--sm" onClick={() => { setOpen(true); setSuccess(''); }}>
                    <Bell size={16} aria-hidden="true" /> Benachrichtigung an Pächter
                </button>
            )}

            {open && (
                <form className={styles.form} onSubmit={handleSubmit} noValidate>
                    <h3 className={styles.heading}>Benachrichtigung an {tenant.name}</h3>

                    <label className={styles.label} htmlFor={`${id}-type`}>Art</label>
                    <select id={`${id}-type`} name="type" value={form.type} onChange={handleChange} className={styles.input}>
                        {NOTIFICATION_TYPES.map((t) => <option key={t.value} value={t.value}>{t.label}</option>)}
                    </select>
                    {errors.type && <p className={styles.error} role="alert">{errors.type}</p>}

                    <label className={styles.label} htmlFor={`${id}-title`}>Betreff</label>
                    <input
                        id={`${id}-title`} name="title" value={form.title} onChange={handleChange}
                        maxLength={150} required aria-invalid={errors.title ? 'true' : undefined}
                        className={`${styles.input} ${errors.title ? styles.inputError : ''}`}
                    />
                    {errors.title && <p className={styles.error} role="alert">{errors.title}</p>}

                    <label className={styles.label} htmlFor={`${id}-body`}>Nachricht (optional)</label>
                    <textarea
                        id={`${id}-body`} name="body" rows={4} value={form.body} onChange={handleChange}
                        maxLength={2000} className={styles.input}
                    />
                    {errors.body && <p className={styles.error} role="alert">{errors.body}</p>}

                    <Notice type="error">{error}</Notice>

                    <div className={styles.actions}>
                        <button type="submit" className="btn btn--primary btn--sm" disabled={sending}>
                            <Send size={16} aria-hidden="true" /> {sending ? 'Wird gesendet …' : 'Senden'}
                        </button>
                        <button type="button" className="btn btn--outline btn--sm" onClick={() => setOpen(false)} disabled={sending}>
                            Abbrechen
                        </button>
                    </div>
                </form>
            )}
        </div>
    );
}
