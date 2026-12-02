// Hilfen für die Warteliste: Anzeige der Wünsche und Abgleich mit einer Parzelle.

export const ENTRY_STATUS_LABELS = {
    wartend: 'Wartend',
    angeboten: 'Angebot offen',
    angenommen: 'Angenommen',
    abgelehnt: 'Abgelehnt',
    zurueckgezogen: 'Zurückgezogen',
};

export const entryStatusLabel = (status) => ENTRY_STATUS_LABELS[status] ?? status;

/** Größenwunsch als Text: "250–400 m²", "ab 250 m²", "bis 400 m²" oder null (egal). */
export function sizeWish(entry) {
    const { pref_min_size: min, pref_max_size: max } = entry;

    if (min != null && max != null) return `${min}–${max} m²`;
    if (min != null) return `ab ${min} m²`;
    if (max != null) return `bis ${max} m²`;

    return null;
}

/** Wünsche, die eine Parzelle nicht erfüllt, z. B. ["zu klein", "kein Wasser"]. Leer = passt. */
export function missingWishes(entry, parcel) {
    const missing = [];

    if (entry.pref_min_size != null && parcel.size_m2 < entry.pref_min_size) missing.push('zu klein');
    if (entry.pref_max_size != null && parcel.size_m2 > entry.pref_max_size) missing.push('zu groß');
    if (entry.wants_water && !parcel.has_water) missing.push('kein Wasser');
    if (entry.wants_power && !parcel.has_power) missing.push('kein Strom');
    if (entry.wants_hut && !parcel.has_hut) missing.push('keine Laube');

    return missing;
}

/** Datum aus der API ("2025-01-10 10:00:00") im deutschen Format. */
export function formatDate(value) {
    const date = new Date(String(value).replace(' ', 'T'));

    return Number.isNaN(date.getTime()) ? String(value) : date.toLocaleDateString('de-DE');
}
