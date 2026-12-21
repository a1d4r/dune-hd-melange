<?php
// The settings of an operation (Mel::$settings): settings.json read at its start, the settings of a pair of profiles put
// in use, the pair of a list screen, of a title and of "Смотреть из…", the sort of new lists. The pair itself:
// mel_op_pair of source_profiles.php. Required by main.php after settings_files.php. PHP 5.3.6, firmware API only.

// data_dir/settings.json, read at the start of every operation, before its
// first log line (the values are masked there). Not cached: the page writes
// it while php_server runs. Mel::$settings - of the pair of the main profile
// (mel_profile_pair); a list screen, a lazy episode take their own (mel_op_use).
/**
 * @return void
 */
function mel_settings_load()
{
    Mel::$file = mel_settings_read_logged();
    mel_op_apply(mel_op_settings(Mel::$file));
}

// Settings $o of an operation (mel_op_settings) in use: Mel::$settings and the auth of its Lampac (MelLp::$auth -
// lampac.php has no settings, its requests take it: mel_lp_send). The writers of both: the load (mel_settings_load)
// and another pair (mel_op_use).
/**
 * @param MelOpSettings $o
 * @return void
 */
function mel_op_apply($o)
{
    Mel::$settings = $o;
    MelLp::$auth = $o['lp_auth'];
}

// The settings of an operation (Mel::$settings, put in use by mel_op_apply) of settings $s (mel_settings_read) as if the
// source were the profiles of the pair of ids $rel (of releases), $lp (of Lampac), resolved by mel_op_pair ('' - of the
// pair of the main one; spec v2 §1.9). The source, its config and keys, "Без торрентов" of $rel (mel_profile_view: the
// configs only its own - a cell of another profile never goes in); the Lampac of $lp and its auth (lp_auth); the
// passwords, keys, tokens and hosts hidden in the log - of all profiles; the sort and the main Debrid read from their
// files.
/**
 * @param MelSettings $s
 * @param string $rel
 * @param string $lp
 * @return MelOpSettings
 */
function mel_op_settings($s, $rel = '', $lp = '')
{
    list($rel, $lp) = mel_op_pair($s, $rel, $lp);
    $v = $s;
    if ($rel >= 0)
        $v = mel_profile_view($v, $s['profiles'][$rel]);
    // No profile of releases: no config (the top is reset by mel_settings_src_reset, so "Нет конфига AIOStreams"; err_*_own only for an old file before its first save).
    else
        list($v['manifest_url'], $v['aio_confs'], $v['rd_key'], $v['tb_key']) = array('', array(), '', '');
    if ($lp >= 0)
        $v = mel_profile_view($v, $s['profiles'][$lp]);
    else
        $v = array_merge($v, mel_lp_keys());
    list($sort, $rev) = mel_sort_read();
    $conf = $v['source'] === 'own' ? null : mel_settings_conf($v);
    $lpb = mel_lp_base($v);
    $state = mel_sources_state($s);
    $m = mel_profile_main($s);
    return array(
        // The stream URL is <base>/stream/...: the base keeps its trailing slash.
        'base' => mel_manifest_base(mel_settings_manifest($v)),
        'jrs' => mel_jacred_list($v),
        'jrm' => mel_jacred_own_confs($s),
        'servers' => $s['servers'],
        'pw' => mel_settings_secrets($s),
        'ts' => mel_ts_base($s['ts_url']),
        'ts_auth' => mel_ts_auth($s['ts_user'], $s['ts_pass']),
        'ts_save' => $s['ts_save'],
        'markers' => $s['markers'],
        'markers_exact' => $s['markers_exact'],
        'no_color_keys' => $s['no_color_keys'],
        'no_torrents' => mel_no_torrents($v),
        'aio' => $v['aio_own_url'],
        'own' => $v['source'] === 'own',
        'hosts' => mel_settings_hosts($s),
        'sort' => $sort,
        'sort_rev' => $rev,
        'cat_rows' => $s['cat_rows'],
        'cat_logo' => $s['cat_logo'],
        'cat_rating' => $s['cat_rating'],
        'cat_age' => $s['cat_age'],
        'cat_imdb_movie' => $s['cat_imdb_movie'],
        'cat_imdb_series' => $s['cat_imdb_series'],
        'topmenu' => $s['topmenu'],
        'cat_strip' => $s['cat_strip'],
        'debrid_main' => mel_debrid_main_read(mel_data_dir()),
        'profiles' => $state['list'],
        'prof' => $rel >= 0 ? $s['profiles'][$rel]['id'] : '',
        'lp_prof' => $lp >= 0 ? $s['profiles'][$lp]['id'] : '',
        'main' => $m >= 0 ? $s['profiles'][$m]['id'] : '',
        'ready' => $state['ready'],
        'made' => $conf ? array('base' => mel_settings_base($v), 'mode' => $v['aio_mode'], 'conf' => $conf) : null,
        'lp' => $lpb,
        'lp_src' => $v['lampac_sources'],
        // lampac.php has no settings: its requests to the Lampac of them take these (mel_op_apply, mel_lp_send).
        'lp_auth' => mel_lp_auth($v['lampac_token'], $v['lampac_as_lampa'],
            $v['lampac_as_lampa'] && $lpb !== '' ? mel_lp_uid() : ''));
}

