<?php
// The streams of a card: the migrations of the config before them (mel_mig_run), the request (mel_list_fetch,
// mel_fetch) and the rows taken from the reply (mel_streams_take). Required by main.php after http_client.php.
// PHP 5.3.6, firmware API only.

// Seconds of a stream request, at most.
define('MEL_FETCH_TOTAL', 30);

// Rows of a list at most: our own cap, not only the AIOStreams config. Under 1000: the row of an action of a line
// (gc_info, the menu of TorrServer) is of 3 digits at most.
define('MEL_MAX_ROWS', 500);
// A bigger AIOStreams reply (decoded) is cut off while it loads: the tree of
// json_decode takes ~9.5 MB a MB of it, a 6 MB reply peaks at ~78 MB of the
// 128 MB limit (64-bit PHP, play_action -> get_folder_view).
define('MEL_MAX_BYTES', 6291456);

// The migrations of a config before its streams (mel_mig_run): s to connect and in all, a request.
define('MEL_MIG_CONNECT', 3);
define('MEL_MIG_TOTAL', 6);
// A failed try (no connection, 429, 5xx...): the next not before this many s, at most this many a boot.
define('MEL_MIG_WAIT', 1800);
define('MEL_MIG_TRIES', 3);
// In tmp_dir (gone by a reboot or a reinstall): the failed tries, key (mel_conf_mig_key) =>
// array(tries, time of the last, 'stop': not until a reboot).
define('MEL_MIG_TRY_FILE', 'aio_conf_mig_try');

// The request of mel_conf_migrate: mel_user_req with the short timeouts of a card.
/**
 * @param string $base
 * @param string $method
 * @param string|null $json
 * @param array{string, string}|null $auth
 * @return array{int, int, mixed}
 */
function mel_mig_req($base, $method, $json, $auth)
{
    return mel_user_req($base, $method, $json, $auth, MEL_MIG_CONNECT, MEL_MIG_TOTAL);
}

// The config $uuid marked at MEL_CONF_SCHEMA in data_dir/aio_conf_mig (the settings $s:
// mel_conf_mig_json) -> written.
/**
 * @param string $uuid
 * @param MelSettings $s
 * @return bool
 */
function mel_mig_mark($uuid, $s)
{
    $dir = mel_data_dir();
    return $dir !== '' && mel_write_file("$dir/" . MEL_CONF_MIG_FILE,
        mel_conf_mig_json(mel_conf_mig_read($dir), $uuid, MEL_CONF_SCHEMA, $s));
}

// The migrations of the config of Melange in use (Mel::$settings['made'], 0.60.0) not
// yet at MEL_CONF_SCHEMA, before its streams are asked: mel_conf_migrate, then the mark;
// a failure is a line of the log only (the streams are asked as always), the next try
// by MEL_MIG_WAIT, MEL_MIG_TRIES. No data_dir or tmp_dir: nothing.
/**
 * @return void
 */
function mel_mig_run()
{
    $m = Mel::$settings['made'];
    $dir = mel_data_dir();
    $tmp = mel_tmp_dir();
    if (!$m || $dir === '' || $tmp === '')
        return;
    $from = mel_conf_mig_of(mel_conf_mig_read($dir), $m['conf']['uuid']);
    if ($from >= MEL_CONF_SCHEMA)
        return;
    $k = mel_conf_mig_key($m['conf']['uuid']);
    $f = "$tmp/" . MEL_MIG_TRY_FILE;
    $tries = is_file($f) ? json_decode((string) file_get_contents($f, false, null, 0, 65536), true) : null;
    $tries = is_array($tries) ? $tries : array();
    $x = isset($tries[$k]) && is_array($tries[$k]) ? $tries[$k] + array(0, 0, false) : array(0, 0, false);
    // abs: the clock may be set after the try (the date of the firmware at a boot).
    if ($x[2] === true || $x[0] >= MEL_MIG_TRIES || ($x[0] > 0 && abs(time() - $x[1]) < MEL_MIG_WAIT))
        return;
    $t = microtime(true);
    list($class, $line) = mel_conf_migrate($m['base'], $m['mode'], $m['conf'], $from, 'mel_mig_req', 'mel_mask');
    if ($class === 'done')
    {
        // The settings as they are now: the marks of configs gone from them are dropped.
        $s = mel_settings_read($dir, $why);
        if ($why !== '' || !mel_mig_mark($m['conf']['uuid'], $s))
        {
            $class = 'retry';
            $line .= ', the mark not written';
        }
    }
    if ($class !== 'done')
    {
        $tries[$k] = array($x[0] + 1, time(), $class === 'stop');
        if (!is_dir($tmp))
            mkdir($tmp, 0755, true);
        mel_write_file($f, json_encode($tries));
        $line .= $class === 'stop' || $x[0] + 1 >= MEL_MIG_TRIES ? ', no more tries until a reboot' :
            ', next try in ' . (MEL_MIG_WAIT / 60) . ' min';
    }
    // The base whole: an own server is the address of AIOStreams there and masked as one (mel_mask).
    mel_log(sprintf('aio mig: %s %s: %d -> %d, %s, %.2f s', $m['base'], $m['mode'], $from,
        MEL_CONF_SCHEMA, $line, microtime(true) - $t));
}

