<?php
$this->addExtension('no-ext-domain', 'http://www.norid.no/xsd/no-ext-domain-1.1');

// Domain
include_once(dirname(__FILE__) . '/eppData/noridEppDomain.php');
include_once(dirname(__FILE__) . '/eppRequests/noridEppDomainRequestTrait.php');

// Domain Create/Withdraw
include_once(dirname(__FILE__) . '/eppRequests/noridEppCreateDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/noridEppCreateDomainResponse.php');
$this->addCommandResponse('CentralNicEpp\\Vendor\\Metaregistrar\\EPP\\noridEppCreateDomainRequest', 'CentralNicEpp\\Vendor\\Metaregistrar\\EPP\\noridEppCreateDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/noridEppWithdrawDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/noridEppWithdrawDomainResponse.php');
$this->addCommandResponse('CentralNicEpp\\Vendor\\Metaregistrar\\EPP\\noridEppWithdrawDomainRequest', 'CentralNicEpp\\Vendor\\Metaregistrar\\EPP\\noridEppWithdrawDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/noridEppTransferRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/noridEppTransferResponse.php');
$this->addCommandResponse('CentralNicEpp\\Vendor\\Metaregistrar\\EPP\\noridEppTransferRequest', 'CentralNicEpp\\Vendor\\Metaregistrar\\EPP\\noridEppTransferResponse');

include_once(dirname(__FILE__) . '/eppRequests/noridEppDeleteDomainRequest.php');
$this->addCommandResponse('CentralNicEpp\\Vendor\\Metaregistrar\\EPP\\noridEppDeleteDomainRequest', 'CentralNicEpp\\Vendor\\Metaregistrar\\EPP\\noridEppDeleteResponse');

include_once(dirname(__FILE__) . '/eppRequests/noridEppInfoDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/noridEppInfoDomainResponse.php');
$this->addCommandResponse('CentralNicEpp\\Vendor\\Metaregistrar\\EPP\\noridEppInfoDomainRequest', 'CentralNicEpp\\Vendor\\Metaregistrar\\EPP\\noridEppInfoDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/noridEppUpdateDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/noridEppUpdateDomainResponse.php');
$this->addCommandResponse('CentralNicEpp\\Vendor\\Metaregistrar\\EPP\\noridEppUpdateDomainRequest', 'CentralNicEpp\\Vendor\\Metaregistrar\\EPP\\noridEppUpdateDomainResponse');




