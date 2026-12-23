<?php

namespace CentralNicEpp\Epp;

use CentralNicEpp\Vendor\Metaregistrar\EPP\eppCheckContactRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppCheckDomainRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppCheckHostRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppContact;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppContactHandle;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppContactPostalInfo;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppCreateContactRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppCreateDomainRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppCreateHostRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppDeleteContactRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppDeleteDomainRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppDeleteHostRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppDnssecUpdateDomainRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppDomain;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppException;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppHelloRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppHost;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppInfoContactRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppInfoDomainRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppInfoHostRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppRenewRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppResponse;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppRgpRestoreRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppSecdns;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppStatus;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppTransferRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppTransferResponse;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppUpdateContactRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppUpdateDomainRequest;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppUpdateHostRequest;
use RuntimeException;

/**
 * Thin CentralNic EPP client on top of Metaregistrar's php-epp-client.
 *
 * One session per instance: the first command logs in, and the destructor logs out. CentralNic
 * drops a session after 300 seconds without a command, so a session idle for longer than
 * KEEPALIVE_SECONDS gets a <hello> first, and is reopened if that fails. After a transport failure (a
 * timeout, a closed connection) the connection is dropped without a logout, so the next command starts
 * on a new one and cannot read the late answer of the failed command.
 *
 * Has no WHMCS dependency, so the bin/ scripts can use it outside WHMCS too. Inside WHMCS every
 * command and response goes to the module log through logModuleCall().
 */
class Client
{
    const PROD_HOST = 'ssl://epp.centralnic.com';
    const OTE_HOST = 'ssl://epp-ote.centralnic.com';
    const PORT = 700;
    const KEEPALIVE_SECONDS = 240;

    /** Objects per <check> command (Operations Manual 10.7.1) */
    const CHECK_LIMIT = 50;

    /** EPP result codes */
    const AUTHORIZATION_ERROR = 2201;
    const AUTHENTICATION_ERROR = 2202;
    const OBJECT_EXISTS = 2302;
    const OBJECT_DOES_NOT_EXIST = 2303;
    const STATUS_PROHIBITS_OPERATION = 2304;
    /** 2500-2502: the server closes the connection after the answer */
    const SERVER_CLOSING = 2500;

    /** @var array */
    private $settings;

    /** @var Connection|null */
    private $connection;

    /** @var int */
    private $lastActivity = 0;

    /**
     * @param array $settings hostname, port, username (registrar ID, e.g. H1234567), password,
     *                        timeout (seconds), logModule (logModuleCall module name, default
     *                        'centralnicepp'), logFile (optional Metaregistrar raw log file),
     *                        certFile / keyFile / certPassword (TLS client certificate registered
     *                        in the Registrar Console, PEM; keyFile may be empty when the key is
     *                        in certFile), registrarId (the clID of our objects, default: the username)
     */
    public function __construct(array $settings)
    {
        if (empty($settings['username']) || !isset($settings['password'])) {
            throw new RuntimeException('CentralNic EPP username (registrar ID) and password are not configured.');
        }
        $this->settings = $settings + [
            'hostname' => self::PROD_HOST,
            'port' => self::PORT,
            'timeout' => 30,
            'logModule' => 'centralnicepp',
            'logFile' => null,
            'certFile' => null,
            'keyFile' => null,
            'certPassword' => null,
            'registrarId' => null,
        ];
        self::peerName((string) $this->settings['hostname']);
    }

    /**
     * The TLS peer name of an EPP host setting ('ssl://epp.centralnic.com' -> 'epp.centralnic.com').
     * Only ssl:// and tls:// hosts are accepted: a plain tcp:// host would send the password unencrypted.
     */
    public static function peerName(string $hostname): string
    {
        if (!preg_match('#^(?:ssl|tls)://([a-z0-9.-]+)$#i', trim($hostname), $m)) {
            throw new RuntimeException('The EPP host must be ssl://hostname or tls://hostname, not ' . $hostname . '.');
        }
        return strtolower($m[1]);
    }

