<?php
// "Скорость интернета" of the settings page: the Dune downloads a test file of Yandex Internetometer, TorBox or
// Real-Debrid for a few seconds and tells the speed; the list of TorBox, its server of the account (cdn_selection),
// its change; the server of Real-Debrid of the account. Only ids come from the browser (s, n) and the keys of TorBox
// and Real-Debrid; every URL is of the whitelist here.
// Nothing written. A download is never kept: the body is counted and dropped, cut by time and by bytes.

// The limits of one measurement (one CGI request); tests define small ones first.
if (!defined('MEL_SPEED_CONNECT'))
    define('MEL_SPEED_CONNECT', 5);
// From the first byte of the body: then the transfer is cut (curl 23, ours).
if (!defined('MEL_SPEED_WINDOW'))
    define('MEL_SPEED_WINDOW', 6);
// The whole measurement: CURLOPT_TIMEOUT of each request is what is left of it, in whole seconds and at least 1 (so
// up to 1 s over).
if (!defined('MEL_SPEED_TOTAL'))
    define('MEL_SPEED_TOTAL', 12);
// The bytes of the body of all the requests of a measurement.
if (!defined('MEL_SPEED_MAX_BYTES'))
    define('MEL_SPEED_MAX_BYTES', 200000000);
// Below this many bytes a second for MEL_SPEED_LOW_TIME s: cut (a transfer frozen after 16 KB).
if (!defined('MEL_SPEED_LOW'))
    define('MEL_SPEED_LOW', 131072);
if (!defined('MEL_SPEED_LOW_TIME'))
    define('MEL_SPEED_LOW_TIME', 3);
// Less body than this: "Не загружается".
if (!defined('MEL_SPEED_MIN_BODY'))
    define('MEL_SPEED_MIN_BODY', 65536);
// Downloads of the file in one measurement (a small file again and again).
if (!defined('MEL_SPEED_MAX_REQ'))
    define('MEL_SPEED_MAX_REQ', 8);
// The regions of TorBox taken of its list at most (today 17): "Проверить все серверы" measures each.
if (!defined('MEL_SPEED_TB_MAX'))
    define('MEL_SPEED_TB_MAX', 32);

// The test files of Real-Debrid (those of real-debrid.com/speedtest): 10 GiB each, no Range; id => array(URL, name).
function mel_cgi_speed_rd()
{
    return array('ams' => array('https://45.download.real-debrid.com/speedtest/testDefault.rar', mel_cgi_l('Амстердам', 'Amsterdam')),
        'rbx' => array('https://rbx.download.real-debrid.com/speedtest/test.rar', mel_cgi_l('OVH, Франция', 'OVH, France')),
        'cf' => array('https://45.download.real-debrid.cloud/speedtest/testCloudflare.rar', 'Cloudflare'));
}

// The key of mel_cgi_speed_rd() the mode of the account goes by ("CDN Servers Selection" of the site; the API neither
// shows nor sets it), by the host of a link: cf (Cloudflare: N.download.real-debrid.cloud), ams (the main servers:
// N-4.download.real-debrid.com, N.download...), '' any other.
function mel_cgi_speed_rd_host_id($host)
{
    return preg_match('/^[0-9]+(-[0-9]+)?\.download\.real-debrid\.(cloud|com)\z/', strtolower($host), $m) ?
        ($m[2] === 'cloud' ? 'cf' : 'ams') : '';
}

// The regions of TorBox measured by default, when the list has them.
function mel_cgi_speed_tb_defaults()
{
    return array('ceur', 'weur', 'neur', 'nord', 'seur', 'hare', 'erth');
}

// #init.speed of the page (mel_cgi_js): rd - [[id, name]...] in the order of the test, tb - region => name (one not
// here: the script shows its code in capitals), win - the seconds of the measure (MEL_SPEED_WINDOW: the time left).
// The default set of TorBox is def of tb_servers.
function mel_cgi_speed_init()
{
    $rd = array();
    foreach (mel_cgi_speed_rd() as $id => $x)
        $rd[] = array($id, $x[1]);
    return array('rd' => $rd, 'tb' => mel_cgi_speed_tb_names(), 'win' => MEL_SPEED_WINDOW);
}

