<?php
// The settings page (cgi/settings.php): the API of an AIOStreams server -
// /status ("Проверить" of another server) and the config of melange there
// (a=aio_sync, or within a save without the script).

// --- The config of AIOStreams (0.35.0): made and changed on the chosen
// server by "Сохранить" (a=aio_sync of the script, or within the save
// without JS). A config per server and mode (aio_mode), none is ever deleted.

// The API $what (user, status) of the server $base; with MEL_CGI_TEST_API
// (tests) <stub>/aio/<host[:port]> instead of $base.
function mel_cgi_aio_api($base, $what)
{
    if (defined('MEL_CGI_TEST_API'))
        $base = MEL_CGI_TEST_API . '/aio/' . preg_replace('~^https?://~', '', $base);
    return "$base/api/v1/$what";
}

// One request to the API $what (user by default, status) of $base:
// $method, $json (the body or null), $auth (array(uuid, password) or null), $total: its timeout, s
// -> array(curl errno or 0, HTTP code, the reply decoded by mel_conf_decode
// (null: not JSON or over 1 MB)) - the reply of mel_conf_ok, as the plugin has it; $connected: a connection was made.
function mel_cgi_aio_req($base, $method, $json, $auth, $what = 'user', $total = MEL_CONF_API_TIMEOUT, &$connected = null)
{
    $url = mel_cgi_aio_api($base, $what);
    $r = mel_cgi_curl($what === 'user' ? mel_conf_user_url($url, $method) : $url, array(
        'method' => $method,
        'body' => $json,
        'headers' => mel_conf_api_headers($json, $auth),
        'connect' => 5,
        'total' => $total,
        'max' => MEL_CONF_API_MAX,
        'ua' => 'AIOStreams-DuneClient/' . MEL_VERSION,
        'gzip' => true));
    $connected = $r['connected'];
    if ($r['errno'])
        return array($r['errno'], 0, null);
    // Over 1 MB, cut: not a reply of AIOStreams.
    return array(0, $r['code'], $r['cut'] ? null : mel_conf_decode($r['body']));
}

// A refused or failed request -> array('why' => the reason for the page, 'ec' => the error code of AIOStreams or '',
// 'win' => the reason for the window of the settings screen of the Dune (mel_cgi_aio_fail cuts it), 'tip' => the tip
// of that window).
// The window: the message of the server alone when it gave one, else the reason of the page - its first letter a
// capital unless the address of the server starts it. The tip (owner 30.11.2026): template - the server refused
// with a message (another template may do); later - no answer, or one that says nothing; '' - "later" would not
// help (its name not found, curl not set up, its certificate) or the reason says when itself (the request limit).
// The message of the server is shown as it is, its URLs cut to the host first (mel_short_urls: a long address
// would push the reason out), at most 300 characters, no control bytes; logged only by mel_cgi_aio_reply_log.
// $own: another server (its certificate may be self-signed).
function mel_cgi_aio_why($r, $host, $own = false)
{
    list($e, $code, $j) = $r;
    // Not UTF-8 (a lone surrogate of JSON): no message, the HTTP code instead.
    list($ec, $msg) = mel_conf_err($j);
    // The certificate is not taken (curl 60, 51).
    if ($own && mel_net_cert_errno($e))
    {
        $why = "$host: " . mel_cgi_l('сертификат сервера не принят (самоподписанный?) — попробуйте http://',
            'the server certificate is not accepted (self-signed?): try http://');
        return array('why' => $why, 'ec' => '', 'win' => $why, 'tip' => '');
    }
    if ($e)
    {
        $why = "$host: " . mel_cgi_srv_net($e, 'AIOStreams');
        return array('why' => $why, 'ec' => '', 'win' => $why, 'tip' => $e === 6 || $e === -1 ? '' : 'later');
    }
    // A pair: the line of the page, then the reason of the window with its capital - change both.
    if ($code === 429)
        return array('why' => sprintf(mel_cgi_l('лимит запросов сервера %s, повторите через минуту',
            'server %s request limit reached, try again in a minute'), $host), 'ec' => $ec,
            'win' => sprintf(mel_cgi_l('Лимит запросов сервера %s, повторите через минуту',
            'Server %s request limit reached, try again in a minute'), $host), 'tip' => '');
    if ($msg !== '')
    {
        $msg = mel_short_urls($msg);
        preg_match('/^.{0,300}/su', $msg, $m);
        // A capital of ASCII alone (no mbstring on the page); a URL or a host name that starts the message stays.
        $win = preg_match('~^[a-z]~', $msg) &&
            !preg_match('~^(?:[a-z0-9+.\-]*://|[a-z0-9\-]+(?:\.[a-z0-9\-]+)*\.[a-z]{2,}(?![a-z0-9\-]|\.[a-z0-9]))~i', $msg) ?
            ucfirst($msg) : $msg;
        return array('why' => sprintf(mel_cgi_l('%s ответил: %s', '%s answered: %s'), $host, $m[0]), 'ec' => $ec, 'win' => $win,
            'tip' => 'template');
    }
    $why = $code >= 200 && $code < 300 ? sprintf(mel_cgi_l('%s: неожиданный ответ сервера',
        '%s: unexpected reply from the server'), $host) : sprintf(mel_cgi_l('%s ответил HTTP %d', '%s answered HTTP %d'),
        $host, $code);
    return array('why' => $why, 'ec' => $ec, 'win' => $why, 'tip' => 'later');
}