// The list of releases of S$s E$e (-1 -1: the movie) of card $mv: the checks before the request and the request
// itself (mel_fetch) for every way in (play_action, mel_relist, mel_next_fetch). The checks are here so every way
// in keeps them; the windows of an error are the caller's. No IMDb and no TMDB (Lampac only, mel_rel_id):
// err_no_imdb_rel, no request. No address: err_set_address_own / err_set_address - from the list screen the
// player may be near, no detour to the settings. The lists remembered of the oldest go while the tree of a reply
// would not fit memory_limit (mel_lists_trim, lists.php).
/**
 * @param MelMovie $mv
 * @param int $s
 * @param int $e
 * @return MelFetch
 */
function mel_list_fetch($mv, $s, $e)
{
    if (mel_rel_id($mv) === '')
        return array('error' => 'err_no_imdb_rel', 'detail' => '');
    if (Mel::$settings['base'] === '')
        return array('error' => Mel::$settings['own'] ? 'err_set_address_own' : 'err_set_address', 'detail' => '');
    list($id, $cin) = mel_stream_ask($mv, $s, $e);
    mel_lists_trim(true);
    return mel_fetch(Mel::$settings['base'], $id, $mv['series'], $cin, mel_mv_titles($mv));
}

// HTTP, decoding and the journal of the reply: the rows are made by mel_streams_take.
/**
 * @param string $base
 * @param string $id
 * @param bool $series
 * @param array{int, int, int}|null $cin
 * @param list<string> $titles
 * @return MelFetch
 */
