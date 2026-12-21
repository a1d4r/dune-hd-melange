<?php
// "Download to server" in MENU of the list (0.30.0): the magnet of the row
// to a qBittorrent WebAPI server of the settings (qBittorrent, rdt-client):
// POST /api/v2/auth/login, then /api/v2/torrents/add (category, tags). Each push
// sends: a torrent the client has already is refused by qBittorrent (Fails. /
// 409), rdt-client returns the one it has (200). Transmission (0.47.0): JSON
// RPC torrent-add, HTTP Basic, its session id handshake (409). Synology
// Download Station (0.70.1): its Web API, a login and a logout each push.
// MeTube: the row of the online list of Lampac under the cursor (one link, a
// movie or an episode) by POST /add (mel_srv_lp_push); never a magnet.
// Reads Mel (state, settings). Functions are global; the require order is in
// main.php.

// Each request: connect, whole (rdt-client with TorBox may be slow to add).
define('MEL_SRV_CONNECT', 3);
define('MEL_SRV_TOTAL', 15);
// All the requests of a push to a Synology (seven at most) fit the 60 s of
// the operation: each gets what is left of this, MEL_SRV_TOTAL at most.
define('MEL_SYN_BUDGET', 45);
// The /add of MeTube: it reads the link in the same request (yt-dlp), up to a minute with a slow balancer; not over
// what is left of the operation.
define('MEL_MT_BUDGET', 45);
// Bytes of the name prefix of a file of MeTube at most, and of the "<title> (<year>)" of its folder: yt-dlp adds
// ".<id>.mp4" and its own ".ytdl", ".part-Frag123" to the name, ext4 and btrfs take 255 bytes. Of the prefix the title
// is cut first, down to MEL_MT_TITLE_MIN, then the voice; the year, SxxEyy and the source stay (that MEL_MT_SRC_MAX).
// The prefix (mel_lp_file_names) goes to MeTube (mel_mt_add doubles its "%") and to "Открыть в приложении"
// (S.extra_filename, rawurlencode in mel_lpv_app).
define('MEL_MT_NAME_MAX', 150);
define('MEL_MT_TITLE_MIN', 60);
define('MEL_MT_SRC_MAX', 30);

// Index of the server the cursor starts on, of the servers of torrents $servers (mel_srv_panel: not MeTube, their
// indexes among all the servers, one at least): the one standing for the debrid service the row is cached in (a file
// cached on several: the copy to play first, mel_row_services), else the first with no service, else the first.
function mel_srv_default($servers, $row)
{
    $caches = mel_server_caches();
    if ($row['cached'] === true)
    {
        foreach (mel_row_services($row) as $svc)
        {
            foreach ($servers as $k => $s)
            {
                if ($svc !== '' && $s['cache'] !== '' && $caches[$s['cache']] === $svc)
                    return $k;
            }
        }
    }
    foreach ($servers as $k => $s)
    {
        if ($s['cache'] === '')
            return $k;
    }
    $ks = array_keys($servers);
    return $ks[0];
}

// Row i of a live list with infoHash, from params rid and i; else null.
function mel_srv_row($in)
{
    $st = Mel::$state;
    if (!$st || !isset($in->rid) || $in->rid !== $st['rid'])
        return null;
    $i = isset($in->i) && is_string($in->i) && preg_match('/^[0-9]{1,3}$/D', $in->i) ? intval($in->i) : -1;
    return isset($st['rows'][$i]) && $st['rows'][$i]['hash'] !== '' ? $i : null;
}

// The submenu "Скачать на сервер" of the panel "Действия" of live list $st (mel_gc_actions) for its row $i with
// infoHash: the servers of the settings by their names, each gc_push of the row to it; the cursor on mel_srv_default;
// under the lines where the servers are set. MeTube takes no magnet: not there. No server but those: null.
/**
 * @param MelState $st
 * @param int $i
 * @return MelKpSubDesc|null
 */
function mel_srv_panel($st, $i)
{
    // The indexes kept: k of gc_push is that among all the servers.
    $servers = array_filter(Mel::$settings['servers'], function ($s)
    {
        return $s['type'] !== 'mt';
    });
    if (!$servers)
        return null;
    $items = array();
    foreach ($servers as $k => $s)
        $items[] = array('id' => "srv_$k", 'label' => $s['name'], 'icon' => 'k_icon_server',
            'act' => mel_gc_act('gc_push', $st['rid'], array('i' => strval($i), 'k' => strval($k))));
    $lang = mel_st_lang($st);
    return array('title' => mel_tr($lang, 'srv_menu'), 'groups' => array($items),
        'cur' => 'srv_' . mel_srv_default($servers, $st['rows'][$i]), 'note' => mel_tr($lang, 'srv_note'));
}