// The message of the server in the reply $r (mel_conf_err; none: nothing) for
// the log of the page - "$what: reply: <text>" (mel_reply_for_log): the mask of
// the secrets of the settings $s (mel_settings_read of this request, whole), of
// $more (secrets not in the file yet: the keys held, mel_cgi_aio_sync) and of
// $own (an own server maybe not saved yet, mel_cgi_aio_status: "<aio>").
// -> that text as logged (none: mel_cgi_aio_code_log): the one way it goes on to another log (mel_cgi_aio_fail).
function mel_cgi_aio_reply_log($what, $r, $s, $more = array(), $own = '')
{
    list(, $msg) = mel_conf_err($r[2]);
    if ($msg === '')
        return mel_cgi_aio_code_log($r);
    $m = mel_cgi_log_mask($s);
    $m['pw'] = array_merge($m['pw'], $more);
    if ($own !== '')
        $m['hosts'][$own] = '<aio>';
    $t = mel_reply_for_log($msg, function ($t) use ($m) {
        return mel_mask_secrets($t, $m['base'], $m['jrs'], $m['pw'], $m['aio'], $m['hosts']);
    });
    mel_cgi_log("$what: reply: $t");
    return $t;
}

// The outcome of the request $r for a log when its server gave no message.
function mel_cgi_aio_code_log($r)
{
    return $r[0] ? "curl $r[0]" : "HTTP $r[1]";
}

// The settings screen of the Dune waits for the config of the main source only: aio_fail is of that one alone. Whether
// $prof is the main source by settings.json now, not as of the start of the request: its server may take tens of
// seconds, "Сделать основным" of another tab meanwhile (read anew as mel_cgi_aio_keep does).
function mel_cgi_aio_main_now($dir, $prof)
{
    $s = mel_settings_read($dir);
    $k = mel_profile_main($s);
    return $k >= 0 && $s['profiles'][$k]['id'] === $prof;
}

// The config was not made: data_dir/aio_fail (written as settings.json) for the settings screen of the Dune, which
// shows it in a window in place of its silent wait (mel_setup_tick, mel_setup_fail of view_setup.php). JSON: id - new each
// time (the Dune tells a new failure by it, not by the clock); msg - the reason $msg for its window, at most 300
// characters; tip - $tip, the tip under it (template, later, '' none), both decided here alone ('win' and 'tip' of
// mel_cgi_aio_why; /status of the own server: mel_cgi_aio_status); code - of AIOStreams
// or '' (for the log of the Dune); log - the line for melange.log, masked and cut already (mel_cgi_aio_reply_log).
// Called for the main source only (the screen waits for no other). A failure only logged: the wait of the screen ends
// by time then.
function mel_cgi_aio_fail($dir, $msg, $tip, $code, $log)
{
    $j = json_encode(array('id' => mel_cgi_rand_hex(4), 'tip' => $tip,
        'msg' => preg_match('/^.{0,300}/su', $msg, $m) ? $m[0] : '', 'code' => $code, 'log' => $log));
    $w = is_string($j) ? mel_cgi_write($dir, $j, MEL_AIO_FAIL_FILE) : 'json_encode failed';
    if ($w !== '')
        mel_cgi_log("aio sync: aio_fail: $w");
}

