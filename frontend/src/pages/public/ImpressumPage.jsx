import styles from './LegalPage.module.css';

/** Statisches Impressum (öffentlich). */
export default function ImpressumPage() {
  return (
    <div className={styles.page}>
      <div className={styles.inner}>

        <div className={styles.header}>
          <span className={styles.badge}>Rechtliches</span>
          <h1 className={styles.title}>Impressum</h1>
          <p className={styles.subtitle}>
            Angaben gemäß § 5 TMG
          </p>
        </div>

        <div className={styles.content}>

          <section className={styles.section}>
            <h2>Betreiber</h2>
            <p>
              Kleingartenverein ParzellenPlaner e.V.<br />
              Gartenstraße 1<br />
              30159 Hannover<br />
              Deutschland
            </p>
          </section>

          <section className={styles.section}>
            <h2>Kontakt</h2>
            <p>
              E-Mail: info@parzellenplaner.de<br />
              Telefon: +49 511 123 456 78
            </p>
          </section>

          <section className={styles.section}>
            <h2>Vertreten durch</h2>
            <p>
              Der Vorstand des Kleingartenvereins ParzellenPlaner e.V.<br />
              1. Vorsitzender: Klaus Meier
            </p>
          </section>

          <section className={styles.section}>
            <h2>Registereintrag</h2>
            <p>
              Eingetragen im Vereinsregister beim Amtsgericht Hannover<br />
              Registernummer: VR 12345
            </p>
          </section>

          <section className={styles.section}>
            <h2>Haftungsausschluss</h2>
            <p>
              Die Inhalte dieser Plattform wurden mit größter Sorgfalt erstellt.
              Für die Richtigkeit, Vollständigkeit und Aktualität der Inhalte
              übernehmen wir jedoch keine Gewähr. Als Diensteanbieter sind wir gemäß
              § 7 Abs. 1 TMG für eigene Inhalte auf diesen Seiten nach den allgemeinen
              Gesetzen verantwortlich.
            </p>
          </section>

          <section className={styles.section}>
            <h2>Urheberrecht</h2>
            <p>
              Die durch die Betreiber erstellten Inhalte und Werke auf dieser Plattform
              unterliegen dem deutschen Urheberrecht. Die Vervielfältigung, Bearbeitung,
              Verbreitung und jede Art der Verwertung außerhalb der Grenzen des
              Urheberrechts bedürfen der schriftlichen Zustimmung des jeweiligen Autors
              bzw. Erstellers.
            </p>
          </section>

        </div>
      </div>
    </div>
  );
}