<div class="card">
    <div class="card-body">
        <h3 class="card-title">{lang key='centralnicepp_dnssec_title'}</h3>

        <p class="text-muted">{lang key='centralnicepp_dnssec_intro'}</p>

        {if $error}
            <div class="alert alert-danger text-center">{$error|escape}</div>
        {/if}

        {if $success}
            <div class="alert alert-success text-center">{lang key='centralnicepp_dnssec_success'}</div>
        {/if}

        <fieldset class="mb-4">
            <legend><h4>{lang key='centralnicepp_dnssec_dsrecords'}</h4></legend>

            {if $ds}
                <table class="table">
                    <thead>
                        <tr>
                            <th>{lang key='centralnicepp_dnssec_keytag'}</th>
                            <th>{lang key='centralnicepp_dnssec_algorithm'}</th>
                            <th>{lang key='centralnicepp_dnssec_digesttype'}</th>
                            <th>{lang key='centralnicepp_dnssec_digest'}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        {foreach $ds as $record}
                            <tr>
                                <td>{$record.keyTag|escape}</td>
                                <td>{$record.alg|escape}</td>
                                <td>{$record.digestType|escape}</td>
                                <td class="text-break">{$record.digest|escape}</td>
                                <td>
                                    <form method="post" action="clientarea.php?action=domaindetails&amp;id={$domainid|escape}&amp;modop=custom&amp;a=dnssec" onsubmit="return confirm(window.centralniceppConfirmDelete)">
                                        <input type="hidden" name="token" value="{$token|escape}" />
                                        <input type="hidden" name="keytag" value="{$record.keyTag|escape}" />
                                        <input type="hidden" name="algorithm" value="{$record.alg|escape}" />
                                        <input type="hidden" name="digest_type" value="{$record.digestType|escape}" />
                                        <input type="hidden" name="digest" value="{$record.digest|escape}" />
                                        <button class="btn btn-sm btn-default" type="submit" name="task" value="rem" title="{lang key='centralnicepp_dnssec_delete'}"><i class="fas fa-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        {/foreach}
                    </tbody>
                </table>
            {else}
                <p>{lang key='centralnicepp_dnssec_none'}</p>
            {/if}
        </fieldset>

        <fieldset>
            <legend><h4>{lang key='centralnicepp_dnssec_addrecord'}</h4></legend>

            <form method="post" action="clientarea.php?action=domaindetails&amp;id={$domainid|escape}&amp;modop=custom&amp;a=dnssec">
                <input type="hidden" name="token" value="{$token|escape}" />
                <div class="row">
                    <div class="col-sm-4">
                        <div class="form-group">
                            <label for="centralniceppKeytag">{lang key='centralnicepp_dnssec_keytag'}</label>
                            <input name="keytag" type="text" inputmode="numeric" class="form-control" id="centralniceppKeytag" required>
                        </div>
                    </div>
                    <div class="col-sm-4">
                        <div class="form-group">
                            <label for="centralniceppAlgorithm">{lang key='centralnicepp_dnssec_algorithm'}</label>
                            <select name="algorithm" class="form-control" id="centralniceppAlgorithm">
                                <option value="13" selected>13 – ECDSA P-256 / SHA-256</option>
                                <option value="14">14 – ECDSA P-384 / SHA-384</option>
                                <option value="15">15 – Ed25519</option>
                                <option value="16">16 – Ed448</option>
                                <option value="8">8 – RSA / SHA-256</option>
                                <option value="10">10 – RSA / SHA-512</option>
                            </select>
                        </div>
                    </div>
                    <div class="col-sm-4">
                        <div class="form-group">
                            <label for="centralniceppDigestType">{lang key='centralnicepp_dnssec_digesttype'}</label>
                            <select name="digest_type" class="form-control" id="centralniceppDigestType">
                                <option value="2" selected>2 – SHA-256</option>
                                <option value="4">4 – SHA-384</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="form-group">
                    <label for="centralniceppDigest">{lang key='centralnicepp_dnssec_digest'}</label>
                    <textarea name="digest" class="form-control" id="centralniceppDigest" rows="3" required></textarea>
                </div>
                <p class="text-center">
                    <button type="submit" class="btn btn-primary" name="task" value="add">{lang key='centralnicepp_dnssec_create'}</button>
                </p>
            </form>
        </fieldset>
    </div>
</div>

<script>
    window.centralniceppConfirmDelete = {$confirmDeleteJs nofilter};
</script>