// The names of the regions of TorBox.
function mel_cgi_speed_tb_names()
{
    return array('ceur' => mel_cgi_l('Центральная Европа', 'Central Europe'),
        'weur' => mel_cgi_l('Западная Европа', 'Western Europe'),
        'neur' => mel_cgi_l('Северная Европа', 'Northern Europe'),
        'nord' => mel_cgi_l('Скандинавия', 'Nordics'),
        'seur' => mel_cgi_l('Южная Европа', 'Southern Europe'),
        'hare' => mel_cgi_l('Bunny, по всему миру', 'Bunny, worldwide'),
        'erth' => mel_cgi_l('Cloudflare, по всему миру', 'Cloudflare, worldwide'),
        'enam' => mel_cgi_l('Восток Северной Америки', 'North America, East'),
        'ecan' => mel_cgi_l('Восточная Канада', 'Eastern Canada'),
        'cnam' => mel_cgi_l('Центр Северной Америки', 'North America, Central'),
        'snam' => mel_cgi_l('Юг Северной Америки', 'North America, South'),
        'wnam' => mel_cgi_l('Запад Северной Америки', 'North America, West'),
        'latm' => mel_cgi_l('Латинская Америка', 'Latin America'),
        'indi' => mel_cgi_l('Индия', 'India'),
        'zafr' => mel_cgi_l('Южная Африка', 'South Africa'),
        'apac' => mel_cgi_l('Азия', 'Asia'),
        'japn' => mel_cgi_l('Япония', 'Japan'));
}

// A URL of the whitelist as requested: tests (MEL_CGI_TEST_API) - <stub>/dl/<host><path>, or under MEL_CGI_TEST_DL.
function mel_cgi_speed_url($url)
{
    if (!defined('MEL_CGI_TEST_API'))
        return $url;
    return (defined('MEL_CGI_TEST_DL') ? MEL_CGI_TEST_DL : MEL_CGI_TEST_API . '/dl') . '/' . substr($url, strlen('https://'));
}

// The status of a JSON request of mel_cgi_curl that gave nothing: off - no connection, cut - one.
function mel_cgi_speed_req_st($r)
{
    return $r['connected'] ? 'cut' : 'off';
}

// How a request of mel_cgi_curl went: "curl N" (no reply) or "HTTP N" for the log; without $log, "N" for err.
function mel_cgi_speed_why($r, $log = true)
{
    return $r['errno'] ? 'curl ' . $r['errno'] : ($log ? 'HTTP ' : '') . (string) $r['code'];
}

// A region code of TorBox as the browser and the list give it.
function mel_cgi_speed_tb_id($n)
{
    return is_string($n) && preg_match('/^[a-z]{2,8}\z/', $n) === 1;
}

// One download of $url into the counters $cnt (mel_cgi_speed_measure) with $left s to the end -> array(curl errno, HTTP
// code, connected). The body is counted, never kept; the counters stop it (0 to curl: errno 23).
function mel_cgi_speed_get($url, $left, &$cnt)
{
    $opt = array(
        CURLOPT_WRITEFUNCTION => function ($ch, $data) use (&$cnt)
        {
            $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
            // No file: nothing to count.
            if ($code !== 200 && $code !== 206)
                return 0;
            $now = microtime(true);
            $len = strlen($data);
            if ($cnt['t0'] == 0)
                $cnt['t0'] = $now;
            $cnt['n'] += $len;
            $cnt['last'] = $now;
            // The bytes and the time of the speed-up (the first second), cut off for the speed.
            if ($now <= $cnt['t0'] + 1)
            {
                $cnt['b1'] = $cnt['n'];
                $cnt['t1'] = $now;
            }
            if ($cnt['n'] >= MEL_SPEED_MAX_BYTES || $now - $cnt['t0'] >= MEL_SPEED_WINDOW)
            {
                $cnt['stop'] = true;
                return 0;
            }
            return $len;
        }) + mel_cgi_curl_opts(defined('MEL_CGI_TEST_API') ? CURLPROTO_HTTP | CURLPROTO_HTTPS : CURLPROTO_HTTPS,
            MEL_SPEED_CONNECT, max(1, (int) round($left)), 'Melange-Dune/' . MEL_VERSION, array('Expect:'), false,
            array(MEL_SPEED_LOW, MEL_SPEED_LOW_TIME));
    $ch = curl_init($url);
    if (!curl_setopt_array($ch, $opt))
    {
        curl_close($ch);
        return array(-1, 0, false);
    }
    $ok = curl_exec($ch);
    $r = array($ok === false ? curl_errno($ch) : 0, intval(curl_getinfo($ch, CURLINFO_HTTP_CODE)),
        curl_getinfo($ch, CURLINFO_CONNECT_TIME) > 0);
    curl_close($ch);
    return $r;
}

