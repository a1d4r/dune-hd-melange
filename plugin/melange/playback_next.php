<?php
// The next episode of a playlist of releases (Debrid, TorrServer): mel_next - the streams of a lazy episode, the row of
// the same release in them (mel_release_pick, "Continue" of play_action.php too), its vod_play or a window: the episode
// not in the release, the add-ons failed, an error; the buttons of the window: "Choose a release" (mel_next_pick),
// "Release files" (mel_next_files). Those of the disk and of Lampac: playback_lib.php, online_play.php.
// Needs playback.php (mel_play, mel_play_playing, mel_precheck, mel_op_total, mel_movie_load, mel_st_lang),
// torrserver.php (mel_ts_open, mel_ts_pack_state), view_ts_files.php (mel_tsf_card_of, mel_tsf_card_open),
// streams_fetch.php (mel_list_fetch, MEL_FETCH_TOTAL), lists.php (mel_list_state), play_action.php (mel_open_list),
// parse.php (mel_row_rels, mel_row_release_hash, mel_is_p2p, mel_rel_nf, mel_dialog_lines, MEL_REL_RE), cin.php
// (mel_ep_want), errors.php, dialogs.php (mel_next_dialog, mel_error, mel_input, mel_stop_and), view_card.php
// (mel_oc_after_stop), op_settings.php (mel_op_use), platform.php (mel_catv_lang), fmt.php (mel_se), common.php
// (mel_tr), main.php (mel_log, MEL_DUNE_ID). Reads and writes Mel::$next; reads Mel::$playing, Mel::$settings. Functions
// are global; the require order is in main.php. Types in the PHPDoc: phpstan-types.neon of the repository.

// "Episode SxEy did not load": the error, $labels (mel_errors_labels) and "Stop" only. $text: the text of the error
// instead of that of key $key (mel_pre_named).
/**
 * @param string $lang
 * @param string $ep
 * @param string $key
 * @param string $detail
 * @param list<string> $labels
 * @param string|null $text
 * @return MelAction
 */
function mel_next_failed($lang, $ep, $key, $detail = '', $labels = array(), $text = null)
{
    mel_log("next: -> dialog: $key" . ($detail !== '' ? " ($detail)" : ''));
    return mel_next_dialog($lang, mel_tr($lang, 'next_failed', $ep),
        array_merge(mel_dialog_lines($text !== null ? $text : mel_tr($lang, $key)), mel_dialog_lines($detail), $labels));
}

// Param p of next/next_pick: the id of the profile of releases of the playlist (mel_lazy_series) - Mel::$settings of it
// (mel_op_use; none, not there or not ready: the main one as loaded).
/**
 * @param stdClass $in
 * @return void
 */
function mel_next_prof($in)
{
    if (isset($in->p) && is_string($in->p) && $in->p !== '')
        mel_op_use($in->p, Mel::$settings['lp_prof']);
}

// Params k, s, e, h of next/next_pick -> array(key, s, e, hash: the key of the release, MEL_REL_RE) or null; s 0: a special.
/**
 * @param stdClass $in
 * @return array{string, int, int, string}|null
 */
function mel_next_params($in)
{
    $p = array();
    foreach (array('k' => '/^' . MEL_DUNE_ID . '$/D', 's' => '/^(0|[1-9][0-9]{0,3})$/D', 'e' => '/^[1-9][0-9]{0,4}$/D',
        'h' => '/^(?:' . MEL_REL_RE . ')$/D') as $k => $re)
    {
        if (!isset($in->$k) || !is_string($in->$k) || !preg_match($re, $in->$k))
            return null;
        $p[] = $k === 's' || $k === 'e' ? intval($in->$k) : $in->$k;
    }
    return $p;
}

// Streams of the episode -> array('st' => list state) or array('error' =>
// key, 'detail' => text); 'lang' and 'errors' (mel_fetch, else none) in both.
/**
 * @param string $key
 * @param int $s
 * @param int $e
 * @return array{error: string, detail: string, lang: string, errors: MelErrors}|array{lang: string, st: MelState, errors: MelErrors}
 */
