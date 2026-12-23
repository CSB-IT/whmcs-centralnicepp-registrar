<?php

use CentralNicEpp\Epp\Client;
use CentralNicEpp\Epp\InfoContactResponse;
use CentralNicEpp\Epp\InfoDomainResponse;
use Illuminate\Database\Schema\Blueprint;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppContactHandle;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppDomain;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppException;
use WHMCS\Database\Capsule;

/** Domain roles as WHMCS names them => EPP contact type ('registrant' is the domain:registrant). */
const CENTRALNICEPP_ROLES = [
    'Registrant' => 'registrant',
    'Admin' => 'admin',
    'Tech' => 'tech',
    'Billing' => 'billing',
];

/**
 * Suffixes whose domains carry no contacts at all: CentralNic refuses any contact on domain:create
 * (2004 "Contacts are prohibited for this suffix"), even the registrant, and keeps no registrant
 * data; the registrant's details stay in WHMCS. Every other suffix needs a registrant (2003 "The
 * 'registrant' contact is empty or missing" without one); the module sends registrant, admin and
 * tech there. Found on OT&E on 2026-11-20 for the suffixes tested. RegisterDomain retries with the
 * other model when the registry answers otherwise, so a stale entry costs one refused command and
 * an activity log line, not a failed order.
 */
const CENTRALNICEPP_NO_CONTACT_SUFFIXES = [
    'ae.org', 'br.com', 'cn.com', 'com.de', 'de.com', 'eu.com', 'gb.net', 'hu.net',
    'jpn.com', 'mex.com', 'se.net', 'uk.com', 'uk.net', 'us.com', 'us.org',
];

/** Shown instead of the contact details of a domain without contacts. */
const CENTRALNICEPP_NO_CONTACTS_MESSAGE = 'The registry keeps no contact details for this domain; the registrant is the account holder.';

/**
 * Reads an environment variable without WHMCS's env() helper (env() can fatal when another
 * module ships an older phpdotenv).
 */
function centralnicepp_env(string $key, $default = null)
{
    $value = getenv($key);
    if ($value === false) {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? null;
    }
    return ($value === null || $value === '') ? $default : $value;
}

/**
 * The module settings from tblregistrars, decrypted.
 */
function centralnicepp_settings(): array
{
    static $settings;
    if ($settings === null) {
        $settings = array_map(function ($value) {
            return decrypt($value);
        }, Capsule::table('tblregistrars')
            ->where('registrar', 'centralnicepp')
            ->pluck('value', 'setting')
            ->toArray());
    }
    return $settings;
}

/**
 * The shared EPP client of this PHP process (one session per request / cron run). $use replaces
 * it (tests, scripts with their own client).
 */
function centralnicepp_epp(?Client $use = null): Client
{
    static $client;

    if ($use !== null) {
        $client = $use;
    }

    if (!$client instanceof Client) {
        $settings = centralnicepp_settings();
        $test = ($settings['TestMode'] ?? '') === 'on';

        // CentralNic requires a TLS client certificate uploaded in the Registrar Console (Operations
        // Manual 10.6); fail with a clear message instead of a login error.
        if (trim((string) ($settings['ClientCert'] ?? '')) === '') {
            throw new RuntimeException('CentralNic requires a TLS client certificate for EPP. Upload one in the Registrar Console'
                . ' (Settings -> SSL Certificates) and enter its path in the CentralNic module settings.');
        }

        $client = new Client([
            'hostname' => $test ? centralnicepp_env('CENTRALNIC_OTE_HOST', Client::OTE_HOST) : centralnicepp_env('CENTRALNIC_PROD_HOST', Client::PROD_HOST),
            'port' => (int) ($test ? centralnicepp_env('CENTRALNIC_OTE_PORT', Client::PORT) : centralnicepp_env('CENTRALNIC_PROD_PORT', Client::PORT)),
            'username' => trim((string) ($settings['Username'] ?? '')),
            'password' => $settings['Password'] ?? '',
            'logFile' => centralnicepp_rawLogFile((string) ($settings['DebugLog'] ?? '')),
            'certFile' => trim((string) ($settings['ClientCert'] ?? '')) ?: null,
            'keyFile' => trim((string) ($settings['ClientKey'] ?? '')) ?: null,
            'certPassword' => ($settings['ClientKeyPassword'] ?? '') !== '' ? $settings['ClientKeyPassword'] : null,
        ]);
    }

    return $client;
}

/**
 * The raw EPP log file of the settings, checked: an absolute path outside the WHMCS directory (the
 * log holds every registrant's personal data), created with mode 0600. Null when not set.
 */
function centralnicepp_rawLogFile(string $path): ?string
{
    $path = trim($path);
    if ($path === '') {
        return null;
    }
    if (!preg_match('#^(/|[A-Za-z]:[\\/])#', $path) || strpos($path, '..') !== false) {
        throw new RuntimeException('Raw EPP log file: give an absolute path without "..", outside the WHMCS directory.');
    }
    $dir = realpath(dirname($path));
    if ($dir === false || !is_dir($dir)) {
        throw new RuntimeException('Raw EPP log file: the folder of ' . $path . ' does not exist.');
    }
    $roots = array_filter([defined('ROOTDIR') ? realpath(ROOTDIR) : false, realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? '')), realpath(dirname(__DIR__, 3))]);
    foreach ($roots as $root) {
        if ($root !== '/' && ($dir === $root || strpos($dir . '/', rtrim($root, '/') . '/') === 0)) {
            throw new RuntimeException('Raw EPP log file: ' . $path . ' is inside the WHMCS / web directory; put it outside.');
        }
    }
    if (!file_exists($path)) {
        $old = umask(0077);
        touch($path);
        umask($old);
    }
    @chmod($path, 0600);
    return $path;
}

/**
 * A message written for whoever reads the result, without technical details: centralnicepp_error() passes it
 * on in the client area too. A renewal paid there must not fail with "Please try again later" when a second
 * attempt could be charged again.
 */
class CentralNicEppNotice extends RuntimeException
{
}

/**
 * The error result of a registrar function. In the client area only registry answers (EPP errors),
 * input validation messages and notices are shown; anything else (connection, configuration, file paths)
 * goes to the activity log and the client sees a generic message.
 */