// The measurement of the first of $urls; the next one (the fallback of Yandex) only when it gave no connection. A
// file that ended before the window and the byte limit is downloaded again, the count goes on. $what: the start of
// the log line. -> array(st: ok, cut (connected, too little body), off (no connection); mbps).
function mel_cgi_speed_measure($urls, $what)
{
    $cnt = array('n' => 0, 't0' => 0.0, 'b1' => 0, 't1' => 0.0, 'last' => 0.0, 'stop' => false);
    $start = microtime(true);
    $end = $start + MEL_SPEED_TOTAL;
    $req = 0;
    $conn = false;
    $errno = 0;
    $code = 0;
    $host = '';
    foreach ($urls as $url)
    {
        if ($conn)
            break;
        $host = (string) parse_url($url, PHP_URL_HOST);
        $get = mel_cgi_speed_url($url);
        do
        {
            $left = $end - microtime(true);
            if ($left <= 0 || $req >= MEL_SPEED_MAX_REQ || $cnt['stop'])
                break 2;
            $req++;
            $n0 = $cnt['n'];
            list($errno, $code, $c) = mel_cgi_speed_get($get, $left, $cnt);
            $conn = $conn || $c;
            // Cut by curl (low speed, timeout) after some body of this request: the silence before it is part of
            // the time. A request with no body (a repeat that never connected) adds no time.
            if ($errno !== 0 && !$cnt['stop'] && $cnt['t0'] > 0 && $cnt['n'] > $n0)
                $cnt['last'] = microtime(true);
        }
        while ($errno === 0 && $cnt['n'] > $n0);
    }
    $st = !$conn ? 'off' : ($cnt['n'] < MEL_SPEED_MIN_BODY ? 'cut' : 'ok');
    $mbps = 0;
    if ($st === 'ok')
    {
        // 3 s or more: without the first second (the speed-up); less: all of it.
        $long = $cnt['last'] - $cnt['t0'] >= 3 && $cnt['last'] > $cnt['t1'];
        $bytes = $long ? $cnt['n'] - $cnt['b1'] : $cnt['n'];
        $sec = max(0.001, $long ? $cnt['last'] - $cnt['t1'] : $cnt['last'] - $cnt['t0']);
        // ok is never 0 Mbps.
        $mbps = max(1, (int) round($bytes * 8 / $sec / 1000000));
    }
    mel_cgi_log(sprintf('speed: %s: host %s, %.0f B, %d ms, %d req, curl %d, HTTP %d, %s %d Mbps', $what, $host,
        $cnt['n'], (microtime(true) - $start) * 1000, $req, $errno, $code, $st, $mbps));
    return array($st, $mbps);
}

