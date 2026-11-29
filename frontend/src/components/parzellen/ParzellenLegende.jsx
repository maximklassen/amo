import { STATUS_ORDER, statusKey, statusLabel } from './status.js';
import styles from './ParzellenLegende.module.css';

/** Legende zur Karte: Farbe je Status mit Anzahl, bei angemeldeten Benutzern zusätzlich "Meine Parzelle". */
export default function ParzellenLegende({ parcels, showMine }) {
    const count = (status) => parcels.filter((parcel) => parcel.status === status).length;

    return (
        <ul className={styles.legend} aria-label="Legende">
            {STATUS_ORDER.map((status) => (
                <li key={status} className={styles.item}>
                    <span className={`${styles.swatch} ${styles[`swatch_${statusKey(status)}`]}`} aria-hidden="true" />
                    <span>{statusLabel(status)}</span>
                    <span className={styles.count}>{count(status)}</span>
                </li>
            ))}
            {showMine && (
                <li className={styles.item}>
                    <span className={`${styles.swatch} ${styles.swatchMine}`} aria-hidden="true" />
                    <span>Meine Parzelle</span>
                </li>
            )}
        </ul>
    );
}
