-- Rechnung als bezahlt markieren: Zahlungsdatum.
-- Einmalig ausführen: mysql -u ... amo < backend/database/migrations/2026-12-03-invoices-paid-at.sql
ALTER TABLE invoices
  ADD COLUMN paid_at DATE NULL DEFAULT NULL AFTER status;

-- Bereits als bezahlt markierte Rechnungen: Zahlungsdatum = Rechnungsdatum (bekannt ist nur der Status)
UPDATE invoices SET paid_at = issued_at WHERE status = 'bezahlt' AND paid_at IS NULL;
