import Modal from './Modal.jsx';
import styles from './ModalLayout.module.css';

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
