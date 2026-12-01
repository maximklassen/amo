import { Droplets, Zap, Home, Check, X, MousePointerClick, User } from 'lucide-react';
import { statusKey, statusLabel } from './status.js';
import ParzellenNachricht from './ParzellenNachricht.jsx';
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

/**
 * Detailkarte zur gewählten Parzelle: Nummer, Größe, Wasser/Strom/Laube und Status.
 * `showTenant` (nur Vorstand, Daten aus ?full=true): zeigt zusätzlich den Pächter und das Formular
 * für eine Benachrichtigung an ihn.
 */
export default function ParzellenDetail({ parcel, showTenant = false }) {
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
                <span className={`${styles.status} ${styles[`status_${statusKey(parcel.status)}`] ?? ''}`}>
                    {statusLabel(parcel.status)}
                </span>
            </header>

            {parcel.is_mine && <p className={styles.mine}>Das ist deine Parzelle.</p>}

            <dl className={styles.size}>
                <dt>Größe</dt>
                <dd>{parcel.size_m2} m²</dd>
            </dl>

            <ul className={styles.features}>
                <Feature icon={Droplets} label="Wasser" available={parcel.has_water} />
                <Feature icon={Zap} label="Strom" available={parcel.has_power} />
                <Feature icon={Home} label="Laube" available={parcel.has_hut} />
            </ul>

            {showTenant && (
                <div className={styles.tenant}>
                    <User size={18} strokeWidth={2} aria-hidden="true" />
                    <span>Pächter: <strong>{parcel.tenant ? parcel.tenant.name : 'keiner'}</strong></span>
                </div>
            )}

            {showTenant && <ParzellenNachricht key={parcel.id} parcel={parcel} />}
        </aside>
    );
}