// Text of a reply for the dialog and the log: printable, short.
function mel_srv_text($body)
{
    return mel_cut(mel_one_line($body), 60);
}

// The key of the transport error $err ("curl N: ..."): its certificate is
// not taken (mel_net_cert_errno of N) - srv_err_cert, else srv_err_net.
function mel_srv_net_key($err)
{
    return preg_match('/^curl (\d+):/', $err, $m) && mel_net_cert_errno(intval($m[1])) ? 'srv_err_cert' : 'srv_err_net';
}

// The key $key of an outcome of server $srv with the detail $detail:
// srv_err_net of https to its http port (mel_net_http_port of the "curl N:
// ..." of the detail) - srv_err_http_port, of a Synology srv_err_http_port_syn.
function mel_srv_http_port_key($srv, $key, $detail)
{
    if ($key !== 'srv_err_net' || !preg_match('/^curl (\d+): ./', $detail, $m) ||
        !mel_net_http_port($srv['url'], intval($m[1]), $detail))
        return $key;
    return $srv['type'] === 'syn' ? 'srv_err_http_port_syn' : 'srv_err_http_port';
}

// The outcomes whose line says what to do: their raw reason (the detail)
// goes to the log only, not to the screen.
function mel_srv_detail_log_only($key)
{
    return in_array($key, array('srv_err_cert', 'srv_err_https_port', 'srv_err_https_port_syn', 'srv_err_http_port',
        'srv_err_http_port_syn', 'srv_err_mt_private'), true);
}

// The magnet to server $srv -> array(status, key, detail): 'added'; 'failed'
// (an error key); 'maybe' (srv_err_timeout: it may be there).
function mel_qbt_add($srv, $magnet)
{
    $cookie = '';
    $err = '';
    // No user: a server without a login (qBittorrent "bypass for whitelisted subnets").
    if ($srv['user'] !== '')
    {
        $t = microtime(true);
        list($code, $body, $cookie) = mel_http_post($srv['url'] . '/api/v2/auth/login',
            array('username' => $srv['user'], 'password' => $srv['pass']), '', $err, MEL_SRV_CONNECT, MEL_SRV_TOTAL,
            $srv['no_verify']);
        mel_log(sprintf('server: login: %s, %s, %.2f s', $err !== '' ? $err : "HTTP $code",
            $cookie !== '' ? 'cookie' : 'no cookie', microtime(true) - $t));
        if ($err !== '')
            return array('failed', mel_srv_net_key($err), $err);
        if (mel_net_https_port($code, $body))
            return array('failed', 'srv_err_https_port', trim("HTTP $code " . mel_srv_text($body)));
        // qBittorrent bans the IP for a while after failed logins.
        if ($code === 403)
            return array('failed', 'srv_err_banned', 'HTTP 403');
        // Before 5.2 (and rdt-client): 200 "Ok." / "Fails."; 5.2: 204 with the
        // cookie QBT_SID_<port> / 401. The cookies of the reply go back as they are.
        if ($code === 401 || trim($body) === 'Fails.')
            return array('failed', 'srv_err_login', '');
        // A web page (a wrong port, another service) is no login.
        if (($code !== 200 && !($code >= 200 && $code < 300 && trim($body) === '')) || substr(trim($body), 0, 1) === '<')
            return array('failed', 'srv_err_reply', trim("HTTP $code " . mel_srv_text($body)));
    }
    $f = array('urls' => $magnet);
    if ($srv['category'] !== '')
        $f['category'] = $srv['category'];
    // qBittorrent creates missing tags; rdt-client may ignore them.
    if ($srv['tags'] !== '')
        $f['tags'] = $srv['tags'];
    $t = microtime(true);
    list($code, $body) = mel_http_post($srv['url'] . '/api/v2/torrents/add', $f, $cookie, $err, MEL_SRV_CONNECT,
        MEL_SRV_TOTAL, $srv['no_verify']);
    $text = mel_srv_text($body);
    mel_log(sprintf('server: add: %s, "%s", %.2f s', $err !== '' ? $err : "HTTP $code", $text,
        microtime(true) - $t));
    // rdt-client holds the reply while the torrent is queued: it may be there.
    if (strpos($err, 'curl 28:') === 0)
        return array('maybe', 'srv_err_timeout', $err);
    if ($err !== '')
        return array('failed', mel_srv_net_key($err), $err);
    if (mel_net_https_port($code, $body))
        return array('failed', 'srv_err_https_port', trim("HTTP $code $text"));
    if ($code === 401 || $code === 403)
        return array('failed', 'srv_err_login', "HTTP $code");
    // qBittorrent 5.x: 409 when nothing was added (the torrent is there
    // already), 202 when the add goes on in the background.
    if ($code === 415 || $code === 409)
        return array('failed', 'srv_err_refused', trim("HTTP $code $text"));
    if ($code < 200 || $code > 299)
        return array('failed', 'srv_err_reply', trim("HTTP $code $text"));
    // qBittorrent before 5.2: "Ok." / "Fails."; 5.2: JSON of counts; rdt-client:
    // an empty 200, "Fails." (maybe as a JSON string) when it gave up.
    $b = trim(trim($body), '"');
    if ($b === 'Fails.')
        return array('failed', 'srv_err_refused', 'Fails.');
    // A web page: a wrong port or another service, not an add.
    if (substr($b, 0, 1) === '<')
        return array('failed', 'srv_err_reply', trim("HTTP $code $text"));
    $j = json_decode($body, true);
    $fc = is_array($j) && isset($j['failure_count']) && is_numeric($j['failure_count']) ? intval($j['failure_count']) : -1;
    if ($fc > 0)
        return array('failed', 'srv_err_refused', "failure_count $fc");
    // Any other 2xx is taken as added: a 2xx is not a refusal.
    if ($b !== '' && $b !== 'Ok.' && $fc < 0)
        mel_log("server: HTTP $code, reply not understood, taken as added");
    return array('added', '', '');
}

