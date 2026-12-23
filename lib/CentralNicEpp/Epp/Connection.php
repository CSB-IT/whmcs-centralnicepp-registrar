<?php

namespace CentralNicEpp\Epp;

use CentralNicEpp\Vendor\Metaregistrar\EPP\eppConnection;
use CentralNicEpp\Vendor\Metaregistrar\EPP\eppException;

/**
 * Metaregistrar connection set up for the CentralNic registry.
 *
 * The library is this module's own scoped copy (vendor-scoped/, CentralNicEpp\Vendor\Metaregistrar\EPP,
 * built by bin/scope-vendor.php), so a Metaregistrar copy in another WHMCS module cannot replace it.
 *
 * Login services: domain, contact, host (the eppConnection defaults). Login extensions:
 * secDNS-1.1 (DS data interface) and rgp-1.0. The fee extension is deliberately not announced:
 * without it the registry refuses every billable command on premium and Early Access domains, so
 * nothing can be bought above the standard price.
 *
 * secDNS and rgp each map eppInfoDomainRequest to their own response class and the last one wins,
 * so domain:info is re-mapped to InfoDomainResponse, which reads both. contact:info is re-mapped to
 * InfoContactResponse (decoded getters, statuses).
 */
class Connection extends eppConnection
{
    /**
     * @param bool        $logging      Metaregistrar raw traffic log (with setLogFile())
     * @param string|null $settingsfile unused, kept for the parent signature
     */
    public function __construct($logging = false, $settingsfile = null)
    {
        parent::__construct($logging, $settingsfile);

        parent::setLanguage('en');
        parent::enableDnssec();
        parent::enableRgp();

        $this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\eppInfoDomainRequest', InfoDomainResponse::class);
        $this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\eppInfoContactRequest', InfoContactResponse::class);
    }

    /**
     * Two corrections for an answer that is not XML. If other code of the PHP process has turned on
     * libxml_use_internal_errors(), upstream returns null and request() then fails with a TypeError, which
     * callers that catch \Exception miss. Otherwise its error handler throws out of loadXML() and stays
     * installed for the rest of the process.
     */
    public function writeandread($content)
    {
        try {
            $response = parent::writeandread($content);
        } catch (eppException $e) {
            $handler = set_error_handler(null);
            restore_error_handler();
            if ($handler === [$this, 'HandleXmlError']) {
                restore_error_handler();
            }
            throw $e;
        }
        if ($response === null) {
            throw new eppException('Unreadable answer from the CentralNic EPP server.');
        }
        return $response;
    }
}
