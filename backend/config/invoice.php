<?php

declare(strict_types=1);

use App\Core\Env;

// Absender auf Rechnungen (Kopf, Fußzeile, Bankverbindung). Werte kommen aus .env (INVOICE_*).
return [
    'club' => [
        'name'        => Env::string('INVOICE_CLUB_NAME', 'Kleingartenverein'),
        'street'      => Env::string('INVOICE_STREET', ''),
        'city'        => Env::string('INVOICE_CITY', ''),          // z. B. "30159 Hannover"
        'phone'       => Env::string('INVOICE_PHONE', ''),
        'email'       => Env::string('INVOICE_EMAIL', ''),
        'web'         => Env::string('INVOICE_WEB', ''),
        'contact'     => Env::string('INVOICE_CONTACT', ''),       // Ansprechperson / Vorstand
        'bank_name'   => Env::string('INVOICE_BANK_NAME', ''),
        'iban'        => Env::string('INVOICE_IBAN', ''),
        'bic'         => Env::string('INVOICE_BIC', ''),
        'tax_number'  => Env::string('INVOICE_TAX_NUMBER', ''),
        'register'    => Env::string('INVOICE_REGISTER', ''),      // z. B. "Amtsgericht Hannover VR 12345"
        'logo_path'   => Env::string('INVOICE_LOGO', ''),          // optional: PNG/JPG/SVG, relativ zu backend/ oder absolut
    ],
];
