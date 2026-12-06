<?php
/**
 * POST /api/kontakt/ – kontaktný formulár #konzultacia (náhrada pôvodnej Next.js API route).
 *
 * Postup: rate limit → JSON → honeypot/čas → validácia (rovnaké pravidlá ako src/lib/inquiry-schema.ts)
 * → Cloudflare Turnstile → e-mail kancelárii cez mail() (Reply-To = e-mail klienta) → voliteľné potvrdenie klientovi.
 * Odpoveď vždy JSON: {"ok":true} alebo {"ok":false,"code":"validation|turnstile|rate_limit|server","message":"…","fieldErrors":{…}}.
 *
 * Tajné údaje sú v config.php MIMO web rootu (o úroveň vyššie ako priečinok, kam sa nahráva obsah out/),
 * vzor: config.example.php v koreni repozitára.
 *
 * Kompatibilné s PHP 7.4+. Texty správ a zoznam oblastí musia zodpovedať src/content/08-kontakt.ts
 * a src/content/02-mapa-webu.ts – pri ich zmene upravte aj tento súbor.
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

/* ---------- texty (src/content/08-kontakt.ts → form.messages) ---------- */
// {{phone|…}} a {{email|…}} doplní na webe komponent <Rich> z údajov v src/lib/site.ts
const MSG_ERROR = 'Správu sa nepodarilo odoslať. Skúste to prosím znova alebo nás kontaktujte priamo: zavolajte na {{phone|DOPLNIŤ: telefón}} alebo napíšte na {{email|DOPLNIŤ: e-mail}}.';
const MSG_TURNSTILE = 'Overenie sa nepodarilo, skúste to prosím znova.';
const MSG_RATE_LIMIT = 'Z Vášho pripojenia sme za krátky čas prijali priveľa správ. Skúste to prosím o niekoľko minút alebo nám zavolajte na {{phone|DOPLNIŤ: telefón}}.';
const MSG_TOO_LONG = 'Text je príliš dlhý.';
const MSG_REQUIRED = 'Toto pole je povinné.';
const MSG_PHONE = 'Zadajte prosím platné telefónne číslo.';
const MSG_EMAIL = 'Zadajte prosím platnú e-mailovú adresu.';

/* ---------- oblasti (src/content/08-kontakt.ts → form.areas) ---------- */
const AREAS = [
    'obchodne-pravo' => 'Obchodné právo',
    'obcianske-pravo' => 'Občianske právo',
    'dopravne-nehody' => 'Dopravné nehody',
    'rodinne-pravo' => 'Rodinné právo',
    'trestne-pravo' => 'Trestné právo (iba pre stálych klientov)',
    'spravne-pravo' => 'Správne právo',
    'dusevne-vlastnictvo' => 'Právo duševného vlastníctva',
    'patentove-pravo' => 'Patentové právo',
    'kyberneticke-pravo' => 'Kybernetické právo',
    'pracovne-pravo' => 'Pracovné právo',
    'ine' => 'Iné',
];

const HONEYPOT_FIELD = 'firma_web';
/** Formulár odoslaný skôr ako 3 s po načítaní = robot. */
const MIN_ELAPSED_MS = 3000;
const RATE_LIMIT = 5;
const RATE_WINDOW_S = 600;
const TURNSTILE_VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

/** Hlavička firmy pre potvrdzujúci e-mail (src/lib/site.ts). */
const OFFICE_SIGNATURE = "Advokátska kancelária JUDr. Ladislav Pavlovič s. r. o.\nIvanská cesta 32B, 821 04 Bratislava – Ružinov";

/* ======================================================================== */