    /**
     * Stream context options for the EPP connection. The server certificate is always verified
     * against the system CA store, with its name checked against the host. Metaregistrar's own
     * enableCertification() is not used: it turns verify_peer off whenever its $selfsigned argument
     * is set, even to false (isset(false) is true, eppConnection::connect()).
     *
     * @return array{ssl: array<string, mixed>}
     */
    public static function sslContextOptions(array $settings): array
    {
        $ssl = [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'peer_name' => self::peerName((string) ($settings['hostname'] ?? '')),
            'allow_self_signed' => false,
            'disable_compression' => true,
            'SNI_enabled' => true,
            'crypto_method' => STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT') ? STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT : 0),
        ];
        if (!empty($settings['certFile'])) {
            $ssl['local_cert'] = $settings['certFile'];
            if (!empty($settings['keyFile'])) {
                $ssl['local_pk'] = $settings['keyFile'];
            }
            if (isset($settings['certPassword']) && $settings['certPassword'] !== '') {
                $ssl['passphrase'] = $settings['certPassword'];
            }
        }
        return ['ssl' => $ssl];
    }

    public function getUsername(): string
    {
        return (string) $this->settings['username'];
    }

    /**
     * The registrar id (clID) of our objects: the registrarId setting, else the EPP username.
     */
    public function getRegistrarId(): string
    {
        $id = trim((string) $this->settings['registrarId']);
        return $id !== '' ? $id : $this->getUsername();
    }

    /**
     * Whether a domain/contact/host clID is this registrar account (case-insensitive).
     */
    public function isOurs(?string $clientId): bool
    {
        return $clientId !== null && strcasecmp(trim($clientId), $this->getRegistrarId()) === 0;
    }

    public function disconnect(): void
    {
        try {
            if ($this->connection) {
                $this->connection->logout();
            }
        } catch (\Throwable $e) {
            // The session may already be gone; nothing to do.
        }
        $this->drop();
    }

    /**
     * Closes the connection without a logout: after a transport failure the logout would wait for an
     * answer too, or read the late answer of the failed command.
     */
    private function drop(): void
    {
        try {
            if ($this->connection) {
                $this->connection->disconnect();
            }
        } catch (\Throwable $e) {
        }
        $this->connection = null;
        $this->lastActivity = 0;
    }

    public function __destruct()
    {
        $this->disconnect();
    }

    /**
     * Sends a command and returns the response. Throws eppException for an EPP error result
     * (the code is the EPP result code), and an eppException with a code below 2000 or a
     * RuntimeException when the connection fails. The command is not repeated then: the registry may
     * have executed it.
     */
    public function request(eppRequest $request): eppResponse
    {
        $connection = $this->connection();
        $action = (new \ReflectionClass($request))->getShortName();

        try {
            $response = $connection->request($request);
        } catch (\Throwable $e) {
            $failed = $e instanceof eppException ? $e->getResponse() : null;
            $this->log($action, $request->saveXML(), $failed instanceof \DOMDocument ? $failed->saveXML() : $e->getMessage());
            if (self::isTransportError($e) || (int) $e->getCode() >= self::SERVER_CLOSING) {
                $this->drop();
            }
            throw $e;
        }

        $this->lastActivity = time();
        $this->log($action, $request->saveXML(), $response ? $response->saveXML() : '');

        if (!$response instanceof eppResponse) {
            $this->drop();
            throw new RuntimeException('No response from the CentralNic EPP server for ' . $action . '.');
        }

        return $response;
    }

    /**
     * Sends a <hello>, which keeps the session alive.
     */
    public function hello(): void
    {
        $this->connection();
        $this->sendHello();
    }

    /**
     * The <hello> on the open connection, which is dropped if it fails. Must not call connection(),
     * which calls this for the keepalive.
     */
    private function sendHello(): void
    {
        try {
            $this->connection->request(new eppHelloRequest());
        } catch (\Throwable $e) {
            $this->drop();
            throw $e;
        }
        $this->lastActivity = time();
    }

    /**
     * Whether the command got no EPP answer (a timeout, a closed connection, an unreadable answer), so
     * it is unknown whether the registry executed it. EPP error results have codes from 2000.
     */
    public static function isTransportError(\Throwable $e): bool
    {
        return !$e instanceof eppException || (int) $e->getCode() < 2000;
    }

    // ----------------------------------------------------------------------------------------
    // Domain
    // ----------------------------------------------------------------------------------------