function centralnicepp_error(\Throwable $e, string $context = ''): array
{
    if (defined('CLIENTAREA') && !$e instanceof eppException && !$e instanceof InvalidArgumentException && !$e instanceof CentralNicEppNotice) {
        logActivity('centralnicepp' . ($context !== '' ? ' ' . $context : '') . ': ' . $e->getMessage());
        return ['error' => centralnicepp_lang('centralnicepp_error_generic', 'The domain registry could not be reached. Please try again later.')];
    }
    return ['error' => $e->getMessage()];
}

/**
 * Refuses to act on a domain the client should not manage at the registry: the WHMCS row must be this
 * module's, Active, and the newest live row of its name (an old client's row of a name that another
 * client registered since must not reach the registry). Only the admin area and the command line (cron)
 * are exempt; the client area and every environment that is not recognised are checked.
 */
function centralnicepp_assertClientMayManage(array $params, string $sapi = PHP_SAPI): void
{
    if (!defined('CLIENTAREA') && (defined('ADMINAREA') || $sapi === 'cli')) {
        return;
    }
    $row = Capsule::table('tbldomains')->where('id', (int) ($params['domainid'] ?? 0))->first(['id', 'domain', 'registrar', 'status']);
    if (!$row || $row->registrar !== 'centralnicepp' || $row->status !== 'Active') {
        throw new InvalidArgumentException(centralnicepp_lang('centralnicepp_error_notmanageable', 'This domain cannot be managed now.'));
    }
    $newer = Capsule::table('tbldomains')
        ->whereIn('domain', centralnicepp_domainForms($row->domain))
        ->where('id', '>', (int) $row->id)
        ->whereNotIn('status', CENTRALNICEPP_CLOSED_STATUSES)
        ->exists();
    if ($newer) {
        throw new InvalidArgumentException(centralnicepp_lang('centralnicepp_error_notmanageable', 'This domain cannot be managed now.'));
    }
}

/**
 * A child nameserver hostname of the domain (ns1.example.xyz for example.xyz), or an exception.
 */
function centralnicepp_childNameserver(array $params): string
{
    $host = centralnicepp_asciiDomain((string) ($params['nameserver'] ?? ''));
    $domain = centralnicepp_domainName($params);
    if ($host === $domain || substr($host, -strlen('.' . $domain)) !== '.' . $domain) {
        throw new InvalidArgumentException('The nameserver ' . $host . ' is not under ' . $domain . '.');
    }
    return $host;
}

/**
 * The domain name of the WHMCS params, lower-case ASCII (an IDN as its A-label).
 */
function centralnicepp_domainName(array $params): string
{
    return centralnicepp_asciiDomain($params['sld'] . '.' . ltrim($params['tld'], '.'));
}

function centralnicepp_asciiDomain(string $name): string
{
    $name = rtrim(trim($name), '.');
    if (preg_match('/[^\x20-\x7e]/', $name) && function_exists('idn_to_ascii')) {
        $ascii = idn_to_ascii($name, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);
        if ($ascii !== false) {
            $name = $ascii;
        }
    }
    return strtolower($name);
}

/**
 * The forms tbldomains may hold a name in: as given, the A-label and the Unicode form.
 *
 * @return string[]
 */
function centralnicepp_domainForms(string $name): array
{
    $ascii = centralnicepp_asciiDomain($name);
    $forms = [$name, $ascii];
    if (strpos($ascii, 'xn--') !== false && function_exists('idn_to_utf8')) {
        $unicode = idn_to_utf8($ascii, IDNA_NONTRANSITIONAL_TO_UNICODE, INTL_IDNA_VARIANT_UTS46);
        if ($unicode !== false) {
            $forms[] = $unicode;
        }
    }
    return array_values(array_unique($forms));
}

function centralnicepp_isEppError(\Throwable $e, int $code): bool
{
    return $e instanceof eppException && (int) $e->getCode() === $code;
}

/**
 * Whether domains of this name's suffix take contacts (see CENTRALNICEPP_NO_CONTACT_SUFFIXES).
 */
function centralnicepp_suffixHasContacts(string $domain): bool
{
    $domain = strtolower(rtrim($domain, '.'));
    foreach (CENTRALNICEPP_NO_CONTACT_SUFFIXES as $suffix) {
        if (substr($domain, -strlen($suffix) - 1) === '.' . $suffix) {
            return false;
        }
    }
    return true;
}

/**
 * Whether a domain:create was refused because of the suffix's contact model: contacts sent where
 * none are allowed (2004), or none sent where a registrant is required (2003).
 */
function centralnicepp_isContactModelError(\Throwable $e, bool $sentContacts): bool
{
    if (!$e instanceof eppException) {
        return false;
    }
    return $sentContacts
        ? (int) $e->getCode() === 2004 && stripos($e->getMessage(), 'contacts are prohibited') !== false
        : (int) $e->getCode() === 2003 && stripos($e->getMessage(), 'registrant') !== false;
}

/**
 * Whether the domain carries any contact. A domain of a suffix with contacts always has a
 * registrant, so none at all means a suffix without contacts.
 */
function centralnicepp_domainHasContacts(InfoDomainResponse $info): bool
{
    return trim((string) $info->getDomainRegistrant()) !== '' || array_filter($info->getContactIdsByType());
}

/** tbldomains.status values of a domain that is live at the registry */
const CENTRALNICEPP_LIVE_STATUSES = ['Active', 'Pending Transfer', 'Grace', 'Redemption'];

/** tbldomains.status values of a domain row that is over for good */
const CENTRALNICEPP_CLOSED_STATUSES = ['Cancelled', 'Transferred Away', 'Fraud'];

/**
 * The WHMCS client of the domain: from the params, else from its tbldomains row (TransferSync and Sync
 * may be called with the domain fields only). 0 when unknown.
 */
function centralnicepp_domainUserId(array $params): int
{
    $userid = (int) ($params['userid'] ?? 0);
    return $userid > 0 ? $userid : (int) Capsule::table('tbldomains')->where('id', (int) ($params['domainid'] ?? 0))->value('userid');
}