// The magnet to the Transmission server $srv -> array(status, key, detail)
// as mel_qbt_add; 'dup' (srv_dup): it has the torrent already. mel_trm_call
// does its session id handshake (409). Neither the password, the
// Authorization nor the session id is logged.
function mel_trm_add($srv, $magnet)
{
    $a = array('filename' => $magnet);
    if ($srv['category'] !== '')
        $a['download-dir'] = $srv['category'];
    // Transmission 3.x ignores labels without an error.
    if ($srv['tags'] !== '')
        $a['labels'] = explode(',', $srv['tags']);
    $t = microtime(true);
    $rep = mel_trm_call($srv, json_encode(array('method' => 'torrent-add', 'arguments' => $a)), MEL_SRV_CONNECT,
        MEL_SRV_TOTAL);
    $err = $rep['err'];
    $code = $rep['code'];
    $body = $rep['body'];
    mel_log(sprintf('server: rpc%s: %s, %.2f s', $rep['sid'] ? ' with session id' : '',
        $err !== '' ? $err : "HTTP $code", microtime(true) - $t));
    // Without a session id nothing is added: only the request with one may have been.
    if (strpos($err, 'curl 28:') === 0 && $rep['sid'])
        return array('maybe', 'srv_err_timeout', $err);
    if ($err !== '')
        return array('failed', mel_srv_net_key($err), $err);
    $text = mel_srv_text($body);
    if (mel_net_https_port($code, $body))
        return array('failed', 'srv_err_https_port', trim("HTTP $code $text"));
    if ($code === 401)
        return array('failed', 'srv_err_login', '');
    // Not in its rpc-whitelist.
    if ($code === 403)
        return array('failed', 'srv_err_forbidden', 'HTTP 403');
    // The host name of the address is not in its rpc-host-whitelist.
    if ($code === 421)
        return array('failed', 'srv_err_hostname', 'HTTP 421');
    // Twice, or no id to retry with; its page quotes the id: not shown.
    if ($code === 409)
        return array('failed', 'srv_err_reply', 'HTTP 409');
    $j = $code === 200 ? json_decode($body, true) : null;
    if (!is_array($j) || !isset($j['result']) || !is_string($j['result']))
        return array('failed', 'srv_err_reply', trim("HTTP $code $text"));
    // An error is in "result", not in the HTTP code.
    if ($j['result'] !== 'success')
        return array('failed', 'srv_err_rejected', mel_srv_text($j['result']));
    $r = isset($j['arguments']) && is_array($j['arguments']) ? $j['arguments'] : array();
    if (isset($r['torrent-duplicate']))
        return array('dup', 'srv_dup', '');
    if (!isset($r['torrent-added']))
        mel_log('server: success without torrent-added, taken as added');
    return array('added', '', '');
}

// Total s for the next request of a push to a Synology that ends at $end:
// what is left, 1 to $max.
function mel_syn_left($end, $max = MEL_SRV_TOTAL)
{
    return max(1, min($max, intval(ceil($end - microtime(true)))));
}

// The reply $r (mel_syn_req) of step $what, sent at $t, to the log: neither
// the password nor the sid is there.
function mel_syn_log($what, $r, $t)
{
    mel_log(sprintf('server: syn %s: %s, %.2f s', $what, mel_syn_text($r), microtime(true) - $t));
}

