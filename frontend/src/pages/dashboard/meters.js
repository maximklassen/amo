export const METER_TYPES = [
    { type: 'strom', title: 'Strom', icon: '⚡', unit: 'kWh' },
    { type: 'wasser', title: 'Wasser', icon: '💧', unit: 'm³' },
];

// Verbrauch je Jahr: jeder Zeitraum zwischen zwei Ständen zählt zum Jahr seines Enddatums
export function toYearlyConsumption(readings) {
    const years = [];
    readings.slice(1).forEach((reading, i) => {
        const year = reading.read_at.slice(0, 4);
        const consumption = reading.value - readings[i].value;
        const last = years.at(-1);

        if (last?.year === year) {
            last.to = reading.read_at;
            last.consumption += consumption;
        } else {
            years.push({ year, from: readings[i].read_at, to: reading.read_at, consumption });
        }
    });
    return years;
}