/**
 * Whether another live row of this module or another WHMCS client than the params' holds the domain.
 *
 * @param bool $anyOpen also count rows that are not live but not closed either (Pending, Expired)
 */
function centralnicepp_domainHeldElsewhere(array $params, string $domain, bool $anyOpen = false): bool
{
    $domainId = (int) ($params['domainid'] ?? 0);
    $userid = centralnicepp_domainUserId($params);
    $rows = Capsule::table('tbldomains')
        ->where('registrar', 'centralnicepp')
        ->whereIn('domain', centralnicepp_domainForms($domain));
    $rows = $anyOpen ? $rows->whereNotIn('status', CENTRALNICEPP_CLOSED_STATUSES) : $rows->whereIn('status', CENTRALNICEPP_LIVE_STATUSES);
    return $rows
        ->where(function ($query) use ($domainId, $userid) {
            $query->where('id', '!=', $domainId)->orWhere('userid', '!=', $userid);
        })
        ->exists();
}

/**
 * Whether another live WHMCS row (not this order's) holds the domain name.
 */
function centralnicepp_otherLiveDomainRow(array $params, string $domain): bool
{
    $ids = Capsule::table('tbldomains')
        ->whereIn('domain', centralnicepp_domainForms($domain))
        ->whereIn('status', CENTRALNICEPP_LIVE_STATUSES)
        ->pluck('id');
    foreach ($ids as $id) {
        if ((int) $id !== (int) ($params['domainid'] ?? 0)) {
            return true;
        }
    }
    return false;
}

/**
 * The calendar date (YYYY-MM-DD) of a registry timestamp. CentralNic expiry timestamps are UTC
 * end of day (e.g. 2021-01-10T23:59:59.0Z), so the UTC date is the expiry date; converting to
 * local time could move it to the next day.
 */
function centralnicepp_date($value): string
{
    $time = strtotime((string) $value);
    if ($time === false) {
        throw new RuntimeException('Invalid date from the registry: ' . $value);
    }
    return gmdate('Y-m-d', $time);
}

/**
 * How far the WHMCS expiry date may be ahead of the registry's in centralnicepp_alreadyRenewed().
 */
const CENTRALNICEPP_RENEW_TOLERANCE_DAYS = 14;

/**
 * Whether the registry expiry date is already $years later than the one WHMCS has: an earlier renewal
 * was executed, but its answer was lost, so WHMCS never moved its own date.
 *
 * @param string $registryExpiry YYYY-MM-DD
 * @param string $storedExpiry   tbldomains.expirydate; false is returned when it is not a real date
 */
function centralnicepp_alreadyRenewed(string $registryExpiry, string $storedExpiry, int $years): bool
{
    if (!preg_match('/^([1-9]\d{3}-\d{2}-\d{2})/', $storedExpiry, $m)) {
        return false;
    }
    $renewed = strtotime($m[1] . ' 00:00:00 UTC +' . $years . ' years -' . CENTRALNICEPP_RENEW_TOLERANCE_DAYS . ' days');
    return $renewed !== false && strtotime($registryExpiry . ' 00:00:00 UTC') >= $renewed;
}

/**
 * After a failed renewal: whether it was executed all the same and only its answer was lost. Asked at
 * once, because after a Sync the WHMCS date no longer shows it (see centralnicepp_alreadyRenewed()). An EPP
 * error result means that it was not executed.
 *
 * @param string $expiry the registry expiry date before the renewal, YYYY-MM-DD
 * @throws CentralNicEppNotice when there was no answer and the renewal is not visible (it may still be
 *                          executed) or CentralNic cannot be asked, so that nobody retries blindly
 */
function centralnicepp_renewedAnyway(Client $client, int $domainId, string $domain, string $expiry, int $years, \Throwable $error): bool
{
    if (!Client::isTransportError($error)) {
        return false;
    }
    try {
        $now = centralnicepp_date($client->domainInfo($domain)->getDomainExpirationDate());
        if (centralnicepp_alreadyRenewed($now, $expiry, $years)) {
            return true;
        }
        $state = 'CentralNic still shows the old expiry date of ' . $domain . ' (' . $now . ')';
    } catch (\Exception $e) {
        $state = 'It is unknown whether CentralNic renewed ' . $domain . ' (it expired on ' . $expiry . ' before)';
    }
    logActivity('centralnicepp RenewDomain ' . $domain . ': ' . $error->getMessage());
    centralnicepp_setLostRenewal($domainId, ['expiry' => $expiry, 'years' => $years, 'time' => time()]);
    throw new CentralNicEppNotice('No answer from CentralNic to the renewal. ' . $state
        . ': check its expiry date at CentralNic before retrying, a second renewal is charged again.', 0, $error);
}

/**
 * tbldomains_extra name of a renewal that got no answer (JSON: expiry = the registry expiry date before it,
 * years, time), and how many days it is kept in mind.
 */
const CENTRALNICEPP_LOST_RENEWAL = 'centralniceppLostRenewal';
const CENTRALNICEPP_LOST_RENEWAL_DAYS = 30;

/**
 * Remembers a renewal that got no answer, or forgets it (null). The domain sync moves the WHMCS expiry date,
 * so centralnicepp_alreadyRenewed() cannot tell afterwards that it was done, while WHMCS keeps the failed renewal
 * in its module queue, to be retried with one click. A failure is only logged.
 */
function centralnicepp_setLostRenewal(int $domainId, ?array $renewal): void
{
    try {
        Capsule::table('tbldomains_extra')->where('domain_id', $domainId)->where('name', CENTRALNICEPP_LOST_RENEWAL)->delete();
        if ($renewal !== null) {
            $now = date('Y-m-d H:i:s');
            Capsule::table('tbldomains_extra')->insert(['domain_id' => $domainId, 'name' => CENTRALNICEPP_LOST_RENEWAL,
                'value' => json_encode($renewal), 'created_at' => $now, 'updated_at' => $now]);
        }
    } catch (\Exception $e) {
        logActivity('centralnicepp RenewDomain: the renewal without an answer of domain #' . $domainId . ' could not be recorded: ' . $e->getMessage());
    }
}

/**
 * Whether an earlier renewal of the domain that got no answer was done all the same: the registry expiry
 * date has moved by its years since.
 */