// A reply (mel_syn_req) that is not ok as array('failed', key, detail): no
// connection (mel_srv_net_key); else key $key for an error code of the API;
// else http to its https port, else not its reply. The detail: mel_syn_text.
function mel_syn_fail($r, $key)
{
    if ($r['err'] !== '')
        $key = mel_srv_net_key($r['err']);
    else if (!$r['api_err'])
        $key = mel_net_https_port($r['http'], $r['body']) ? 'srv_err_https_port_syn' : 'srv_err_reply';
    return array('failed', $key, mel_syn_text($r));
}

// The reply $r of a create (DS2 or v1) -> array(status, key, detail).
function mel_syn_created($r)
{
    if ($r['ok'])
        return array('added', '', '');
    // Not sent again: it may be there.
    if (strpos($r['err'], 'curl 28:') === 0)
        return array('maybe', 'srv_err_timeout', $r['err']);
    // The folder is under a shared folder and is not created.
    if ($r['api_err'] === 403)
        return array('failed', 'srv_err_syn_folder', '');
    if ($r['api_err'] === 406 || $r['api_err'] === 120)
        return array('failed', 'srv_err_syn_nodest', '');
    return mel_syn_fail($r, 'srv_err_rejected');
}

// The magnet (of the torrent $hash) to the Synology $srv in the session
// $sid -> array(status, key, detail). A task with the hash in the list ->
// 'dup': a second create answers "success" and leaves a task with an error
// there; no list (8 s at most for it: the create keeps its time) -> no such
// check. The folder: the category, else the default one of Download Station
// (getconfig; no answer of the API to it -> srv_err_reply), else nothing is
// sent. Create of DownloadStation2 (its values are JSON), of v1 when there is
// none or it does not know the method (102, 103, 104); one of the two is in
// $apis (mel_syn_add).
function mel_syn_send($srv, $apis, $sid, $magnet, $hash, $end)
{
    $t = microtime(true);
    $r = mel_syn_api($srv, $apis, 'SYNO.DownloadStation.Task', 1, 'list', array('additional' => 'detail'), $sid,
        MEL_SRV_CONNECT, mel_syn_left($end, 8));
    mel_syn_log('list', $r, $t);
    // Cut at MEL_SYN_MAX_BYTES: not JSON any more.
    if (!$r['ok'] && !$r['api_err'] && $r['err'] === '' && strlen($r['body']) >= MEL_SYN_MAX_BYTES)
        mel_log('server: syn list: too big, no duplicate check');
    $tasks = isset($r['data']['tasks']) && is_array($r['data']['tasks']) ? $r['data']['tasks'] : array();
    foreach ($tasks as $task)
    {
        // PHP 5.3: isset() of an offset of an offset of a string is a fatal error.
        if (!is_array($task) || !isset($task['additional']) || !is_array($task['additional']) ||
            !isset($task['additional']['detail']) || !is_array($task['additional']['detail']))
            continue;
        $uri = isset($task['additional']['detail']['uri']) ? $task['additional']['detail']['uri'] : null;
        if (is_string($uri) && stripos($uri, "btih:$hash") !== false)
            return array('dup', 'srv_dup', '');
    }
    // Under a shared folder: no slash at its start.
    $dest = ltrim($srv['category'], '/');
    if ($dest === '')
    {
        $t = microtime(true);
        $r = mel_syn_api($srv, $apis, 'SYNO.DownloadStation.Info', 1, 'getconfig', array(), $sid, MEL_SRV_CONNECT,
            mel_syn_left($end));
        mel_syn_log('getconfig', $r, $t);
        if (!$r['ok'])
            return mel_syn_fail($r, 'srv_err_reply');
        if (isset($r['data']['default_destination']) && is_string($r['data']['default_destination']))
            $dest = ltrim($r['data']['default_destination'], '/');
        if ($dest === '')
            return array('failed', 'srv_err_syn_nodest', '');
    }
    $v1 = isset($apis['SYNO.DownloadStation.Task']);
    if (isset($apis['SYNO.DownloadStation2.Task']) && $apis['SYNO.DownloadStation2.Task']['max'] >= 2)
    {
        $t = microtime(true);
        $r = mel_syn_api($srv, $apis, 'SYNO.DownloadStation2.Task', 2, 'create', array('type' => '"url"',
            'url' => json_encode(array($magnet)), 'destination' => json_encode($dest), 'create_list' => 'false'), $sid,
            MEL_SRV_CONNECT, mel_syn_left($end));
        mel_syn_log('create', $r, $t);
        if (!$v1 || !in_array($r['api_err'], array(102, 103, 104), true))
            return mel_syn_created($r);
    }
    $t = microtime(true);
    $r = mel_syn_api($srv, $apis, 'SYNO.DownloadStation.Task', min(3, $apis['SYNO.DownloadStation.Task']['max']), 'create',
        array('uri' => $magnet, 'destination' => $dest), $sid, MEL_SRV_CONNECT, mel_syn_left($end));
    mel_syn_log('create v1', $r, $t);
    return mel_syn_created($r);
}

