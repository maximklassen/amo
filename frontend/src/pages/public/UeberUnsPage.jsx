import { Users, Leaf, Calendar, Shield } from 'lucide-react';
import styles from './UeberUnsPage.module.css';

const WERTE = [
  {
    icon: <Leaf size={28} strokeWidth={1.75} />,
    title: 'Nachhaltigkeit',
    text: 'Wir fördern ökologisches Gärtnern und einen bewussten Umgang mit Ressourcen.',
  },
  {
    icon: <Users size={28} strokeWidth={1.75} />,
    title: 'Gemeinschaft',
    text: 'Gemeinsam erreichen wir mehr. Unser Verein lebt von der aktiven Beteiligung aller Mitglieder.',
  },
  {
    icon: <Calendar size={28} strokeWidth={1.75} />,
    title: 'Organisation',
    text: 'Transparente Verwaltung, klare Prozesse und digitale Werkzeuge für einen reibungslosen Ablauf.',
  },
  {
    icon: <Shield size={28} strokeWidth={1.75} />,
    title: 'Verlässlichkeit',
    text: 'Faire Regeln, klare Verantwortung und gegenseitiger Respekt bilden die Grundlage unserer Zusammenarbeit.',
  },
];

const TEAM = [
  {
    initials: 'KM',
    name: 'Klaus Meier',
    role: '1. Vorsitzender',
    text: 'Klaus leitet den Verein seit 2018 und setzt sich für eine moderne, digitale Vereinsverwaltung ein.',
  },
  {
    initials: 'AS',
    name: 'Anna Schulz',
    role: 'Schatzmeisterin',
    text: 'Anna kümmert sich um die Finanzen des Vereins und erstellt die jährlichen Abrechnungen.',
  },
  {
    initials: 'PW',
    name: 'Peter Wagner',
    role: 'Schriftführer',
    text: 'Peter dokumentiert alle Vereinsbeschlüsse und koordiniert die Kommunikation mit den Mitgliedern.',
  },
];

export default function UeberUnsPage() {
  return (
    <div className={styles.page}>

      {/* Hero */}
      <section className={styles.hero}>
        <div className={styles.heroInner}>
          <span className={styles.badge}>Über uns</span>
          <h1 className={styles.heroTitle}>
            Gemeinsam grün seit <span className={styles.accent}>1952</span>
          </h1>
          <p className={styles.heroText}>
            ParzellenPlaner ist die digitale Heimat unseres Kleingartenvereins.
            Wir verbinden Tradition mit moderner Technologie — für eine bessere
            Gemeinschaft und einfachere Verwaltung.
          </p>
        </div>
      </section>

      {/* Geschichte */}
      <section className={styles.section}>
        <div className={styles.sectionInner}>
          <div className={styles.twoCol}>
            <div>
              <h2 className={styles.sectionTitle}>Unsere Geschichte</h2>
              <p>
                Gegründet im Jahr 1952, blickt unser Kleingartenverein auf über
                70 Jahre Geschichte zurück. Was einst als kleines Gemeinschaftsprojekt
                begann, ist heute ein lebendiger Verein mit über 120 Parzellen und
                mehr als 300 aktiven Mitgliedern.
              </p>
              <p className={styles.mt}>
                Mit ParzellenPlaner haben wir den nächsten Schritt in die Zukunft
                gemacht: Die gesamte Verwaltung — von der Warteliste bis zur
                Jahresabrechnung — ist jetzt digital und transparent für alle Mitglieder.
              </p>
            </div>
            <div className={styles.statsBox}>
              <div className={styles.statItem}>
                <span className={styles.statNumber}>1952</span>
                <span className={styles.statLabel}>Gründungsjahr</span>
              </div>
              <div className={styles.statDivider} />
              <div className={styles.statItem}>
                <span className={styles.statNumber}>120+</span>
                <span className={styles.statLabel}>Parzellen</span>
              </div>
              <div className={styles.statDivider} />
              <div className={styles.statItem}>
                <span className={styles.statNumber}>300+</span>
                <span className={styles.statLabel}>Mitglieder</span>
              </div>
            </div>
          </div>
        </div>
      </section>

      {/* Werte */}
      <section className={`${styles.section} ${styles.sectionGray}`}>
        <div className={styles.sectionInner}>
          <h2 className={`${styles.sectionTitle} ${styles.centered}`}>
            Unsere Werte
          </h2>
          <p className={`${styles.sectionText} ${styles.centered}`}>
            Diese Grundsätze leiten unser Handeln als Gemeinschaft.
          </p>
          <div className={styles.werteGrid}>
            {WERTE.map((w) => (
              <div key={w.title} className={styles.werteCard}>
                <div className={styles.werteIcon}>{w.icon}</div>
                <h3 className={styles.werteTitle}>{w.title}</h3>
                <p className={styles.werteText}>{w.text}</p>
              </div>
            ))}
          </div>
        </div>
      </section>

      {/* Team */}
      <section className={styles.section}>
        <div className={styles.sectionInner}>
          <h2 className={`${styles.sectionTitle} ${styles.centered}`}>
            Der Vorstand
          </h2>
          <p className={`${styles.sectionText} ${styles.centered}`}>
            Diese Personen führen den Verein und stehen für Ihre Fragen zur Verfügung.
          </p>
          <div className={styles.teamGrid}>
            {TEAM.map((m) => (
              <div key={m.name} className={styles.teamCard}>
                <div className={styles.teamAvatar}>{m.initials}</div>
                <h3 className={styles.teamName}>{m.name}</h3>
                <span className={styles.teamRole}>{m.role}</span>
                <p className={styles.teamText}>{m.text}</p>
              </div>
            ))}
          </div>
        </div>
      </section>

    </div>
  );
}