function centralnicepp_lostRenewalDone(int $domainId, string $registryExpiry): bool
{
    try {
        $renewal = json_decode((string) Capsule::table('tbldomains_extra')->where('domain_id', $domainId)
            ->where('name', CENTRALNICEPP_LOST_RENEWAL)->value('value'), true);
    } catch (\Exception $e) {
        return false;
    }
    return is_array($renewal) && time() - (int) ($renewal['time'] ?? 0) <= CENTRALNICEPP_LOST_RENEWAL_DAYS * 86400
        && centralnicepp_alreadyRenewed($registryExpiry, (string) ($renewal['expiry'] ?? ''), (int) ($renewal['years'] ?? 1));
}

/**
 * How long after the transfer date a repeated transfer request still counts as the same transfer.
 */
const CENTRALNICEPP_TRANSFER_RETRY_DAYS = 7;

/**
 * Answers to a transfer request that are given for a request with the right auth code only: not eligible,
 * pending already, already ours. Any other error, such as a refused login, says nothing about the code.
 */
const CENTRALNICEPP_TRANSFER_CODE_ACCEPTED = [2106, 2300, 2304];

/**
 * After a failed transfer request: whether the transfer has gone through (true) or is pending (false)
 * after all, because an answer was lost or this is a retry of such a request; null when neither.
 *
 * Never for a refused auth code, nor for a domain that another WHMCS row or client holds. A pending
 * transfer must have been requested by us, and a domain that is ours transferred recently. After a
 * transport error or a refused login nobody has checked the auth code, and a transfer order with any
 * code must not get a domain that is already with us: a domain that is ours must have been transferred since
 * the request (its code may have been changed by the transfer), for a pending one the code is checked.
 *
 * @param int $requestedAt time() just before the transfer request
 */
function centralnicepp_transferDoneAnyway(Client $client, string $domain, string $authInfo, array $params, \Throwable $error, int $requestedAt): ?bool
{
    // Pending rows count too: the transfer may be another client's order whose answer was lost.
    if (centralnicepp_isEppError($error, Client::AUTHORIZATION_ERROR) || centralnicepp_isEppError($error, Client::AUTHENTICATION_ERROR)
        || centralnicepp_domainHeldElsewhere($params, $domain, true)) {
        return null;
    }
    $codeUnchecked = !$error instanceof eppException || !in_array((int) $error->getCode(), CENTRALNICEPP_TRANSFER_CODE_ACCEPTED, true);
    // 5 minutes for a difference of the clocks
    $since = $codeUnchecked ? $requestedAt - 300 : time() - CENTRALNICEPP_TRANSFER_RETRY_DAYS * 86400;
    try {
        try {
            $info = $client->domainInfo($domain);
            if ($client->isOurs($info->getDomainClientId())) {
                $transferred = strtotime((string) $info->getDomainTransferDate());
                return $transferred !== false && $transferred >= $since ? true : null;
            }
        } catch (eppException $e) {
            // Another registrar's domain may be refused (2201); the transfer query still tells.
            if (!centralnicepp_isEppError($e, Client::AUTHORIZATION_ERROR)) {
                return null;
            }
        }
        $transfer = $client->domainTransferQuery($domain, $authInfo);
        if ($transfer->getTransferStatus() !== 'pending' || !$client->isOurs($transfer->getTransferRequestClientId())) {
            return null;
        }
        if ($codeUnchecked) {
            $client->domainInfo($domain, $authInfo);
        }
        return false;
    } catch (\Exception $e) {
        return null;
    }
}

/**
 * The language string of $key in the active WHMCS language, or $fallback.
 */
function centralnicepp_lang(string $key, string $fallback): string
{
    if (class_exists('Lang')) {
        $text = \Lang::trans($key);
        if ($text !== $key && $text !== '') {
            return $text;
        }
    }
    return $fallback;
}

/**
 * 7-bit ASCII form of a text. CentralNic requires the int postal info to be US-ASCII (RFC 5733,
 * Operations Manual 10.2 and 10.5.2), and the module sends only the int form: "Kovács Ödön" ->
 * "Kovacs Odon", "Straße" -> "Strasse". Characters that have no ASCII form are dropped.
 */
function centralnicepp_ascii(string $text): string
{
    if (!preg_match('/[^\x00-\x7f]/', $text)) {
        return $text;
    }
    $ascii = false;
    if (function_exists('transliterator_transliterate')) {
        $ascii = transliterator_transliterate('Any-Latin; Latin-ASCII', $text);
    }
    if ($ascii === false || $ascii === null) {
        $ascii = function_exists('iconv') ? @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) : false;
    }
    if ($ascii === false || $ascii === null) {
        $ascii = $text;
    }
    return trim(preg_replace('/\s+/', ' ', preg_replace('/[^\x20-\x7e]/', '', $ascii)));
}

/**
 * Contact data for Client::contactCreate()/contactUpdate() from the WHMCS params: the registrant
 * ($prefix '') or the admin contact ($prefix 'admin'). Uses the 'original' values (WHMCS strips
 * accents in the top-level params in its own way) and transliterates them with centralnicepp_ascii().
 * Null when the params have no such contact (no email).
 */
function centralnicepp_contactDataFromParams(array $params, string $prefix = ''): ?array
{
    $original = $params['original'] ?? [];
    $get = function ($key) use ($params, $original, $prefix) {
        return trim((string) ($original[$prefix . $key] ?? $params[$prefix . $key] ?? ''));
    };

    if ($get('email') === '') {
        return null;
    }

    $country = $prefix === '' ? ($params['countrycode'] ?? $get('country')) : $get('country');

    return centralnicepp_contactData(
        $get('firstname'),
        $get('lastname'),
        $get('companyname'),
        [$get('address1'), $get('address2')],
        $get('city'),
        $get('state'),
        $get('postcode'),
        strtoupper((string) $country),
        (string) ($params[$prefix . 'fullphonenumber'] ?? $original[$prefix . 'fullphonenumber'] ?? $get('phonenumber')),
        $get('email')
    );
}

/**
 * Contact data from a WHMCS contact details block (SaveContactDetails: 'First Name', ...).
 */