// The magnet (of the torrent $hash) to the Synology Download Station $srv
// -> array(status, key, detail) as mel_trm_add. The paths and the versions
// of its APIs by mel_syn_query, a login, mel_syn_send, a logout: no session
// is kept, an error of the logout changes nothing.
function mel_syn_add($srv, $magnet, $hash)
{
    $end = microtime(true) + MEL_SYN_BUDGET;
    $t = microtime(true);
    list($r, $apis) = mel_syn_query($srv, MEL_SRV_CONNECT, mel_syn_left($end));
    mel_syn_log('query', $r, $t);
    if (!$r['ok'])
    {
        $f = mel_syn_fail($r, 'srv_err_reply');
        // A web page (a wrong port, another service): its start tells.
        if ($r['err'] === '' && !$r['api_err'])
            $f[2] = trim("{$f[2]} " . mel_srv_text($r['body']));
        return $f;
    }
    if (!isset($apis['SYNO.API.Auth']))
        return array('failed', 'srv_err_reply', 'no SYNO.API.Auth');
    // A DSM without the package (or with it stopped) has no API of the tasks, and refuses the login to its session
    // with 402, as of a user without the right: no login.
    if (!isset($apis['SYNO.DownloadStation.Task']) && (!isset($apis['SYNO.DownloadStation2.Task']) ||
        $apis['SYNO.DownloadStation2.Task']['max'] < 2))
        return array('failed', 'srv_err_reply', 'no Download Station API');
    $t = microtime(true);
    list($r, $sid) = mel_syn_login($srv, $apis, MEL_SRV_CONNECT, mel_syn_left($end));
    mel_syn_log('login', $r, $t);
    $keys = array('login' => 'srv_err_login', 'app' => 'srv_err_syn_app', 'otp' => 'srv_err_syn_otp',
        'blocked' => 'srv_err_syn_blocked');
    $why = mel_syn_login_why($r);
    if ($why !== '')
        return array('failed', $keys[$why], '');
    if (!$r['ok'])
        return mel_syn_fail($r, 'srv_err_reply');
    if ($sid === '')
        return array('failed', 'srv_err_reply', 'no sid');
    $res = mel_syn_send($srv, $apis, $sid, $magnet, $hash, $end);
    $t = microtime(true);
    mel_syn_log('logout', mel_syn_logout($srv, $apis, $sid, MEL_SRV_CONNECT, mel_syn_left($end, 3)), $t);
    return $res;
}

// --- MeTube: a link of the online list of Lampac (POST /add of its API; the code of MeTube 76f93e0).

// A part $s of the name (the title, the voice, the source) of a file of MeTube, $max bytes at most: MeTube puts
// the name in the template of yt-dlp as it is and the folder in a path, the files are opened by SMB later - ":" as
// " -", / \ * ? " < > | and control characters as spaces, the spaces as one, no dots nor spaces at its ends ("..", a
// trailing dot).
/**
 * @param string $s
 * @param int $max
 * @return string
 */
function mel_mt_part($s, $max)
{
    $s = str_replace(':', ' -', mel_one_line($s));
    $s = (string) preg_replace('~[/\\\\*?"<>|]~', ' ', $s);
    $s = trim((string) preg_replace('/ {2,}/', ' ', $s), ' .');
    return mel_mt_cut($s, $max);
}

// The start of part $s of a name (mel_mt_part: valid UTF-8) of $max bytes at most, cut at a character, no dots nor
// spaces at its end.
/**
 * @param string $s
 * @param int $max
 * @return string
 */
function mel_mt_cut($s, $max)
{
    if (strlen($s) <= $max)
        return $s;
    return $max > 0 ? trim(mb_strcut($s, 0, $max, 'UTF-8'), ' .') : '';
}

// The prefix of the name of the file of row $r of the online list $st and its folder under folder $base of the server
// ('' none; its slashes and spaces at its ends dropped) -> array(prefix, folder). Two take the prefix, each escapes it
// itself: MeTube (custom_name_prefix, mel_mt_add doubles its "%") and "Открыть в приложении" (S.extra_filename,
// rawurlencode in mel_lpv_app); the folder is of MeTube only.
// "<title>[ (<year>)][ SxxEyy][ <voice>] [<source>]" (the voice as on screen, mel_lp_row_voice: its voice, else its
// one track; its "%" as it is);
// "[<base>/]<title>[ (<year>)][/Season NN]" ('' no folder: the downloads one of MeTube). The title of the card (its
// native one when there is none), the year of 4 digits only; MEL_MT_NAME_MAX bytes each, the prefix and the
// "<title> (<year>)" of the folder (its title whole there: the same folder whatever the voice).
/**
 * @param MelState $st
 * @param MelLpRow $r
 * @param string $base
 * @return array{string, string}
 */
