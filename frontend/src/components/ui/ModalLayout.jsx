import Modal from './Modal.jsx';
import styles from './ModalLayout.module.css';

/**
 * Modal mit fester Struktur: Titel oben, Inhalt in der Mitte, optionale Fußzeile (z. B. Buttons).
 * Schließen per ESC, Klick auf den Hintergrund oder X-Button übernimmt Modal.
 */
export default function ModalLayout({ isOpen, onClose, title, footer, children }) {
    return (
        <Modal isOpen={isOpen} onClose={onClose}>
            <div className={styles.layout}>
                <header className={styles.header}>
                    <h2>{title}</h2>
                </header>
                <div className={styles.body}>{children}</div>
                {footer && <footer className={styles.footer}>{footer}</footer>}
            </div>
        </Modal>
    );
}