// GET /api/v1/status of the server $base (no limit of /user there) ->
// array('ok' => bool, 'why' => version or the reason (mel_cgi_aio_why), 'tmdbs' => it has TMDB of its own,
// 'busy' => refused by its request limit (429), 'log' => not ok: the reason for a log - its message as
// logged, else its code; 'win' => the reason and 'tip' => the tip for the window of the Dune (mel_cgi_aio_fail) - a
// message of the server with the host, as the page has it, and only "later": no template was sent yet, another one
// would not help). $s: the settings (mel_settings_read,
// whole), $more (secrets not in them) and $base itself (maybe not saved yet) for the mask of its message in the log
// (mel_cgi_aio_reply_log).
function mel_cgi_aio_status($base, $s, $more = array())
{
    $r = mel_cgi_aio_req($base, 'GET', null, null, 'status');
    $d = mel_conf_ok($r) && isset($r[2]->data) && is_object($r[2]->data) ? $r[2]->data : null;
    $v = $d && isset($d->version) && is_string($d->version) && preg_match('/^[0-9A-Za-z.+\-]{1,40}\z/', $d->version) ?
        $d->version : '';
    $t = $d && isset($d->settings->metadata->tmdb) && is_object($d->settings->metadata->tmdb) ? $d->settings->metadata->tmdb :
        null;
    mel_cgi_log('aio status: ' . mel_cgi_aio_code_log($r) . ($v !== '' ? ', AIOStreams' : ''));
    if ($v === '')
    {
        if ($r[0] || !mel_conf_ok($r))
        {
            $log = mel_cgi_aio_reply_log('aio status', $r, $s, $more, $base);
            $w = mel_cgi_aio_why($r, (string) parse_url($base, PHP_URL_HOST), true);
            $win = $w['win'];
            $tip = $w['tip'];
            if ($tip === 'template')
                list($win, $tip) = array($w['why'], 'later');
            return array('ok' => false, 'why' => $w['why'], 'tmdbs' => false, 'busy' => !$r[0] && $r[1] === 429, 'log' => $log,
                'win' => $win, 'tip' => $tip);
        }
        $why = mel_cgi_l('Ответ не похож на AIOStreams', 'The reply does not look like AIOStreams');
        return array('ok' => false, 'why' => $why, 'tmdbs' => false, 'busy' => false, 'log' => 'not AIOStreams', 'win' => $why,
            'tip' => '');
    }
    return array('ok' => true, 'why' => $v, 'tmdbs' => $t && ((isset($t->accessToken) && $t->accessToken === true) ||
        (isset($t->apiKey) && $t->apiKey === true)), 'busy' => false, 'log' => '', 'win' => '', 'tip' => '');
}

// a=aio_status: the own server of the posted field (url), nothing written. -> JSON {ok, level, msg}.
function mel_cgi_aio_status_post($dir)
{
    $base = mel_aio_own(mel_cgi_param($_POST, 'url'));
    if ($base === '')
        mel_cgi_json(200, array('ok' => false, 'level' => 'err', 'msg' => mel_cgi_l(
            'Нужен адрес вида http(s)://хост[:порт] без пути', 'An address like http(s)://host[:port] without a path is needed')));
    $r = mel_cgi_aio_status($base, mel_settings_read($dir));
    if (!$r['ok'])
        mel_cgi_json(200, array('ok' => false, 'level' => 'err', 'msg' => $r['why']));
    mel_cgi_json(200, array('ok' => true, 'level' => $r['tmdbs'] ? 'ok' : 'warn', 'msg' => 'AIOStreams ' . $r['why'] . ' · ' . ($r['tmdbs'] ?
        mel_cgi_l('свой TMDB есть', 'TMDB of its own') : mel_cgi_l('своего TMDB нет: сверка названий — только с ключом TMDB',
        'no TMDB of its own: titles are matched only with a TMDB key'))));
}

// The config $c of the server $base in the mode $mode (null: forgotten) written to settings.json, the rest as it is
// now in the file. It takes the place of the config X of the source $prof (its id; gone or of another server or mode
// now - nothing written) - wherever X is (its uuid): the cell, the profiles. None (just made): in the profile only
// (mel_settings_json puts the config of the main one in its cell). $keys: the keys of Debrid of that source held
// till now (mel_cgi_aio_over), written with it. -> '' or the reason (for the log).
function mel_cgi_aio_keep($dir, $base, $mode, $c, $prof, $keys = array())
{
    $s = mel_settings_read($dir);
    $cell = isset($s['aio_confs'][$base][$mode]) ? $s['aio_confs'][$base][$mode] : null;
    $k = mel_profile_index($s, $prof);
    $p = $k >= 0 ? $s['profiles'][$k] : null;
    if (!$p || !isset($p['base']) || $p['base'] !== $base || $p['mode'] !== $mode)
        return 'the source changed meanwhile, not kept';
    $x = $p['conf'];
    if ($x && $cell && $cell['uuid'] === $x['uuid'])
        $s = mel_settings_cell($s, $base, $mode, $c);
    foreach ($s['profiles'] as $i => $q)
    {
        if ($x ? !empty($q['conf']) && $q['conf']['uuid'] === $x['uuid'] : $i === $k)
            $s['profiles'][$i]['conf'] = $c;
    }
    $s['profiles'][$k] = array_merge($s['profiles'][$k], $keys);
    return mel_cgi_store($dir, $s);
}