function mel_next_fetch($key, $s, $e)
{
    $saved = mel_movie_load($key);
    if (!$saved)
        return array('error' => 'err_list_expired', 'detail' => '', 'lang' => '', 'errors' => mel_no_errors());
    $mv = $saved['movie'];
    $res = mel_list_fetch($mv, $s, $e);
    if (isset($res['error']))
        return array('error' => $res['error'], 'detail' => $res['detail'], 'lang' => $saved['lang'],
            'errors' => isset($res['errors']) ? $res['errors'] : mel_no_errors());
    return array('lang' => $saved['lang'], 'st' => mel_list_state($mv, $s, $e, $res['rows'], $saved['lang'], $res['errors']),
        'errors' => $res['errors']);
}

// The file of the row has the episode. Seasons may be absent (not parsed). An episode of an anime numbered on, its
// number of the meta $n (mel_cin_n; 923 for S21E32 of One Piece): its season in the name with its episode
// (a file with no season and number 32 is of another episode, mel_cin_wrong), or that number with no season or
// season 1 (a pack "1-990", "S01E923"). An episode of the tail of another title (mel_ep_want: $n < 0, the pair S$s E$e):
// the pair with its season or none ("03x04", "- 04" of a pack of the part), or the number -$n with no season or season 1
// ("- 30" of a pack of the title).
/**
 * @param MelRow $r
 * @param int $s
 * @param int $e
 * @param int $n
 * @return bool
 */
function mel_has_ep($r, $s, $e, $n = 0)
{
    if ($n < 0)
        return mel_has_ep($r, $s, $e) || mel_has_ep($r, 1, -$n);
    if ($n > 0)
        return ($r['pf_seasons'] !== null && in_array($s, $r['pf_seasons'], true) && in_array($e, $r['pf_episodes'], true)) ||
            (in_array($n, $r['pf_episodes'], true) && ($r['pf_seasons'] === null || in_array(1, $r['pf_seasons'], true)));
    return in_array($e, $r['pf_episodes'], true) && ($r['pf_seasons'] === null || in_array($s, $r['pf_seasons'], true));
}

// The rows of release $hash (mel_row_rel; of a row of several releases of its file any of them, mel_row_rels - the
// one on top plays) in $rows (indexes, -1: none): 'deb' the row with a
// URL, a cached one first, with episode $s/$e in its file ($e < 1: any; mel_has_ep,
// by its number $n too);
// 'p2p' the first P2P row (no URL); 'ts' the row for TorrServer: the first P2P
// one, else the first; 'rows' rows of the release, 'cached' of them cached with
// a URL. First: in the order of
// AIOStreams (ord), not of the sorted list, so that a sort never changes the
// row (copies of a release from several add-ons). A row not of the film (nm: a
// sample of the release) only if the release has no row of the film; 'rows' and
// 'cached' count it still. The check of a row not cached
// (mel_deb_precheck) and TorrServer are the caller's, by the mode (mel_play_action
// resume, mel_next).
/**
 * @param list<MelRow> $rows
 * @param string $hash
 * @param int $s
 * @param int $e
 * @param int $n
 * @return array{deb: int, p2p: int, ts: int, rows: int, cached: int}
 */
function mel_release_pick($rows, $hash, $s, $e, $n = 0)
{
    $p = array('deb' => -1, 'p2p' => -1, 'ts' => -1, 'rows' => 0, 'cached' => 0);
    $ord = $pos = array();
    foreach ($rows as $i => $r)
    {
        $ord[] = $r['ord'];
        $pos[] = $i;
    }
    array_multisort($ord, SORT_ASC, $pos, SORT_ASC);
    $film = false;
    foreach ($rows as $r)
        $film = $film || (empty($r['nm']) && in_array($hash, mel_row_rels($r), true));
    foreach ($pos as $i)
    {
        $r = $rows[$i];
        if (!in_array($hash, mel_row_rels($r), true))
            continue;
        $p['rows']++;
        $skip = $film && !empty($r['nm']);
        if ($p['ts'] < 0 && !$skip)
            $p['ts'] = $i;
        if (mel_is_p2p($r))
        {
            if ($p['p2p'] < 0 && !$skip)
                $p['ts'] = $p['p2p'] = $i;
            continue;
        }
        if ($r['cached'] === true)
            $p['cached']++;
        if ($skip)
            continue;
        if (($e < 1 || mel_has_ep($r, $s, $e, $n)) &&
            ($p['deb'] < 0 || ($r['cached'] === true && $rows[$p['deb']]['cached'] !== true)))
            $p['deb'] = $i;
    }
    return $p;
}

// mel_precheck() of the URL of Debrid row $r; a URL not http(s) is unclear.
/**
 * @param MelRow $r
 * @return MelPrecheck
 */