// The test files of TorBox of GET /speedtest (no key) -> array(region => url) in the order of the reply, only those
// of the whitelist (the first of a region), at most MEL_SPEED_TB_MAX; null: none. $r: that request (mel_cgi_curl).
function mel_cgi_speed_tb_list(&$r)
{
    $r = mel_cgi_srv_req(mel_cgi_api_base('tb') . '/speedtest?test_length=short', null, '',
        array('Expect:', 'Accept: application/json'), 65536);
    $j = !$r['errno'] && $r['code'] === 200 ? json_decode($r['body'], true) : null;
    $l = array();
    foreach (is_array($j) && isset($j['data']) && is_array($j['data']) ? $j['data'] : array() as $x)
    {
        $id = is_array($x) && isset($x['region'], $x['url']) && is_string($x['region']) && is_string($x['url']) ?
            $x['region'] : '';
        if (mel_cgi_speed_tb_id($id) && !isset($l[$id]) &&
            preg_match('~^https://[a-z0-9-]+\.' . $id . '\.tb-cdn\.[a-z]{2,8}/dld/100MB\.bin\z~', $x['url']))
            $l[$id] = $x['url'];
    }
    // Over MEL_SPEED_TB_MAX: all of the default set, then the others in the order of the reply; that order kept.
    $n = MEL_SPEED_TB_MAX - count(array_intersect(array_keys($l), mel_cgi_speed_tb_defaults()));
    foreach (array_keys($l) as $id)
        if (!in_array($id, mel_cgi_speed_tb_defaults(), true) && $n-- <= 0)
            unset($l[$id]);
    return $l ? $l : null;
}

// The probe of 50 MB of Yandex Internetometer (get-probes, no token): the first one of the whitelist and its
// fallback (when of the whitelist too) -> array of URLs; null: no config ($r as mel_cgi_speed_tb_list).
function mel_cgi_speed_ya_probe(&$r)
{
    $r = mel_cgi_srv_req(mel_cgi_api_base('ya') . '/internet/api/v0/get-probes?nocache=' . sprintf('%.0f', microtime(true) * 1000) .
        '&from=internet', null, '', array('Expect:', 'Accept: application/json'), 65536);
    $j = !$r['errno'] && $r['code'] === 200 ? json_decode($r['body'], true) : null;
    $pattern = '~^https://[a-z0-9-]+(\.svc)?\.cdn\.yandex\.net(/[A-Za-z0-9_-][A-Za-z0-9_.-]*)*/probes/50mb(\?[A-Za-z0-9_.=&%-]*)?\z~';
    foreach (is_array($j) && isset($j['download']['probes']) && is_array($j['download']['probes']) ?
        $j['download']['probes'] : array() as $p)
    {
        if (!is_array($p) || !isset($p['url']) || !is_string($p['url']) || !preg_match($pattern, $p['url']))
            continue;
        $urls = array($p['url']);
        if (isset($p['fallbackUrl']) && is_string($p['fallbackUrl']) && preg_match($pattern, $p['fallbackUrl']))
            $urls[] = $p['fallbackUrl'];
        return $urls;
    }
    return null;
}

// a=cdn_speed (s: ya, rd, tb; n: the server of rd and tb) -> JSON {ok, st, mbps}; s or n not of the whitelist:
// {ok: false, bad: "id"}, no request of a file.
function mel_cgi_cdn_speed_post()
{
    $svc = mel_cgi_param($_POST, 's');
    $n = mel_cgi_param($_POST, 'n');
    $rd = mel_cgi_speed_rd();
    $urls = null;
    if ($svc === 'ya' || ($svc === 'tb' && mel_cgi_speed_tb_id($n)))
    {
        $l = $svc === 'ya' ? mel_cgi_speed_ya_probe($r) : mel_cgi_speed_tb_list($r);
        if ($l === null)
        {
            $st = mel_cgi_speed_req_st($r);
            mel_cgi_log("speed: $svc: no list, " . mel_cgi_speed_why($r) . ", $st");
            mel_cgi_json(200, array('ok' => true, 'st' => $st, 'mbps' => 0));
        }
        $urls = $svc === 'ya' ? $l : (isset($l[$n]) ? array($l[$n]) : null);
    }
    elseif ($svc === 'rd' && isset($rd[$n]))
        // As the page of Real-Debrid: past a cache.
        $urls = array($rd[$n][0] . '/0.' . mt_rand(100000000, 999999999) . mt_rand(100000000, 999999999));
    if ($urls === null)
    {
        mel_cgi_log('speed: bad id');
        mel_cgi_json(200, array('ok' => false, 'bad' => 'id'));
    }
    list($st, $mbps) = mel_cgi_speed_measure($urls, $svc === 'ya' ? 'ya' : "$svc $n");
    mel_cgi_json(200, array('ok' => true, 'st' => $st, 'mbps' => $mbps));
}

