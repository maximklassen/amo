import { useSearchParams } from 'react-router-dom';
import MitgliederTab from '@/components/admin/MitgliederTab.jsx';
import RechnungenTab from '@/components/admin/RechnungenTab.jsx';
import AbrechnungTab from '@/components/admin/AbrechnungTab.jsx';
import styles from '@/components/admin/Admin.module.css';

// Vorstandsbereich (Route nur für die Rolle "vorstand", siehe ProtectedRoute in App.jsx).
// Jeder Bereich ist ein Tab; der aktive Tab steht in der URL (?tab=mitglieder), damit Neuladen und Links funktionieren.
const TABS = [
    { key: 'mitglieder', label: 'Mitglieder', component: MitgliederTab },
    { key: 'rechnungen', label: 'Rechnungen', component: RechnungenTab },
    { key: 'abrechnung', label: 'Abrechnung', component: AbrechnungTab },
];

export default function AdminPage() {
    const [params, setParams] = useSearchParams();
    const active = TABS.find((tab) => tab.key === params.get('tab')) ?? TABS[0];
    const Active = active.component;

    return (
        <div className={`container ${styles.page}`}>
            <h1>Verwaltung</h1>

            <div className={styles.tabs} role="tablist" aria-label="Bereiche der Verwaltung">
                {TABS.map((tab) => (
                    <button
                        key={tab.key}
                        type="button"
                        role="tab"
                        aria-selected={tab.key === active.key}
                        className={`${styles.tab} ${tab.key === active.key ? styles.tabActive : ''}`}
                        onClick={() => setParams({ tab: tab.key })}
                    >
                        {tab.label}
                    </button>
                ))}
            </div>

            <div role="tabpanel">
                <Active />
            </div>
        </div>
    );
}