// The config $uuid marked at MEL_CONF_SCHEMA in data_dir/aio_conf_mig (0.60.0): made or reset by the template now, or
// changed with the migrations (mel_conf_migrate_apply). A failure only logged: the plugin asks the server once more.
// settings.json not read: no mark (the defaults have no configs, the marks of the others would be dropped).
function mel_cgi_mig_mark($dir, $uuid)
{
    $s = mel_settings_read($dir, $why);
    if ($why !== '')
    {
        mel_cgi_log("aio sync: migration mark: settings.json $why, not written");
        return;
    }
    $w = mel_cgi_write($dir, mel_conf_mig_json(mel_conf_mig_read($dir), $uuid, MEL_CONF_SCHEMA, $s), MEL_CONF_MIG_FILE);
    if ($w !== '')
        mel_cgi_log("aio sync: migration mark: $w");
}

// The keys of Debrid of a source (the field of the settings and of the form => the service of mel_key_ok).
function mel_cgi_key_fields()
{
    return array('rd_key' => 'rd', 'tb_key' => 'tb');
}

// The keys of Debrid of the source of the settings $s (mel_profile_view of one of releases) wait for its server: it
// has a config of Melange there, of the mode Debrid (the keys are in it), and a key in the file - $was: its keys
// stored (field => value). None stored yet (a new source that took the config of its cell): nothing to stay "as it
// was", written by the save as for a config not made. An own config: never (a=aio_sync skips it - no key held
// without a request to follow; its view has no config of Melange anyway, mel_profile_view). The one rule of the save,
// which does not write a changed one then, and of mel_cgi_aio_sync, which takes it in $over and writes it when the
// server did.
function mel_cgi_key_waits($s, $was)
{
    return $s['source'] !== 'own' && $s['aio_mode'] !== MEL_MODE_P2P && mel_settings_conf($s) &&
        implode('', array_intersect_key($was, mel_cgi_key_fields())) !== '';
}

// A key of Debrid posted to a=aio_sync ($what: its service) as it is stored: trimmed, '' - the key removed; null -
// not a string or not of the format (mel_key_ok).
function mel_cgi_key_posted($what, $v)
{
    $x = mel_key_ok($what, $v);
    return is_string($v) && ($x !== '' || trim($v, MEL_TRIM) === '') ? $x : null;
}

// $over of mel_cgi_aio_sync (anything posted) -> the keys of it to take over those of the source of $s (as above):
// only while they wait for the server, each as mel_cgi_key_posted has it, another one than the stored.
function mel_cgi_aio_over($s, $over)
{
    $keys = array();
    foreach (is_array($over) && mel_cgi_key_waits($s, $s) ? mel_cgi_key_fields() : array() as $k => $what)
    {
        $x = isset($over[$k]) ? mel_cgi_key_posted($what, $over[$k]) : null;
        if ($x !== null && $x !== $s[$k])
            $keys[$k] = $x;
    }
    return $keys;
}

// "held" of a=aio_sync: the fields of the keys of Debrid posted ($over) whose value the source of id $prof ('' - the
// main one) does not have in the settings $s (the file after the sync) - not taken (no such source, no key waits
// there, not of the format) or not written (the config not changed, the write failed). The one place that says so:
// the script keeps such a field changed, any other one posted is written.
function mel_cgi_aio_held($s, $prof, $over)
{
    $k = $prof !== '' ? mel_profile_index($s, $prof) : mel_profile_main($s);
    $held = array();
    foreach (mel_cgi_key_fields() as $f => $what)
    {
        if (!isset($over[$f]))
            continue;
        $x = mel_cgi_key_posted($what, $over[$f]);
        if ($x === null || $k < 0 || $x !== (isset($s['profiles'][$k][$f]) ? $s['profiles'][$k][$f] : ''))
            $held[] = $f;
    }
    return $held;
}

// The GET of the check of mel_cgi_aio_took, s: short - a PUT before it may have taken MEL_CONF_API_TIMEOUT already.
define('MEL_CGI_AIO_CHECK_S', 10);
// The pause before that GET after curl 28, s: the fork of AIOStreams checks a config (the manifests of its addons, TMDB)
// before it writes it, and a client gone does not stop it - a GET at once would see the old config.
define('MEL_CGI_AIO_WAIT_S', 5);
// The worst case, 3 * MEL_CONF_API_TIMEOUT + MEL_CGI_AIO_WAIT_S + MEL_CGI_AIO_CHECK_S (75 s), stays within the timeout of
// aioSync in web/src/api.ts (90 s).

