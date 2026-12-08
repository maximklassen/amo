import styles from './LegalPage.module.css';

/** Statische Datenschutzerklärung (öffentlich). */
export default function DatenschutzPage() {
  return (
    <div className={styles.page}>
      <div className={styles.inner}>

        <div className={styles.header}>
          <span className={styles.badge}>Rechtliches</span>
          <h1 className={styles.title}>Datenschutzerklärung</h1>
          <p className={styles.subtitle}>
            Stand: Dezember 2026
          </p>
        </div>

        <div className={styles.content}>

          <section className={styles.section}>
            <h2>1. Verantwortlicher</h2>
            <p>
              Verantwortlich für die Datenverarbeitung auf dieser Plattform ist der
              Kleingartenverein, der ParzellenPlaner betreibt. Bei Fragen zum Datenschutz
              wenden Sie sich bitte an die Vereinsleitung.
            </p>
          </section>

          <section className={styles.section}>
            <h2>2. Welche Daten wir erfassen</h2>
            <p>Bei der Registrierung erfassen wir folgende personenbezogene Daten:</p>
            <ul>
              <li>Vor- und Nachname</li>
              <li>E-Mail-Adresse</li>
              <li>Telefonnummer</li>
              <li>Postadresse (Straße, PLZ, Ort)</li>
              <li>Passwort (verschlüsselt gespeichert)</li>
            </ul>
            <p>
              Im Rahmen der Nutzung der Plattform werden zusätzlich folgende Daten
              gespeichert:
            </p>
            <ul>
              <li>Parzellenzuordnung und Vertragsdaten</li>
              <li>Zählerstände (Strom und Wasser)</li>
              <li>Rechnungen und Zahlungsstatus</li>
              <li>Beiträge auf dem Schwarzen Brett</li>
              <li>Anmeldungen zu Gemeinschaftsarbeiten</li>
            </ul>
          </section>

          <section className={styles.section}>
            <h2>3. Zweck der Datenverarbeitung</h2>
            <p>Wir verarbeiten Ihre Daten ausschließlich für folgende Zwecke:</p>
            <ul>
              <li>Verwaltung der Mitgliedschaft im Kleingartenverein</li>
              <li>Durchführung der Pachtverträge</li>
              <li>Erstellung von Jahresabrechnungen</li>
              <li>Kommunikation innerhalb der Vereinsgemeinschaft</li>
              <li>Organisation von Gemeinschaftsarbeiten</li>
            </ul>
          </section>

          <section className={styles.section}>
            <h2>4. Rechtsgrundlage</h2>
            <p>
              Die Datenverarbeitung erfolgt auf Grundlage von Art. 6 Abs. 1 lit. b DSGVO
              (Vertragserfüllung) sowie Art. 6 Abs. 1 lit. f DSGVO (berechtigte Interessen
              des Vereins an einer ordnungsgemäßen Verwaltung).
            </p>
          </section>

          <section className={styles.section}>
            <h2>5. Datenweitergabe</h2>
            <p>
              Ihre personenbezogenen Daten werden nicht an Dritte weitergegeben. Eine
              Ausnahme besteht nur, wenn wir gesetzlich dazu verpflichtet sind.
            </p>
          </section>

          <section className={styles.section}>
            <h2>6. Datensicherheit</h2>
            <p>
              Alle Passwörter werden mit bcrypt verschlüsselt gespeichert. Die Übertragung
              erfolgt verschlüsselt. Zugriffsrechte sind rollenbasiert geregelt — nur
              autorisierte Personen haben Zugriff auf personenbezogene Daten.
            </p>
          </section>

          <section className={styles.section}>
            <h2>7. Speicherdauer</h2>
            <p>
              Ihre Daten werden gespeichert, solange Ihre Mitgliedschaft im Verein besteht.
              Nach Beendigung der Mitgliedschaft werden die Daten gemäß den gesetzlichen
              Aufbewahrungsfristen (in der Regel 10 Jahre für Buchungsunterlagen) gespeichert
              und anschließend gelöscht.
            </p>
          </section>

          <section className={styles.section}>
            <h2>8. Ihre Rechte</h2>
            <p>Sie haben das Recht auf:</p>
            <ul>
              <li>Auskunft über Ihre gespeicherten Daten (Art. 15 DSGVO)</li>
              <li>Berichtigung unrichtiger Daten (Art. 16 DSGVO)</li>
              <li>Löschung Ihrer Daten (Art. 17 DSGVO)</li>
              <li>Einschränkung der Verarbeitung (Art. 18 DSGVO)</li>
              <li>Datenübertragbarkeit (Art. 20 DSGVO)</li>
              <li>Widerspruch gegen die Verarbeitung (Art. 21 DSGVO)</li>
            </ul>
            <p>
              Zur Ausübung Ihrer Rechte wenden Sie sich bitte an die Vereinsleitung.
              Sie haben außerdem das Recht, sich bei der zuständigen Datenschutzaufsichtsbehörde
              zu beschweren.
            </p>
          </section>

        </div>
      </div>
    </div>
  );
}