    /**
     * Availability of any number of domains, CHECK_LIMIT per command. A command that fails as a
     * whole (e.g. a TLD the registry does not serve) is repeated name by name; the names that still
     * fail are left out of the result.
     *
     * @param string[] $domains
     * @return array<string, array{available: bool, reason: string|null}> keyed by lower-case name
     */
    public function domainCheck(array $domains): array
    {
        $domains = array_values(array_unique(array_map('strtolower', array_filter($domains))));
        $result = [];
        foreach (array_chunk($domains, self::CHECK_LIMIT) as $chunk) {
            try {
                $result += $this->domainCheckChunk($chunk);
            } catch (eppException $e) {
                // Without an EPP answer every further command would fail too.
                if (self::isTransportError($e)) {
                    throw $e;
                }
                if (count($chunk) === 1) {
                    continue;
                }
                foreach ($chunk as $domain) {
                    try {
                        $result += $this->domainCheckChunk([$domain]);
                    } catch (eppException $single) {
                        if ((int) $single->getCode() < 2000) {
                            throw $single;
                        }
                    }
                }
            }
        }
        return $result;
    }

    public function domainInfo(string $domain, ?string $authInfo = null): InfoDomainResponse
    {
        $object = new eppDomain($domain);
        if ($authInfo !== null && $authInfo !== '') {
            $object->setAuthorisationCode($authInfo);
        }
        $response = $this->request(new eppInfoDomainRequest($object));
        if (!$response instanceof InfoDomainResponse) {
            throw new RuntimeException('Unexpected domain:info response class ' . get_class($response));
        }
        return $response;
    }

    /**
     * @param array<string, string[]> $contacts type (admin, tech, billing) => contact ids
     * @param string[] $nameservers hostnames (host objects must exist, see ensureHosts())
     * @param array<int, array{keyTag: mixed, alg: mixed, digestType: mixed, digest: string}> $dsRecords
     */
    public function domainCreate(string $domain, int $years, string $registrant, array $contacts, array $nameservers, string $authInfo, array $dsRecords = [])
    {
        $object = new eppDomain($domain, $registrant);
        $object->setPeriod(max(1, min(10, $years)));
        foreach ($contacts as $type => $ids) {
            foreach ((array) $ids as $id) {
                $object->addContact(new eppContactHandle($id, $type));
            }
        }
        foreach ($nameservers as $ns) {
            $object->addHost(new eppHost($ns));
        }
        $object->setAuthorisationCode($authInfo);
        foreach ($dsRecords as $ds) {
            $object->addSecdns(self::secdns($ds));
        }
        return $this->request(new eppCreateDomainRequest($object));
    }

    /**
     * @param string $currentExpiry YYYY-MM-DD, the domain's current expiry date
     */
    public function domainRenew(string $domain, string $currentExpiry, int $years)
    {
        $object = new eppDomain($domain);
        $object->setPeriod(max(1, min(10, $years)));
        return $this->request(new eppRenewRequest($object, $currentExpiry));
    }

    /**
     * Transfer request (result 1001: pending until the losing registrar approves, or five days).
     *
     * @param int $years renewal years added by the transfer (gTLDs: at least 1); 0 sends no period
     */
    public function domainTransfer(string $domain, string $authInfo, int $years = 1): eppTransferResponse
    {
        $object = new eppDomain($domain);
        $object->setAuthorisationCode($authInfo);
        if ($years > 0) {
            $object->setPeriod(min(10, $years));
        }
        $response = $this->request(new eppTransferRequest(eppTransferRequest::OPERATION_REQUEST, $object));
        if (!$response instanceof eppTransferResponse) {
            throw new RuntimeException('Unexpected domain:transfer response class ' . get_class($response));
        }
        return $response;
    }

    /**
     * Transfer query: the status of the last transfer of the domain (pending, clientApproved,
     * clientRejected, clientCancelled, serverApproved, serverCancelled).
     */
    public function domainTransferQuery(string $domain, ?string $authInfo = null): eppTransferResponse
    {
        $object = new eppDomain($domain);
        if ($authInfo !== null && $authInfo !== '') {
            $object->setAuthorisationCode($authInfo);
        }
        $response = $this->request(new eppTransferRequest(eppTransferRequest::OPERATION_QUERY, $object));
        if (!$response instanceof eppTransferResponse) {
            throw new RuntimeException('Unexpected domain:transfer response class ' . get_class($response));
        }
        return $response;
    }

    public function domainUpdate(string $domain, ?eppDomain $add = null, ?eppDomain $remove = null, ?eppDomain $change = null)
    {
        if (!$add && !$remove && !$change) {
            throw new RuntimeException('Nothing to update on ' . $domain . '.');
        }
        return $this->request(new eppUpdateDomainRequest($domain, $add, $remove, $change));
    }