function centralnicepp_contactDataFromDetails(array $details): array
{
    $get = function ($key) use ($details) {
        return trim((string) ($details[$key] ?? ''));
    };

    $phone = $get('Phone Number');
    if ($phone !== '' && strpos($phone, '.') === false && $get('Phone Country Code') !== '') {
        $phone = '+' . ltrim($get('Phone Country Code'), '+') . '.' . preg_replace('/\D/', '', $phone);
    }

    return centralnicepp_contactData(
        $get('First Name'),
        $get('Last Name'),
        $get('Company Name'),
        [$get('Address 1'), $get('Address 2'), $get('Address 3')],
        $get('City'),
        $get('State'),
        $get('Postcode'),
        strtoupper($get('Country')),
        $phone,
        $get('Email Address')
    );
}

/**
 * CentralNic contact data, all 7-bit ASCII: name = the person, org = the company (empty for
 * individuals; a company without a person name gets the company as name too). name, city, cc and
 * email are mandatory at the registry; the phone is optional and must be E.164a (+CC.NUMBER).
 */
function centralnicepp_contactData(string $firstName, string $lastName, string $company, array $streets, string $city, string $state, string $postcode, string $country, string $phone, string $email): array
{
    $person = centralnicepp_ascii(trim($firstName . ' ' . $lastName));
    $company = centralnicepp_ascii($company);

    return [
        'name' => $person !== '' ? $person : $company,
        'org' => $company,
        'streets' => array_values(array_filter(array_map('centralnicepp_ascii', array_map('trim', $streets)), 'strlen')),
        'city' => centralnicepp_ascii($city),
        'sp' => centralnicepp_ascii($state),
        'pc' => preg_replace('/[^A-Za-z0-9 \-]/', '', centralnicepp_ascii($postcode)),
        'cc' => $country === 'UK' ? 'GB' : $country,
        'voice' => centralnicepp_phone($phone),
        'email' => trim($email),
    ];
}

/**
 * A phone number in E.164a form (+CC.NUMBER), or '' when it cannot be one.
 */
function centralnicepp_phone(string $phone): string
{
    $phone = preg_replace('/[^\d+.]/', '', $phone);
    if (preg_match('/^\+(\d{1,3})\.(\d{1,14})$/', $phone)) {
        return $phone;
    }
    if (preg_match('/^\+(\d{1,3})\.?(\d+)$/', $phone, $m) && strlen($m[2]) <= 14) {
        return '+' . $m[1] . '.' . $m[2];
    }
    return '';
}

/**
 * Case- and whitespace-insensitive comparison of a registry value with a WHMCS one.
 */
function centralnicepp_sameText($a, $b): bool
{
    $normalize = function ($value) {
        $value = InfoContactResponse::decode($value);
        return mb_convert_case(trim(preg_replace('/\s+/u', ' ', $value)), MB_CASE_LOWER, 'UTF-8');
    };
    return $normalize($a) === $normalize($b);
}

/**
 * Whether the data are of the person and organisation a registry contact names.
 */
function centralnicepp_contactIsPerson(InfoContactResponse $contact, array $data): bool
{
    return centralnicepp_sameText($contact->getDecodedName(), $data['name'])
        && centralnicepp_sameText($contact->getDecodedCompanyname(), $data['org']);
}

/**
 * Whether a registry contact holds the given data, compared case- and whitespace-insensitively.
 */
function centralnicepp_contactMatches(InfoContactResponse $contact, array $data): bool
{
    if (!centralnicepp_contactIsPerson($contact, $data)) {
        return false;
    }
    $pairs = [
        [implode(' ', $contact->getDecodedStreets()), implode(' ', $data['streets'])],
        [$contact->getContactCity(), $data['city']],
        [$contact->getContactProvince(), $data['sp']],
        [$contact->getContactZipcode(), $data['pc']],
        [$contact->getContactCountrycode(), $data['cc']],
        [$contact->getContactVoice(), $data['voice']],
        [$contact->getContactEmail(), $data['email']],
    ];
    foreach ($pairs as [$registry, $whmcs]) {
        if (!centralnicepp_sameText($registry, $whmcs)) {
            return false;
        }
    }

    return true;
}

/**
 * Checks the mandatory contact fields before a command the registry would refuse.
 */
function centralnicepp_validateContactData(array $data, string $role): void
{
    foreach (['name' => 'name', 'city' => 'city', 'cc' => 'country', 'email' => 'email address'] as $key => $label) {
        if (trim((string) $data[$key]) === '') {
            throw new InvalidArgumentException('The ' . $role . ' ' . $label . ' is empty (required by CentralNic).');
        }
    }
    // The EPP library does not escape the email element, so only a plain valid address is sent.
    if (filter_var($data['email'], FILTER_VALIDATE_EMAIL) === false || preg_match('/[&<>;"\'\s]/', $data['email'])) {
        throw new InvalidArgumentException('The ' . $role . ' email address is not valid.');
    }
    if (!preg_match('/^[A-Z]{2}$/', (string) $data['cc'])) {
        throw new InvalidArgumentException('The ' . $role . ' country must be a two-letter code.');
    }
}

/**
 * Creates mod_centralnicepp_contacts if it does not exist. The only local state of the module: the
 * contacts it created (or found with bin/sync-contacts.php), so registrations can reuse them.
 * userid is the WHMCS client that owns the contact; 0 means shared or unknown (seen on domains of
 * more than one client): such a contact is never reused and never edited in place.
 */
function centralnicepp_ensureContactsTable(): void
{
    static $checked = false;
    if ($checked) {
        return;
    }
    if (!Capsule::schema()->hasTable('mod_centralnicepp_contacts')) {
        Capsule::schema()->create('mod_centralnicepp_contacts', function (Blueprint $table) {
            $table->increments('id');
            $table->string('EPPid', 16)->unique();
            $table->string('email', 255);
            $table->string('name', 255);
            $table->string('domain', 255)->nullable();
            $table->unsignedInteger('userid')->default(0)->index();
            $table->timestamps();
        });
    } elseif (!Capsule::schema()->hasColumn('mod_centralnicepp_contacts', 'userid')) {
        // Rows from before the column existed are of unknown ownership (0).
        Capsule::schema()->table('mod_centralnicepp_contacts', function (Blueprint $table) {
            $table->unsignedInteger('userid')->default(0)->index();
        });
    }
    $checked = true;
}