function mel_fetch($base, $id, $series, $cin = null, $titles = array())
{
    mel_mig_run();
    $url = $base . 'stream/' . ($series ? 'series' : 'movie') . "/$id.json";
    $t = microtime(true);
    $err = '';
    list($code, $body) = mel_http_get($url, $err, 10, MEL_FETCH_TOTAL, MEL_MAX_BYTES);
    mel_log(sprintf('request %s: %s, %d bytes, %.2f s', $url,
        $err === MEL_HTTP_TOO_BIG ? 'reply over ' . MEL_MAX_BYTES . ' bytes' : ($err !== '' ? $err : "HTTP $code"),
        strlen($body), microtime(true) - $t));
    if ($err === MEL_HTTP_TOO_BIG)
        return array('error' => 'err_too_big', 'detail' => '');
    if ($err !== '')
        return array('error' => 'err_network', 'detail' => $err);
    if ($code !== 200)
        return array('error' => 'err_http', 'detail' => "HTTP $code");
    $j = mel_decode_streams($body);
    unset($body);
    if (!is_array($j) || !isset($j['streams']) || !is_array($j['streams']))
        return array('error' => 'err_bad_reply', 'detail' => '');
    // The streams of a reply are a list: a JSON object ({"streams":{"a":…,"b":…}}) decodes to an array with string
    // keys, its values are reindexed (a list is not copied; the first and the last keys are enough to tell).
    $streams = $j['streams'];
    $n = count($streams);
    if ($n && (!array_key_exists(0, $streams) || !array_key_exists($n - 1, $streams)))
        $streams = array_values($streams);
    $t = mel_streams_take($streams, $series, $cin, $titles, Mel::$settings['no_torrents'],
        Mel::$settings['debrid_main']);
    $rows = $t['rows'];
    $lg = $t['log'];
    $tn = $lg['tn'];
    $nn = $lg['nn'];
    $hidden = $lg['hidden'];
    $wrong = $lg['wrong'];
    mel_log(sprintf('streams: %d, listed: %d%s%s%s%s, memory peak %.1f MB', $lg['streams'], count($rows),
        $tn ? ", unconfirmed: $tn" : '', $nn ? ", not the film: $nn" : '', $hidden ? ", P2P hidden: $hidden" : '',
        $wrong ? ", wrong files of packs: $wrong" : '', memory_get_peak_usage() / 1048576));
    $merged = $lg['by_hash'] + $lg['by_renum'] + $lg['by_whole'] + $lg['by_name'];
    if ($merged > 0)
        mel_log(sprintf('merged copies of a file on another service: %d (by infoHash %d, renumbered %d, named after the release %d, ' .
            'by name and size %d)', $merged, $lg['by_hash'], $lg['by_renum'], $lg['by_whole'], $lg['by_name']));
    if ($lg['absorbed'] > 0)
        mel_log(sprintf('one copy of a file given by two add-ons of a service: %d', $lg['absorbed']));
    if ($lg['files'] > 0)
        mel_log(sprintf('one row of a file of several releases: %d rows into %d', $lg['folded'] + $lg['files'], $lg['files']));
    $errors = mel_error_streams($streams);
    return $rows ? array('rows' => $rows, 'errors' => $errors) :
        array('error' => 'err_no_streams', 'detail' => '', 'errors' => $errors);
}

// The rows of the decoded streams of a reply (mel_decode_streams): the lists of the main list and of the tier
// ("Не подтверждены") in the order, with their voices, and the counters for the journal of mel_fetch. Neither reads
// the settings nor writes the log: $no_torrents hides P2P rows before the merge, $main is the main Debrid of
// mel_twin_fold (a file of several releases plays its cache there; the owner 06.12.2026). $streams is passed by
// value and only read here: no unset or assignment of its elements and no by-reference pass (the streams of a reply
// are a list, mel_fetch reindexes the values of a JSON object, read by index: PHP 5.3 foreach by value copies the
// hash table of an array shared with the caller). Asked by the numbering of Cinemeta ($cin of mel_stream_ask):
// the rows of a wrong file of a pack (mel_cin_wrong) left out. $titles: those of the card, a word of them never makes
// a row of a movie not the film (mel_row: nm). -> array('rows' => list<MelRow>, 'log' => counters: streams, tn, nn,
// hidden, wrong, by_hash, by_renum, by_whole, by_name, absorbed, folded, files).
/**
 * @param array<mixed> $streams
 * @param bool $series
 * @param array{int, int, int}|null $cin
 * @param list<string> $titles
 * @param bool $no_torrents
 * @param string $main
 * @return array{rows: list<MelRow>, log: array<string, int>}
 */
