<?php

$_LANG['centralnicepp_dnssec_title'] = "DNSSEC";
$_LANG['centralnicepp_dnssec_intro'] = "请在此添加已签名区域的 DS 记录。只要域名至少有一条 DS 记录，注册局就会将其视为已签名。";
$_LANG['centralnicepp_dnssec_success'] = "DNSSEC 设置已保存。";
$_LANG['centralnicepp_dnssec_dsrecords'] = "DS 记录";
$_LANG['centralnicepp_dnssec_none'] = "此域名没有 DS 记录。";
$_LANG['centralnicepp_dnssec_addrecord'] = "添加 DS 记录";
$_LANG['centralnicepp_dnssec_keytag'] = "密钥标签（Key Tag）";
$_LANG['centralnicepp_dnssec_algorithm'] = "算法";
$_LANG['centralnicepp_dnssec_digesttype'] = "摘要类型（Digest Type）";
$_LANG['centralnicepp_dnssec_digest'] = "摘要（Digest）";
$_LANG['centralnicepp_dnssec_create'] = "添加";
$_LANG['centralnicepp_dnssec_delete'] = "删除";
$_LANG['centralnicepp_dnssec_confirmdelete'] = "确定要删除此 DS 记录吗？";
$_LANG['centralnicepp_dnssec_err_keytag'] = "密钥标签必须是 0 到 65535 之间的数字。";
$_LANG['centralnicepp_dnssec_err_algorithm'] = "不支持的 DNSSEC 算法。";
$_LANG['centralnicepp_dnssec_err_digesttype'] = "不支持的摘要类型。";
$_LANG['centralnicepp_dnssec_err_digest'] = "摘要必须是十六进制字符串，且长度须符合其摘要类型的要求。";
$_LANG['centralnicepp_dnssec_err_notfound'] = "未找到 DS 记录。";

$_LANG['centralnicepp_error_generic'] = "暂时无法连接域名注册局。请稍后重试。";
$_LANG['centralnicepp_error_notmanageable'] = "此域名目前无法管理。";
$_LANG['centralnicepp_error_nocontacts'] = "注册局不保存此域名的联系信息；域名持有人即为账户所有者。";