function mel_deb_precheck($r)
{
    return preg_match('~^https?://~i', $r['url']) ? mel_precheck($r['url']) :
        array('class' => 'unclear', 'why' => 'not http(s)');
}

// One more request of mel_next leaves this many seconds at least: the stream
// check (MEL_PRE_MIN), or the echo and add of TorrServer (2 + 5 s).
define('MEL_NEXT_AFTER_FETCH', 7);

// The streams of a lazy episode and the release in them -> array(mel_next_fetch,
// mel_release_pick or null on an error, no such release). Add-ons failed in the
// reply and it has no such release: one more request at once (their outage may be
// over), if the operation has the time for it. Last: whether the reply is an error
// for the add-ons failed - no streams with their errors in it (of either request), or
// the second request failed (the add-ons did in the first one).
/**
 * @param string $key
 * @param int $s
 * @param int $e
 * @param string $hash
 * @param string $mode
 * @return array{0: array{error: string, detail: string, lang: string, errors: MelErrors}|array{lang: string, st: MelState, errors: MelErrors}, 1: array{deb: int, p2p: int, ts: int, rows: int, cached: int}|null, 2: bool, 3: bool}
 */
function mel_next_fetch_retry($key, $s, $e, $hash, $mode)
{
    $ep = sprintf('S%02dE%02d', $s, $e);
    $retry = MEL_FETCH_TOTAL + MEL_NEXT_AFTER_FETCH;
    for ($first = true; ; $first = false)
    {
        $res = mel_next_fetch($key, $s, $e);
        $errors = $res['errors'];
        $pick = null;
        if (!isset($res['error']))
        {
            list($ws, $we, $wn) = mel_ep_want($res['st']['movie'], $s, $e);
            $pick = mel_release_pick($res['st']['rows'], $hash, $ws, $we, $wn);
        }
        $none = $pick ? $pick[$mode === 'ts' ? 'ts' : 'deb'] < 0 : $res['error'] === 'err_no_streams';
        if (!$first || !$none || !$errors['lines'] || !mel_op_total($retry, $retry, "next: $ep: retry"))
        {
            // No streams and no error of an add-on: they answered. The list expired: not theirs.
            $failed = isset($res['error']) && ($res['error'] === 'err_no_streams' ? (bool) $errors['lines'] :
                !$first && $res['error'] !== 'err_list_expired');
            return array($res, $pick, $none, $failed);
        }
        mel_log("next: $ep: the release not found, " . mel_errors_total($errors) . ' reasons, one more request');
        // Not two replies in the memory.
        unset($res, $pick);
    }
}

// A lazy episode, the way its playlist was started (m), never the other way.
// debrid: the same release (infoHash, the key of a row of none: mel_row_rel) with a URL and this episode in its file,
// a cached row first -> vod_play of it (mel_play checks it: a placeholder gets
// its dialog). A row not cached plays only if the check finds a stream (the
// CDN); else the dialog "not in this release".
// ts: an episode of the map of the last start: its row and file, no request
// (mel_ts_pack_state); else as a request finds: a P2P row of the release, else any
// of it, even cached -> through TorrServer, the file of the episode by the reply
// (torrserver.php); no row or file: the same dialog. Not bingeGroup: one value for
// many releases, a silent change of the voice. Run by get_vod_stream_url too
// (mel_lazy_url): its vod_play may go as the URL of the episode alone.
/**
 * @param stdClass $in
 * @return MelAction
 */
