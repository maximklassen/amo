import { useState } from 'react';
import { Droplets, Zap, Home, Check, X, MousePointerClick, User, Save } from 'lucide-react';
import Notice from '@/components/shared/Notice/Notice.jsx';
import { STATUS_ORDER, statusKey, statusLabel } from './status.js';
import ParzellenNachricht from './ParzellenNachricht.jsx';
import ParzellenArbeitsstunden from './ParzellenArbeitsstunden.jsx';
import styles from './ParzellenDetail.module.css';

function Feature({ icon: Icon, label, available }) {
    return (
        <li className={styles.feature}>
            <span className={styles.featureLabel}>
                <Icon size={18} strokeWidth={2} aria-hidden="true" />
                {label}
            </span>
            <span className={available ? styles.yes : styles.no}>
                {available ? <Check size={16} strokeWidth={2.5} aria-hidden="true" /> : <X size={16} strokeWidth={2.5} aria-hidden="true" />}
                {available ? 'Ja' : 'Nein'}
            </span>
        </li>
    );
}

function FeatureCheckbox({ icon: Icon, label, name, checked, onChange, disabled }) {
    return (
        <li className={styles.feature}>
            <label className={styles.featureCheck}>
                <span className={styles.featureLabel}>
                    <Icon size={18} strokeWidth={2} aria-hidden="true" />
                    {label}
                </span>
                <input type="checkbox" name={name} checked={checked} onChange={onChange} disabled={disabled} />
            </label>
        </li>
    );
}

const toDraft = (parcel) => ({
    size_m2: String(parcel.size_m2),
    has_water: parcel.has_water,
    has_power: parcel.has_power,
    has_hut: parcel.has_hut,
    status: parcel.status,
});

/**
 * Bearbeitbare Variante für den Vorstand: Status als Auswahl, Größe als Eingabe, Ausstattung als Checkboxen.
 * "Speichern" ist nur aktiv, solange etwas geändert wurde. Die Seite übergibt `onSave(id, daten)`, das ein
 * Promise liefert und bei Fehlern eine ApiError wirft (409 bei unpassendem Status, 400 je Feld).
 * Wird mit key={parcel.id} eingebunden, damit beim Wechsel der Parzelle der Entwurf neu beginnt.
 */
function EditableFields({ parcel, onSave }) {
    const [draft, setDraft] = useState(() => toDraft(parcel));
    const [errors, setErrors] = useState({});
    const [error, setError] = useState('');
    const [saved, setSaved] = useState(false);
    const [newMeters, setNewMeters] = useState([]);
    const [saving, setSaving] = useState(false);

    const original = toDraft(parcel);
    const dirty = Object.keys(original).some((key) => original[key] !== draft[key]);

    const change = (event) => {
        const { name, type, checked, value } = event.target;
        setDraft((current) => ({ ...current, [name]: type === 'checkbox' ? checked : value }));
        setErrors((current) => ({ ...current, [name]: undefined }));
        setSaved(false);
        setError('');
    };

    const submit = async (event) => {
        event.preventDefault();

        if (!/^\d+$/.test(draft.size_m2.trim()) || Number(draft.size_m2) < 1) {
            setErrors({ size_m2: 'Bitte eine ganze Zahl ab 1 angeben.' });
            return;
        }

        setSaving(true);
        setError('');

        try {
            const created = await onSave(parcel.id, { ...draft, size_m2: Number(draft.size_m2) });
            setNewMeters(Array.isArray(created) ? created : []);
            setSaved(true);
        } catch (err) {
            if (err.errors && Object.keys(err.errors).length > 0) setErrors(err.errors);
            else setError(err.message);
        } finally {
            setSaving(false);
        }
    };

    return (
        <form onSubmit={submit} noValidate className={styles.editForm}>
            <div className={styles.statusRow}>
                <label htmlFor="parcel-status" className={styles.statusLabel}>Status</label>
                <select
                    id="parcel-status" name="status" value={draft.status} onChange={change} disabled={saving}
                    className={`${styles.statusSelect} ${styles[`status_${statusKey(draft.status)}`] ?? ''}`}
                >
                    {STATUS_ORDER.map((status) => <option key={status} value={status}>{statusLabel(status)}</option>)}
                </select>
            </div>
            {errors.status && <p className={styles.fieldError} role="alert">{errors.status}</p>}

            <div className={styles.size}>
                <label htmlFor="parcel-size">Größe</label>
                <span className={styles.sizeInput}>
                    <input
                        id="parcel-size" name="size_m2" inputMode="numeric" value={draft.size_m2} onChange={change}
                        disabled={saving} aria-invalid={errors.size_m2 ? 'true' : undefined}
                        className={`${styles.numberInput} ${errors.size_m2 ? styles.inputError : ''}`}
                    />
                    m²
                </span>
            </div>
            {errors.size_m2 && <p className={styles.fieldError} role="alert">{errors.size_m2}</p>}

            <ul className={styles.features}>
                <FeatureCheckbox icon={Droplets} label="Wasser" name="has_water" checked={draft.has_water} onChange={change} disabled={saving} />
                <FeatureCheckbox icon={Zap} label="Strom" name="has_power" checked={draft.has_power} onChange={change} disabled={saving} />
                <FeatureCheckbox icon={Home} label="Laube" name="has_hut" checked={draft.has_hut} onChange={change} disabled={saving} />
            </ul>

            <Notice type="error">{error}</Notice>
            <Notice type="success">
                {saved && !dirty
                    ? ['Änderungen gespeichert.', ...newMeters.map((m) => `Neuer ${m.type === 'wasser' ? 'Wasserzähler' : 'Stromzähler'} angelegt: ${m.number}.`)].join(' ')
                    : ''}
            </Notice>

            <button type="submit" className="btn btn--primary" disabled={!dirty || saving}>
                <Save size={16} aria-hidden="true" /> {saving ? 'Wird gespeichert …' : 'Speichern'}
            </button>
        </form>
    );
}

