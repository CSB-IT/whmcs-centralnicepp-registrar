<?php
$this->addExtension('domain-ext', 'http://www.eurid.eu/xml/epp/domain-ext-2.5');

include_once(dirname(__FILE__) . '/eppRequests/euridEppTransferDomainRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\euridEppTransferDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppTransferResponse');

include_once(dirname(__FILE__) . '/eppRequests/euridEppCreateDomainRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\euridEppCreateDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppCreateResponse');

include_once(dirname(__FILE__) . '/eppRequests/euridEppDeleteDomainRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\euridEppDeleteDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppDeleteResponse');

include_once(dirname(__FILE__) . '/eppRequests/euridEppUndeleteDomainRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\euridEppUndeleteDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppDeleteResponse');

include_once(dirname(__FILE__) . '/eppResponses/euridEppInfoDomainResponse.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\eppInfoDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\euridEppInfoDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/euridEppUpdateDomainRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\euridEppUpdateDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppUpdateDomainResponse');