    /**
     * Adds and removes DS records (secDNS-1.1 DS data interface, the only one CentralNic uses).
     */
    public function domainUpdateDs(string $domain, array $addRecords, array $removeRecords)
    {
        $add = null;
        $remove = null;
        if ($addRecords) {
            $add = new eppDomain($domain);
            foreach ($addRecords as $ds) {
                $add->addSecdns(self::secdns($ds));
            }
        }
        if ($removeRecords) {
            $remove = new eppDomain($domain);
            foreach ($removeRecords as $ds) {
                $remove->addSecdns(self::secdns($ds));
            }
        }
        return $this->request(new eppDnssecUpdateDomainRequest($domain, $add, $remove));
    }

    /**
     * RGP restore of a domain in the Redemption Grace Period. CentralNic restores at once and
     * needs no restore report (Operations Manual 9.1.4.1, 10.12.1.2.1).
     */
    public function domainRestore(string $domain)
    {
        return $this->request(new eppRgpRestoreRequest(new eppDomain($domain)));
    }

    public function domainDelete(string $domain)
    {
        return $this->request(new eppDeleteDomainRequest(new eppDomain($domain)));
    }

    // ----------------------------------------------------------------------------------------
    // Contact
    // ----------------------------------------------------------------------------------------

    /**
     * @param string[] $ids
     * @return array<string, bool> id => available
     */
    public function contactCheck(array $ids): array
    {
        $handles = [];
        foreach ($ids as $id) {
            $handles[] = new eppContactHandle($id);
        }
        return (array) $this->request(new eppCheckContactRequest($handles))->getCheckedContacts();
    }

    /**
     * contact:info of a contact of ours. (CentralNic refuses it for other registrars' contacts
     * without an authInfo; upstream eppInfoContactRequest cannot send one in CDATA mode, it passes
     * a DOM node as element text, so this client does not offer it.)
     */
    public function contactInfo(string $id): InfoContactResponse
    {
        $response = $this->request(new eppInfoContactRequest(new eppContactHandle($id)));
        if (!$response instanceof InfoContactResponse) {
            throw new RuntimeException('Unexpected contact:info response class ' . get_class($response));
        }
        return $response;
    }

    /**
     * Creates a contact and returns its id. The postal info is sent as the int form only, so the
     * data must be 7-bit ASCII already (see centralnicepp_ascii()).
     *
     * @param array $data id, name, org, streets (string[] max 3), city, sp, pc, cc, voice, email, authInfo
     */
    public function contactCreate(array $data): string
    {
        $contact = new eppContact(self::postalInfo($data), $data['email'] ?? null, ($data['voice'] ?? '') !== '' ? $data['voice'] : null, null, $data['authInfo'] ?? null);
        $contact->setId($data['id']);

        $response = $this->request(new eppCreateContactRequest($contact));
        return (string) ($response->getContactId() ?: $data['id']);
    }

    /**
     * Replaces the postal info (int), voice and email of a contact. An empty org clears it.
     *
     * @param array $data name, org, streets, city, sp, pc, cc, voice, email
     */
    public function contactUpdate(string $id, array $data)
    {
        $postal = self::postalInfo($data);
        if (trim((string) ($data['org'] ?? '')) === '') {
            $postal->setOrganisationName('');
        }
        $change = new eppContact($postal, $data['email'] ?? null, ($data['voice'] ?? '') !== '' ? $data['voice'] : null);
        return $this->request(new eppUpdateContactRequest(new eppContactHandle($id), null, null, $change));
    }

    public function contactDelete(string $id)
    {
        return $this->request(new eppDeleteContactRequest(new eppContactHandle($id)));
    }

    // ----------------------------------------------------------------------------------------
    // Host
    // ----------------------------------------------------------------------------------------

    /**
     * @param string[] $hosts
     * @return array<string, bool> lower-case hostname => available (true: no such host object)
     */
    public function hostCheck(array $hosts): array
    {
        $result = [];
        foreach (array_chunk(array_values($hosts), self::CHECK_LIMIT) as $chunk) {
            $objects = [];
            foreach ($chunk as $host) {
                $objects[] = new eppHost($host);
            }
            foreach ((array) $this->request(new eppCheckHostRequest($objects))->getCheckedHosts() as $name => $available) {
                $result[strtolower($name)] = (bool) $available;
            }
        }
        return $result;
    }

    public function hostInfo(string $host)
    {
        return $this->request(new eppInfoHostRequest(new eppHost($host)));
    }