function mel_lp_file_names($st, $r, $base)
{
    $mv = $st['movie'];
    $title = mel_mt_part($mv['title'], MEL_MT_NAME_MAX);
    if ($title === '')
        $title = mel_mt_part($mv['native'], MEL_MT_NAME_MAX);
    $year = preg_match('/^[0-9]{4}\z/', $mv['year']) ? " ({$mv['year']})" : '';
    $ep = $st['e'] > 0 ? sprintf('S%02dE%02d', $st['s'], $st['e']) : '';
    $voice = mel_mt_part(mel_lp_row_voice($r), MEL_MT_NAME_MAX);
    $src = mel_mt_part($r['src'], MEL_MT_SRC_MAX);
    $src = $src !== '' ? "[$src]" : '';
    // Bytes for the title and the voice: the rest after the year, SxxEyy and the source, each with its space.
    $room = MEL_MT_NAME_MAX - strlen($year) - ($ep !== '' ? strlen($ep) + 1 : 0) - ($src !== '' ? strlen($src) + 1 : 0);
    $t = mel_mt_cut($title, max(MEL_MT_TITLE_MIN, $room - ($voice !== '' ? strlen($voice) + 1 : 0)));
    $voice = mel_mt_cut($voice, $room - strlen($t) - 1);
    $prefix = implode(' ', array_filter(array(trim($t . $year), $ep, $voice, $src), 'strlen'));
    $name = trim(mel_mt_cut($title, MEL_MT_NAME_MAX - strlen($year)) . $year);
    $dirs = array(trim($base, " /"), $name, $ep !== '' ? sprintf('Season %02d', $st['s']) : '');
    return array($prefix, implode('/', array_filter($dirs, 'strlen')));
}

// The msg of a refusal of MeTube (of yt-dlp: it may quote the link with the token of Lampac) for the dialog and the
// log: its links as <url>, IPv4 addresses as <ip>, one line, short (mel_srv_text).
/**
 * @param string $msg
 * @return string
 */
function mel_mt_text($msg)
{
    $msg = (string) preg_replace('~https?://\S+~i', '<url>', mel_one_line($msg));
    return mel_srv_text((string) preg_replace('/\b[0-9]{1,3}(?:\.[0-9]{1,3}){3}\b/', '<ip>', $msg));
}

// Link $link to the MeTube server $srv: POST /add, the name of the file prefix $prefix (its "%" as "%%" there: a
// literal of the template of yt-dlp), folder $folder ('' none), $total s at most, not again -> array(status, key,
// detail) as mel_trm_add. MeTube reads the link in that request: no answer in time after it went - it may be there (its handler
// goes on). Neither the link, the address, the password nor the Authorization is logged.
/**
 * @param MelServer $srv
 * @param string $link
 * @param string $prefix
 * @param string $folder
 * @param int $total
 * @return array{string, string, string}
 */
function mel_mt_add($srv, $link, $prefix, $folder, $total)
{
    // format is required: an empty one is a 400 of MeTube; download_type with format and quality is taken by its old
    // API too.
    $a = array('url' => $link, 'download_type' => 'video', 'codec' => 'auto', 'format' => 'any', 'quality' => 'best');
    if ($folder !== '')
        $a['folder'] = $folder;
    $a['custom_name_prefix'] = str_replace('%', '%%', $prefix);
    $a['auto_start'] = true;
    $t = microtime(true);
    $rep = mel_mt_call($srv, 'POST', '/add', json_encode($a), MEL_SRV_CONNECT, $total);
    $err = $rep['err'];
    $code = $rep['code'];
    $body = $rep['body'];
    $j = $err === '' && $code === 200 ? json_decode($body, true) : null;
    $status = is_array($j) && isset($j['status']) && is_string($j['status']) ? $j['status'] : '';
    $raw = $status === 'error' && isset($j['msg']) && is_string($j['msg']) ? $j['msg'] : '';
    $msg = mel_mt_text($raw);
    mel_log(sprintf('server: mt add: %s, %s, %.2f s', $err !== '' ? "curl {$rep['errno']}" : "HTTP $code",
        $status === 'ok' ? 'ok' : ($status === 'error' ? "error ($msg)" : 'not its reply'), microtime(true) - $t));
    // Out of time after the request went: MeTube may be reading the link. Before it (no connection in time: the NAS
    // asleep, another address, a firewall) nothing reached MeTube.
    if (strpos($err, 'curl 28:') === 0 && $rep['sent'])
        return array('maybe', 'srv_err_timeout', $err);
    if ($err !== '')
        return array('failed', mel_srv_net_key($err), $err);
    if (mel_net_https_port($code, $body))
        return array('failed', 'srv_err_https_port', trim("HTTP $code " . mel_mt_text($body)));
    if ($code === 401)
        return array('failed', 'srv_err_login', '');
    if ($status === 'ok')
        return array('added', '', '');
    // Its guard of the addresses of the LAN (url_guard.py): ALLOW_PRIVATE_ADDRESSES of MeTube is off.
    if ($status === 'error' && preg_match('/^\s*Refusing to (?:fetch internal|connect to non-global)/', $raw))
        return array('failed', 'srv_err_mt_private', $msg);
    if ($status === 'error')
        return array('failed', 'srv_err_mt_rejected', $msg);
    return array('failed', 'srv_err_reply', trim("HTTP $code " . mel_mt_text($body)));
}