// The posted key of a service ('tb', 'rd'; '' none or not of its format) and its headers.
function mel_cgi_speed_key($what)
{
    return mel_key_ok($what, trim(mel_cgi_param($_POST, 'key'), MEL_TRIM));
}

function mel_cgi_speed_auth($key)
{
    return array('Expect:', 'Accept: application/json', "Authorization: Bearer $key");
}

// The request of an account by its key $key ('' none: no request) to $url: the reply $r and its JSON $j of 200 (null
// otherwise) go to $parse($r, $j) -> array(ok, cur). -> array(key: none/ok/err, log: 'ok' or 'err <why>', cur).
function mel_cgi_speed_account($key, $url, $parse)
{
    $kst = 'none';
    $klog = 'none';
    $cur = '';
    if ($key !== '')
    {
        $r = mel_cgi_srv_req($url, null, '', mel_cgi_speed_auth($key), 65536);
        $j = !$r['errno'] && $r['code'] === 200 ? json_decode($r['body'], true) : null;
        list($ok, $cur) = $parse($r, $j);
        $kst = $ok ? 'ok' : 'err';
        $klog = $ok ? 'ok' : 'err ' . mel_cgi_speed_why($r);
        if (!$ok)
            $cur = '';
    }
    return array($kst, $klog, $cur);
}

// a=tb_servers (key: the field of the page, may be empty) -> JSON {ok, srv: [{id, def}], cur, key: none, ok, err};
// no list: {ok: false, st}. cur: cdn_selection of the account when the list has it, else ''.
function mel_cgi_tb_servers_post()
{
    $l = mel_cgi_speed_tb_list($r);
    if ($l === null)
    {
        $st = mel_cgi_speed_req_st($r);
        mel_cgi_log('speed: tb servers: none, ' . mel_cgi_speed_why($r) . ", $st");
        mel_cgi_json(200, array('ok' => false, 'st' => $st));
    }
    $srv = array();
    foreach (array_keys($l) as $id)
        $srv[] = array('id' => $id, 'def' => in_array($id, mel_cgi_speed_tb_defaults(), true));
    $key = mel_cgi_speed_key('tb');
    list($kst, $klog, $cur) = mel_cgi_speed_account($key, mel_cgi_api_base('tb') . '/user/me?settings=true',
        function ($r, $j) use ($l)
        {
            $ok = is_array($j) && isset($j['success'], $j['data']['settings']) && $j['success'] === true &&
                is_array($j['data']['settings']);
            $sel = $ok && isset($j['data']['settings']['cdn_selection']) ? $j['data']['settings']['cdn_selection'] : '';
            return array($ok, is_string($sel) && isset($l[$sel]) ? $sel : '');
        });
    mel_cgi_log('speed: tb servers: ' . count($srv) . ", key: $klog, cur: " . ($cur !== '' ? $cur : '-'));
    mel_cgi_json(200, array('ok' => true, 'srv' => $srv, 'cur' => $cur, 'key' => $kst));
}

