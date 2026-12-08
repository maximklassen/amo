import { useState } from 'react';
import { useLocation, useNavigate } from 'react-router-dom';
import { CheckCircle2 } from 'lucide-react';
import { acceptRules } from '@/api/api.js';
import { useAuth } from '@/hooks/useAuth.js';
import Notice from '@/components/shared/Notice/Notice.jsx';
import styles from './RegelnPage.module.css';
import { mustAcceptRules } from './rules.js';

// Gartenordnung: öffentlich lesbar. Pächter ohne Bestätigung werden von ProtectedRoute hierher geleitet
// und müssen die Regeln einmal akzeptieren (POST /api/auth/regeln), danach geht es zur ursprünglichen Seite weiter.
const SECTIONS = [
    {
        title: '1. Kleingärtnerische Nutzung',
        rules: [
            'Mindestens ein Drittel der Gartenfläche dient dem Anbau von Obst, Gemüse und Kräutern für den Eigenbedarf.',
            'Der Garten darf nicht gewerblich genutzt und nicht dauerhaft bewohnt werden.',
            'Eine Unterverpachtung oder Weitergabe an Dritte ist nicht erlaubt.',
        ],
    },
    {
        title: '2. Laube und bauliche Anlagen',
        rules: [
            'Die Laube darf höchstens 24 m² Grundfläche einschließlich überdachtem Freisitz haben.',
            'Neu- und Umbauten, Gewächshäuser und Teiche ab 2 m² brauchen die vorherige Zustimmung des Vorstands.',
            'Feuerstellen und Grills nur in sicherem Abstand zu Lauben und Hecken.',
        ],
    },
    {
        title: '3. Ruhezeiten',
        rules: [
            'Mittagsruhe von 13 bis 15 Uhr, Nachtruhe von 22 bis 7 Uhr.',
            'An Sonn- und Feiertagen keine lärmenden Arbeiten (Rasenmäher, Häcksler, Motorsägen).',
            'Radios und Musik nur in Zimmerlautstärke.',
        ],
    },
    {
        title: '4. Hecken, Wege und Grenzen',
        rules: [
            'Hecken an den Wegen werden höchstens 1,25 m hoch gehalten und bis Ende November geschnitten.',
            'Die angrenzenden Wege bis zur Wegmitte sind sauber und frei von Unkraut zu halten.',
            'Bäume müssen mindestens 2 m Abstand zur Nachbargrenze haben; Waldbäume sind nicht erlaubt.',
        ],
    },
    {
        title: '5. Wasser und Strom',
        rules: [
            'Wasser sparsam verwenden; Zählerstände werden einmal im Jahr im Portal erfasst.',
            'Vor dem ersten Frost ist die Wasserleitung der Parzelle zu entleeren.',
            'Schäden an Leitungen und Zählern sind dem Vorstand sofort zu melden.',
        ],
    },
    {
        title: '6. Abfall und Pflanzenschutz',
        rules: [
            'Gartenabfälle werden kompostiert; Haus- und Sperrmüll gehören nicht in die Anlage.',
            'Kein Verbrennen von Abfällen.',
            'Chemische Pflanzenschutz- und Unkrautmittel sind zu vermeiden; Herbizide auf Wegen sind verboten.',
        ],
    },
    {
        title: '7. Gemeinschaftsarbeit',
        rules: [
            'Jede Parzelle leistet die vom Vorstand festgelegten Pflichtstunden im Jahr.',
            'Nicht geleistete Stunden werden mit der Jahresabrechnung in Rechnung gestellt.',
            'Vereinsgeräte werden über den Geräteverleih gebucht und sauber zurückgegeben.',
        ],
    },
    {
        title: '8. Tiere',
        rules: [
            'Hunde sind in der Anlage an der Leine zu führen; Hinterlassenschaften sind zu entfernen.',
            'Die Haltung von Nutztieren ist nicht erlaubt.',
            'Nistkästen und Insektenhotels sind ausdrücklich erwünscht.',
        ],
    },
];

export default function RegelnPage() {
    const { user, setCurrentUser } = useAuth();
    const navigate = useNavigate();
    const location = useLocation();
    const [error, setError] = useState('');
    const [saving, setSaving] = useState(false);

    async function handleAccept() {
        setSaving(true);
        setError('');
        try {
            const { user: updated } = await acceptRules();
            setCurrentUser(updated);
            navigate(location.state?.from?.pathname ?? '/mein-garten', { replace: true });
        } catch (err) {
            setError(err.message);
            setSaving(false);
        }
    }

    return (
        <div className={styles.page}>
            <header>
                <h1 className={styles.title}>Gartenordnung</h1>
                <p>Regeln für ein gutes Miteinander in unserer Anlage.</p>
            </header>

            {mustAcceptRules(user) && (
                <p className={styles.intro}>
                    Bevor du den Mitgliederbereich nutzen kannst, lies bitte die Gartenordnung und stimme ihr unten zu.
                </p>
            )}

            <div className={styles.sections}>
                {SECTIONS.map((section) => (
                    <section key={section.title} className={styles.section}>
                        <h2>{section.title}</h2>
                        <ul>
                            {section.rules.map((rule) => (
                                <li key={rule}>{rule}</li>
                            ))}
                        </ul>
                    </section>
                ))}
            </div>

            {user?.rules_accepted_at && (
                <p className={styles.accepted}>
                    <CheckCircle2 size={18} aria-hidden="true" />
                    Du hast der Gartenordnung am {new Date(user.rules_accepted_at.replace(' ', 'T')).toLocaleDateString('de-DE')} zugestimmt.
                </p>
            )}

            {mustAcceptRules(user) && (
                <div className={styles.accept}>
                    <Notice type="error">{error}</Notice>
                    <button className="btn btn--primary" type="button" onClick={handleAccept} disabled={saving}>
                        {saving ? 'Wird gespeichert …' : 'Ich habe die Gartenordnung gelesen und stimme zu'}
                    </button>
                </div>
            )}
        </div>
    );
}