/**
 * Detailkarte zur gewählten Parzelle: Nummer, Größe, Wasser/Strom/Laube und Status.
 * `onSave` (nur Vorstand) macht die Karte bearbeitbar. `showTenant` (nur Vorstand, Daten aus ?full=true): zeigt zusätzlich den Pächter und das Formular
 * für eine Benachrichtigung an ihn.
 */
export default function ParzellenDetail({ parcel, showTenant = false, onSave = null }) {
    const editable = typeof onSave === 'function';

    if (!parcel) {
        return (
            <aside className={`${styles.card} ${styles.empty}`}>
                <MousePointerClick size={32} strokeWidth={1.75} aria-hidden="true" />
                <h3>Parzelle wählen</h3>
                <p>Klicke auf eine Parzelle im Lageplan, um Details zu sehen.</p>
            </aside>
        );
    }

    return (
        <aside className={styles.card} aria-live="polite">
            <header className={styles.header}>
                <div>
                    <p className={styles.kicker}>Parzelle</p>
                    <h2 className={styles.number}>{parcel.number}</h2>
                </div>
                {!editable && (
                    <span className={`${styles.status} ${styles[`status_${statusKey(parcel.status)}`] ?? ''}`}>
                        {statusLabel(parcel.status)}
                    </span>
                )}
            </header>

            {parcel.is_mine && <p className={styles.mine}>Das ist deine Parzelle.</p>}

            {editable ? (
                <EditableFields key={`edit-${parcel.id}`} parcel={parcel} onSave={onSave} />
            ) : (
                <>
                <dl className={styles.size}>
                    <dt>Größe</dt>
                    <dd>{parcel.size_m2} m²</dd>
                </dl>

                <ul className={styles.features}>
                    <Feature icon={Droplets} label="Wasser" available={parcel.has_water} />
                    <Feature icon={Zap} label="Strom" available={parcel.has_power} />
                    <Feature icon={Home} label="Laube" available={parcel.has_hut} />
                </ul>
                </>
            )}

            {showTenant && (
                <div className={styles.tenant}>
                    <User size={18} strokeWidth={2} aria-hidden="true" />
                    <span>Pächter: <strong>{parcel.tenant ? parcel.tenant.name : 'keiner'}</strong></span>
                </div>
            )}

            {showTenant && parcel.tenant && <ParzellenArbeitsstunden key={`stunden-${parcel.id}`} parcel={parcel} />}

            {showTenant && <ParzellenNachricht key={`nachricht-${parcel.id}`} parcel={parcel} />}
        </aside>
    );
}