// The link of row $r of the online list to give away (the token of Lampac not on it yet) and its field ->
// array(link, 'stream'|'url'): the first mirror of its stream, else of the url of a play; array('', '') none (a call
// without stream; a season: that of its episode comes with the season).
/**
 * @param MelLpRow $r
 * @return array{string, string}
 */
function mel_srv_lp_link($r)
{
    $from = $r['stream'] !== '' ? 'stream' : ($r['method'] === 'play' ? 'url' : '');
    $links = $from !== '' ? mel_lp_links($r[$from]) : array();
    return $links ? array($links[0], $from) : array('', '');
}

// The submenu "Скачать на сервер" of the panel "Действия" of the online list $st (mel_lpv_actions) for its row $i: the
// MeTube servers of the settings by their names, each lp_push of the row to it (k: its index among all the servers),
// the cursor on the first; under the lines where the servers are set. null: no MeTube server, or the row has nothing
// to give - not a season (an episode: its link comes with the season) and no link (mel_srv_lp_link).
/**
 * @param MelState $st
 * @param int $i
 * @return MelKpSubDesc|null
 */
function mel_srv_lp_panel($st, $i)
{
    if (!isset($st['lp']['rows'][$i]))
        return null;
    $r = $st['lp']['rows'][$i];
    list($link) = mel_srv_lp_link($r);
    if ($r['method'] !== 'season' && $link === '')
        return null;
    $items = array();
    foreach (Mel::$settings['servers'] as $k => $s)
    {
        if ($s['type'] === 'mt')
            $items[] = array('id' => "srv_$k", 'label' => $s['name'], 'icon' => 'k_icon_server',
                'act' => mel_gc_act('lp_push', $st['rid'], array('i' => strval($i), 'k' => strval($k))));
    }
    if (!$items)
        return null;
    $lang = mel_st_lang($st);
    return array('title' => mel_tr($lang, 'srv_menu'), 'groups' => array($items),
        'note' => mel_tr($lang, 'srv_note'));
}

// lp_push of row i of the live online list $st to the MeTube server k (mel_lpv_input has checked the list) -> a dialog:
// added or why not. The row as ENTER takes it (mel_lpv_act_row: shown, of a season its episode; else its window). The
// link: mel_srv_lp_link, that of stream with the token of Lampac (mel_lp_send); none - "нет ссылки". /add gets what is
// left of the operation, MEL_MT_BUDGET at most.
/**
 * @param stdClass $in
 * @param MelState $st
 * @return MelAction
 */
function mel_srv_lp_push($in, $st)
{
    $servers = Mel::$settings['servers'];
    $k = isset($in->k) && is_string($in->k) && preg_match('/^[0-9]$/D', $in->k) ? intval($in->k) : -1;
    if (!isset($servers[$k]) || $servers[$k]['type'] !== 'mt')
    {
        mel_log('server: lampac push to no such MeTube server');
        return mel_error('err_list_expired');
    }
    $i = isset($in->i) && is_string($in->i) && preg_match('/^[0-9]{1,3}$/D', $in->i) ? intval($in->i) : -1;
    $left = Mel::$t0 > 0 ? MEL_OP_BUDGET - (microtime(true) - Mel::$t0) : MEL_OP_BUDGET;
    $deadline = mel_lp_now() + $left;
    list($r, $win) = mel_lpv_act_row($st, $i, $deadline);
    if ($win)
        return $win;
    $srv = $servers[$k];
    $lang = mel_st_lang($st);
    list($link, $from) = mel_srv_lp_link($r);
    if ($link === '')
        return mel_lpv_failed($lang, $r, 'no_link', '');
    // stream is a call of Lampac to play: its provider wants the token; the url of a play goes as the player takes it.
    if ($from === 'stream')
        list($link) = mel_lp_send($link, Mel::$settings['lp']);
    list($prefix, $folder) = mel_lp_file_names($st, $r, $srv['category']);
    // Neither the link (the token, uid, the address of Lampac) nor the address of the server.
    mel_log("server: lampac row $i, " . mel_ep_tag($st) . ", server $k (MeTube), link $from, folder " .
        ($folder !== '' ? $folder : 'none') . ($srv['no_verify'] ? ', certificate not verified' : ''));
    $total = (int) max(1, min(MEL_MT_BUDGET, floor($deadline - mel_lp_now() - 1)));
    list($status, $key, $detail) = mel_mt_add($srv, $link, $prefix, $folder, $total);
    return mel_srv_outcome($lang, $srv, $status, $key, $detail);
}

