<?php

namespace CentralNicEpp\Epp;

use CentralNicEpp\Vendor\Metaregistrar\EPP\eppDnssecInfoDomainResponse;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppSecdns;

/**
 * domain:info response with the secDNS-1.1 and rgp-1.0 extensions read together.
 */
class InfoDomainResponse extends eppDnssecInfoDomainResponse
{
    const NS_RGP = 'urn:ietf:params:xml:ns:rgp-1.0';

    /**
     * Domain status names (s attribute values), e.g. ['ok'] or ['clientTransferProhibited'].
     *
     * @return string[]
     */
    public function getStatusNames(): array
    {
        $names = [];
        foreach ((array) $this->getDomainStatuses() as $status) {
            $names[] = (string) $status->getStatusname();
        }
        return $names;
    }

    public function hasStatus(string $status): bool
    {
        return in_array($status, $this->getStatusNames(), true);
    }

    /**
     * RGP statuses from rgp:infData, e.g. ['addPeriod'], ['autoRenewPeriod'], ['redemptionPeriod'].
     *
     * @return string[]
     */
    public function getRgpStatuses(): array
    {
        $statuses = [];
        foreach ($this->getElementsByTagNameNS(self::NS_RGP, 'rgpStatus') as $node) {
            $statuses[] = (string) $node->getAttribute('s');
        }
        return $statuses;
    }

    public function hasRgpStatus(string $status): bool
    {
        return in_array($status, $this->getRgpStatuses(), true);
    }

    /**
     * In the Redemption Grace Period (restorable with an RGP restore). CentralNic shows it both
     * as an RGP status and as a domain status.
     */
    public function isInRedemption(): bool
    {
        return $this->hasRgpStatus('redemptionPeriod') || $this->hasStatus('redemptionPeriod');
    }

    /**
     * DS records as plain arrays, in the order the registry returned them.
     *
     * @return array<int, array{keyTag: string, alg: string, digestType: string, digest: string}>
     */
    public function getDsRecords(): array
    {
        $records = [];
        foreach ((array) $this->getKeydata() as $secdns) {
            /* @var eppSecdns $secdns */
            $records[] = [
                'keyTag' => (string) $secdns->getKeytag(),
                'alg' => (string) $secdns->getAlgorithm(),
                'digestType' => (string) $secdns->getDigestType(),
                'digest' => (string) $secdns->getDigest(),
            ];
        }
        return $records;
    }

    /**
     * Hostnames of the delegated nameservers, lower-case.
     *
     * @return string[]
     */
    public function getNameserverNames(): array
    {
        $names = [];
        foreach ((array) $this->getDomainNameservers() as $host) {
            $names[] = strtolower(rtrim((string) $host->getHostname(), '.'));
        }
        return $names;
    }

    /**
     * Contact ids by type ('admin' => [...], 'tech' => [...], 'billing' => [...]).
     *
     * @return array<string, string[]>
     */
    public function getContactIdsByType(): array
    {
        $contacts = [];
        foreach ((array) $this->getDomainContacts() as $handle) {
            $contacts[$handle->getContactType()][] = (string) $handle->getContactHandle();
        }
        return $contacts;
    }

    /**
     * The date of the last transfer (domain:trDate), or null.
     */
    public function getDomainTransferDate()
    {
        return $this->queryPath('/epp:epp/epp:response/epp:resData/domain:infData/domain:trDate');
    }
}
