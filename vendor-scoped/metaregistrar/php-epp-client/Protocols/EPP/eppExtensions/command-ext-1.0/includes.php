<?php

$this->addExtension('command-ext', 'http://www.metaregistrar.com/epp/command-ext-1.0');
$this->addExtension('command-ext-domain', 'http://www.metaregistrar.com/epp/command-ext-domain-1.0');
$this->addExtension('command-ext-contact', 'http://www.metaregistrar.com/epp/command-ext-contact-1.0');

include_once(dirname(__FILE__) . '/eppRequests/metaregEppPrivacyRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\metaregEppPrivacyRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppUpdateDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/metaregEppAutorenewRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\metaregEppAutorenewRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppUpdateDomainResponse');

include_once(dirname(__FILE__) . '/eppData/metaregInfoDomainOptions.php');
include_once(dirname(__FILE__) . '/eppRequests/metaregInfoDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/metaregInfoDomainResponse.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\metaregInfoDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\metaregInfoDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/metaregEppAuthcodeRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\metaregEppAuthcodeRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppInfoDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/metaregEppTransferExtendedRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\metaregEppTransferExtendedRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppTransferResponse');

include_once(dirname(__FILE__) . '/eppRequests/metaregEppUpdateContactRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\metaregEppUpdateContactRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppUpdateContactResponse');

include_once(dirname(__FILE__) . '/eppResponses/metaregEppInfoContactResponse.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\eppInfoContactRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\metaregEppInfoContactResponse');