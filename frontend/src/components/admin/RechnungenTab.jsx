import { useEffect, useState } from 'react';
import { Check, FileDown, Undo2 } from 'lucide-react';
import { adminInvoicePdfUrl, getAdminInvoices, setInvoiceStatus } from '@/api/api.js';
import Notice from '@/components/shared/Notice/Notice.jsx';
import styles from './Admin.module.css';

const STATUS_FILTERS = [
    { value: '', label: 'Alle Status' },
    { value: 'offen', label: 'Offen' },
    { value: 'ueberfaellig', label: 'Überfällig' },
    { value: 'bezahlt', label: 'Bezahlt' },
    { value: 'storniert', label: 'Storniert' },
];

const dateFormat = new Intl.DateTimeFormat('de-DE');
const moneyFormat = new Intl.NumberFormat('de-DE', { style: 'currency', currency: 'EUR' });
const formatDate = (date) => dateFormat.format(new Date(date));

/** Status einer Rechnung als farbiges Badge (überfällige offene Rechnungen werden hervorgehoben). */
function StatusBadge({ invoice }) {
    if (invoice.overdue) return <span className={`${styles.badge} ${styles.badgeBlocked}`}>Überfällig</span>;
    if (invoice.status === 'bezahlt') return <span className={`${styles.badge} ${styles.badgeActive}`}>Bezahlt</span>;
    if (invoice.status === 'storniert') return <span className={`${styles.badge} ${styles.badgeNeutral}`}>Storniert</span>;
    return <span className={`${styles.badge} ${styles.badgeOpen}`}>Offen</span>;
}

/** Vorstand: alle Rechnungen, Filter, als bezahlt markieren (oder zurücknehmen), PDF. */
export default function RechnungenTab() {
    const [data, setData] = useState(null);
    const [error, setError] = useState('');
    const [success, setSuccess] = useState('');
    const [status, setStatus] = useState('offen');
    const [year, setYear] = useState('');
    const [search, setSearch] = useState('');
    const [query, setQuery] = useState('');
    const [busyId, setBusyId] = useState(null);

    useEffect(() => {
        const timer = setTimeout(() => setQuery(search.trim()), 300);
        return () => clearTimeout(timer);
    }, [search]);

    useEffect(() => {
        let cancelled = false;

        getAdminInvoices({ status, year, search: query })
            .then((result) => { if (!cancelled) { setData(result); setError(''); } })
            .catch((err) => { if (!cancelled) setError(err.message); });

        return () => { cancelled = true; };
    }, [status, year, query]);

    async function changeStatus(invoice, newStatus) {
        setBusyId(invoice.id);
        setError('');
        setSuccess('');

        try {
            const updated = await setInvoiceStatus(invoice.id, newStatus);
            // Die Liste neu laden: Summen und Filter (z. B. "Offen") ändern sich durch die Statusänderung
            setData(await getAdminInvoices({ status, year, search: query }));
            setSuccess(newStatus === 'bezahlt'
                ? `Rechnung ${updated.number} wurde als bezahlt markiert.`
                : `Rechnung ${updated.number} ist wieder offen.`);
        } catch (err) {
            setError(err.message);
        } finally {
            setBusyId(null);
        }
    }

    const invoices = data?.invoices;
    const summary = data?.summary;

    return (
        <section aria-label="Rechnungen">
            <div className={styles.toolbar}>
                <input
                    type="search" className={styles.search} placeholder="Nummer, Name oder Parzelle suchen …"
                    aria-label="Rechnungen suchen" value={search} maxLength={100}
                    onChange={(e) => setSearch(e.target.value)}
                />
                <select className={styles.select} aria-label="Nach Status filtern" value={status} onChange={(e) => setStatus(e.target.value)}>
                    {STATUS_FILTERS.map((f) => <option key={f.value} value={f.value}>{f.label}</option>)}
                </select>
                <input
                    type="number" className={`${styles.select} ${styles.year}`} placeholder="Jahr" aria-label="Nach Jahr filtern"
                    min="2000" max="2100" value={year} onChange={(e) => setYear(e.target.value)}
                />
            </div>

            <Notice type="error">{error}</Notice>
            <Notice type="success">{success}</Notice>

            {summary && (
                <dl className={styles.summary}>
                    <div><dt>Rechnungen</dt><dd>{summary.count}</dd></div>
                    <div><dt>Offen</dt><dd>{moneyFormat.format(summary.open_total)}</dd></div>
                    <div><dt>davon überfällig</dt><dd>{moneyFormat.format(summary.overdue_total)}</dd></div>
                    <div><dt>Bezahlt</dt><dd>{moneyFormat.format(summary.paid_total)}</dd></div>
                </dl>
            )}

            {!data && !error && <p className={styles.muted}>Rechnungen werden geladen …</p>}
            {invoices && invoices.length === 0 && <p className={styles.empty}>Keine Rechnungen gefunden.</p>}

            {invoices && invoices.length > 0 && (
                <div className={styles.tableWrap}>
                    <table className={styles.table}>
                        <thead>
                            <tr>
                                <th>Rechnung</th><th>Pächter</th><th>Fällig</th><th>Betrag</th><th>Status</th>
                                <th><span className={styles.srOnly}>Aktion</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            {invoices.map((inv) => {
                                const busy = busyId === inv.id;

                                return (
                                    <tr key={inv.id} className={inv.overdue ? styles.rowBlocked : undefined}>
                                        <td><strong>{inv.number}</strong><br /><span className={styles.muted}>Parzelle {inv.parcel_number} · {inv.year}</span></td>
                                        <td>{inv.tenant_name ?? '—'}<br /><span className={styles.muted}>{inv.tenant_email}</span></td>
                                        <td>{formatDate(inv.due_at)}{inv.paid_at && <><br /><span className={styles.muted}>bezahlt {formatDate(inv.paid_at)}</span></>}</td>
                                        <td>{moneyFormat.format(inv.total)}</td>
                                        <td><StatusBadge invoice={inv} /></td>
                                        <td>
                                            <div className={styles.actions}>
                                                {inv.status === 'offen' && (
                                                    <button type="button" className="btn btn--primary btn--sm" disabled={busy} onClick={() => changeStatus(inv, 'bezahlt')}>
                                                        <Check size={16} aria-hidden="true" /> Bezahlt
                                                    </button>
                                                )}
                                                {inv.status === 'bezahlt' && (
                                                    <button type="button" className="btn btn--outline btn--sm" disabled={busy} onClick={() => changeStatus(inv, 'offen')}>
                                                        <Undo2 size={16} aria-hidden="true" /> Zurücknehmen
                                                    </button>
                                                )}
                                                <a className="btn btn--outline btn--sm" href={adminInvoicePdfUrl(inv.id, { download: 1 })}>
                                                    <FileDown size={16} aria-hidden="true" /> PDF
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>
            )}
        </section>
    );
}