/**
 * Stores or updates a contact row. $userid null keeps the stored owner.
 */
function centralnicepp_storeContact(string $eppId, array $data, ?string $domain, ?int $userid = null): void
{
    centralnicepp_ensureContactsTable();
    $now = date('Y-m-d H:i:s');
    $eppId = strtoupper($eppId);
    $exists = Capsule::table('mod_centralnicepp_contacts')->where('EPPid', $eppId)->exists();
    $values = [
        'email' => mb_substr((string) $data['email'], 0, 255),
        'name' => mb_substr((string) $data['name'], 0, 255),
        'updated_at' => $now,
    ];
    if ($domain !== null) {
        $values['domain'] = $domain;
    }
    if ($userid !== null) {
        $values['userid'] = max(0, $userid);
    }
    if ($exists) {
        Capsule::table('mod_centralnicepp_contacts')->where('EPPid', $eppId)->update($values);
    } else {
        Capsule::table('mod_centralnicepp_contacts')->insert($values + ['EPPid' => $eppId, 'created_at' => $now]);
    }
}

/**
 * The WHMCS client that owns a contact of ours according to mod_centralnicepp_contacts, or 0
 * (shared, unknown, or not in the table).
 */
function centralnicepp_contactOwner(string $eppId): int
{
    centralnicepp_ensureContactsTable();
    return (int) Capsule::table('mod_centralnicepp_contacts')->where('EPPid', strtoupper($eppId))->value('userid');
}

/**
 * Whether this client's changes may be written into a contact of ours: it is recorded for exactly this
 * client, and the domain it was created for is not another WHMCS client's now (moved since). Domains
 * that reused the contact and were moved are found by Sync, see centralnicepp_noteSharedContacts().
 */
function centralnicepp_contactEditableBy(string $eppId, int $userid): bool
{
    if ($userid <= 0 || centralnicepp_contactOwner($eppId) !== $userid) {
        return false;
    }
    $domain = (string) Capsule::table('mod_centralnicepp_contacts')->where('EPPid', strtoupper($eppId))->value('domain');
    return $domain === '' || !Capsule::table('tbldomains')
        ->where('registrar', 'centralnicepp')
        ->whereIn('domain', centralnicepp_domainForms($domain))
        ->whereIn('status', CENTRALNICEPP_LIVE_STATUSES)
        ->where('userid', '!=', $userid)
        ->exists();
}

/**
 * Marks the contacts of a domain that are recorded for another WHMCS client as shared (0). Run by Sync,
 * so a domain moved to another client stops the previous client from changing its contacts in place
 * (EPP cannot tell which domains use a contact).
 */
function centralnicepp_noteSharedContacts(InfoDomainResponse $info, int $userid): void
{
    $ids = [trim((string) $info->getDomainRegistrant())];
    foreach ($info->getContactIdsByType() as $typeIds) {
        $ids = array_merge($ids, $typeIds);
    }
    foreach (array_unique(array_map('strtoupper', array_filter($ids))) as $id) {
        if (!in_array(centralnicepp_contactOwner($id), [0, $userid], true)) {
            Capsule::table('mod_centralnicepp_contacts')->where('EPPid', $id)->update(['userid' => 0, 'updated_at' => date('Y-m-d H:i:s')]);
        }
    }
}

/**
 * Whether the registry shows that $registrar, which it names as the registrar of a domain, is this
 * account under another id than the EPP username: the registrant is a contact this module recorded, and
 * it belongs to the same registrar. After a real transfer away the contact stays with us.
 */
function centralnicepp_isOurOtherId(Client $client, string $registrar, string $registrantId): bool
{
    if ($registrantId === '') {
        return false;
    }
    centralnicepp_ensureContactsTable();
    if (!Capsule::table('mod_centralnicepp_contacts')->where('EPPid', strtoupper($registrantId))->exists()) {
        return false;
    }
    try {
        return strcasecmp(trim((string) $client->contactInfo($registrantId)->getContactClientId()), trim($registrar)) === 0;
    } catch (eppException $e) {
        if (centralnicepp_isEppError($e, Client::AUTHORIZATION_ERROR) || centralnicepp_isEppError($e, Client::OBJECT_DOES_NOT_EXIST)) {
            return false;
        }
        throw $e;
    }
}

/**
 * A contact of ours holding the given data for WHMCS client $userid: an earlier one of the same
 * client with the same email and data if there is one, else a new contact. Contacts are never
 * shared between clients: a shared contact edited by one client would change the other's domains.
 * Contacts on pendingDelete (CentralNic purges unlinked contacts) are not reused.
 *
 * @param string[] $notThese ids (upper-case) not to reuse, because they are about to get other data
 */
function centralnicepp_contactFor(array $data, string $role, ?string $domain, int $userid, array $notThese = []): string
{
    static $memo = [];

    centralnicepp_validateContactData($data, $role);
    $key = $userid . ':' . md5(json_encode($data));
    if (isset($memo[$key]) && !in_array($memo[$key], $notThese, true)) {
        return $memo[$key];
    }

    $client = centralnicepp_epp();

    centralnicepp_ensureContactsTable();
    $candidates = $userid > 0
        ? Capsule::table('mod_centralnicepp_contacts')
            ->where('email', $data['email'])
            ->where('userid', $userid)
            ->orderBy('id', 'desc')
            ->pluck('EPPid')
        : [];

    foreach ($candidates as $candidate) {
        if (in_array(strtoupper((string) $candidate), $notThese, true)) {
            continue;
        }
        try {
            $contact = $client->contactInfo($candidate);
        } catch (eppException $e) {
            if (centralnicepp_isEppError($e, Client::OBJECT_DOES_NOT_EXIST) || centralnicepp_isEppError($e, Client::AUTHORIZATION_ERROR)) {
                Capsule::table('mod_centralnicepp_contacts')->where('EPPid', $candidate)->delete();
                continue;
            }
            throw $e;
        }
        if ($client->isOurs($contact->getContactClientId()) && !$contact->hasStatus('pendingDelete') && centralnicepp_contactMatches($contact, $data)) {
            return $memo[$key] = strtoupper((string) $candidate);
        }
    }

    $prefix = (string) (centralnicepp_settings()['ContactPrefix'] ?? '');
    $data['authInfo'] = Client::randomPassword();

    for ($attempt = 0; $attempt < 3; $attempt++) {
        $data['id'] = Client::newContactId($prefix);
        try {
            $id = strtoupper($client->contactCreate($data));
            centralnicepp_storeContact($id, $data, $domain, $userid);
            return $memo[$key] = $id;
        } catch (eppException $e) {
            // A random id that happens to exist already: try another one.
            if (!centralnicepp_isEppError($e, Client::OBJECT_EXISTS)) {
                throw $e;
            }
        }
    }

    throw new RuntimeException('Could not create a contact with a unique id at CentralNic.');
}

