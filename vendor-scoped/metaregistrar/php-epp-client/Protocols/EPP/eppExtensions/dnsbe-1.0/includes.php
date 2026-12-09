<?php
$this->addExtension('dnsbe', 'http://www.dns.be/xml/epp/dnsbe-1.0');
#
# Load the DNSBE specific additions
#

include_once(dirname(__FILE__) . '/eppResponses/dnsbeEppCreateResponse.php');

include_once(dirname(__FILE__) . '/eppRequests/dnsbeEppCreateDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/dnsbeEppCreateDomainResponse.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\dnsbeEppCreateDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\dnsbeEppCreateDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/dnsbeEppCreateContactRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/dnsbeEppCreateContactResponse.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\dnsbeEppCreateContactRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\dnsbeEppCreateContactResponse');

include_once(dirname(__FILE__) . '/eppRequests/dnsbeEppAuthcodeRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\dnsbeEppAuthcodeRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppResponse');

include_once(dirname(__FILE__) . '/eppRequests/dnsbeEppInfoDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/dnsbeEppInfoDomainResponse.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\dnsbeEppInfoDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\dnsbeEppInfoDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/dnsbeEppTransferRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/dnsbeEppTransferResponse.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\dnsbeEppTransferRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\dnsbeEppTransferResponse');

include_once(dirname(__FILE__) . '/eppRequests/dnsbeEppUpdateContactRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/dnsbeEppUpdateContactResponse.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\dnsbeEppUpdateContactRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\dnsbeEppUpdateContactResponse');

include_once(dirname(__FILE__) . '/eppRequests/dnsbeEppDeleteDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/dnsbeEppDeleteDomainResponse.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\dnsbeEppDeleteDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\dnsbeEppDeleteDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/dnsbeEppUndeleteDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/dnsbeEppUndeleteDomainResponse.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\dnsbeEppUndeleteDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\dnsbeEppUndeleteDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/dnsbeEppReactivateDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/dnsbeEppReactivateDomainResponse.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\dnsbeEppReactivateDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\dnsbeEppReactivateDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/dnsbeEppInfoContactRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/dnsbeEppInfoContactResponse.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\dnsbeEppInfoContactRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\dnsbeEppInfoContactResponse');

include_once(dirname(__FILE__) . '/eppRequests/dnsbeEppCheckDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/dnsbeEppCheckDomainResponse.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\dnsbeEppCheckDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\dnsbeEppCheckDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/dnsbeEppUpdateDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/dnsbeEppUpdateDomainResponse.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\dnsbeEppUpdateDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\dnsbeEppUpdateDomainResponse');

include_once(dirname(__FILE__) . '/eppExceptions/dnsbeEppException.php');
$this->addException('CentralNicEpp\Vendor\Metaregistrar\EPP\dnsbeEppException');

include_once(dirname(__FILE__) . '/eppResponses/dnsbeEppPollResponse.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\eppPollRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\dnsbeEppPollResponse');