function respond(array $body, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function fail(string $code, string $message, int $status, array $fieldErrors = []): void
{
    $body = ['ok' => false, 'code' => $code, 'message' => $message];
    if ($fieldErrors) {
        $body['fieldErrors'] = $fieldErrors;
    }
    respond($body, $status);
}

function log_error(string $message): void
{
    error_log('[kontakt] ' . $message);
}

/** config.php o úroveň vyššie ako web root: <nad web rootom>/config.php (tento súbor je <web root>/api/kontakt/index.php). */
function load_config(): ?array
{
    $path = dirname(__DIR__, 3) . '/config.php';
    if (!is_file($path)) {
        log_error('Chýba config.php: ' . $path);
        return null;
    }
    $config = require $path;
    if (!is_array($config) || empty($config['to_email']) || empty($config['from_email']) || empty($config['turnstile_secret'])) {
        log_error('config.php: chýba to_email, from_email alebo turnstile_secret.');
        return null;
    }
    return $config;
}

function client_ip(): string
{
    // iba REMOTE_ADDR: X-Forwarded-For môže podvrhnúť ktokoľvek (obídenie rate limitu)
    return (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
}

/** Jednoduchý rate limit v súbore: najviac RATE_LIMIT odoslaní z jednej IP za RATE_WINDOW_S. */
function rate_limited(string $ip, string $dir): bool
{
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        log_error('Rate limit: priečinok sa nedá vytvoriť: ' . $dir);
        return false; // radšej prijať správu, ako zablokovať formulár
    }
    $file = $dir . '/' . hash('sha256', $ip) . '.json';
    $handle = @fopen($file, 'c+');
    if ($handle === false) {
        return false;
    }
    flock($handle, LOCK_EX);
    $now = time();
    $times = json_decode((string) stream_get_contents($handle), true);
    $times = array_values(array_filter(is_array($times) ? $times : [], function ($t) use ($now) {
        return is_int($t) && $now - $t < RATE_WINDOW_S;
    }));
    $limited = count($times) >= RATE_LIMIT;
    if (!$limited) {
        $times[] = $now;
    }
    ftruncate($handle, 0);
    rewind($handle);
    fwrite($handle, json_encode($times));
    flock($handle, LOCK_UN);
    fclose($handle);

    // občas upratať staré záznamy
    if (mt_rand(1, 50) === 1) {
        foreach ((array) glob($dir . '/*.json') as $old) {
            if (is_string($old) && @filemtime($old) < $now - RATE_WINDOW_S) {
                @unlink($old);
            }
        }
    }
    return $limited;
}

function str_len(string $value): int
{
    return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
}

/** Validácia podľa inquiry-schema.ts. Vráti [hodnoty, chyby polí]. */
function validate(array $raw): array
{
    $errors = [];
    $get = function (string $key) use ($raw): ?string {
        return isset($raw[$key]) && is_string($raw[$key]) ? trim($raw[$key]) : null;
    };

    $name = $get('name');
    if ($name === null || $name === '') {
        $errors['name'] = MSG_REQUIRED;
    } elseif (str_len($name) > 120) {
        $errors['name'] = MSG_TOO_LONG;
    }

    $phone = $get('phone');
    if ($phone === null || $phone === '') {
        $errors['phone'] = MSG_REQUIRED;
    } elseif (str_len($phone) > 40 || !preg_match('~^\+?[\d\s/().-]+$~', $phone) || strlen((string) preg_replace('~\D~', '', $phone)) < 9) {
        $errors['phone'] = MSG_PHONE;
    }

    $email = $get('email') ?? '';
    if (str_len($email) > 200 || ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
        $errors['email'] = MSG_EMAIL;
    }

    // oblasť je nepovinná; neznáma hodnota (upravená požiadavka) = „Neuvedená“
    $area = $get('area');
    if ($area !== null && !array_key_exists($area, AREAS)) {
        $area = null;
    }

    $message = $get('message') ?? '';
    if (str_len($message) > 5000) {
        $errors['message'] = MSG_TOO_LONG;
    }

    $page = $get('page') ?? '';
    if ($page === '' || $page[0] !== '/' || str_len($page) > 500) {
        $page = '/kontakt/';
    }

    $token = $get('turnstileToken') ?? '';
    if (strlen($token) > 4096) {
        $token = '';
    }

    return [compact('name', 'phone', 'email', 'area', 'message', 'page', 'token'), $errors];
}

function verify_turnstile(string $token, string $secret, string $ip, array $allowedHosts): bool
{
    $fields = ['secret' => $secret, 'response' => $token];
    if ($ip !== 'unknown') {
        $fields['remoteip'] = $ip;
    }
    $body = http_build_query($fields);

    $response = false;
    if (function_exists('curl_init')) {
        $ch = curl_init(TURNSTILE_VERIFY_URL);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
        ]);
        $response = curl_exec($ch);
        curl_close($ch);
    } else {
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => $body,
            'timeout' => 10,
        ]]);
        $response = @file_get_contents(TURNSTILE_VERIFY_URL, false, $context);
    }

    if (!is_string($response)) {
        log_error('Turnstile: chyba spojenia.');
        return false;
    }
    $data = json_decode($response, true);
    if (!is_array($data) || empty($data['success'])) {
        log_error('Turnstile zlyhal: ' . json_encode($data['error-codes'] ?? null));
        return false;
    }
    $hostname = strtolower((string) ($data['hostname'] ?? ''));
    if ($allowedHosts && !in_array($hostname, $allowedHosts, true)) {
        log_error('Turnstile: nesprávny hostname ' . $hostname);
        return false;
    }
    return true;
}

/** Zabráni vloženiu nových riadkov do hlavičiek e-mailu. */
function one_line(string $value): string
{
    return trim((string) preg_replace('~[\r\n]+~', ' ', $value));
}

function encode_header(string $value): string
{
    return '=?UTF-8?B?' . base64_encode(one_line($value)) . '?=';
}