    /**
     * @param string[] $ipAddresses required for in-bailiwick hosts, ignored by CentralNic for others
     */
    public function hostCreate(string $host, array $ipAddresses = [])
    {
        return $this->request(new eppCreateHostRequest(new eppHost($host, array_values(array_filter($ipAddresses)))));
    }

    /**
     * @param string[] $addIps
     * @param string[] $removeIps
     */
    public function hostUpdate(string $host, array $addIps, array $removeIps, ?string $newName = null)
    {
        $add = $addIps ? new eppHost($host, array_values($addIps)) : null;
        $remove = $removeIps ? new eppHost($host, array_values($removeIps)) : null;
        $change = $newName !== null ? new eppHost($newName) : null;
        if (!$add && !$remove && !$change) {
            throw new RuntimeException('Nothing to update on host ' . $host . '.');
        }
        return $this->request(new eppUpdateHostRequest(new eppHost($host), $add, $remove, $change));
    }

    public function hostDelete(string $host)
    {
        return $this->request(new eppDeleteHostRequest(new eppHost($host)));
    }

    /**
     * Creates the host objects of the given nameservers that do not exist yet, without IP
     * addresses. A nameserver under the domain itself (a glue record) cannot be created this
     * way: it needs IP addresses, so it has to be registered first (RegisterNameserver).
     *
     * @param string[] $nameservers
     */
    public function ensureHosts(array $nameservers, string $domain): void
    {
        $nameservers = array_values(array_unique(array_map('strtolower', array_filter($nameservers))));
        if (!$nameservers) {
            return;
        }
        $domain = strtolower($domain);
        foreach ($this->hostCheck($nameservers) as $host => $available) {
            if (!$available) {
                continue;
            }
            if ($host === $domain || substr($host, -strlen('.' . $domain)) === '.' . $domain) {
                throw new RuntimeException('The nameserver ' . $host . ' is under ' . $domain
                    . ' and does not exist yet. Register it with its IP addresses first.');
            }
            $this->hostCreate($host);
        }
    }

    // ----------------------------------------------------------------------------------------
    // Helpers
    // ----------------------------------------------------------------------------------------

    /**
     * A domain status for eppDomain::addStatus(). The empty message keeps eppUpdateDomainRequest
     * from passing null to DOMDocument::createElement() (deprecated since PHP 8.1).
     */
    public static function status(string $name): eppStatus
    {
        $status = new eppStatus($name);
        $status->setMessage('');
        return $status;
    }

