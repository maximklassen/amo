import { Droplets, Zap, Home } from 'lucide-react';
import { sizeWish } from './wishes.js';
import styles from './Warteliste.module.css';

/** Wünsche eines Eintrags als kleine Chips (Größe, Wasser, Strom, Laube). */
export default function Wunschliste({ entry }) {
    const size = sizeWish(entry);
    const chips = [
        size && { key: 'size', label: size },
        entry.wants_water && { key: 'water', label: 'Wasser', icon: Droplets },
        entry.wants_power && { key: 'power', label: 'Strom', icon: Zap },
        entry.wants_hut && { key: 'hut', label: 'Laube', icon: Home },
    ].filter(Boolean);

    if (chips.length === 0) return <span className={styles.muted}>keine besonderen Wünsche</span>;

    return (
        <ul className={styles.chips}>
            {chips.map(({ key, label, icon: Icon }) => (
                <li key={key} className={styles.chip}>
                    {Icon && <Icon size={14} aria-hidden="true" />}
                    {label}
                </li>
            ))}
        </ul>
    );
}