// The fields of the keys of Debrid $keys (field => the value sent) the config $c does not have as sent
// (mel_conf_svc_key: '' - the service not there, off or with no key) -> field => value.
function mel_cgi_aio_unlike($c, $keys)
{
    $fields = mel_cgi_key_fields();
    $not = array();
    foreach ($keys as $f => $v)
    {
        if (mel_conf_svc_key($c, $fields[$f]) !== $v)
            $not[$f] = $v;
    }
    return $not;
}

// The PUT of a config of $base ($auth: its login) got no reply once connected ($r, $connected of mel_cgi_aio_req:
// curl 28 - a timeout, 52 - an empty reply, 56 - cut while received): the server may have taken it all the same.
// $keys: the keys of Debrid held sent in it (mel_cgi_aio_over) when they can tell it - else none: the server had each
// of them as sent before the PUT (the GET of the update), the reset has nothing to compare (mel_cgi_aio_sync). With
// them - one GET of that config (MEL_CGI_AIO_CHECK_S; after 28, MEL_CGI_AIO_WAIT_S first): each key there as sent and,
// $tpl not '' (a reset), the config of that template in the mode $mode (mel_conf_tpl_of) -> true, taken; anything
// else, no reply again, no keys: false. Logged, the keys not.
function mel_cgi_aio_took($base, $auth, $r, $connected, $keys, $tpl, $mode)
{
    if (!$keys || !$connected || !in_array($r[0], array(28, 52, 56), true))
        return false;
    if ($r[0] === 28)
        sleep(MEL_CGI_AIO_WAIT_S);
    $g = mel_cgi_aio_req($base, 'GET', null, $auth, 'user', MEL_CGI_AIO_CHECK_S);
    $u = mel_conf_user_data($g);
    $took = $u !== null && !mel_cgi_aio_unlike($u, $keys) && ($tpl === '' || mel_conf_tpl_of($u, $mode) === $tpl);
    mel_cgi_log('aio sync: check: ' . mel_cgi_aio_code_log($g) . ($took ? ', taken' : ', not taken'));
    return $took;
}

// The PUT of the config $u of $base ($auth: its login) after the GET of an update or the template of a reset: logged
// ("aio sync: $what put: ..."), $check: the keys held that can tell it was taken with no reply (mel_cgi_aio_took;
// $tpl: the template of a reset, else ''; $mode). -> array($r: its reply, $done: mel_conf_ok, or no reply to it: the
// keys held $check say it was taken).
function mel_cgi_aio_put($base, $auth, $u, $what, $check, $tpl, $mode)
{
    $on = false;
    $r = mel_cgi_aio_req($base, 'PUT', mel_conf_encode((object) array('config' => $u)), $auth, 'user',
        MEL_CONF_API_TIMEOUT, $on);
    mel_cgi_log('aio sync: ' . $what . 'put: ' . mel_cgi_aio_code_log($r));
    return array($r, mel_conf_ok($r) || mel_cgi_aio_took($base, $auth, $r, $on, $check, $tpl, $mode));
}

// The answer of a=aio_sync before its outcome (mel_cgi_aio_sync, the
// failures of mel_cgi_aio_sync_post): of the choice $base (aio_server) in
// the mode $mode, the keys in the order of the JSON.
function mel_cgi_aio_res($base, $mode)
{
    return array('ok' => false, 'msg' => '', 'skip' => false, 'base' => $base, 'mode' => $mode, 'conf' => null);
}