// The settings of the operation (mel_op_apply) of the pair of profiles of ids $rel (of releases) and $lp (of Lampac) of
// Mel::$file (a list screen, a lazy episode, a record of the history), resolved by mel_op_pair. -> the pair as taken
// (ids, '' none).
/**
 * @param string $rel
 * @param string $lp
 * @return array{string, string}
 */
function mel_op_use($rel, $lp)
{
    $s = Mel::$file;
    if (!$s)
        return array(Mel::$settings['prof'], Mel::$settings['lp_prof']);
    list($r, $l) = mel_op_pair($s, $rel, $lp);
    $rid = $r >= 0 ? $s['profiles'][$r]['id'] : '';
    $lid = $l >= 0 ? $s['profiles'][$l]['id'] : '';
    if ($rid !== Mel::$settings['prof'] || $lid !== Mel::$settings['lp_prof'])
        mel_op_apply(mel_op_settings($s, $rid, $lid));
    return array(Mel::$settings['prof'], Mel::$settings['lp_prof']);
}

// The pair of profiles of the list screen of input $in (spec v2 §1.9): its media_url "streams:<rid>" or its rid that of
// Mel::$state - the profiles the list was made of (prof, lp_prof of the state), else the pair of the main one as loaded.
// The list on screen only: a handler of a list kept elsewhere (Mel::$tswait, Mel::$alt, MelLpv::$run) takes the pair
// of that list itself (mel_op_use).
/**
 * @param stdClass $in
 * @return void
 */
function mel_op_of_screen($in)
{
    $st = Mel::$state;
    if (!$st)
        return;
    $url = isset($in->media_url) && is_string($in->media_url) ? $in->media_url : '';
    if ($url === 'streams:' . $st['rid'] || (isset($in->rid) && $in->rid === $st['rid']))
        mel_op_use($st['prof'], $st['lp_prof']);
}

// The settings of the operation (mel_op_use) of the pair of the profile a title opens by (mel_profile_of_record of
// Mel::$file: the record of the history of kind $kind - 'lp', 'rel', '' none - and its profile $id), logged. -> it
// opens online first: that profile is Lampac, or no profile of releases is ready (spec v2 §2.1).
/**
 * @param string $id
 * @param string $kind
 * @return bool
 */
function mel_op_title($id, $kind)
{
    $s = Mel::$file;
    if (!$s)
        return Mel::$settings['prof'] === '' && Mel::$settings['lp_prof'] !== '';
    $t = mel_profile_of_record($s, $id, $kind);
    list($r, $l) = mel_profile_pair($s, $t);
    mel_op_use($r >= 0 ? $s['profiles'][$r]['id'] : '', $l >= 0 ? $s['profiles'][$l]['id'] : '');
    $on = $l >= 0 && ($r < 0 || ($t >= 0 && !mel_profile_rel($s['profiles'][$t])));
    $of = $kind === '' ? 'no record' : ($kind === 'lp' ? 'an online record' : 'a record of a release') . ($id === '' ?
        ' of no profile' : (mel_profile_index($s, $id) === $t ? ' of its profile' : ' of a profile gone or not ready'));
    mel_log("source: $of -> profile " . mel_profile_tag($t, $t >= 0 ? $s['profiles'][$t] : null) . ', pair ' .
        mel_profile_tag($r, $r >= 0 ? $s['profiles'][$r] : null) . ' + ' . mel_profile_tag($l, $l >= 0 ? $s['profiles'][$l] : null) .
        ($on ? ', online' : ''));
    return $on;
}

// The settings of the operation (mel_op_use) of profile $id chosen by "Смотреть из…" (mel_play_action; its caller
// checked it there and ready: mel_src_watch_pick, mel_dl_src (deep_link.php)): it and the other one of the pair of
// the main one, logged; nothing written. -> it is Lampac (the title opens online).
/**
 * @param string $id
 * @return bool
 */
function mel_op_src($id)
{
    $s = Mel::$file;
    $k = $s ? mel_profile_index($s, $id) : -1;
    $on = $k >= 0 && !mel_profile_rel($s['profiles'][$k]);
    $tags = array();
    foreach (array_merge(array($id), mel_op_use($on ? '' : $id, $on ? $id : '')) as $x)
    {
        $i = $s ? mel_profile_index($s, $x) : -1;
        $tags[] = mel_profile_tag($i, $i >= 0 ? $s['profiles'][$i] : null);
    }
    mel_log("source: chosen {$tags[0]}, pair {$tags[1]} + {$tags[2]}" . ($on ? ', online' : ''));
    return $on;
}

// The sort of new lists: key $k (mel_sort_keys), reversed $rev - kept (mel_sort_write) and in the settings of the
// operation, saved or not; false - not saved (the caller logs it).
/**
 * @param string $k
 * @param bool $rev
 * @return bool
 */
function mel_sort_set($k, $rev)
{
    Mel::$settings['sort'] = $k;
    Mel::$settings['sort_rev'] = $rev;
    return mel_sort_write($k, $rev);
}
