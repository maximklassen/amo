// src/pages/auth/PasswortVergessenPage.jsx
import { useState } from 'react';
import { Mail, Leaf } from 'lucide-react';
import styles from './AuthForm.module.css';
import loginStyles from './LoginPage.module.css';

export default function PasswortVergessenPage() {
  const [email, setEmail]   = useState('');
  const [sent, setSent]     = useState(false);

  const handleSubmit = (e) => {
    e.preventDefault();
    // TODO: API-Aufruf für Passwort-Reset
    setSent(true);
  };

  return (
    <div className={loginStyles.page}>
      <div className={styles.authLayout}>

        {/* Linke Seite */}
        <div className={styles.leftPanel}>
          <div className={styles.leftInner}>
            <div className={styles.logo}>
              <div className={styles.logoIcon}><Leaf size={22} /></div>
              <div>
                <strong className={styles.logoName}>ParzellenPlaner</strong>
                <span className={styles.logoTagline}>Gemeinsam grün. Besser organisiert.</span>
              </div>
            </div>
            <div className={styles.leftQuote}>
              <p>„Passwörter vergisst man.<br />Gärten nicht."</p>
            </div>
          </div>
        </div>

        {/* Rechte Seite */}
        <div className={styles.rightPanel}>
          <div className={styles.formWrapper}>

            {sent ? (
              <div className={loginStyles.successBox}>
                <h2>E-Mail gesendet</h2>
                <p>
                  Falls ein Konto mit dieser E-Mail existiert, erhalten Sie
                  in Kürze eine E-Mail mit einem Link zum Zurücksetzen
                  des Passworts.
                </p>
              </div>
            ) : (
              <>
                <div className={styles.formHeader}>
                  <h2>Passwort vergessen?</h2>
                  <p>
                    Geben Sie Ihre E-Mail-Adresse ein. Wir senden Ihnen
                    einen Link zum Zurücksetzen Ihres Passworts.
                  </p>
                </div>

                <form
                  onSubmit={handleSubmit}
                  className={styles.form}
                  noValidate
                >
                  <div className={styles.formGroup}>
                    <label htmlFor="email">E-Mail</label>
                    <div className={styles.inputWrapper}>
                      <span className={styles.inputIcon}>
                        <Mail size={16} />
                      </span>
                      <input
                        id="email"
                        type="email"
                        placeholder="z. B. max@beispiel.de"
                        value={email}
                        onChange={(e) => setEmail(e.target.value)}
                        required
                        autoComplete="email"
                      />
                    </div>
                  </div>

                  <button
                    type="submit"
                    className={`btn btn--primary ${styles.submitBtn}`}
                  >
                    Link anfordern
                  </button>
                </form>
              </>
            )}

            <p className={styles.loginHint}>
              Zurück zur{' '}
              <a href="/login" className={styles.link}>Anmeldung</a>
            </p>

          </div>
        </div>
      </div>
    </div>
  );
}