import { useState } from 'react';
import { addMeterReading, getMyMeters } from '@/api/api.js';
import { useApi } from '@/hooks/useApi.js';
import ModalLayout from '@/components/ui/ModalLayout.jsx';
import DashboardPageHeader from './components/DashboardPageHeader.jsx';
import ConsumptionChart from './components/ConsumptionChart.jsx';
import { METER_TYPES, toYearlyConsumption } from './meters.js';

const dateFormat = new Intl.DateTimeFormat('de-DE');
const numberFormat = new Intl.NumberFormat('de-DE', { maximumFractionDigits: 2 });

/** Eingabe eines neuen Zählerstands; am selben Tag überschreibt eine erneute Eingabe den Wert (Backend: Upsert). */
function ReadingForm({ meter, unit, onSaved }) {
    const [value, setValue] = useState('');
    const [error, setError] = useState('');
    const [saving, setSaving] = useState(false);

    const last = meter.readings.at(-1);

    async function handleSubmit(event) {
        event.preventDefault();
        const number = Number(value.replace(',', '.'));

        if (value.trim() === '' || !Number.isFinite(number) || number < 0) {
            setError('Bitte einen gültigen Zählerstand eingeben.');
            return;
        }
        if (last && number < last.value) {
            setError(`Der Stand darf nicht kleiner als ${numberFormat.format(last.value)} sein.`);
            return;
        }

        setSaving(true);
        setError('');
        try {
            onSaved(await addMeterReading(meter.id, number));
            setValue('');
        } catch (err) {
            setError(err.message);
        } finally {
            setSaving(false);
        }
    }

    const inputId = `reading-${meter.id}`;

    return (
        <form className="reading-form" onSubmit={handleSubmit} noValidate>
            <label htmlFor={inputId}>Neuer Zählerstand ({unit})</label>
            <div className="reading-form__row">
                <input
                    id={inputId}
                    className="input"
                    type="text"
                    inputMode="decimal"
                    placeholder={last ? numberFormat.format(last.value) : '0'}
                    value={value}
                    onChange={(e) => setValue(e.target.value)}
                    aria-invalid={error !== ''}
                    aria-describedby={`${inputId}-hint`}
                />
                <button className="btn btn--primary btn--sm" type="submit" disabled={saving}>
                    {saving ? 'Speichern …' : 'Speichern'}
                </button>
            </div>
            <p id={`${inputId}-hint`} className={error ? 'reading-form__error' : 'reading-form__hint'}>
                {error ||
                    (last
                        ? `Letzter Stand: ${numberFormat.format(last.value)} ${unit} am ${dateFormat.format(new Date(last.read_at))}`
                        : 'Noch kein Stand erfasst.')}
            </p>
        </form>
    );
}

/** Tabelle aller bisherigen Zählerstände, neueste zuerst. */
function HistoryTable({ readings, unit }) {
    if (readings.length === 0) return <p>Noch kein Stand erfasst.</p>;

    // Neueste zuerst; der erste Stand hat keinen Verbrauch
    const rows = readings
        .map((r, i) => ({ ...r, consumption: i > 0 ? r.value - readings[i - 1].value : null }))
        .reverse();

    return (
        <table className="data-table">
            <thead>
                <tr>
                    <th>Datum</th>
                    <th>Stand ({unit})</th>
                    <th>Verbrauch ({unit})</th>
                </tr>
            </thead>
            <tbody>
                {rows.map((r) => (
                    <tr key={r.id}>
                        <td>{dateFormat.format(new Date(r.read_at))}</td>
                        <td>{numberFormat.format(r.value)}</td>
                        <td>{r.consumption === null ? '–' : numberFormat.format(r.consumption)}</td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}

/** Ein Zähler (Wasser oder Strom): Diagramm, Eingabeformular und Verlauf. */
function MeterSection({ config, meter, onSaved }) {
    const [historyOpen, setHistoryOpen] = useState(false);

    return (
        <section className="meter">
            <h3 className="meter__title">
                <span aria-hidden="true">{config.icon}</span> {config.title}
                {meter && <span className="meter__number">Zähler-Nr. {meter.number}</span>}
            </h3>
            {meter ? (
                <>
                    <ConsumptionChart
                        points={toYearlyConsumption(meter.readings)}
                        unit={config.unit}
                        label={config.title}
                    />
                    <ReadingForm meter={meter} unit={config.unit} onSaved={onSaved} />
                    <button className="btn btn--outline btn--sm" type="button" onClick={() => setHistoryOpen(true)}>
                        Historie
                    </button>
                    <ModalLayout
                        isOpen={historyOpen}
                        onClose={() => setHistoryOpen(false)}
                        title={`Historie: ${config.title}`}
                    >
                        <HistoryTable readings={meter.readings} unit={config.unit} />
                    </ModalLayout>
                </>
            ) : (
                <p className="meter__empty">Für deine Parzelle ist kein {config.title.toLowerCase()}zähler eingetragen.</p>
            )}
        </section>
    );
}

/** Zählerstände der eigenen Parzelle(n) erfassen und den Verbrauch je Jahr ansehen. */
export default function ZaehlerPage() {
    const { data: meters, setData: setMeters, loading, error } = useApi(getMyMeters);

    function handleSaved(updated) {
        setMeters((current) => current.map((m) => (m.id === updated.id ? updated : m)));
    }

    return (
        <>
            <DashboardPageHeader title="Zähler" subtitle="Wasser- und Stromzählerstände erfassen." />
            {loading && <p>Lade Zählerstände …</p>}
            {error && <p className="reading-form__error">{error}</p>}
            {!loading && !error && (
                <div className="meters">
                    {METER_TYPES.map((config) => (
                        <MeterSection
                            key={config.type}
                            config={config}
                            meter={meters.find((m) => m.type === config.type)}
                            onSaved={handleSaved}
                        />
                    ))}
                </div>
            )}
        </>
    );
}
