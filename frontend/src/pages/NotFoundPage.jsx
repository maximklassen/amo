import { NavLink } from 'react-router-dom';
import { Home, Leaf } from 'lucide-react';
import styles from './NotFoundPage.module.css';

/** Seite für unbekannte Adressen (Route "*"). */
export default function NotFoundPage() {
  return (
    <div className={styles.page}>
      <div className={styles.inner}>

        {/* Dekoratives Element */}
        <div className={styles.icon}>
          <Leaf size={48} strokeWidth={1.5} />
        </div>

        <h1 className={styles.code}>404</h1>
        <h2 className={styles.title}>Seite nicht gefunden</h2>
        <p className={styles.text}>
          Die gesuchte Seite existiert nicht oder wurde verschoben.
        </p>

        <NavLink to="/" className={styles.btn}>
          <Home size={18} />
          Zur Startseite
        </NavLink>

      </div>
    </div>
  );
}