import { useLayoutEffect, useRef, useState } from 'react';
import { statusKey, statusLabel } from './status.js';
import styles from './ParzellenKarte.module.css';

const DEFAULT_VIEWBOX = '0 0 440 240';
const PADDING = 12;

/**
 * Lageplan als SVG: jede Parzelle ist ein <path> aus der Datenbank (parcels.svg_path).
 * Farbe nach Status, eigene Parzelle (is_mine) hervorgehoben, Klick oder Enter/Leertaste wählt aus.
 * Ausschnitt (viewBox) und Position der Nummern werden aus den tatsächlichen Formen berechnet,
 * so passt die Karte auch, wenn der Vorstand später Parzellen hinzufügt.
 */
export default function ParzellenKarte({ parcels, selectedId, onSelect }) {
    const groupRef = useRef(null);
    const [layout, setLayout] = useState({ viewBox: DEFAULT_VIEWBOX, labels: {} });

    useLayoutEffect(() => {
        const group = groupRef.current;
        if (!group || parcels.length === 0) return;

        const box = group.getBBox();
        const labels = {};

        group.querySelectorAll('path[data-id]').forEach((shape) => {
            const b = shape.getBBox();
            labels[shape.dataset.id] = { x: b.x + b.width / 2, y: b.y + b.height / 2 };
        });

        setLayout({
            viewBox: `${box.x - PADDING} ${box.y - PADDING} ${box.width + 2 * PADDING} ${box.height + 2 * PADDING}`,
            labels,
        });
    }, [parcels]);

    const selected = parcels.find((parcel) => parcel.id === selectedId);

    const handleKeyDown = (event, parcel) => {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            onSelect(parcel.id);
        }
    };

    return (
        <svg
            className={styles.map}
            viewBox={layout.viewBox}
            role="group"
            aria-label="Lageplan der Parzellen"
        >
            <g ref={groupRef}>
                {parcels.map((parcel) => {
                    const key = statusKey(parcel.status);
                    const isSelected = parcel.id === selectedId;

                    return (
                        <path
                            key={parcel.id}
                            data-id={parcel.id}
                            d={parcel.svg_path}
                            className={`${styles.parcel} ${styles[`status_${key}`] ?? ''} ${parcel.is_mine ? styles.mine : ''}`}
                            tabIndex={0}
                            role="button"
                            aria-pressed={isSelected}
                            aria-label={`Parzelle ${parcel.number}, ${statusLabel(parcel.status)}${parcel.is_mine ? ', deine Parzelle' : ''}`}
                            onClick={() => onSelect(parcel.id)}
                            onKeyDown={(event) => handleKeyDown(event, parcel)}
                        />
                    );
                })}
            </g>

            {/* Auswahl-Rahmen liegt über allen Formen, sonst würden ihn Nachbarn teilweise verdecken */}
            {selected && <path d={selected.svg_path} className={styles.selection} />}

            {parcels.map((parcel) => {
                const position = layout.labels[parcel.id];
                if (!position) return null;

                return (
                    <text
                        key={parcel.id}
                        x={position.x}
                        y={position.y}
                        textAnchor="middle"
                        dominantBaseline="central"
                        className={`${styles.label} ${styles[`label_${statusKey(parcel.status)}`] ?? ''}`}
                    >
                        {parcel.number}
                    </text>
                );
            })}
        </svg>
    );
}
