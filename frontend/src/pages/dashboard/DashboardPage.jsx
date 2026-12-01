import { Link } from 'react-router-dom';
import { getInvoices, getMyMeters } from '../../api/api.js';
import { useApi } from '../../hooks/useApi.js';
import { useNotifications } from '../../hooks/useNotifications.js';
import DashboardPageHeader from './components/DashboardPageHeader.jsx';
import { METER_TYPES, toYearlyConsumption } from './meters.js';

const dateFormat = new Intl.DateTimeFormat('de-DE');
const numberFormat = new Intl.NumberFormat('de-DE', { maximumFractionDigits: 2 });
const moneyFormat = new Intl.NumberFormat('de-DE', { style: 'currency', currency: 'EUR' });

const formatDate = (date) => dateFormat.format(new Date(date));

function OverviewCard({ title, to, loading, error, children }) {
    return (
        <article className="overview-card">
            <h3>{title}</h3>
            <div className="overview-card__body">
                {loading && <p>Lade …</p>}
                {error && <p className="reading-form__error">{error}</p>}
                {!loading && !error && children}
            </div>
            <Link className="overview-card__link" to={to}>
                Alle anzeigen →
            </Link>
        </article>
    );
}

function MetersSummary({ meters }) {
    return (
        <ul className="overview-list">
            {METER_TYPES.map(({ type, title, icon, unit }) => {
                const meter = meters.find((m) => m.type === type);
                if (!meter) return null;
                const last = meter.readings.at(-1);
                const lastYear = toYearlyConsumption(meter.readings).at(-1);

                return (
                    <li key={type}>
                        <span>
                            {icon} {title}
                        </span>
                        <span>
                            {last ? `${numberFormat.format(last.value)} ${unit}` : '–'}
                            {lastYear && (
                                <small>
                                    {' '}
                                    · {lastYear.year}: {numberFormat.format(lastYear.consumption)} {unit}
                                </small>
                            )}
                        </span>
                    </li>
                );
            })}
        </ul>
    );
}

function InvoicesSummary({ invoices }) {
    const open = invoices.filter((i) => i.status === 'offen');
    if (open.length === 0) return <p>Alle Rechnungen bezahlt.</p>;

    const total = open.reduce((sum, i) => sum + i.total, 0);
    const nextDue = open.map((i) => i.due_at).sort()[0];

    return (
        <>
            <p className="overview-card__value">{moneyFormat.format(total)}</p>
            <p>
                {open.length} offen · fällig ab {formatDate(nextDue)}
            </p>
        </>
    );
}

function NotificationsSummary({ data }) {
    const unread = data.notifications.filter((n) => !n.read_at).length;

    return (
        <>
            <p>{unread > 0 ? `${unread} ungelesen` : 'Keine neuen Benachrichtigungen.'}</p>
            {data.reminders.length > 0 && (
                <ul className="overview-list">
                    {data.reminders.slice(0, 3).map((r, i) => (
                        <li key={i} className={r.urgent ? 'overview-list__urgent' : ''}>
                            {r.title}
                        </li>
                    ))}
                </ul>
            )}
        </>
    );
}

export default function DashboardPage() {
    const meters = useApi(getMyMeters);
    const invoices = useApi(getInvoices);
    const notifications = useNotifications();

    return (
        <>
            <DashboardPageHeader title="Übersicht" subtitle="Alles Wichtige zu deinem Garten auf einen Blick." />
            <div className="overview">
                <OverviewCard title="Benachrichtigungen" to="benachrichtigungen" {...notifications}>
                    <NotificationsSummary data={notifications} />
                </OverviewCard>
                <OverviewCard title="Rechnungen" to="rechnungen" {...invoices}>
                    <InvoicesSummary invoices={invoices.data} />
                </OverviewCard>
                <OverviewCard title="Zähler" to="zaehler" {...meters}>
                    <MetersSummary meters={meters.data} />
                </OverviewCard>
            </div>
        </>
    );
}
