<?php

$_LANG['centralnicepp_dnssec_title'] = "DNSSEC";
$_LANG['centralnicepp_dnssec_intro'] = "Add the DS record of your signed zone here. A domain with at least one DS record is signed at the registry.";
$_LANG['centralnicepp_dnssec_success'] = "The DNSSEC settings were saved.";
$_LANG['centralnicepp_dnssec_dsrecords'] = "DS records";
$_LANG['centralnicepp_dnssec_none'] = "This domain has no DS records.";
$_LANG['centralnicepp_dnssec_addrecord'] = "Add DS record";
$_LANG['centralnicepp_dnssec_keytag'] = "Key tag";
$_LANG['centralnicepp_dnssec_algorithm'] = "Algorithm";
$_LANG['centralnicepp_dnssec_digesttype'] = "Digest type";
$_LANG['centralnicepp_dnssec_digest'] = "Digest";
$_LANG['centralnicepp_dnssec_create'] = "Add";
$_LANG['centralnicepp_dnssec_delete'] = "Delete";
$_LANG['centralnicepp_dnssec_confirmdelete'] = "Are you sure you want to delete this DS record?";
$_LANG['centralnicepp_dnssec_err_keytag'] = "The key tag must be a number between 0 and 65535.";
$_LANG['centralnicepp_dnssec_err_algorithm'] = "Unsupported DNSSEC algorithm.";
$_LANG['centralnicepp_dnssec_err_digesttype'] = "Unsupported digest type.";
$_LANG['centralnicepp_dnssec_err_digest'] = "The digest must be a hexadecimal string of the length its digest type requires.";
$_LANG['centralnicepp_dnssec_err_notfound'] = "The DS record was not found.";

$_LANG['centralnicepp_error_generic'] = "The domain registry could not be reached. Please try again later.";
$_LANG['centralnicepp_error_notmanageable'] = "This domain cannot be managed now.";
$_LANG['centralnicepp_error_nocontacts'] = "The registry keeps no contact details for this domain; the registrant is the account holder.";