// a=rd_cur (key: the field of the page, may be empty) -> JSON {ok: true, cur, key: none, ok, err}: cur - by the host of
// the last link of the account (GET /downloads?limit=1; it may be older than a change of the mode), '' none (no key, an
// error, no link, a host of no line). No key of its format: no request.
function mel_cgi_rd_cur_post()
{
    $key = mel_cgi_speed_key('rd');
    list($kst, $klog, $cur) = mel_cgi_speed_account($key, mel_cgi_api_base('rd') . '/downloads?limit=1',
        function ($r, $j)
        {
            // No link yet: 204 (no body) or [].
            $ok = !$r['errno'] && ($r['code'] === 204 || (is_array($j) && ($j === array() || isset($j[0]))));
            $cur = $ok && isset($j[0]['download']) && is_string($j[0]['download']) ?
                mel_cgi_speed_rd_host_id((string) parse_url($j[0]['download'], PHP_URL_HOST)) : '';
            return array($ok, $cur);
        });
    mel_cgi_log("speed: rd cur: key $klog, cur: " . ($cur !== '' ? $cur : '-'));
    mel_cgi_json(200, array('ok' => true, 'cur' => $cur, 'key' => $kst));
}

// a=tb_cdn_set (key, n: a region of the fresh list) -> PUT cdn_selection of the account; JSON {ok, err}: err '' (set),
// the HTTP code, the error code of TorBox ("bad_answer": 200 without one) or "curl N"; err "list": the list of 200 not
// JSON or with no server. n not of the list, no key: {ok: false, bad: "id" | "key"}, no PUT.
function mel_cgi_tb_cdn_set_post()
{
    $key = mel_cgi_speed_key('tb');
    $n = mel_cgi_param($_POST, 'n');
    if ($key === '' || !mel_cgi_speed_tb_id($n))
    {
        mel_cgi_log('speed: tb set: bad ' . ($key === '' ? 'key' : 'id'));
        mel_cgi_json(200, array('ok' => false, 'bad' => $key === '' ? 'key' : 'id'));
    }
    $l = mel_cgi_speed_tb_list($r);
    if ($l === null)
    {
        mel_cgi_log("speed: tb set $n: no list, " . mel_cgi_speed_why($r));
        mel_cgi_json(200, array('ok' => false, 'err' => !$r['errno'] && $r['code'] === 200 ? 'list' :
            mel_cgi_speed_why($r, false)));
    }
    if (!isset($l[$n]))
    {
        mel_cgi_log("speed: tb set $n: bad id");
        mel_cgi_json(200, array('ok' => false, 'bad' => 'id'));
    }
    // TorBox takes any value (it is not checked there): only one of the list goes.
    $r = mel_cgi_curl(mel_cgi_api_base('tb') . '/user/settings/editsettings', array('method' => 'PUT',
        'body' => json_encode(array('cdn_selection' => $n)),
        'headers' => array_merge(mel_cgi_speed_auth($key), array('Content-Type: application/json')),
        'max' => 65536));
    $j = !$r['errno'] && $r['code'] === 200 ? json_decode($r['body'], true) : null;
    if ($r['errno'] || $r['code'] !== 200)
        $err = mel_cgi_speed_why($r, false);
    elseif (is_array($j) && isset($j['success']) && $j['success'] === true)
        $err = '';
    else
        $err = is_array($j) && isset($j['error']) && is_string($j['error']) && preg_match('/^[A-Z0-9_]{1,40}\z/', $j['error']) ?
            $j['error'] : 'bad_answer';
    mel_cgi_log("speed: tb set $n: " . mel_cgi_speed_why($r) .
        ($err !== '' && !$r['errno'] && $r['code'] === 200 ? ", $err" : ''));
    mel_cgi_json(200, array('ok' => $err === '', 'err' => $err));
}