function mel_streams_take($streams, $series, $cin, $titles, $no_torrents, $main)
{
    // The first MEL_MAX_ROWS playable streams: those of the main list first, the places
    // left to the rows of the tier (mel_tier_why), each in the order of the reply (the
    // server puts the tier last; not relied on). No torrents: P2P rows hidden
    // here, the one way of every list into the state. A file cached on several
    // services: one row (mel_row_merge), before the cut - the places freed go
    // to the next streams; after it (MEL_MAX_ROWS rows of the main list; of a stream of
    // the tier: rows of both) a stream is made a row (mel_row) only to
    // be a copy of one there (mel_merge_find) or another row of its file (mel_twin_find),
    // the rest is not looked at. The rows of a file of other releases take no place (mel_twin_free): they
    // are folded into its first row after the reply (mel_twin_fold). The voices
    // (mel_row_voices) of the rows kept only. A row not of the film (nm) without the tier takes a place of the main
    // list here, though the screen shows it in the group "Не подтверждены" (mel_row_part): nm is known only from
    // mel_row, and the cut is decided before it, on the raw stream. It tells only in a list over MEL_MAX_ROWS rows.
    $rows = array();
    $tiered = 0;
    $hidden = 0;
    $wrong = 0;
    $mx = mel_merge_start($series);
    // The streams of a reply are a list (mel_fetch reindexes the values of a JSON object): by index, not foreach by
    // value (PHP 5.3 copies the hash table of an array shared with the caller in foreach; a list read by index keeps
    // the one copy of $streams).
    $n = count($streams);
    for ($i = 0; $i < $n; $i++)
    {
        $st = $streams[$i];
        // A row of the tier needs a place left (by the main rows before it), the main list a place of its own.
        $in_tier = is_array($st) && mel_tier_why(mel_arr($st, 'streamData')) !== null;
        // The rows of the main list so far: those of the tier made rows of it by a copy (mel_row_merge) count.
        $main_n = count($rows) - ($tiered - $mx['untier']) - mel_twin_free($rows, $mx, true);
        $cut = ($in_tier ? count($rows) - mel_twin_free($rows, $mx, false) : $main_n) >= MEL_MAX_ROWS;
        $twin = is_array($st) ? mel_twin_find($mx, $st, $cut) : -1;
        if ($cut)
        {
            $k = is_array($st) ? mel_merge_sized($mx, mel_merge_key($st, $mx['series'])) : null;
            $r = ($k && mel_merge_find($mx, $k)) || $twin >= 0 ? mel_row($st, $series, $titles) : null;
            if ($r && !mel_cin_wrong($r, $cin) && !mel_row_merge($rows, $mx, $r) && $twin >= 0)
            {
                mel_twin_add($mx, count($rows), $st, $twin);
                $rows[] = $r;
                $tiered += mel_row_tier($r) ? 1 : 0;
            }
            continue;
        }
        $r = is_array($st) ? mel_row($st, $series, $titles) : null;
        if ($r && mel_cin_wrong($r, $cin))
        {
            $wrong++;
            continue;
        }
        if ($r && $no_torrents && mel_is_p2p($r))
        {
            $hidden++;
            continue;
        }
        if ($r && mel_row_merge($rows, $mx, $r))
            continue;
        if ($r)
        {
            mel_twin_add($mx, count($rows), $st, $twin);
            $rows[] = $r;
            $tiered += mel_row_tier($r) ? 1 : 0;
        }
    }
    $folded = count($rows);
    $rows = mel_twin_fold($rows, $mx['twin_of'], $main);
    $folded -= count($rows);
    $files = 0;
    foreach ($mx['tw_h'] as $hs)
        $files += count($hs) > 1 ? 1 : 0;
    // The main rows first, then those of the tier, MEL_MAX_ROWS in all (a copy of the main list after
    // its cut may have made a row of the tier one more of it: mel_row_merge).
    $main_rows = array();
    $low = array();
    foreach ($rows as $r)
    {
        if (mel_row_tier($r))
            $low[] = $r;
        else
            $main_rows[] = $r;
    }
    $rows = array_slice(array_merge($main_rows, $low), 0, MEL_MAX_ROWS);
    $tn = $nn = 0;
    foreach ($rows as $i => $r)
    {
        $r['ord'] = $i;
        $rows[$i] = mel_row_voices($r);
        $tn += mel_row_tier($r) ? 1 : 0;
        $nn += !mel_row_tier($r) && $r['nm'] !== '' ? 1 : 0;
    }
    return array('rows' => $rows, 'log' => array(
        'streams' => $n,
        'tn' => $tn,
        'nn' => $nn,
        'hidden' => $hidden,
        'wrong' => $wrong,
        'by_hash' => $mx['by_hash'],
        'by_renum' => $mx['by_renum'],
        'by_whole' => $mx['by_whole'],
        'by_name' => $mx['by_name'],
        'absorbed' => $mx['absorbed'],
        'folded' => $folded,
        'files' => $files,
    ));
}
