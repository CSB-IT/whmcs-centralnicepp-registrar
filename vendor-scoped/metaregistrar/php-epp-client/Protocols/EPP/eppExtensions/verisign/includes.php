<?php
$this->addService('registry', 'http://www.verisign.com/epp/registry-1.0');
//$this->addService('lowbalance-poll', 'http://www.verisign.com/epp/lowbalance-poll-1.0');
$this->addService('rgp-poll', 'http://www.verisign.com/epp/rgp-poll-1.0');
$this->addExtension('rgp','urn:ietf:params:xml:ns:rgp-1.0');
//$this->addExtension('whoisInf', 'http://www.verisign.com/epp/whoisInf-1.0');
//$this->addExtension('idnLang', 'http://www.verisign.com/epp/idnLang-1.0');
//$this->addExtension('coa', 'urn:ietf:params:xml:ns:coa-1.0');
$this->addExtension('namestore-ext', 'http://www.verisign-grs.com/epp/namestoreExt-1.1');
//$this->addExtension('sync', 'http://www.verisign.com/epp/sync-1.0');
//$this->addExtension('relatedDomain', 'http://www.verisign.com/epp/relatedDomain-1.0');
$this->addExtension('verificationCode', 'urn:ietf:params:xml:ns:verificationCode-1.0');
$this->addExtension('changePoll', 'urn:ietf:params:xml:ns:changePoll-1.0');
//$this->addExtension('loginSec', 'urn:ietf:params:xml:ns:epp:loginSec-0.4');

include_once(dirname(__FILE__) . '/eppRequests/verisignEppExtension.php');

include_once(dirname(__FILE__) . '/eppRequests/verisignEppCheckDomainRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\verisignEppCheckDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppCheckDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/verisignEppInfoDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/verisignEppInfoDomainResponse.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\verisignEppInfoDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\verisignEppInfoDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/verisignEppCreateDomainRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\verisignEppCreateDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppCreateDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/verisignEppDeleteDomainRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\verisignEppDeleteDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppDeleteResponse');

include_once(dirname(__FILE__) . '/eppRequests/verisignEppRenewDomainRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\verisignEppRenewDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppRenewResponse');

include_once(dirname(__FILE__) . '/eppRequests/verisignEppUpdateDomainRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\verisignEppUpdateDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppUpdateDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/verisignEppDnssecUpdateDomainRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\verisignEppDnssecUpdateDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppUpdateDomainResponse');

//include_once(dirname(__FILE__) . '/eppResponses/eppDnssecInfoDomainResponse.php');
$this->addCommandResponse('CentralNicEpp\\Vendor\\Metaregistrar\\EPP\\verisignEppInfoDomainRequest', 'CentralNicEpp\\Vendor\\Metaregistrar\\EPP\\eppDnssecInfoDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/verisignEppRealNameDomainRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\verisignEppRealNameDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppUpdateDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/verisignEppTransferDomainRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\verisignEppTransferDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppTransferResponse');

include_once(dirname(__FILE__) . '/eppRequests/verisignEppRestoreDomainRequest.php');
include_once(dirname(__FILE__) . '/eppResponses/verisignEppRestoreDomainResponse.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\verisignEppRestoreDomainRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\verisignEppRestoreDomainResponse');

include_once(dirname(__FILE__) . '/eppRequests/verisignEppCheckContactRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\verisignEppCheckContactRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppCheckContactResponse');

include_once(dirname(__FILE__) . '/eppRequests/verisignEppInfoContactRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\verisignEppInfoContactRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppInfoContactResponse');

include_once(dirname(__FILE__) . '/eppRequests/verisignEppCreateContactRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\verisignEppCreateContactRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppCreateContactResponse');

include_once(dirname(__FILE__) . '/eppRequests/verisignEppDeleteContactRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\verisignEppDeleteContactRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppDeleteResponse');

include_once(dirname(__FILE__) . '/eppRequests/verisignEppUpdateContactRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\verisignEppUpdateContactRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppUpdateContactResponse');

include_once(dirname(__FILE__) . '/eppRequests/verisignEppCheckHostRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\verisignEppCheckHostRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppCheckHostResponse');

include_once(dirname(__FILE__) . '/eppRequests/verisignEppInfoHostRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\verisignEppInfoHostRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppInfoHostResponse');

include_once(dirname(__FILE__) . '/eppRequests/verisignEppCreateHostRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\verisignEppCreateHostRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppCreateHostResponse');

include_once(dirname(__FILE__) . '/eppRequests/verisignEppDeleteHostRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\verisignEppDeleteHostRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppDeleteResponse');

include_once(dirname(__FILE__) . '/eppRequests/verisignEppUpdateHostRequest.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\verisignEppUpdateHostRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\eppUpdateHostResponse');

include_once(dirname(__FILE__) . '/eppResponses/verisignEppPollResponse.php');
$this->addCommandResponse('CentralNicEpp\Vendor\Metaregistrar\EPP\eppPollRequest', 'CentralNicEpp\Vendor\Metaregistrar\EPP\verisignEppPollResponse');