// The texts speed* of the script (#init.i18n of mel_cgi_js).
function mel_cgi_speed_texts()
{
    return array(
        // "Скорость интернета" (web/src/speed.ts): the button while a test goes (%d of %d: the requests of a service), the
        // time left, "Проверить снова"; the speed (a no-break space before the unit) and what it is enough for (the
        // scale: from 100, 25, 10 Mbps, less); the answers of Yandex Internetometer; the line of a test on #speed when
        // the Dune did not answer.
        'speedChecking' => mel_cgi_l('Проверка', 'Checking'),
        'speedCheckingOf' => mel_cgi_l('Проверка: %d из %d', 'Checking: %d of %d'),
        'speedLeft' => mel_cgi_l('Осталось около %d с', 'About %d s left'),
        'speedAgain' => mel_cgi_l('Проверить снова', 'Check again'),
        'speedMbps' => mel_cgi_l("%d\xc2\xa0Мбит/с", "%d\xc2\xa0Mbps"),
        'speedRemux' => mel_cgi_l('Хватит для 4K Remux', 'Enough for 4K Remux'),
        'speedWebdl' => mel_cgi_l('Хватит для 4K WEB-DL и 1080p Remux', 'Enough for 4K WEB-DL and 1080p Remux'),
        'speedHd' => mel_cgi_l('Хватит для 1080p', 'Enough for 1080p'),
        'speedLow' => mel_cgi_l('Мало для 1080p', 'Not enough for 1080p'),
        'speedNet' => mel_cgi_l('Скорость интернета: %s', 'Internet speed: %s'),
        'speedOffline' => mel_cgi_l('Нет подключения к интернету', 'No internet connection'),
        'speedYaCut' => mel_cgi_l('Серверы Яндекса не загружаются', 'Yandex servers aren\'t loading'),
        'speedNoDune' => mel_cgi_l('Нет связи с Дюной', 'No connection to the Dune'),
        // The tests of TorBox and Real-Debrid (web/src/speedsrv.ts): the line of Yandex in them, a server not loading or
        // not responding; TorBox - the fastest server, the one of the account, "Выбрать этот сервер" (while it goes, done,
        // its error: an HTTP code, a code of TorBox, curl N; ...Fail - none of them), no key; the others, "Проверить все серверы" (the phrase:
        // %d - of the servers left, ...One - the form of 1, 21...); no server loading, no list; Real-Debrid - its speed,
        // some servers not loading (%d of %d).
        'speedNetOf' => mel_cgi_l("Скорость интернета: %s (Яндекс\xc2\xa0Интернетометр)", "Internet speed: %s (Yandex\xc2\xa0Internetometer)"),
        'speedCut' => mel_cgi_l('Не загружается', 'Not loading'),
        'speedOff' => mel_cgi_l('Сервер не отвечает', 'Server not responding'),
        'speedFastest' => mel_cgi_l('Самый быстрый сервер', 'Fastest server'),
        'speedCurrent' => mel_cgi_l('Текущий: %s', 'Current: %s'),
        'speedCurMark' => mel_cgi_l('· текущий', '· current'),
        'speedChoose' => mel_cgi_l('Выбрать этот сервер', 'Choose this server'),
        'speedSaving' => mel_cgi_l('Сохранение', 'Saving'),
        'speedChanged' => mel_cgi_l('Сервер изменён', 'Server changed'),
        'speedSetErr' => mel_cgi_l('Не удалось выбрать сервер (ошибка %s)', 'Couldn\'t choose the server (error %s)'),
        'speedSetFail' => mel_cgi_l('Не удалось выбрать сервер', 'Couldn\'t choose the server'),
        'speedNoKey' => mel_cgi_l('Чтобы выбрать сервер, введите ключ TorBox.', 'To choose a server, enter your TorBox key.'),
        'speedEnterKey' => mel_cgi_l('Ввести ключ ›', 'Enter your key ›'),
        'speedOthers' => mel_cgi_l('Остальные серверы (%d)', 'Other servers (%d)'),
        'speedAll' => mel_cgi_l('Проверить все серверы', 'Check all servers'),
        'speedAllTime' => mel_cgi_l('· около минуты', '· about a minute'),
        'speedTbAll' => mel_cgi_l('Скорость загрузки с остальных %d серверов TorBox. Займёт около минуты.',
            'Download speed from the other %d TorBox servers. Takes about a minute.'),
        'speedTbAllOne' => mel_cgi_l('Скорость загрузки с остальных %d сервера TorBox. Займёт около минуты.',
            'Download speed from the other %d TorBox server. Takes about a minute.'),
        'speedTbCut' => mel_cgi_l('Серверы TorBox не загружаются', 'TorBox servers aren\'t loading'),
        'speedRdCut' => mel_cgi_l('Серверы Real-Debrid не загружаются', 'Real-Debrid servers aren\'t loading'),
        'speedTbNoList' => mel_cgi_l('TorBox не отвечает', 'TorBox isn\'t responding'),
        'speedRange' => mel_cgi_l('Скорость: %s', 'Speed: %s'),
        'speedRdPartOne' => mel_cgi_l('%d сервер из %d не загружается', '%d of %d servers isn\'t loading'),
        'speedRdPart' => mel_cgi_l('%d сервера из %d не загружаются', '%d of %d servers aren\'t loading'));
}

