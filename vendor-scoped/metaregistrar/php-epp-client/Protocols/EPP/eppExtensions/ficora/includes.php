<?php
$this->addExtension('ficora','http://www.ficora.fi/epp/ficora');

include_once(dirname(__FILE__) . '/eppData/ficoraEppContactPostalInfo.php');
include_once(dirname(__FILE__) . '/eppData/ficoraEppDomain.php');

include_once(dirname(__FILE__) . '/eppRequests/ficoraEppRenewRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\ficoraEppRenewRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppRenewResponse');

include_once(dirname(__FILE__) . '/eppRequests/ficoraEppInfoDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/ficoraEppInfoDomainResponse.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\ficoraEppInfoDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\ficoraEppInfoDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/ficoraEppInfoContactRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/ficoraEppInfoContactResponse.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\ficoraEppInfoContactRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\ficoraEppInfoContactResponse');

include_once(dirname(__FILE__) . '/eppRequests/ficoraEppUpdateContactRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\ficoraEppUpdateContactRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppUpdateContactResponse');

include_once(dirname(__FILE__) . '/eppRequests/ficoraEppCheckBalanceRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/ficoraEppCheckBalanceResponse.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\ficoraEppCheckBalanceRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\ficoraEppCheckBalanceResponse');

include_once(dirname(__FILE__) . '/eppRequests/ficoraEppUpdateDomainRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\ficoraEppUpdateDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppUpdateDomainResponse');

include_once(dirname(__FILE__) . '/eppResponses/ficoraEppCheckContactResponse.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\eppCheckContactRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\ficoraEppCheckContactResponse');

include_once(dirname(__FILE__) . '/eppRequests/ficoraEppCreateContactRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\ficoraEppCreateContactRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppCreateContactResponse');

include_once(dirname(__FILE__). '/eppRequests/ficoraEppDnssecUpdateDomainRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\ficoraEppDnssecUpdateDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppUpdateDomainResponse');
