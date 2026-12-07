import { useEffect, useState } from 'react';
import { createBilling, getBillingPreview } from '@/api/api.js';
import Notice from '@/components/shared/Notice/Notice.jsx';
import styles from './Admin.module.css';

const moneyFormat = new Intl.NumberFormat('de-DE', { style: 'currency', currency: 'EUR' });
const numberFormat = new Intl.NumberFormat('de-DE', { maximumFractionDigits: 2 });
const dateFormat = new Intl.DateTimeFormat('de-DE');

const COLUMNS = ['Pacht', 'Mitgliedsbeitrag', 'Wasser', 'Strom'];

/** Zustand einer Parzelle in der Vorschau (bereit, abgerechnet, unvollständig). */
function StateBadge({ state }) {
    if (state === 'bereit') return <span className={`${styles.badge} ${styles.badgeActive}`}>Bereit</span>;
    if (state === 'abgerechnet') return <span className={`${styles.badge} ${styles.badgeNeutral}`}>Abgerechnet</span>;
    return <span className={`${styles.badge} ${styles.badgeBlocked}`}>Unvollständig</span>;
}

/** Betrag einer Rechnungsposition in der Tabelle (– wenn die Position fehlt). */
function Amount({ item }) {
    if (!item) return <span className={styles.muted}>—</span>;

    return (
        <>
            {moneyFormat.format(item.amount)}
            {item.unit && <><br /><span className={styles.muted}>{numberFormat.format(item.quantity)} {item.unit}</span></>}
        </>
    );
}

/** Vorstand: Abrechnung für alle Parzellen prüfen und die Rechnungen in einem Schritt erstellen. */
export default function AbrechnungTab() {
    const thisYear = new Date().getFullYear();
    const [year, setYear] = useState(thisYear);
    const [preview, setPreview] = useState(null);
    const [error, setError] = useState('');
    const [success, setSuccess] = useState('');
    const [confirming, setConfirming] = useState(false);
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        let cancelled = false;
        setPreview(null);
        setConfirming(false);

        getBillingPreview({ year })
            .then((result) => { if (!cancelled) { setPreview(result); setError(''); } })
            .catch((err) => { if (!cancelled) setError(err.message); });

        return () => { cancelled = true; };
    }, [year]);

    async function handleCreate() {
        setBusy(true);
        setError('');
        setSuccess('');

        try {
            const result = await createBilling({ year });
            setSuccess(`${result.created.length} Rechnungen über ${moneyFormat.format(result.total)} wurden erstellt, die Pächter sind benachrichtigt.`);
            setPreview(await getBillingPreview({ year }));
        } catch (err) {
            setError(err.message);
        } finally {
            setBusy(false);
            setConfirming(false);
        }
    }

    const summary = preview?.summary;

    return (
        <section aria-label="Abrechnung">
            <div className={styles.toolbar}>
                <label className={styles.muted} htmlFor="billing-year">Abrechnungsjahr</label>
                <select id="billing-year" className={styles.select} value={year} onChange={(e) => setYear(Number(e.target.value))}>
                    {[thisYear, thisYear - 1, thisYear - 2].map((y) => <option key={y} value={y}>{y}</option>)}
                </select>
                {preview && (
                    <span className={styles.muted}>
                        Rechnungsdatum {dateFormat.format(new Date(preview.issued_at))} · fällig am {dateFormat.format(new Date(preview.due_at))}
                    </span>
                )}
            </div>

            <Notice type="error">{error}</Notice>
            <Notice type="success">{success}</Notice>

            {!preview && !error && <p className={styles.muted}>Abrechnung wird berechnet …</p>}

            {preview && (
                <>
                    <dl className={styles.summary}>
                        <div><dt>Bereit</dt><dd>{summary.ready}</dd></div>
                        <div><dt>Summe (bereit)</dt><dd>{moneyFormat.format(summary.total)}</dd></div>
                        <div><dt>Bereits abgerechnet</dt><dd>{summary.billed}</dd></div>
                        <div><dt>Unvollständig</dt><dd>{summary.incomplete}</dd></div>
                    </dl>

                    <p className={styles.muted}>
                        Tarife: Pacht {moneyFormat.format(preview.tariffs.pacht_pro_m2)}/m² · Mitgliedsbeitrag {moneyFormat.format(preview.tariffs.mitgliedsbeitrag)} ·
                        Wasser {moneyFormat.format(preview.tariffs.wasser_pro_m3)}/m³ · Strom {moneyFormat.format(preview.tariffs.strom_pro_kwh)}/kWh.
                        Verbrauch = Zählerstand {year} minus Stand des Vorjahres.
                    </p>

                    {preview.parcels.length === 0 && <p className={styles.empty}>Keine verpachteten Parzellen.</p>}

                    {preview.parcels.length > 0 && (
                        <div className={styles.tableWrap}>
                            <table className={styles.table}>
                                <thead>
                                    <tr>
                                        <th>Parzelle</th><th>Pächter</th>
                                        {COLUMNS.map((c) => <th key={c}>{c}</th>)}
                                        <th>Summe</th><th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {preview.parcels.map((row) => (
                                        <tr key={row.parcel_id} className={row.state === 'unvollstaendig' ? styles.rowBlocked : undefined}>
                                            <td><strong>{row.parcel_number}</strong></td>
                                            <td>{row.tenant_name ?? '—'}<br /><span className={styles.muted}>{row.tenant_email}</span></td>
                                            {COLUMNS.map((c) => (
                                                <td key={c}>
                                                    {row.state === 'abgerechnet' ? <span className={styles.muted}>—</span> : <Amount item={row.items.find((i) => i.description === c)} />}
                                                </td>
                                            ))}
                                            <td><strong>{row.state === 'bereit' ? moneyFormat.format(row.total) : '—'}</strong></td>
                                            <td>
                                                <StateBadge state={row.state} />
                                                {row.state === 'bereit' && <><br /><span className={styles.muted}>{row.invoice_number}</span></>}
                                                {row.issues.map((issue) => <div key={issue} className={styles.muted}>{issue}</div>)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}

                    <div className={styles.actions} style={{ marginTop: 20 }}>
                        {confirming ? (
                            <>
                                <span>{summary.ready} Rechnungen über {moneyFormat.format(summary.total)} jetzt erstellen und die Pächter benachrichtigen?</span>
                                <button type="button" className="btn btn--primary btn--sm" disabled={busy} onClick={handleCreate}>Ja, erstellen</button>
                                <button type="button" className="btn btn--outline btn--sm" disabled={busy} onClick={() => setConfirming(false)}>Abbrechen</button>
                            </>
                        ) : (
                            <button type="button" className="btn btn--primary" disabled={summary.ready === 0} onClick={() => setConfirming(true)}>
                                Abrechnung erstellen
                            </button>
                        )}
                        {summary.incomplete > 0 && <span className={styles.muted}>Unvollständige Parzellen werden übersprungen.</span>}
                    </div>
                </>
            )}
        </section>
    );
}