function mel_next($in)
{
    // Language of the dialogs without a saved card: of the input, else of
    // the card by a valid key, else of the shell (mel_catv_lang).
    $lang = isset($in->lang) && is_string($in->lang) ? $in->lang : '';
    if ($lang === '' && isset($in->k) && is_string($in->k) && preg_match('/^' . MEL_DUNE_ID . '$/D', $in->k))
    {
        $saved = mel_movie_load($in->k);
        $lang = $saved ? $saved['lang'] : '';
    }
    if ($lang === '') $lang = mel_catv_lang();
    mel_next_prof($in);
    $p = mel_next_params($in);
    $mode = isset($in->m) ? $in->m : '';
    if (!$p || ($mode !== 'debrid' && $mode !== 'ts') || ($mode === 'ts' && mel_rel_nf($p[3])))
    {
        mel_log('next: bad params');
        return mel_next_failed($lang, '', 'err_list_expired');
    }
    list($key, $s, $e, $hash) = $p;
    $ep = sprintf('S%02dE%02d', $s, $e);
    mel_log("next: $ep hash=$hash mode=$mode");
    // "No torrents" set during the playback. Before the request: P2P rows are
    // hidden from its reply, "not in this release" would hide the reason.
    if ($mode === 'ts' && Mel::$settings['no_torrents'])
        return mel_next_failed($lang, mel_se($s, $e), 'ts_err_off');
    $st = $mode === 'ts' ? mel_ts_pack_state($key, $s, $e, $hash) : null;
    if ($st)
    {
        mel_log("next: $ep: the map of the last start, no request");
        return mel_ts_open($st, 0, 0, Mel::$playing ? Mel::$playing['from'] : '', null, '1');
    }
    list($res, $pick, $none, $failed) = mel_next_fetch_retry($key, $s, $e, $hash, $mode);
    $errors = $res['errors'];
    if (isset($res['error']))
    {
        // The error form: PHPStan widens the union of the two forms.
        /** @var array{error: string, detail: string, lang: string, errors: MelErrors} $res */
        $lang = $res['lang'] !== '' ? $res['lang'] : $lang;
        if ($failed)
            return mel_next_sources_failed($lang, $p, $res);
        return mel_next_failed($lang, mel_se($s, $e), mel_reply_key($res),
            $res['detail'], mel_errors_labels($lang, $errors));
    }
    if (!$none)
        // Release found, no stream: not the sources' fault.
        $errors = mel_no_errors();
    $st = $res['st'];
    $sel = $pick['deb'];
    $found = $sel >= 0 ? $st['rows'][$sel] : null;
    $p2p = $pick['p2p'];
    mel_log("next: $ep: " . count($st['rows']) . " rows, {$pick['rows']} with the hash, {$pick['cached']} of them cached, " .
        ($found ? ($found['cached'] === true ? 'found' : 'found not cached') : "none with $ep") .
        ($p2p >= 0 ? ", P2P row $p2p" : ''));
    $from = Mel::$playing ? Mel::$playing['from'] : '';
    if ($mode === 'ts')
    {
        $ts = $pick['ts'];
        if ($ts < 0)
            return mel_next_missing($st, $hash, $errors);
        // A row of several releases of its file: the one played on top, its magnet. Its own echo: a dialog under the
        // player.
        $st['rows'][$ts] = mel_row_release_hash($st['rows'][$ts], $hash);
        return mel_ts_open($st, $ts, 0, $from, null, '1');
    }
    $pre = null;
    if ($found && $found['cached'] !== true)
    {
        $pre = mel_deb_precheck($found);
        // A placeholder: its dialog or the window of its fallback links (mel_play), not "not in this release". Unclear
        // (no fallback links tried for it): "not in this release", as before.
        if ($pre['class'] !== 'stream' && $pre['class'] !== 'placeholder')
        {
            mel_log("next: $ep: row $sel not cached, no stream from Debrid");
            $found = null;
        }
    }
    if ($found)
    {
        $a = mel_play($st, $found, 0, null, true, $pre, $from);
        // A placeholder, the window of the fallback links: the list under the player stays that of the episode played
        // (a fallback link played notes it then, mel_kept_start).
        mel_play_playing($a, $from, $st, $sel);
        return $a;
    }
    return mel_next_missing($st, $hash, $errors);
}

// Input next_pick ("Choose a release") of episode S$s E$e of card $key, release $hash; $rid: of its list kept in
// Mel::$next, '' none - mel_next_pick asks for it.
/**
 * @param string $key
 * @param int $s
 * @param int $e
 * @param string $hash
 * @param string $rid
 * @return MelAction
 */
function mel_next_pick_act($key, $s, $e, $hash, $rid = '')
{
    return mel_input('next_pick', array('k' => $key, 's' => strval($s), 'e' => strval($e), 'h' => $hash) +
        ($rid !== '' ? array('rid' => $rid) : array()) + array('p' => Mel::$settings['prof']));
}

// The dialog of a lazy episode $p (mel_next_params) when the add-ons failed, $res the error of the last reply
// (mel_next_fetch_retry): the title of mel_next_missing with errors, the reason of $res; "Choose a release" - a new
// request of its list (no reply is kept) - and "Stop".
/**
 * @param string $lang
 * @param array{string, int, int, string} $p
 * @param array{error: string, detail: string, lang: string, errors: MelErrors} $res
 * @return MelAction
 */
