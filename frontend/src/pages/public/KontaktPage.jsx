import { useState } from 'react';
import { Mail, Phone, MapPin, Clock, Send, Leaf } from 'lucide-react';
import styles from './KontaktPage.module.css';

const KONTAKT_INFO = [
  {
    icon: <Mail size={22} strokeWidth={1.75} />,
    label: 'E-Mail',
    value: 'info@parzellenplaner.de',
    link: 'mailto:info@parzellenplaner.de',
  },
  {
    icon: <Phone size={22} strokeWidth={1.75} />,
    label: 'Telefon',
    value: '+49 511 123 456 78',
    link: 'tel:+4951112345678',
  },
  {
    icon: <MapPin size={22} strokeWidth={1.75} />,
    label: 'Adresse',
    value: 'Gartenstraße 1, 30159 Hannover',
    link: null,
  },
  {
    icon: <Clock size={22} strokeWidth={1.75} />,
    label: 'Sprechzeiten',
    value: 'Mo & Mi: 17:00 – 19:00 Uhr',
    link: null,
  },
];

export default function KontaktPage() {
  const [formData, setFormData] = useState({
    name: '', email: '', betreff: '', nachricht: '',
  });
  const [sent, setSent]     = useState(false);
  const [loading, setLoading] = useState(false);

  const handleChange = (e) => {
    const { name, value } = e.target;
    setFormData((prev) => ({ ...prev, [name]: value }));
  };

  const handleSubmit = (e) => {
    e.preventDefault();
    setLoading(true);

    // Simulation — später durch echten API-Aufruf ersetzen
    setTimeout(() => {
      setSent(true);
      setLoading(false);
    }, 800);
  };

  return (
    <div className={styles.page}>

      {/* Hero */}
      <section className={styles.hero}>
        <div className={styles.heroInner}>
          <span className={styles.badge}>Kontakt</span>
          <h1 className={styles.heroTitle}>Wir sind für Sie da</h1>
          <p className={styles.heroText}>
            Haben Sie Fragen zu Ihrer Parzelle, zur Mitgliedschaft oder zur
            Plattform? Schreiben Sie uns — wir antworten so schnell wie möglich.
          </p>
        </div>
      </section>

      {/* Inhalt */}
      <section className={styles.section}>
        <div className={styles.inner}>

          {/* Kontaktinformationen */}
          <div className={styles.infoCol}>
            <h2 className={styles.infoTitle}>Kontaktinformationen</h2>
            <p className={styles.infoText}>
              Erreichen Sie uns per E-Mail, Telefon oder besuchen Sie uns
              während unserer Sprechzeiten im Vereinsheim.
            </p>

            <div className={styles.infoList}>
              {KONTAKT_INFO.map((item) => (
                <div key={item.label} className={styles.infoItem}>
                  <div className={styles.infoIcon}>{item.icon}</div>
                  <div>
                    <span className={styles.infoLabel}>{item.label}</span>
                    {item.link ? (
                      <a href={item.link} className={styles.infoValue}>
                        {item.value}
                      </a>
                    ) : (
                      <span className={styles.infoValue}>{item.value}</span>
                    )}
                  </div>
                </div>
              ))}
            </div>

            <div className={styles.vereinsheim}>
              <Leaf size={18} />
              <p>
                Das Vereinsheim befindet sich am Haupteingang des Kleingartens.
                Parkplätze sind vorhanden.
              </p>
            </div>
          </div>

          {/* Kontaktformular */}
          <div className={styles.formCol}>
            {sent ? (
              <div className={styles.successBox}>
                <div className={styles.successIcon}>✅</div>
                <h3>Nachricht gesendet!</h3>
                <p>
                  Vielen Dank für Ihre Nachricht. Wir melden uns
                  schnellstmöglich bei Ihnen.
                </p>
              </div>
            ) : (
              <>
                <h2 className={styles.formTitle}>Nachricht senden</h2>
                <form
                  onSubmit={handleSubmit}
                  className={styles.form}
                  noValidate
                >
                  <div className={styles.formRow}>
                    <div className={styles.formGroup}>
                      <label htmlFor="name">Name *</label>
                      <input
                        id="name"
                        name="name"
                        type="text"
                        placeholder="Ihr Name"
                        value={formData.name}
                        onChange={handleChange}
                        required
                        className={styles.input}
                      />
                    </div>
                    <div className={styles.formGroup}>
                      <label htmlFor="email">E-Mail *</label>
                      <input
                        id="email"
                        name="email"
                        type="email"
                        placeholder="ihre@email.de"
                        value={formData.email}
                        onChange={handleChange}
                        required
                        className={styles.input}
                      />
                    </div>
                  </div>

                  <div className={styles.formGroup}>
                    <label htmlFor="betreff">Betreff *</label>
                    <input
                      id="betreff"
                      name="betreff"
                      type="text"
                      placeholder="Worum geht es?"
                      value={formData.betreff}
                      onChange={handleChange}
                      required
                      className={styles.input}
                    />
                  </div>

                  <div className={styles.formGroup}>
                    <label htmlFor="nachricht">Nachricht *</label>
                    <textarea
                      id="nachricht"
                      name="nachricht"
                      rows={6}
                      placeholder="Ihre Nachricht an uns..."
                      value={formData.nachricht}
                      onChange={handleChange}
                      required
                      className={styles.textarea}
                    />
                  </div>

                  <button
                    type="submit"
                    className={`btn btn--primary ${styles.submitBtn}`}
                    disabled={loading}
                  >
                    {loading ? (
                      'Wird gesendet...'
                    ) : (
                      <>
                        <Send size={16} />
                        Nachricht senden
                      </>
                    )}
                  </button>
                </form>
              </>
            )}
          </div>

        </div>
      </section>

    </div>
  );
}