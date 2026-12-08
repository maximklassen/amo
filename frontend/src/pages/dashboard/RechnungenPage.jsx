import { useEffect, useRef, useState } from 'react';
import { EllipsisVertical, FileDown, Printer } from 'lucide-react';
import { getInvoices, invoicePdfUrl } from '@/api/api.js';
import { useApi } from '@/hooks/useApi.js';
import ModalLayout from '@/components/ui/ModalLayout.jsx';
import DashboardPageHeader from './components/DashboardPageHeader.jsx';

const STATUS_LABELS = { offen: 'Offen', bezahlt: 'Bezahlt', storniert: 'Storniert' };

const dateFormat = new Intl.DateTimeFormat('de-DE');
const moneyFormat = new Intl.NumberFormat('de-DE', { style: 'currency', currency: 'EUR' });
const numberFormat = new Intl.NumberFormat('de-DE', { maximumFractionDigits: 2 });

const formatDate = (date) => dateFormat.format(new Date(date));

function InvoiceMenu({ invoiceId }) {
    const [open, setOpen] = useState(false);
    const ref = useRef(null);

    useEffect(() => {
        if (!open) return;
        const close = (event) => {
            if (!ref.current.contains(event.target)) setOpen(false);
        };
        document.addEventListener('mousedown', close);
        return () => document.removeEventListener('mousedown', close);
    }, [open]);

    return (
        <div className="invoice-menu" ref={ref}>
            <button
                className="invoice-menu__toggle"
                type="button"
                aria-label="Weitere Aktionen"
                aria-expanded={open}
                onClick={() => setOpen(!open)}
            >
                <EllipsisVertical size={20} />
            </button>
            {open && (
                <div className="invoice-menu__list" role="menu" onClick={() => setOpen(false)}>
                    <a href={invoicePdfUrl(invoiceId)} target="_blank" rel="noreferrer" role="menuitem">
                        <Printer size={16} /> Drucken
                    </a>
                    <a href={invoicePdfUrl(invoiceId, { download: 1 })} role="menuitem">
                        <FileDown size={16} /> Als PDF speichern
                    </a>
                </div>
            )}
        </div>
    );
}

function PaymentDetails({ invoice }) {
    const { recipient, bank_name, iban, bic } = invoice.payment;

    if (!iban) return <p>Keine Bankverbindung hinterlegt. Bitte wende dich an den Vorstand.</p>;

    const rows = [
        ['Empfänger', recipient],
        ['Bank', bank_name],
        ['IBAN', iban],
        ['BIC', bic],
        ['Betrag', moneyFormat.format(invoice.total)],
        ['Fällig am', formatDate(invoice.due_at)],
        ['Verwendungszweck', `Rechnung ${invoice.number}`],
    ];

    return (
        <>
            <p>Bitte überweise den Betrag auf folgendes Konto:</p>
            <dl className="payment">
                {rows.map(
                    ([label, value]) =>
                        value && (
                            <div key={label}>
                                <dt>{label}</dt>
                                <dd>{value}</dd>
                            </div>
                        )
                )}
            </dl>
        </>
    );
}

function InvoiceCard({ invoice }) {
    const [payOpen, setPayOpen] = useState(false);

    return (
        <article className="invoice">
            <header className="invoice__header">
                <div>
                    <h3>Rechnung {invoice.number}</h3>
                    <p className="invoice__meta">
                        Parzelle {invoice.parcel_number} · Jahr {invoice.year}
                    </p>
                </div>
                <span className={`invoice__status invoice__status--${invoice.status}`}>
                    {STATUS_LABELS[invoice.status]}
                </span>
            </header>

            <dl className="invoice__dates">
                <div>
                    <dt>Ausgestellt</dt>
                    <dd>{formatDate(invoice.issued_at)}</dd>
                </div>
                <div>
                    <dt>Fällig</dt>
                    <dd>{formatDate(invoice.due_at)}</dd>
                </div>
            </dl>

            <table className="data-table">
                <thead>
                    <tr>
                        <th>Position</th>
                        <th>Menge</th>
                        <th>Einzelpreis</th>
                        <th>Betrag</th>
                    </tr>
                </thead>
                <tbody>
                    {invoice.items.map((item) => (
                        <tr key={item.id}>
                            <td>{item.description}</td>
                            <td>
                                {numberFormat.format(item.quantity)} {item.unit}
                            </td>
                            <td>{moneyFormat.format(item.unit_price)}</td>
                            <td>{moneyFormat.format(item.amount)}</td>
                        </tr>
                    ))}
                </tbody>
                <tfoot>
                    <tr>
                        <th colSpan={3}>Gesamt</th>
                        <td>{moneyFormat.format(invoice.total)}</td>
                    </tr>
                </tfoot>
            </table>

            <footer className="invoice__actions">
                {invoice.status === 'offen' && (
                    <button className="btn btn--primary btn--sm" type="button" onClick={() => setPayOpen(true)}>
                        Bezahlen
                    </button>
                )}
                <InvoiceMenu invoiceId={invoice.id} />
            </footer>

            <ModalLayout isOpen={payOpen} onClose={() => setPayOpen(false)} title={`Rechnung ${invoice.number} bezahlen`}>
                <PaymentDetails invoice={invoice} />
            </ModalLayout>
        </article>
    );
}

/** Alle Rechnungen des angemeldeten Pächters mit Positionen, Zahlungsdaten und PDF-Links. */
export default function RechnungenPage() {
    const { data: invoices = [], loading, error } = useApi(getInvoices);
    return (
        <>
            <DashboardPageHeader title="Rechnungen" subtitle="Deine Rechnungen zum Ansehen, Drucken und als PDF." />
            {loading && <p>Lade Rechnungen …</p>}
            {error && <p className="reading-form__error">{error}</p>}
            {!loading && !error && invoices.length === 0 && <p>Noch keine Rechnungen vorhanden.</p>}
            <div className="invoices">
                {invoices.map((invoice) => (
                    <InvoiceCard key={invoice.id} invoice={invoice} />
                ))}
            </div>
        </>
    );
}