function mel_next_sources_failed($lang, $p, $res)
{
    list($key, $s, $e, $hash) = $p;
    Mel::$next = null;
    $none = $res['error'] === 'err_no_streams';
    mel_log(sprintf('next: -> dialog: S%02dE%02d: the add-ons failed', $s, $e) . ($none ? '' : ", then {$res['error']}") .
        ($res['detail'] !== '' ? " ({$res['detail']})" : ''));
    // Only errors of the add-ons in it: the title says so, their lines follow.
    $lines = $none ? array() :
        array_merge(mel_dialog_lines(mel_tr($lang, $res['error'])), mel_dialog_lines($res['detail']));
    return mel_next_dialog($lang, mel_tr($lang, 'next_sources_failed', mel_se($s, $e)),
        array_merge($lines, mel_errors_labels($lang, $res['errors'])),
        array(mel_tr($lang, 'next_pick') => mel_next_pick_act($key, $s, $e, $hash)));
}

// The dialog "S2 E3 is not in this release" over the stopped player of a lazy
// episode of list state $st: "Choose a release" (its list; a state of one row,
// mel_ts_pack_state, is no list: mel_next_pick asks for it) and "Stop".
// $errors: of the reply without the release (else none), the text says so.
// $files: the pack is kept for its screen of files (mel_tsf_card_keep) - "Release files" between the two (next_files).
/**
 * @param MelState $st
 * @param string $hash
 * @param MelErrors $errors
 * @param bool $files
 * @return MelAction
 */
function mel_next_missing($st, $hash, $errors, $files = false)
{
    Mel::$next = isset($st['pack_only']) ? null : $st;
    $ep = sprintf('S%02dE%02d', $st['s'], $st['e']);
    mel_log($errors['lines'] ? "next: -> dialog: $ep: " . mel_errors_total($errors) . ' reasons, the release not found' :
        "next: -> dialog: $ep is not in this release");
    $lang = mel_st_lang($st);
    $se = mel_se($st['s'], $st['e']);
    $title = $errors['lines'] ? mel_tr($lang, 'next_sources_failed', $se) : mel_tr($lang, 'next_no_episode', $se);
    $buttons = array(
        mel_tr($lang, 'next_pick') => mel_next_pick_act($st['movie']['dune_id'], $st['s'], $st['e'], $hash, $st['rid']));
    if ($files)
        $buttons[mel_tr($lang, 'next_files')] = mel_input('next_files', array('h' => $hash));
    return mel_next_dialog($lang, $title, mel_errors_labels($lang, $errors), $buttons);
}

// "Release files" of mel_next_missing: the screen of files of the pack kept (mel_tsf_card_of hash h; gone - a restart
// of php_server - the error of a list gone); the player stopped first, back from it as mel_next_pick.
/**
 * @param stdClass $in
 * @return MelAction
 */
function mel_next_files($in)
{
    $c = isset($in->h) && is_string($in->h) ? mel_tsf_card_of($in->h) : null;
    if ($c === null)
    {
        mel_log('next: files of a pack not kept');
        return mel_stop_and(mel_oc_after_stop(mel_error('err_list_expired'), ''));
    }
    mel_log(sprintf('next: -> files of the pack of S%02dE%02d', $c['s'], $c['ep']));
    return mel_stop_and(mel_oc_after_stop(mel_tsf_card_open(), $c['dune']));
}

// "Choose a release": the list of the episode (fetched again after a
// php_server restart); the player stopped first, back from it as mel_finish (mel_oc_after_stop, the own cards of the
// card of the Dune of the episode too).
/**
 * @param stdClass $in
 * @return MelAction
 */
function mel_next_pick($in)
{
    $st = Mel::$next;
    if (!$st || !isset($in->rid) || $in->rid !== $st['rid'])
    {
        mel_next_prof($in);
        $p = mel_next_params($in);
        if (!$p)
            return mel_stop_and(mel_oc_after_stop(mel_error('err_list_expired', ''), ''));
        $res = mel_next_fetch($p[0], $p[1], $p[2]);
        if (isset($res['error']))
            return mel_stop_and(mel_oc_after_stop(mel_error(mel_reply_key($res), $res['detail']), $p[0]));
        $st = $res['st'];
    }
    Mel::$next = null;
    mel_log(sprintf('next: -> list of S%02dE%02d', $st['s'], $st['e']));
    return mel_stop_and(mel_oc_after_stop(mel_open_list($st), $st['movie']['dune_id']));
}