// The link under the key of Debrid $k (rd, tb) on #src to its speed test (#<k>speed): hidden, the script shows it.
function mel_cgi_speed_link($k, $text)
{
    return '<p class="hint" id="' . $k . 'sk" hidden><a href="#' . $k . 'speed">' . $text . '</a></p>';
}

// A speed test $k (ya, tb, rd; lib/speed.php measures, web/src/speed.ts runs it): the phrase before it (#<k>sp), the
// box of its answer (#<k>so, class out: the margin of its .state plate), its button (#<k>sb; hidden, the script shows
// it: no test without the script), the time left while it goes (#<k>sl).
function mel_cgi_speed_test($k, $sub, $button)
{
    return '<p class="sub" id="' . $k . 'sp">' . $sub . '</p><div id="' . $k . 'so" class="out" aria-live="polite"></div>' .
        '<button type="button" id="' . $k . 'sb" class="btn" hidden>' . $button . '</button><p class="hint c" id="' . $k .
        'sl" hidden></p>';
}

// "Скорость интернета" (#speed, in "Ещё" of the main screen) and its three tests, each back to it: the lines of the
// tests (#r<screen>, its dot #d<screen>, its value #v<screen>: before a test, how long it takes; the script writes the
// result there, only till the page reloads).
function mel_cgi_speed_screens()
{
    $check = mel_cgi_l('Проверить', 'Check');
    $rows = array('yaspeed' => array(mel_cgi_l('Яндекс Интернетометр', 'Yandex Internetometer'),
        mel_cgi_l('Около 10 секунд', 'About 10 seconds')),
        'tbspeed' => array('TorBox', mel_cgi_l('Выбор сервера · около минуты', 'Server choice · about a minute')),
        'rdspeed' => array('Real-Debrid', mel_cgi_l('3 сервера · около 30 секунд', '3 servers · about 30 seconds')));
    $list = '';
    foreach ($rows as $id => $x)
        $list .= mel_cgi_row($id, 'none', $x[0], $x[1]);
    return mel_cgi_screen('speed', '<p class="sub">' . mel_cgi_l('Проверка идёт на Дюне.', 'The test runs on the Dune.') . '</p>' .
            '<div class="list">' . $list . '</div>') .
        mel_cgi_screen('yaspeed', mel_cgi_speed_test('ya', mel_cgi_l('Скорость загрузки с серверов Яндекса. Займёт около 10 секунд.',
            'Download speed from Yandex servers. Takes about 10 seconds.'), $check), 'speed') .
        mel_cgi_screen('tbspeed', mel_cgi_speed_test('tb', mel_cgi_l('Скорость загрузки с серверов TorBox в Европе, Bunny и ' .
            'Cloudflare. Займёт около минуты.', 'Download speed from TorBox servers in Europe, Bunny and Cloudflare. Takes about ' .
            'a minute.'), mel_cgi_l('Проверить серверы', 'Check servers')), 'speed') .
        mel_cgi_screen('rdspeed', mel_cgi_speed_test('rd', mel_cgi_l('Скорость загрузки с серверов Real-Debrid. Займёт около 30 секунд.',
            'Download speed from Real-Debrid servers. Takes about 30 seconds.'), $check), 'speed');
}
