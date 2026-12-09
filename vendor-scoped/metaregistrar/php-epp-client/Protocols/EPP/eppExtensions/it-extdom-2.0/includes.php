<?php
$this->addExtension('extdom-2.0', 'http://www.nic.it/ITNIC-EPP/extdom-2.0');

include_once(dirname(__FILE__) . '/eppResponses/itEppCreateDomainResponse.php');
include_once(dirname(__FILE__) . '/eppResponses/itEppInfoDomainResponse.php');
include_once(dirname(__FILE__) . '/eppRequests/itEppTransferRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/itEppPollResponse.php');

$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\eppCreateDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\itEppCreateDomainResponse');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\eppInfoDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\itEppInfoDomainResponse');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\itEppTransferRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppTransferResponse');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\eppPollRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\itEppPollResponse');
