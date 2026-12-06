<?php
/**
 * Konfigurácia kontaktného formulára (public/api/kontakt/index.php).
 *
 * Skopírujte tento súbor ako config.php O ÚROVEŇ VYŠŠIE ako web root, napr.:
 *
 *   /home/ucet/config.php          ← sem (nie je dostupný z webu)
 *   /home/ucet/public_html/        ← web root: sem nahrajte obsah priečinka out/
 *   /home/ucet/public_html/api/kontakt/index.php
 *
 * Do gitu config.php nepatrí (je v .gitignore).
 */

return [
    // kam chodia dopyty z formulára
    'to_email' => 'pavlovic@lpavlovic.eu',

    // odosielateľ: adresa na doméne webu (napr. web@lpavlovic.eu), aby e-maily neskončili v spame (SPF/DKIM)
    'from_email' => 'web@lpavlovic.eu',
    'from_name' => 'Web lpavlovic.eu',

    // Cloudflare Turnstile – Secret key (dashboard Cloudflare → Turnstile → widget pre www.lpavlovic.eu)
    'turnstile_secret' => 'SEM_VLOŽTE_SECRET_KEY',

    // hostname, ktoré Turnstile smie vrátiť
    'allowed_hosts' => ['www.lpavlovic.eu', 'lpavlovic.eu'],

    'site_url' => 'https://www.lpavlovic.eu',

    // potvrdenie klientovi „Ďakujeme za Vašu správu“ (iba ak uviedol e-mail)
    'send_confirmation' => false,

    // mail() s parametrom -f<from_email> (lepšia doručiteľnosť); ak hosting e-maily neodošle, skúste false
    'use_envelope_from' => true,

    // priečinok pre rate limit (mimo web rootu, PHP doň musí vedieť zapisovať); null = systémový temp
    'rate_limit_dir' => null,
];
