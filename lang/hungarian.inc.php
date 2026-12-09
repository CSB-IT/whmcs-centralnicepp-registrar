<?php

$_LANG['centralnicepp_dnssec_title'] = "DNSSEC";
$_LANG['centralnicepp_dnssec_intro'] = "Itt add meg az aláírt zónád DS-rekordját. Az a domain, amelynek legalább egy DS-rekordja van, a nyilvántartóban aláírtnak számít.";
$_LANG['centralnicepp_dnssec_success'] = "A DNSSEC-beállítások mentése sikerült.";
$_LANG['centralnicepp_dnssec_dsrecords'] = "DS-rekordok";
$_LANG['centralnicepp_dnssec_none'] = "Ennek a domainnek nincs DS-rekordja.";
$_LANG['centralnicepp_dnssec_addrecord'] = "DS-rekord hozzáadása";
$_LANG['centralnicepp_dnssec_keytag'] = "Kulcsazonosító (key tag)";
$_LANG['centralnicepp_dnssec_algorithm'] = "Algoritmus";
$_LANG['centralnicepp_dnssec_digesttype'] = "Digest típusa";
$_LANG['centralnicepp_dnssec_digest'] = "Digest (lenyomat)";
$_LANG['centralnicepp_dnssec_create'] = "Hozzáadás";
$_LANG['centralnicepp_dnssec_delete'] = "Törlés";
$_LANG['centralnicepp_dnssec_confirmdelete'] = "Biztosan törlöd ezt a DS-rekordot?";
$_LANG['centralnicepp_dnssec_err_keytag'] = "A kulcsazonosító 0 és 65535 közötti szám lehet.";
$_LANG['centralnicepp_dnssec_err_algorithm'] = "Nem támogatott DNSSEC-algoritmus.";
$_LANG['centralnicepp_dnssec_err_digesttype'] = "A digest típusa nem támogatott.";
$_LANG['centralnicepp_dnssec_err_digest'] = "A digest olyan hexadecimális karakterlánc legyen, amelynek hossza megfelel a digest típusának.";
$_LANG['centralnicepp_dnssec_err_notfound'] = "A DS-rekord nem található.";

$_LANG['centralnicepp_error_generic'] = "A domainnyilvántartó most nem érhető el. Kérjük, próbáld újra később.";
$_LANG['centralnicepp_error_notmanageable'] = "Ez a domain most nem kezelhető.";
$_LANG['centralnicepp_error_nocontacts'] = "Ennél a domainnél a nyilvántartó nem tárol kapcsolattartói adatokat; a domain tulajdonosa a fiók tulajdonosa.";