    /**
     * A random authInfo password. CentralNic accepts 16-48 characters with upper- and lower-case
     * letters, at least one digit and one non-alphanumeric character (GDPR changes document,
     * section 11). The symbols avoid XML-special characters and characters that are awkward to
     * copy or type in a shell (quotes, backslash, $, `, space); ambiguous letters are left out.
     */
    public static function randomPassword(int $length = 24): string
    {
        $length = max(16, min(48, $length));
        $sets = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnopqrstuvwxyz', '23456789', '#%+-=@_.:'];
        $all = implode('', $sets);
        $chars = [];
        foreach ($sets as $set) {
            $chars[] = $set[random_int(0, strlen($set) - 1)];
        }
        while (count($chars) < $length) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }
        return implode('', $chars);
    }

    /**
     * A new contact id: PREFIX-XXXXXXXX (3-16 characters, contact-1.0 clIDType). CentralNic
     * contact ids are case-insensitive.
     */
    public static function newContactId(string $prefix): string
    {
        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9_]/', '', $prefix));
        $prefix = substr($prefix !== '' ? $prefix : 'WH', 0, 7);
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $random = '';
        for ($i = 0; $i < 8; $i++) {
            $random .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $prefix . '-' . $random;
    }

    private static function postalInfo(array $data): eppContactPostalInfo
    {
        $streets = array_slice(array_values(array_filter(array_map('trim', (array) ($data['streets'] ?? [])), 'strlen')), 0, 3);
        $province = trim((string) ($data['sp'] ?? ''));
        $org = trim((string) ($data['org'] ?? ''));

        return new eppContactPostalInfo(
            trim((string) $data['name']),
            trim((string) $data['city']),
            strtoupper(trim((string) $data['cc'])),
            $org !== '' ? $org : null,
            $streets,
            $province !== '' ? $province : null,
            trim((string) ($data['pc'] ?? '')),
            eppContact::TYPE_INT
        );
    }

    private static function secdns(array $ds): eppSecdns
    {
        $secdns = new eppSecdns();
        $secdns->setKeytag((string) $ds['keyTag']);
        $secdns->setAlgorithm((string) $ds['alg']);
        $secdns->setDigestType((string) $ds['digestType']);
        $secdns->setDigest(strtoupper((string) $ds['digest']));
        return $secdns;
    }

    private function domainCheckChunk(array $domains): array
    {
        $response = $this->request(new eppCheckDomainRequest($domains));
        $result = [];
        foreach ((array) $response->getCheckedDomains() as $checked) {
            $result[strtolower((string) $checked['domainname'])] = [
                'available' => (bool) $checked['available'],
                'reason' => $checked['reason'],
            ];
        }
        return $result;
    }

    /**
     * A connection object that is not connected yet (the offline tests replace it).
     */
    protected function newConnection(): Connection
    {
        return new Connection(!empty($this->settings['logFile']));
    }

    private function connection(): Connection
    {
        if ($this->connection && $this->lastActivity && time() - $this->lastActivity > self::KEEPALIVE_SECONDS) {
            try {
                $this->sendHello();
            } catch (\Throwable $e) {
                // The connection is gone: a new one is opened below.
            }
        }

        if (!$this->connection) {
            $connection = $this->newConnection();
            if (!empty($this->settings['logFile'])) {
                $connection->setLogFile($this->settings['logFile']);
            }
            $connection->setHostname($this->settings['hostname']);
            $connection->setPort((int) $this->settings['port']);
            $connection->setUsername($this->settings['username']);
            $connection->setPassword($this->settings['password']);
            $connection->setTimeout((int) $this->settings['timeout']);
            // Upstream reads 5 more times after a timeout (6 x 30 seconds).
            $connection->setRetry(0);

            if (!empty($this->settings['certFile'])) {
                foreach (array_filter([$this->settings['certFile'], $this->settings['keyFile']]) as $file) {
                    if (!is_readable($file)) {
                        throw new RuntimeException('The CentralNic client certificate file ' . $file . ' is not readable.');
                    }
                }
            }
            // Our own context: client certificate, and the server certificate verified (see sslContextOptions()).
            $connection->setSslContext(stream_context_create(self::sslContextOptions($this->settings)));

            if (!$connection->connect()) {
                throw new RuntimeException('Could not connect to the CentralNic EPP server ' . $this->settings['hostname'] . ':' . $this->settings['port']
                    . '. Check that this server\'s IP address is on the access list in the Registrar Console (production only;'
                    . ' changes take up to 10 minutes) and that the client certificate is uploaded there.');
            }
            try {
                if (!$connection->login()) {
                    throw new RuntimeException('CentralNic EPP login failed.');
                }
            } catch (eppException $e) {
                $this->log('eppLoginRequest', 'login ' . $this->settings['username'], $e->getMessage());
                throw $e;
            }

            $this->connection = $connection;
            $this->lastActivity = time();
        }

        return $this->connection;
    }

    /**
     * The authInfo passwords (<domain:pw>, <contact:pw>, <pw>) of an EPP frame, so the module log
     * can mask them: whoever reads an auth code can transfer the domain away.
     *
     * @return string[]
     */
    public static function authInfoValues(string $xml): array
    {
        if ($xml === '' || strpos($xml, 'pw') === false) {
            return [];
        }
        preg_match_all('#<(?:[a-z]+:)?pw(?:\s[^>]*)?>\s*(?:<!\[CDATA\[(.*?)\]\]>|([^<]*))\s*</(?:[a-z]+:)?pw>#si', $xml, $matches, PREG_SET_ORDER);
        $values = [];
        foreach ($matches as $match) {
            $value = ($match[1] ?? '') !== '' ? $match[1] : html_entity_decode((string) ($match[2] ?? ''), ENT_QUOTES | ENT_XML1, 'UTF-8');
            if ($value !== '') {
                $values[] = $value;
                $values[] = htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
            }
        }
        return array_values(array_unique($values));
    }

    private function log(string $action, $request, $response): void
    {
        if (!function_exists('logModuleCall')) {
            return;
        }
        $secrets = array_merge([(string) $this->settings['password']], self::authInfoValues((string) $request), self::authInfoValues((string) $response));
        $secrets = array_values(array_unique(array_filter($secrets, 'strlen')));
        logModuleCall(
            $this->settings['logModule'],
            $action,
            (string) $request,
            (string) $response,
            null,
            $secrets
        );
    }
}