function send_mail(array $config, string $to, string $subject, string $text, ?string $replyTo): bool
{
    $fromName = isset($config['from_name']) ? (string) $config['from_name'] : 'Web lpavlovic.eu';
    $headers = [
        'From: ' . encode_header($fromName) . ' <' . one_line((string) $config['from_email']) . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
        'X-Mailer: lpavlovic.eu',
    ];
    if ($replyTo !== null && filter_var($replyTo, FILTER_VALIDATE_EMAIL) !== false) {
        $headers[] = 'Reply-To: ' . one_line($replyTo);
    }
    // -f nastaví obálkového odosielateľa (lepšia doručiteľnosť, SPF); niektoré hostingy ho nepovoľujú
    $params = !empty($config['use_envelope_from']) ? '-f' . one_line((string) $config['from_email']) : '';

    return mail(
        one_line($to),
        encode_header($subject),
        chunk_split(base64_encode($text)),
        implode("\r\n", $headers),
        $params
    );
}

/* ======================================================================== */

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    fail('validation', MSG_ERROR, 405);
}

$config = load_config();
$ip = client_ip();
$rateDir = $config['rate_limit_dir'] ?? (sys_get_temp_dir() . '/lpavlovic-kontakt');

if (rate_limited($ip, (string) $rateDir)) {
    fail('rate_limit', MSG_RATE_LIMIT, 429);
}

$raw = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($raw)) {
    fail('validation', MSG_ERROR, 400);
}

// honeypot alebo príliš rýchle odoslanie: tváriť sa ako úspech, ale nič neodoslať
$honeypot = $raw[HONEYPOT_FIELD] ?? '';
$elapsed = $raw['elapsedMs'] ?? 0;
if ((is_string($honeypot) && trim($honeypot) !== '') || !is_numeric($elapsed) || (float) $elapsed < MIN_ELAPSED_MS) {
    respond(['ok' => true]);
}

[$values, $fieldErrors] = validate($raw);
if ($fieldErrors) {
    fail('validation', MSG_ERROR, 400, $fieldErrors);
}

if ($config === null) {
    fail('server', MSG_ERROR, 500);
}

$allowedHosts = array_map('strtolower', (array) ($config['allowed_hosts'] ?? ['www.lpavlovic.eu', 'lpavlovic.eu']));
if ($values['token'] === '' || !verify_turnstile($values['token'], (string) $config['turnstile_secret'], $ip, $allowedHosts)) {
    fail('turnstile', MSG_TURNSTILE, 403);
}

/* ---------- e-mail pre kanceláriu ---------- */
$area = $values['area'] !== null ? AREAS[$values['area']] : 'Neuvedená';
$siteUrl = rtrim((string) ($config['site_url'] ?? 'https://www.lpavlovic.eu'), '/');
$received = (new DateTime('now', new DateTimeZone('Europe/Bratislava')))->format('j. n. Y H:i');

$rows = [
    'Meno a priezvisko' => $values['name'],
    'Telefón' => $values['phone'],
    'E-mail' => $values['email'] !== '' ? $values['email'] : 'neuvedený',
    'Oblasť' => $area,
    'Správa' => $values['message'] !== '' ? $values['message'] : 'bez správy',
    'Odoslané z' => $siteUrl . $values['page'],
    'Prijaté' => $received,
];
$text = "Nový dopyt z webu\n\n";
foreach ($rows as $label => $value) {
    $text .= $label . ': ' . $value . "\n";
}
$text .= "\n" . ($values['email'] !== ''
    ? 'Na tento e-mail môžete priamo odpovedať, odpoveď príde klientovi.'
    : 'Klient neuviedol e-mail, ozvite sa mu telefonicky.');

$subject = 'Nový dopyt z webu – ' . $area . ' – ' . $values['name'];
$replyTo = $values['email'] !== '' ? $values['email'] : null;

if (!send_mail($config, (string) $config['to_email'], $subject, $text, $replyTo)) {
    log_error('mail() pre kanceláriu zlyhal.');
    fail('server', MSG_ERROR, 500);
}

/* ---------- voliteľné potvrdenie klientovi ---------- */
if (!empty($config['send_confirmation']) && $replyTo !== null) {
    $confirmation = "Dobrý deň,\n\n"
        . "ďakujeme, Vašu správu sme prijali. Ozveme sa Vám spravidla do 1 pracovného dňa.\n\n"
        . "Upozorňujeme, že konzultácia je spoplatnená.\n\n"
        . "S pozdravom,\nAdvokátska kancelária JUDr. Ladislav Pavlovič s. r. o.\n\n—\n"
        . OFFICE_SIGNATURE;
    // potvrdenie je doplnok: jeho chyba nesmie zrušiť úspešne prijatý dopyt
    if (!send_mail($config, $replyTo, 'Ďakujeme za Vašu správu', $confirmation, (string) $config['to_email'])) {
        log_error('Potvrdenie klientovi sa nepodarilo odoslať.');
    }
}

respond(['ok' => true]);
