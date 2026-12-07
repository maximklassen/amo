import { Link } from 'react-router-dom';
import { getInvoices, getMyMeters, getMyWorkHours } from '@/api/api.js';
import { useApi } from '@/hooks/useApi.js';
import { useNotifications } from '@/hooks/useNotifications.js';
import DashboardPageHeader from './components/DashboardPageHeader.jsx';
import { METER_TYPES, toYearlyConsumption } from './meters.js';

// Übersicht "Mein Garten" für Pächter und Vorstand: Arbeitsstunden, Zähler, Rechnungen und Benachrichtigungen als Karten.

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
            {to && (
                <Link className="overview-card__link" to={to}>
                    Alle anzeigen →
                </Link>
            )}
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
    const reminders = data.reminders.filter((r) => !r.read);
    const unread = data.notifications.filter((n) => !n.read_at);
    const items = [...reminders.slice(0, 3), ...unread.slice(0, 3)];

    return (
        <>
            <p>{data.count > 0 ? `${data.count} ungelesen` : 'Keine neuen Benachrichtigungen.'}</p>
            {items.length > 0 && (
                <div className="notifications notifications--compact">
                    {items.map((item, i) => (
                        <button
                            key={i}
                            type="button"
                            className={
                                item.id
                                    ? 'notification notification--unread'
                                    : `reminder ${item.urgent ? 'reminder--urgent' : ''}`
                            }
                            onClick={() => data.openItem({ ...item, link: item.link ?? '/mein-garten/benachrichtigungen' })}
                        >
                            <strong>{item.title}</strong>
                        </button>
                    ))}
                </div>
            )}
        </>
    );
}

function WorkHoursSummary({ data }) {
    const done = data.hours >= data.required;
    const percent = data.required > 0 ? Math.min(100, (data.hours / data.required) * 100) : 100;

    return (
        <>
            <p className="overview-card__value">
                {numberFormat.format(data.hours)} / {numberFormat.format(data.required)} <small>Std.</small>
            </p>
            <div
                className="progress"
                role="progressbar"
                aria-valuemin={0}
                aria-valuemax={data.required}
                aria-valuenow={data.hours}
                aria-label={`Pflichtstunden ${data.year}`}
            >
                <div className={`progress__bar ${done ? 'progress__bar--done' : ''}`} style={{ width: `${percent}%` }} />
            </div>
            <p>{done ? 'Erledigt, danke!' : `Noch ${numberFormat.format(data.required - data.hours)} Stunden offen.`}</p>
        </>
    );
}

export default function DashboardPage() {
    const workHours = useApi(getMyWorkHours);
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
                <OverviewCard title={`Pflichtstunden ${new Date().getFullYear()}`} {...workHours}>
                    <WorkHoursSummary data={workHours.data} />
                </OverviewCard>
            </div>
        </>
    );
}