// gc_push of row i to server k -> a dialog: added or why not.
function mel_srv_push($in)
{
    $i = mel_srv_row($in);
    $servers = Mel::$settings['servers'];
    $k = isset($in->k) && is_string($in->k) && preg_match('/^[0-9]$/D', $in->k) ? intval($in->k) : -1;
    // MeTube: not of the panel of torrents (that panel is older than the settings).
    if (is_null($i) || !isset($servers[$k]) || $servers[$k]['type'] === 'mt')
    {
        mel_log('server: push of no live row or no such server');
        $st = Mel::$state;
        // The list not live (no row of it): «Обновить»; a server gone - the error alone.
        return !$st || !isset($in->rid) || $in->rid !== $st['rid'] ? mel_list_gone($in) : mel_error('err_list_expired');
    }
    $st = Mel::$state;
    if (Mel::$settings['no_torrents'])
        return mel_torrents_off(mel_st_lang($st));
    $row = $st['rows'][$i];
    $srv = $servers[$k];
    $lang = mel_st_lang($st);
    // Not its address: the log is for others to read. No tags of a Synology: they are not sent.
    $tag = mel_ep_tag($st) . ", row $i, hash {$row['hash']}, server $k" . ($srv['type'] === 'tr' ? ' (Transmission)' : ($srv['type'] === 'syn' ? ' (Synology)' : '')) .
        ($srv['category'] !== '' ? ", category {$srv['category']}" : '') .
        ($srv['tags'] !== '' && $srv['type'] !== 'syn' ? ", tags {$srv['tags']}" : '') .
        ($srv['no_verify'] ? ', certificate not verified' : '');
    list($mg, $n, $src) = mel_magnet($row);
    mel_log("server: $tag, $n trackers ($src)");
    if ($srv['type'] === 'tr')
        list($status, $key, $detail) = mel_trm_add($srv, $mg);
    else if ($srv['type'] === 'syn')
        list($status, $key, $detail) = mel_syn_add($srv, $mg, $row['hash']);
    else
        list($status, $key, $detail) = mel_qbt_add($srv, $mg);
    return mel_srv_outcome($lang, $srv, $status, $key, $detail);
}

// The outcome $status, $key, $detail (mel_qbt_add and the others) of a push to server $srv -> its line in the log
// and the dialog of ours in language $lang (owner 27.11.2026): added - the check in a circle in green, there already -
// the same in grey, maybe added - the mark of a warning and the reason, not added - an error.
/**
 * @param string $lang
 * @param MelServer $srv
 * @param string $status
 * @param string $key
 * @param string $detail
 * @return MelAction
 */
function mel_srv_outcome($lang, $srv, $status, $key, $detail)
{
    $key = mel_srv_http_port_key($srv, $key, $detail);
    $ok = array(mel_btn_close($lang));
    if ($status === 'dup')
    {
        mel_log('server: there already');
        return mel_ask(str_replace('{srv}', $srv['name'], mel_tr($lang, $key)), array(), 'k_icon_circle-check', '', $ok);
    }
    if ($status !== 'added')
    {
        mel_log("server: not added: $key" . ($detail !== '' ? " ($detail)" : ''));
        return mel_msg($lang, str_replace('{srv}', $srv['name'], mel_tr($lang, $status === 'maybe' ? 'srv_maybe' : 'srv_failed')),
            array(mel_tr($lang, $key), mel_srv_detail_log_only($key) ? '' : $detail), $status === 'maybe' ? 'warn' : null);
    }
    mel_log('server: added');
    return mel_ask(str_replace('{srv}', $srv['name'], mel_tr($lang, 'srv_added')), array(), 'k_icon_circle-check', 'ok', $ok);
}