// The config of the source of id $prof (v2; '' - the main one) by the settings as of it (mel_profile_view: its
// server, mode, template, JacRed, keys of Debrid; that of the other mode is never touched), its own config: none
// -> POST of the template (mel_settings_tpl: aio_tpl, or aio_tpl_p2p with no
// Debrid key needed) with our fields;
// there -> GET, its template by its presets stored (tpl), the migrations
// after its mark (mel_conf_migrate_apply), our fields of the mode, PUT;
// $reset (0.40.0) -> PUT of the template with our fields as for a new one,
// no GET (manual edits lost; the login, password and manifest stay). The
// own server: its TMDB by /status first.
// A config made, reset or changed: marked at MEL_CONF_SCHEMA (mel_cgi_mig_mark).
// The own config chosen -> nothing (skip). Mode Debrid: no config and no
// Debrid key, or a reset without one -> no request.
// $over: the keys of Debrid the save held (rd_key, tb_key => the new value; mel_cgi_aio_over), sent in place of
// the stored ones and written to the source only when the server took the config (no reply to the PUT: when a GET
// shows them there, those the server did not have before it, mel_cgi_aio_took; or lost it: forgotten, the next save makes one with them); any failure: not
// written, the line says the key stays ("held" of the answer is not of here: mel_cgi_aio_held, by the file after it).
// -> the JSON of a=aio_sync: array(ok, msg - the line for the page, skip,
// base - the choice (aio_server), mode, conf - mel_cgi_aio_show() of its
// config now[, field - the name= of the field a failure is
// about: no Debrid key, the own server not taken (not its 429: the address is right, wait)]).
function mel_cgi_aio_sync($dir, $reset = false, $prof = '', $over = array())
{
    set_time_limit(120);
    $s = mel_settings_read($dir);
    $f = mel_cgi_fields();
    $k = $prof !== '' ? mel_profile_index($s, $prof) : mel_profile_main($s);
    if ($prof !== '' && $k < 0)
    {
        mel_cgi_log('aio sync: no such source');
        return array_merge(mel_cgi_aio_res('', ''), array('msg' => mel_cgi_profile_gone()));
    }
    // Lampac, no sources: nothing to make.
    if ($k < 0 || !mel_profile_rel($s['profiles'][$k]))
    {
        mel_cgi_log('aio sync: no config of the source, skipped');
        return array_merge(mel_cgi_aio_res('', ''), array('ok' => true, 'skip' => true));
    }
    $prof = $s['profiles'][$k]['id'];
    // Whole: for the mask of the log (mel_cgi_aio_reply_log) and the keys held (mel_cgi_aio_held).
    $all = $s;
    $held = mel_cgi_aio_held($all, $prof, $over);
    $s = mel_profile_view($s, $s['profiles'][$k]);
    $keys = mel_cgi_aio_over($s, $over);
    $s = array_merge($s, $keys);
    $choice = $s['aio_server'];
    $base = mel_settings_base($s);
    $host = (string) parse_url($base, PHP_URL_HOST);
    $mode = $s['aio_mode'];
    // The answer; each return sets ok, msg, conf, field over it.
    $res = mel_cgi_aio_res($choice, $mode);
    $conf = mel_settings_conf($s);
    // No config: made by the template.
    $reset = $reset && $conf;
    $id = mel_settings_tpl($s);
    $debrid = $mode !== MEL_MODE_P2P;
    if ($s['source'] === 'own' || $base === '')
    {
        mel_cgi_log('aio sync: own config or no address, skipped');
        return array_merge($res, array('ok' => true, 'skip' => true, 'conf' => mel_cgi_aio_show($conf)));
    }
    $fail = mel_cgi_not_done($reset ? 'reset' : ($conf ? 'update' : 'create')) . ': ';
    // The end of the line of a failure: the keys held are not written; the template is stored already - "Сохранить"
    // again only updates.
    $kept = count($held) > 1 ? mel_cgi_l(', ключи остались прежними', ', the keys stay as they were') :
        mel_cgi_l(', ключ остался прежним', ', the key stays as it was');
    $tail = ($held ? $kept : '') .
        ($reset ? sprintf(mel_cgi_l('; повторить — «%s»', '; to retry: "%s"'), mel_cgi_resetb()) : '');
    // A config there may have a service of its own (set by hand): GET decides.
    if ($debrid && !$conf && $s['rd_key'] === '' && $s['tb_key'] === '')
    {
        mel_cgi_log('aio sync: no Debrid key');
        return array_merge($res, array('msg' => $fail . mel_cgi_l('нужен ключ Debrid (Real-Debrid или TorBox)',
            'a Debrid key is needed (Real-Debrid or TorBox)'), 'field' => $f['rd']['name']));
    }
    // The template has no service of its own.
    if ($debrid && $reset && $s['rd_key'] === '' && $s['tb_key'] === '')
    {
        mel_cgi_log("aio sync: reset ($id): no Debrid key, not changed");
        return array_merge($res, array('msg' => $fail . mel_cgi_l('нужен ключ Debrid в Melange',
            'a Debrid key is needed in Melange') . $tail, 'conf' => mel_cgi_aio_show($conf), 'field' => $f['rd']['name']));
    }
    $tpl = mel_conf_template($id, $base);
    if (!$tpl)
    {
        mel_cgi_log('aio sync: no template');
        return array_merge($res, array('msg' => $fail . mel_cgi_l('нет шаблона в плагине', 'no template in the plugin') .
            $tail, 'conf' => mel_cgi_aio_show($conf)));
    }
    $tmdbs = null;
    if ($choice === 'own')
    {
        $st = mel_cgi_aio_status($base, $all, array_values($keys));
        $tmdbs = $st['tmdbs'];
        // No config yet: the settings screen of the Dune waits for it.
        if (!$st['ok'] && !$conf && mel_cgi_aio_main_now($dir, $prof))
            mel_cgi_aio_fail($dir, $st['win'], $st['tip'], '', $st['log']);
        if ($st['busy'])
            return array_merge($res, array('msg' => $fail . $st['why'] . $tail, 'conf' => mel_cgi_aio_show($conf)));
        if (!$st['ok'])
            return array_merge($res, array('msg' => $fail . $st['why'] . $tail, 'conf' => mel_cgi_aio_show($conf),
                'field' => $f['aio_own']['name']));
    }
    if (!$conf)
    {
        // The template is there (checked above): a request always.
        list($new, $r) = mel_conf_create($s, $tmdbs, mel_cgi_rand_hex(12), 'mel_cgi_aio_req');
        mel_cgi_log('aio sync: create: ' . mel_cgi_aio_code_log($r) . ($new ? ', made' : ''));
        if (!$new)
        {
            $w = mel_cgi_aio_why($r, $host, $choice === 'own');
            $why = $w['why'];
            $ec = $w['ec'];
            if ($ec !== '')
                mel_cgi_log("aio sync: $ec");
            // The reply goes to the log of the page whichever source this is.
            $log = mel_cgi_aio_reply_log('aio sync', $r, $all, array_values($keys));
            // For the settings screen of the Dune.
            if (mel_cgi_aio_main_now($dir, $prof))
                mel_cgi_aio_fail($dir, $w['win'], $w['tip'], $ec, $log);
            return array_merge($res, array('msg' => $fail . $why));
        }
        $w = mel_cgi_aio_keep($dir, $base, $mode, $new, $prof);
        if ($w !== '')
        {
            mel_cgi_log("aio sync: $w");
            return array_merge($res, array('msg' => mel_cgi_l('Конфиг создан, но не записан на Дюне — ошибка записи',
                'The config was created but not saved on the Dune: write error')));
        }
        mel_cgi_mig_mark($dir, $new['uuid']);
        return array_merge($res, array('ok' => true, 'msg' => sprintf(mel_cgi_l('Конфиг AIOStreams создан на %s',
            'The AIOStreams config was created on %s'), $host), 'conf' => mel_cgi_aio_show($new)));
    }
    $auth = array($conf['uuid'], $conf['pass']);
    if ($reset)
    {
        // Its template: another one than that of the config stored, else the template tells nothing.
        $check = $conf['tpl'] !== $id ? $keys : array();
        $u = mel_conf_template($id, $base);
        list($tmdb, $set) = mel_conf_patch($u, $tpl, mel_conf_params($s, null, $tmdbs));
        list($r, $done) = mel_cgi_aio_put($base, $auth, $u, "reset ($id): ", $check, $id, $mode);
    }
    else
    {
        $r = mel_cgi_aio_req($base, 'GET', null, $auth);
        $u = mel_conf_user_data($r);
        mel_cgi_log('aio sync: get: ' . mel_cgi_aio_code_log($r) . ($u ? ', config' : ''));
        // $done: a PUT was sent ($r its reply) and taken; no GET - false.
        $done = false;
        if ($u)
        {
            // Each key held there as sent already (taken silently before, set by hand; a key removed: no such service on):
            // the check would find them whether this PUT is taken or not.
            $check = mel_cgi_aio_unlike($u, $keys) ? $keys : array();
            // The migrations not yet run on it (the plugin may not have asked for its streams since).
            $from = mel_conf_mig_of(mel_conf_mig_read($dir), $conf['uuid']);
            if ($from < MEL_CONF_SCHEMA)
            {
                $mig = mel_conf_migrate_apply($u, $from, array('base' => $base, 'mode' => $mode));
                mel_cgi_log("aio sync: migrations $from -> " . MEL_CONF_SCHEMA . ($mig ? ': ' . implode(', ', $mig) : ''));
            }
            // As it is there after the migrations (a step may change the presets), before our
            // fields; stored even if the PUT fails.
            // The mode is that of its cell: a template of the other one is custom here.
            $t = mel_conf_tpl_of($u, $mode);
            mel_cgi_log("aio sync: template $t ($mode)");
            if ($t !== $conf['tpl'])
            {
                $conf['tpl'] = $t;
                $w = mel_cgi_aio_keep($dir, $base, $mode, $conf, $prof);
                if ($w !== '')
                    mel_cgi_log("aio sync: $w");
            }
            // P2P made with Magnetio before the server got Torznab (mel_conf_p2p_torznab):
            // Magnetio kept, Torznab only by a reset (either template of P2P: the same JacRed preset);
            // Melange (Torznab) present in the config by hand gets the chosen JacRed too (mel_conf_patch).
            $ids = mel_conf_preset_ids($u);
            $tpl_patch = !$debrid && $ids && in_array(MEL_CONF_MAGNETIO, $ids, true) ? mel_conf_template($id) : $tpl;
            list($tmdb, $set) = mel_conf_patch($u, $tpl_patch, mel_conf_params($s, $conf, $tmdbs));
            // No key of melange and none set by hand: PUT would get 400 (Torznab).
            if ($debrid && !mel_conf_has_debrid($u))
            {
                mel_cgi_log('aio sync: no Debrid key, not changed');
                return array_merge($res, array('msg' => $fail . mel_cgi_l('нужен хотя бы один ключ Debrid',
                    'at least one Debrid key is needed') . $tail, 'conf' => mel_cgi_aio_show($conf),
                    'field' => $f['rd']['name']));
            }
            list($r, $done) = mel_cgi_aio_put($base, $auth, $u, '', $check, '', $mode);
        }
    }
    // $done: a PUT was sent and taken; no reply to it - the keys held may tell it was.
    if (!$done)
    {
        $w = mel_cgi_aio_why($r, $host, $choice === 'own');
        $why = $w['why'];
        $ec = $w['ec'];
        if ($ec !== '')
            mel_cgi_log("aio sync: $ec");
        mel_cgi_aio_reply_log('aio sync', $r, $all, array_values($keys));
        // The login and password are not taken any more: the config is
        // gone there (or the server lost its key). Forgotten here: the next
        // save makes a new one.
        if ($ec === 'USER_INVALID_DETAILS')
        {
            $w = mel_cgi_aio_keep($dir, $base, $mode, null, $prof, $keys);
            if ($w !== '')
                mel_cgi_log("aio sync: $w");
            return array_merge($res, array('msg' => sprintf(mel_cgi_l(
                'Сервер %s не узнал конфиг (удалён на сервере или сменён пароль?) — Melange его забыл; «%s» создаст новый',
                'Server %s does not recognize the config (deleted there or password changed?): ' .
                'Melange has forgotten it; "%s" will create a new one'), $host, mel_cgi_savec()),
                'conf' => $w === '' ? null : mel_cgi_aio_show($conf)));
        }
        return array_merge($res, array('msg' => $fail . $why . $tail, 'conf' => mel_cgi_aio_show($conf)));
    }
    $conf['tmdb'] = $tmdb;
    $conf['set'] = $set;
    if ($reset)
        $conf['tpl'] = $id;
    $w = mel_cgi_aio_keep($dir, $base, $mode, $conf, $prof, $keys);
    if ($w !== '')
        mel_cgi_log("aio sync: $w");
    // The template (a reset) or the migrations (above): at the schema now.
    mel_cgi_mig_mark($dir, $conf['uuid']);
    return array_merge($res, array('ok' => true, 'msg' => $reset ? sprintf(mel_cgi_l(
        'Конфиг AIOStreams на %s сброшен к шаблону «%s»', 'The AIOStreams config on %s was reset to the template "%s"'),
        $host, mel_cgi_tpl_name($id)) :
        sprintf(mel_cgi_l('Конфиг AIOStreams на %s обновлён', 'The AIOStreams config on %s was updated'), $host),
        'conf' => mel_cgi_aio_show($conf)));
}

