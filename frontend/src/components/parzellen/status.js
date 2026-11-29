// Status einer Parzelle laut Datenbank (parcels.status) und die Anzeige-Texte dazu.
// Die Farben stehen als CSS-Variablen in pages/parzellen/ParzellenPage.module.css.
export const STATUS_ORDER = ['frei', 'verpachtet', 'gekündigt'];

export const STATUS_LABELS = {
    frei: 'Frei',
    verpachtet: 'Verpachtet',
    gekündigt: 'Gekündigt',
};

export const statusLabel = (status) => STATUS_LABELS[status] ?? status;

// "gekündigt" ist kein gültiger CSS-Klassenname mit Umlaut in allen Tools: für Klassen ASCII-Schlüssel nutzen
export const statusKey = (status) => (status === 'gekündigt' ? 'gekuendigt' : status);