/**
 * The tech contact for new domains: the configured registrar contact, or the admin contact.
 */
function centralnicepp_techContact(string $adminId): string
{
    $tech = strtoupper(trim((string) (centralnicepp_settings()['TechContact'] ?? '')));
    return $tech !== '' ? $tech : $adminId;
}

/**
 * Registrant, admin and tech contact ids for a new or transferred domain from the WHMCS params.
 *
 * @return array{registrant: string, admin: string, tech: string}
 */
function centralnicepp_contactsFromParams(array $params, string $domain): array
{
    $registrantData = centralnicepp_contactDataFromParams($params);
    if ($registrantData === null) {
        throw new InvalidArgumentException('The registrant email address is empty.');
    }
    $userid = (int) ($params['userid'] ?? 0);
    $registrant = centralnicepp_contactFor($registrantData, 'registrant', $domain, $userid);

    $adminData = centralnicepp_contactDataFromParams($params, 'admin');
    $admin = $adminData !== null ? centralnicepp_contactFor($adminData, 'admin', $domain, $userid) : $registrant;

    return ['registrant' => $registrant, 'admin' => $admin, 'tech' => centralnicepp_techContact($admin)];
}

/**
 * Turns on the registrar lock (clientTransferProhibited) of a domain just registered or transferred
 * in. domain:create has no status element (RFC 5731), so this is a domain:update right after it.
 * A failure is only logged: the registration or transfer itself has succeeded.
 *
 * @param InfoDomainResponse|null $info the domain's current info, if already fetched (no update when
 *                                      the lock is on already)
 */
function centralnicepp_lockNewDomain(Client $client, string $domain, ?InfoDomainResponse $info, string $context): void
{
    try {
        if ($info && $info->hasStatus('clientTransferProhibited')) {
            return;
        }
        $add = new eppDomain($domain);
        $add->addStatus(Client::status('clientTransferProhibited'));
        $client->domainUpdate($domain, $add);
    } catch (\Exception $e) {
        logActivity('centralnicepp ' . $context . ' ' . $domain . ': done, but turning on the registrar lock failed: '
            . $e->getMessage() . ' Turn on the registrar lock of the domain to retry.');
    }
}

/**
 * Finishes a completed incoming transfer: turns the registrar lock on and replaces the previous
 * registrar's contacts (only those that are not ours, so it is safe to repeat). Failures are only
 * logged, the transfer itself has succeeded.
 */
function centralnicepp_finishTransfer(Client $client, string $domain, InfoDomainResponse $info, array $params, string $context): void
{
    centralnicepp_lockNewDomain($client, $domain, $info, $context);

    try {
        centralnicepp_takeOverContacts($domain, $info, $params);
    } catch (\Exception $e) {
        logActivity('centralnicepp ' . $context . ' ' . $domain . ': transferred, but replacing the contacts failed: ' . $e->getMessage()
            . ' Save the contact details of the domain to retry.');
    }
}

/**
 * The registrant params (client details and userid) for a function WHMCS may call without them:
 * the WHMCS documentation lists only domain fields for TransferSync, while its module parameter
 * reference says every function gets the client details. Given params are used when they have
 * them; otherwise the domain's client is read from WHMCS (GetClientsDetails), and admin is the
 * registrant.
 */
function centralnicepp_registrantParams(array $params): array
{
    if (trim((string) ($params['email'] ?? '')) !== '' && (int) ($params['userid'] ?? 0) > 0) {
        return $params;
    }

    $domainId = (int) ($params['domainid'] ?? 0);
    $row = Capsule::table('tbldomains')->where('id', $domainId)->first(['id', 'userid', 'orderid']);
    if (!$row || (int) $row->userid <= 0) {
        throw new RuntimeException('The WHMCS domain #' . $domainId . ' or its client was not found.');
    }

    $result = localAPI('GetClientsDetails', ['clientid' => (int) $row->userid, 'stats' => false]);
    if (($result['result'] ?? '') !== 'success') {
        throw new RuntimeException('GetClientsDetails failed: ' . ($result['message'] ?? 'no answer'));
    }
    $details = isset($result['client']) && is_array($result['client']) ? $result['client'] + $result : $result;
    // The order may name another contact of the client as the registrant; RegisterDomain and TransferDomain get
    // that one. GetClientsDetails has no parameter for it, but loads the WHMCS function that has.
    $contactId = (int) Capsule::table('tblorders')->where('id', (int) ($row->orderid ?? 0))->value('contactid');
    if ($contactId > 0) {
        if (!function_exists('getClientsDetails')) {
            throw new RuntimeException('The registrant contact #' . $contactId . ' of the order cannot be read.');
        }
        $details = getClientsDetails((int) $row->userid, $contactId);
    }
    // Stored HTML-encoded; WHMCS decodes only what it passes to the registrar functions itself.
    $get = function (string $key) use ($details): string {
        return html_entity_decode((string) ($details[$key] ?? ''), ENT_QUOTES, 'UTF-8');
    };

    $contact = ['userid' => (int) $row->userid];
    foreach (['firstname', 'lastname', 'companyname', 'email', 'address1', 'address2', 'city', 'state', 'postcode'] as $key) {
        $contact[$key] = $get($key);
    }
    // As WHMCS passes it to RegisterDomain and TransferDomain: the code, not the name.
    $contact['state'] = $get('statecode') ?: $contact['state'];
    $contact['countrycode'] = (string) ($details['countrycode'] ?? $details['country'] ?? '');
    $contact['fullphonenumber'] = (string) ($details['phonenumberformatted'] ?? $details['phonenumber'] ?? '');

    // No 'original' copy (GetClientsDetails returns the stored data) and no admin* fields: admin
    // becomes the registrant (centralnicepp_contactsFromParams()).
    foreach (array_keys($params) as $key) {
        if ($key === 'original' || strpos((string) $key, 'admin') === 0) {
            unset($params[$key]);
        }
    }

    return $contact + $params;
}