// a=aio_sync (reset=1: to the template; prof: of that source, its id; none - the main one; rd_key, tb_key: the keys
// the save held, as $over): JSON {ok, msg, skip, base, mode (aio_mode: the config is of it), conf: {cfg, login, pass,
// tpl} | null[, field][, held], profiles} (held: the fields of the keys posted and not in the file after it, whatever
// ok and skip are, of every answer here - mel_cgi_aio_held; profiles: those of the file after it - a config made or
// forgotten: ready; mel_cgi_profiles_data; none without the folder).
function mel_cgi_aio_sync_post($dir)
{
    $prof = mel_cgi_param($_POST, 'prof');
    $over = array_intersect_key($_POST, mel_cgi_key_fields());
    $ok = mel_cgi_dir_ok($dir);
    $r = $ok ? mel_cgi_aio_sync($dir, mel_cgi_param($_POST, 'reset') === '1', $prof, $over) :
        array_merge(mel_cgi_aio_res('', ''), array('msg' => mel_cgi_l('Нет папки плагина на Дюне',
        'The plugin data folder is missing on the Dune')));
    // No folder: no file - each key posted is held, no profiles.
    $s = mel_settings_read($ok ? $dir : '');
    $held = mel_cgi_aio_held($s, $prof, $over);
    mel_cgi_json(200, $r + ($held ? array('held' => $held) : array()) +
        ($ok ? array('profiles' => mel_cgi_profiles_data($s)) : array()));
}
