<?php
$this->addExtension('keysys','http://www.key-systems.net/epp/keysys-1.0');

include_once(dirname(__FILE__) . '/eppRequests/rrpproxyEppUpdateDomainRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\rrpproxyEppUpdateDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppUpdateDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/rrpproxyEppWhoisPrivacyRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\rrpproxyEppWhoisPrivacyRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppUpdateDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/rrpproxyEppTrusteeRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\rrpproxyEppTrusteeRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppUpdateDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/rrpproxyEppRenewalmodeRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\rrpproxyEppRenewalmodeRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppUpdateDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/rrpproxyEppTransferDomainRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\rrpproxyEppTransferDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppTransferResponse');

include_once(dirname(__FILE__) . '/eppResponses/rrpproxyEppInfoContactResponse.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\eppInfoContactRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\rrpproxyEppInfoContactResponse');

include_once(dirname(__FILE__) . '/eppRequests/rrpproxyEppInfoDomainRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\rrpproxyEppInfoDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\rrpproxyEppInfoDomainResponse');