/**
 * Sets the contacts of a domain in one domain:update. $wanted maps registrant/admin/tech/billing
 * to a contact id (the only contact of that type afterwards), false (remove every contact of that
 * type) or null (leave as is).
 */
function centralnicepp_setDomainContacts(string $domain, InfoDomainResponse $info, array $wanted): void
{
    $add = new eppDomain($domain);
    $remove = new eppDomain($domain);
    $hasAdd = false;
    $hasRemove = false;
    $change = null;

    foreach ($wanted as $type => $newId) {
        if ($newId === null) {
            continue;
        }
        if ($type === 'registrant') {
            if (is_string($newId) && strcasecmp((string) $info->getDomainRegistrant(), $newId) !== 0) {
                $change = new eppDomain($domain);
                $change->setRegistrant($newId);
            }
            continue;
        }

        $current = $info->getContactIdsByType()[$type] ?? [];
        $keep = false;
        foreach ($current as $oldId) {
            if (is_string($newId) && strcasecmp($oldId, $newId) === 0) {
                $keep = true;
                continue;
            }
            $remove->addContact(new eppContactHandle($oldId, $type));
            $hasRemove = true;
        }
        if (is_string($newId) && !$keep) {
            $add->addContact(new eppContactHandle($newId, $type));
            $hasAdd = true;
        }
    }

    if ($hasAdd || $hasRemove || $change) {
        centralnicepp_epp()->domainUpdate($domain, $hasAdd ? $add : null, $hasRemove ? $remove : null, $change);
    }
}

/**
 * Replaces the contacts of a domain that came from another registrar with ours built from the
 * WHMCS params. CentralNic transfers only the domain (and its subordinate hosts); the contacts stay
 * with the previous registrar, and contacts of another registrar cannot be assigned to a domain
 * anew, so after a transfer the domain gets our own contacts. Only the roles held by contacts
 * that are not ours are replaced; a billing contact of the previous registrar is removed.
 */
function centralnicepp_takeOverContacts(string $domain, InfoDomainResponse $info, array $params): void
{
    $client = centralnicepp_epp();
    $foreign = function (array $ids) use ($client): bool {
        foreach ($ids as $id) {
            try {
                if (!$client->isOurs($client->contactInfo($id)->getContactClientId())) {
                    return true;
                }
            } catch (eppException $e) {
                if (centralnicepp_isEppError($e, Client::AUTHORIZATION_ERROR) || centralnicepp_isEppError($e, Client::OBJECT_DOES_NOT_EXIST)) {
                    return true;
                }
                throw $e;
            }
        }
        return false;
    };

    // A suffix without contacts: nothing to take over.
    if (!centralnicepp_domainHasContacts($info)) {
        return;
    }

    $types = $info->getContactIdsByType();
    $registrant = trim((string) $info->getDomainRegistrant());
    $replace = [
        'registrant' => $registrant === '' || $foreign([$registrant]),
        'admin' => empty($types['admin']) || $foreign($types['admin']),
        'tech' => empty($types['tech']) || $foreign($types['tech']),
    ];
    $removeBilling = !empty($types['billing']) && $foreign($types['billing']);

    if (!in_array(true, $replace, true) && !$removeBilling) {
        return;
    }

    $contacts = centralnicepp_contactsFromParams(centralnicepp_registrantParams($params), $domain);
    $wanted = ['billing' => $removeBilling ? false : null];
    foreach ($replace as $type => $needed) {
        $wanted[$type] = $needed ? $contacts[$type] : null;
    }
    centralnicepp_setDomainContacts($domain, $info, $wanted);
}

/**
 * Nameserver hostnames from the WHMCS params (ns1..ns5), lower-case ASCII, without duplicates.
 *
 * @return string[]
 */
function centralnicepp_nameserversFromParams(array $params): array
{
    $nameservers = [];
    for ($i = 1; $i <= 5; $i++) {
        $host = trim(explode('|', (string) ($params['ns' . $i] ?? ''))[0]);
        if ($host === '') {
            continue;
        }
        $host = centralnicepp_asciiDomain($host);
        if (!in_array($host, $nameservers, true)) {
            $nameservers[] = $host;
        }
    }
    return $nameservers;
}

/**
 * Validates a DS record from the client area form and returns it normalized.
 */
function centralnicepp_validateDs($keyTag, $alg, $digestType, $digest): array
{
    $keyTag = trim((string) $keyTag);
    $alg = trim((string) $alg);
    $digestType = trim((string) $digestType);
    $digest = strtoupper(preg_replace('/\s+/', '', (string) $digest));

    if (!ctype_digit($keyTag) || (int) $keyTag > 65535) {
        throw new InvalidArgumentException(centralnicepp_lang('centralnicepp_dnssec_err_keytag', 'The key tag must be a number between 0 and 65535.'));
    }
    if (!in_array($alg, ['8', '10', '13', '14', '15', '16'], true)) {
        throw new InvalidArgumentException(centralnicepp_lang('centralnicepp_dnssec_err_algorithm', 'Unsupported DNSSEC algorithm.'));
    }
    $lengths = ['2' => 64, '4' => 96];
    if (!isset($lengths[$digestType])) {
        throw new InvalidArgumentException(centralnicepp_lang('centralnicepp_dnssec_err_digesttype', 'Unsupported digest type.'));
    }
    if (!ctype_xdigit($digest) || strlen($digest) !== $lengths[$digestType]) {
        throw new InvalidArgumentException(centralnicepp_lang('centralnicepp_dnssec_err_digest', 'The digest must be a hexadecimal string of the length its digest type requires.'));
    }

    return ['keyTag' => $keyTag, 'alg' => $alg, 'digestType' => $digestType, 'digest' => $digest];
}
