<?php
// play_action of the supplier: its input (the movie, its pair of profiles, its titles and seasons, "Продолжить", the
// parameters of the watch history) and what it opens - a new start, "Продолжить", the list of releases.
// Required by main.php after dialogs.php. PHP 5.3.6, firmware API only.

// --- Input of play_action.

// Every key of params, values masked; movie_str only as a summary.
function mel_log_input($in)
{
    foreach (get_object_vars($in) as $k => $v)
    {
        if ($k === 'movie_str')
        {
            $m = is_string($v) ? json_decode($v, true) : null;
            $v = '';
            foreach (array('id', 'imdb_id', 'tmdb_id', 'tmdbtv_id', 'series_type', 'title', 'native_title', 'year') as $f)
                $v .= "$f=" . mel_str($m, $f) . ' ';
        }
        else if (!is_string($v))
            $v = json_encode($v);
        // Mask before cutting: a cut secret would not match the mask.
        mel_log("in: $k = " . mel_cut(mel_mask($v), 1000));
    }
}

/**
 * @return MelMovie|null
 */
function mel_movie($in)
{
    $m = isset($in->movie_str) && is_string($in->movie_str) ?
        json_decode($in->movie_str, true) : null;
    if (!is_array($m))
        return null;
    // Top-level series_type is series|single; inside movie_str it is "1" or "".
    $series = isset($in->series_type) && is_string($in->series_type) ?
        $in->series_type === 'series' : mel_str($m, 'series_type') !== '';
    $imdb = mel_str($m, 'imdb_id');
    $dune_id = mel_str($m, 'id');
    $title = mel_str($m, 'title');
    $mv = array(
        'series' => $series,
        'imdb' => preg_match('/^tt[0-9]{1,10}$/', $imdb) ? $imdb : '',
        'dune_id' => preg_match('/^' . MEL_DUNE_ID . '$/D', $dune_id) ? $dune_id : '',
        'title' => $title !== '' ? $title : mel_str($m, 'native_title'),
        'native' => mel_str($m, 'native_title'),
        'year' => mel_str($m, 'year'),
        'poster' => mel_str($m, 'poster_url'),
        'fanart' => mel_str($m, 'fanart_url'),
        'rate_imdb' => mel_str($m, 'rate_imdb'),
        'seasons' => mel_seasons($m));
    // The TMDB of the releases of a card of no IMDb (mel_rel_id): of a series its tmdbtv_id only (its tmdb_id may be of a
    // movie), of a movie its tmdb_id.
    $tmdb = mel_str($m, $series ? 'tmdbtv_id' : 'tmdb_id');
    if (preg_match('/^[0-9]{1,10}$/D', $tmdb))
        $mv['tmdb'] = $tmdb;
    // An IMDb the catalog matched (TMDB knows none; owner 21.11.2026): the releases by that TMDB (mel_rel_id). Only of a
    // list of Melange (aio_rel_tmdb: the own card, mel_oc_watch_in); a card of the Dune - by IMDb (of its pair: as
    // mel_movie_pair says).
    if ($mv['imdb'] !== '' && isset($mv['tmdb']) && isset($m['aio_rel_tmdb']) && $m['aio_rel_tmdb'] === true)
    {
        $mv['rel_tmdb'] = true;
        mel_log("movie: {$mv['imdb']} matched by the catalog: the releases by tmdb:{$mv['tmdb']}");
    }
    // No card of the Dune and no IMDb: the key of the card (mel_lpv_key) of that TMDB, "tmdb:<id>" / "tmdbtv:<id>".
    if ($mv['imdb'] === '' && $mv['dune_id'] === '' && isset($mv['tmdb']))
        $mv['lpv_key'] = mel_pg_tmdb_key($mv['tmdb'], $series);
    // Of the own card, else of its runs file (of the shell: its numbering is of Cinemeta); the tail, the titles, the
    // specials out (mel_play, mel_flip_ep), own_card (mel_oc_watch: its lists, the online one too, have no "Выбрать
    // серию") and the English title of its tile (mel_oc_watch_in).
    $mv['cin'] = array();
    // A card of the Dune of no IMDb: that of its pair (mel_movie_pair).
    if ($mv['imdb'] === '' && $mv['dune_id'] !== '' && !(isset($m['aio_own_card']) && $m['aio_own_card'] === true))
        $mv = mel_movie_pair($mv);
    return mel_movie_opt($m, 'aio_', 'aio_en_title', $mv, true);
}

// Card $mv of the Dune with no IMDb in movie_str (TMDB knows none: "Continue watching" of the shell) -> its IMDb that of
// the pair of the card (links.php: the title opened in Melange: its own card, its meta, a tile, the supplier), no request
// (owner 20.12.2026: not tmdb:, its text search finds other titles). Not taken: imdb_no (the meta of the TMDB of the
// pair had another one: a part of an anthology), a pair of another title (its TMDB, tmdbtv of a series, tmdb of a movie,
// not that of movie_str, or its type another one), a tile of that IMDb known of another TMDB (mel_oc_pair_imdb_ok, R1);
// no pair - none, as before. An IMDb the catalog matched (rel_tmdb, mel_rel_id) as the own card with no meta has it
// (mel_oc_watch_in, mel_cat_rel_tmdb): of the tile mel_oc_pair_imdb_ok finds, of the TMDB of movie_str. No tile - by the
// IMDb: one of a pair of no imdb_id in movie_str is nearly always of the catalog of Melange, and the server gives such
// titles the id tt now, so their own card goes by tt too; none in the window of the sync is better than the releases
// of other titles by tmdb:.
/**
 * @param MelMovie $mv
 * @return MelMovie
 */
function mel_movie_pair($mv)
{
    $type = $mv['series'] ? 'series' : 'movie';
    $links = mel_pg_links();
    $l = isset($links[$mv['dune_id']]) ? $links[$mv['dune_id']] : array();
    unset($links);
    $imdb = isset($l['imdb']) ? $l['imdb'] : '';
    if ($imdb === '')
        return $mv;
    $tmdb = isset($mv['tmdb']) ? $mv['tmdb'] : '';
    $lt = $mv['series'] ? 'tmdbtv' : 'tmdb';
    $other = ($tmdb !== '' && isset($l[$lt]) && $l[$lt] !== $tmdb) || (isset($l['type']) && $l['type'] !== $type);
    $t = $other ? false : mel_oc_pair_imdb_ok($imdb, $tmdb, $type);
    if ($t === false)
    {
        mel_log("movie: $imdb of the pair of the card of the Dune not taken: " . ($other ? 'the pair of another title' :
            'its tile of another TMDB'));
        return $mv;
    }
    $mv['imdb'] = $imdb;
    $rel = $t && $tmdb !== '' && mel_cat_rel_tmdb($t) && $t['_tmdbId'] === $tmdb;
    if ($rel)
        $mv['rel_tmdb'] = true;
    mel_log("movie: $imdb of the pair of the card of the Dune" . ($rel ? ", matched by the catalog: the releases by " .
        "tmdb:$tmdb" : ($t ? '' : ', no tile of it')));
    return $mv;
}

// The titles of card $mv a word of which is not one of a row not of the film (mel_fetch, mel_nm_word): its title, its
// native one, of the own card the English one of the tile.
/**
 * @param MelMovie $mv
 * @return list<string>
 */
function mel_mv_titles($mv)
{
    $t = array($mv['title'], $mv['native']);
    if (isset($mv['en']))
        $t[] = $mv['en'];
    return $t;
}

// season_numbers of movie_str ({"1": {"episodes_count": 10, ...}, ...}, the
// shell's movie_screen.php) -> array(season => episodes), ascending.
function mel_seasons($m)
{
    $res = array();
    foreach (mel_arr($m, 'season_numbers') as $n => $sn)
    {
        $c = is_array($sn) && isset($sn['episodes_count']) && is_numeric($sn['episodes_count']) ?
            intval($sn['episodes_count']) : 0;
        if (intval($n) >= 1 && $c >= 1)
            $res[intval($n)] = $c;
    }
    ksort($res);
    return $res;
}

// "Continue watching" -> shell_ext play_recent -> our play_action with
// supplier_info = {sup_data, wh_uid, wh_s, wh_e, wh_pos, wh_len (seconds), wh_*}; on r25
// the button "Melange NN%" (play_online) too: mel_play_action takes its profile only.
// 'mode': wh_mode, 'debrid' or 'ts'; '' for a record before 0.49.0 or anything else; 'hash' of them: the infoHash, of
// 'debrid' the key of a row of none too (nf-…, mel_row_rel: no way through TorrServer);
// 'lampac' of an online record (online_play.php): 'hash' its key as it is, of no format
// checked here (mel_lp_find of mel_lpv_resume does: bad_key, the search window); 'local' of
// a copy of the media library (mel_lib_play): 'hash' its key lib-<12 hex>, none else.
// 'len': 0 without wh_len; 'next': of mel_wh_resume_ep; 'prof': wh_prof, the id of the
// profile of the start (v2; '' - a record of before it, or not an id). r22 (240619_0210) sends
// wh_len, but no wh_release or wh_mode: null there, the list.
/**
 * @param stdClass $in
 * @return MelResume|null
 */
function mel_resume($in)
{
    $si = isset($in->supplier_info) && is_string($in->supplier_info) ?
        json_decode($in->supplier_info) : null;
    if (!is_object($si) || !isset($si->wh_release) || !is_string($si->wh_release))
        return null;
    $mode = isset($si->wh_mode) && in_array($si->wh_mode, array('debrid', 'ts', 'lampac', 'local'), true) ?
        strval($si->wh_mode) : '';
    $rel = $si->wh_release;
    if ($mode === 'local')
        $ok = mel_lib_key_ok($rel);
    else if ($mode === 'lampac')
        $ok = true;
    else
        $ok = mel_rel_key_ok($rel) && ($mode === 'debrid' || !mel_rel_nf($rel));
    if (!$ok)
        return null;
    return array(
        'hash' => $rel,
        'mode' => $mode,
        's' => mel_int($si, 'wh_s', -1),
        'e' => mel_int($si, 'wh_e', -1),
        'pos' => max(0, mel_int($si, 'wh_pos', 0)),
        'len' => max(0, mel_int($si, 'wh_len', 0)),
        'uid' => isset($si->wh_uid) && is_string($si->wh_uid) ? $si->wh_uid : '',
        'prof' => isset($si->wh_prof) && mel_profile_id_ok($si->wh_prof) ? $si->wh_prof : '',
        'next' => false);
}

// recent_action_params of a vod_play linked to card $dune_id: "Continue watching" brings them back to play_action
// (shell_ext play_recent), its supplier_info read by mel_resume - wh_release $release (an infoHash, the key of an
// online row, the key of a copy on the disk), wh_mode $mode ('debrid', 'ts', 'lampac', 'local'), wh_prof $prof (the id
// of the profile of the start, '' none). The records of the history on the devices keep them: keys and values as
// they are (mel_play, mel_lpv_ep_play, mel_lib_play).
/**
 * @param string $dune_id
 * @param string $release
 * @param string $mode
 * @param string $prof
 * @return MelRecentParams
 */
function mel_recent_params($dune_id, $release, $mode, $prof)
{
    return array(
        'handler_id' => 'entry',
        'control_id' => 'play_recent',
        'sup_id' => MEL_SUP_ID,
        'movie_id' => $dune_id,
        'sup_data' => 'auto',
        'wh_release' => $release,
        'wh_mode' => $mode,
        'wh_prof' => $prof);
}

// --- play_action of the supplier.

// A new start (play_action, a release chosen in a list): what the start before left forgotten - its dialog of a
// refusal (Mel::$alt), the service of its "Via <service>" (Mel::$via), its fallback links (Mel::$fb). The rest of the
// slots of Mel live on by their own rules (their comments). Not Mel::$playing: it is of the playback, not of a start -
// every vod_play of a start sets it anew (mel_playing), play_action resets it itself (mel_play_action), ENTER in a list
// comes with no player on and a start refused there opens none.
/**
 * @return void
 */
function mel_start_new()
{
    Mel::$alt = null;
    Mel::$via = null;
    Mel::$fb = null;
}

// play_action $in; $hist: the episode of the history (mel_wh_pick) $in asks, null none - the own card (mel_oc_watch,
// MelOcEp of mel_oc_pick), the main card (mel_wh_episode here). With no "Continue" its list opens at its release
// (hash), or its online list at the row of its online record (key). $src: the id of the ready profile chosen by
// "Смотреть из…" (mel_oc_watch_from; checked by mel_src_watch_pick, mel_dl_src (deep_link.php)), its list at once
// (mel_op_src), nothing remembered; '' - by the record (mel_op_title).
// A movie_str made by Melange itself adds mel_lpv_tile_ids: Lampac puts the quality into the name of a balancer and show
// false only with a TMDB id. No IMDb and no TMDB (mel_rel_id): the search of Lampac always (its "Continue" too), its
// windows of nothing online and of no answer, never the releases; no Lampac - err_no_imdb_rel. "Continue" of a copy on
// the disk (wh_mode local) of a movie: the file (mel_lib_resume), of a series: the file of the episode
// (mel_lib_resume_ep), before all that - no IMDb, no profile, no network needed; an episode of none on the disk - the
// list of that episode. "Continue" of a series with episodes stopped in their credits not marked yet: their marks
// (mel_cw_take), then this play_action again (cw), before any of it. $scr: the record of the own card it is of
// (mel_oc_watch): the search of Lampac and "Раздач нет" the windows of ours over it; null - those of the shell.
/**
 * @param stdClass $in
 * @param MelWhPick|MelOcEp|null $hist
 * @param string $src
 * @param MelOvlScreen|null $scr
 * @return MelAction
 */
function mel_play_action($in, $hist = null, $src = '', $scr = null)
{
    Mel::$playing = null;
    mel_start_new();
    mel_log_input($in);

    $mv = mel_movie($in);
    if (!$mv)
        return mel_error('err_no_imdb');
    $lang = isset($in->lang) && is_string($in->lang) ? $in->lang : '';

    $si = mel_resume($in);
    $resume = $si;
    // The episode of "Continue" of a copy on the disk of a series, none of it there: its list (mel_lib_resume_ep).
    $lib_se = null;
    // r25 shell attaches the history to our own button "Melange NN%" in the
    // "Play..." dialog too: that one opens the list, as in r24.
    if ($si && isset($in->selected_control_id) && $in->selected_control_id === 'play_online')
    {
        mel_log('resume: supplier_info of the play_online button ignored -> list');
        $resume = null;
    }
    // This play_action again, of its fields read here: "Повторить" of the disk that did not answer (mel_lib_gone), and
    // after the marks of the episodes stopped in their credits (mel_cw_take; cw: they are made, never twice).
    $again = $resume ? mel_play_fields($in) : array();
    $retry = $resume ? mel_input('play', $again) : null;
    // "Continue" of a series: those marks first, so the episode is chosen by them (mel_wh_resume_ep: the marks of the own
    // card), as if the own card was opened.
    if ($resume && $mv['series'] && !isset($in->cw))
    {
        $ids = mel_cw_take();
        if ($ids)
        {
            mel_log('resume: the episodes stopped in their credits marked first, then this play_action again');
            return mel_pg_mark_act($ids, array(), true, mel_input('play', $again + array('cw' => '1')));
        }
    }
    if ($resume && $resume['mode'] === 'local')
    {
        $m = (array) json_decode(strval($in->movie_str), true);
        if (!$mv['series'])
            return mel_lib_resume($mv, $m, $resume['hash'], $resume['pos'], $lang, $retry);
        $a = mel_lib_resume_ep($mv, $m, $resume, $lang, $lib_se, $retry);
        if ($a)
            return $a;
        // None of it on the disk: the list of the releases of that episode ($lib_se), no cursor; a record of no
        // episode - as of no record.
        if (!$lib_se)
            mel_log('resume: a record of a copy on the disk of a series ignored -> list');
        $si = $resume = null;
    }

    // No IMDb and no TMDB: no releases; only Lampac, by the title (owner 19.11.2026), no way to the releases.
    $no_id = mel_rel_id($mv) === '';
    if ($no_id && Mel::$settings['lp'] === '')
        return mel_error('err_no_imdb_rel');
    mel_pg_link_movie($mv);
    // The key of an online record ("Continue" of mode lampac), never a release of the list.
    $lpk = $resume && $resume['mode'] === 'lampac' ? $resume['hash'] : '';
    $s = -1;
    $e = -1;
    if ($lib_se)
        list($s, $e) = $lib_se;
    // A list opens with the cursor on this release (the one of the history).
    $hash = $resume && $lpk === '' ? $resume['hash'] : '';
    // The record is of a release (debrid, ts), even when mel_wh_resume_ep leaves no episode to play of it.
    $rel = $resume && $lpk === '';
    if ($mv['series'] && !$lib_se)
    {
        // A record of a special (season 0) with no s: the season of its uid (mel_wh_uid_special), whatever its s -
        // MelResume has no "none", its 1 may be the shell's.
        if ($resume && mel_wh_uid_special($resume['uid'], $mv['dune_id'], $resume['e']))
            $resume['s'] = 0;
        // Back from "Continue watching" the shell sends season = episode = -1.
        // $resume null after it: watched, no later episode - its list; a special watched - -1, -1, the episode of the
        // history.
        if ($resume && $resume['s'] >= 0 && $resume['e'] >= 1)
            list($resume, $s, $e) = mel_wh_resume_ep($mv, $resume);
        else
        {
            $s = mel_int($in, 'season', -1);
            $e = mel_int($in, 'episode', -1);
        }
        // From the main card: season = episode = -1 and no supplier_info. Its release even after "Continue". Season 0 is
        // a special of the own card (its list, by the number of Cinemeta) or of "Continue" of its record; asked by a card
        // of the shell, the episode of the history, as before (its numbering of dunemdb).
        $s_ok = mel_wh_main_season($s) || ($s === 0 && ($resume || isset($mv['own_card'])));
        if (!$s_ok || $e < 1)
        {
            $hist = mel_wh_episode($mv);
            $s = $hist['s'];
            $e = $hist['e'];
            $hash = $hist['hash'];
        }
    }
    if ($hist && $lpk === '' && !$rel)
    {
        $hash = $hist['hash'];
        $lpk = $hist['key'];
    }
    // The record the title goes on with (spec v2 §1.5): of supplier_info ("Continue"; the button "Melange NN%" of r25
    // too - its position is not taken, its profile is), else of the history of the card (the main card, the own card:
    // mel_wh_pick), else our latest record of the card (a movie, an episode asked by the shell: mel_wh_card_last; of a
    // movie its release or online row takes the cursor too). Its profile, else the rule of a record of none; no record
    // - the main one.
    $r = $hist && ($hist['hash'] !== '' || $hist['key'] !== '') ? $hist : null;
    $cur = !$mv['series'] && !$resume && $hash === '' && $lpk === '';
    // A record of a copy on the disk (mel_lib_play) latest: none (mel_wh_card_last) - the list by the main profile.
    if (!$r && $mv['dune_id'] !== '' && (!$si || $cur))
        $r = mel_wh_card_last($mv['dune_id']);
    if ($r && $cur)
        list($hash, $lpk) = array($r['hash'], $r['key']);
    // $si of mode local here: the button "Melange NN%" of r25 (play_online) of a record of a copy on the disk ($resume
    // null above, its branch skipped). Of kind '' - the main profile, as of no record: a copy on the disk is of no
    // profile of releases ('rel' would take the first of them over a main Lampac).
    $rec = $si ? array($si['prof'], $si['mode'] === 'lampac' ? 'lp' : ($si['mode'] === 'local' ? '' : 'rel')) :
        ($r ? array($r['prof'], $r['key'] !== '' ? 'lp' : 'rel') : array('', ''));
    $online = $src !== '' ? mel_op_src($src) : mel_op_title($rec[0], $rec[1]);
    // A source of releases chosen for a title of no IMDb and no TMDB: none.
    if ($no_id && $src !== '' && !$online)
        return mel_error('err_no_imdb_rel');
    $online = $online || $no_id;
    // "Онлайн" (online_play.php) of the episode chosen: its "Continue", the title of a profile of Lampac.
    $lp = mel_lpv_play_action($in, $mv, $lang, $s, $e, $resume, $lpk, $online, $src === '' && !$no_id, $scr);
    if ($lp)
        return $lp;
    if ($no_id)
        return mel_error('err_no_imdb_rel');
    // No "Онлайн" (no Lampac): an online record opens the releases of its episode, as the card.
    if ($lpk !== '')
        $resume = null;

    // Lampac alone and an episode it has not (a special, mel_lpv_ep_on): "Раздач нет", «<its name> не показывает
    // спецвыпуски» (the owner 12.12.2026; no AIOStreams asked) - over the own card the window of ours
    // (mel_lpv_no_rel_kit), else the error of the shell; not the dialog of a Melange not set.
    if (Mel::$settings['ready'] && Mel::$settings['base'] === '' && $mv['series'] && !mel_lpv_ep_on($s, $e))
    {
        mel_log('lampac: alone, not of this episode -> no releases');
        $text = str_replace('{name}', mel_lpv_src_name(Mel::$settings['lp_prof']), mel_tr($lang, 'ks_no_rel_special_lp'));
        return $scr ? mel_lpv_no_rel_kit($scr, $mv, $s, $e, $lang, null, $text) : mel_error('lp_no_releases', $text);
    }
    // No profile ready: Melange not set. No profile of releases (only Lampac, its "Онлайн" not for this one): the same.
    if (!Mel::$settings['ready'] || Mel::$settings['base'] === '')
        return mel_no_address($lang);

    $res = mel_list_fetch($mv, $s, $e);
    $only = isset($res['error']) ? mel_errors_only_dialog($lang, $res) : null;
    if ($only)
    {
        mel_log('error: only error streams, their dialog');
        return $only;
    }
    // No releases at all: "Искать в <its source>" (online_play.php).
    $none = isset($res['error']) ? mel_lpv_no_releases($mv, $s, $e, $lang, $res, $scr) : null;
    if ($none)
        return $none;
    $down = isset($res['error']) ? mel_aio_down($in, $mv, $res, $lang, $s, $e, $src, $scr) : null;
    if ($down)
        return $down;
    if (isset($res['error']))
        return mel_error($res['error'], $res['detail']);

    $st = mel_list_state($mv, $s, $e, $res['rows'], $lang, $res['errors']);
    // No screen yet: "Continue" may play it at once (the list then is not remembered); else mel_open_list.
    mel_list_set($st, 'none');

    if ($resume)
    {
        // The way it was started goes on, never the other way (mode); no mode
        // (a record before 0.49.0): Debrid if it plays, else a P2P row.
        // Through Debrid: the row of the release with a URL, a cached one
        // first (mel_play checks it). One not cached only if the check finds
        // a stream: else maybe a placeholder, as before. Any episode in the
        // file: the reply is of the episode watched; the next one: only with it.
        $mode = $resume['mode'];
        $tag = "resume: release {$resume['hash']} mode=" . ($mode !== '' ? $mode : 'none');
        // The episode as the files name it (mel_ep_want: the pair of the tail of another title).
        list($ws, $we, $wn) = mel_ep_want($mv, $s, $e);
        $pick = $resume['next'] ? mel_release_pick($st['rows'], $resume['hash'], $ws, $we, $wn) :
            mel_release_pick($st['rows'], $resume['hash'], -1, -1);
        // A key of a row of no infoHash: several files of its release come as rows of it (mel_rel_ep_rows) - the one
        // with the episode, if any.
        if (!$resume['next'] && $e > 0 && mel_rel_nf($resume['hash']))
        {
            $ep = mel_release_pick($st['rows'], $resume['hash'], $ws, $we, $wn);
            $pick = $ep['deb'] >= 0 ? $ep : $pick;
        }
        $deb = $mode !== 'ts' && $pick['deb'] >= 0 ? $st['rows'][$pick['deb']] : null;
        $pre = null;
        if ($deb && $deb['cached'] !== true)
        {
            $pre = mel_deb_precheck($deb);
            if ($pre['class'] !== 'stream')
            {
                mel_log("$tag: not cached, no stream from Debrid");
                $deb = null;
            }
        }
        if ($deb)
        {
            $a = mel_play($st, $deb, $resume['pos'], null, false, $pre);
            // Noted as a start of the list (no screen under the player).
            mel_play_playing($a, '', $st, $pick['deb']);
            return $a;
        }
        // Through TorrServer, only if it answers; else the list. Mode ts: a P2P
        // row first, else any of the release; no mode: a P2P row only; debrid:
        // none. No torrents: the list, not a word to TorrServer.
        $ts = $mode === 'ts' ? $pick['ts'] : ($mode === 'debrid' ? -1 : $pick['p2p']);
        $off = Mel::$settings['no_torrents'];
        if ($ts >= 0 && !$off && mel_ts_alive())
        {
            mel_log("$tag -> TorrServer");
            // A row of several releases of its file: the one of the history on top, its magnet.
            $st['rows'][$ts] = mel_row_release_hash($st['rows'][$ts], $resume['hash']);
            return mel_ts_open($st, $ts, $resume['pos'], '', null, $resume['next'] ? '2' : '0', true);
        }
        mel_log("$tag: " . ($pick['rows'] === 0 ? 'not found' : ($off && $mode !== 'debrid' ? 'no torrents' :
            ($ts < 0 ? 'no way in this mode' : 'TorrServer does not answer'))) . ', showing the list');
    }
    return mel_open_list($hash !== '' ? mel_list_cursor($st, $hash) : $st);
}

// The AIOStreams of the operation did not answer ($res of mel_fetch: err_network, err_http; any other - null) at the
// opening of a title by mel_play_action of input $in (movie $mv, episode $s, $e, profile $src - '' none, the own card
// $scr - null none) - the window of it (the owner 15.12.2026): its title as before, its text the host of the server
// asked (of err_http with its "HTTP <code>"; the line of curl in the log only), «Повторить» in focus - the same opening
// again, «Другой источник» - the profiles allowed for the title and episode (mel_src_allowed) not on that host
// (mel_src_off_host; none: no such button), the one
// chosen opens this title once, nothing remembered; «Закрыть». Over the own card the dialog of ours (mel_ask: the
// dispatcher opens it, mel_dlg_of), its buttons card_again and card_down_src of the card (mel_oc_again,
// mel_oc_down_src); else the window of the shell, its buttons the input of Mel::$reopen (none: play of the fields of $in,
// mel_play_fields) with p and n of the profile - «Другой источник» the popup of the profiles. An own card with no screen
// and no Mel::$reopen (a link): null - its window as before.
/**
 * @param stdClass $in
 * @param MelMovie $mv
 * @param array{error: string, detail: string} $res
 * @param string $lang
 * @param int $s
 * @param int $e
 * @param string $src
 * @param MelOvlScreen|null $scr
 * @return MelAction|null
 */
function mel_aio_down($in, $mv, $res, $lang, $s, $e, $src, $scr)
{
    $err = $res['error'];
    if (($err !== 'err_network' && $err !== 'err_http') || (!$scr && !Mel::$reopen && isset($mv['own_card'])))
        return null;
    $host = mel_net_host(Mel::$settings['base']);
    // One decision of mel_src_allowed for «Другой источник» and l of card_down_src (the profiles not on that host:
    // mel_src_off_host; '0' when Lampac is not among the allowed ones - mel_src_has_lampac).
    $list = mel_src_allowed(Mel::$settings['profiles'], $mv, $s, $e);
    $other = mel_src_off_host($host, $list);
    $lp = mel_src_has_lampac($list) ? null : false;
    mel_log("error: $err ({$res['detail']}), the window with retry, " . count($other) . ' other sources');
    $pn = $src !== '' ? array('p' => $src, 'n' => mel_src_name($src)) : array();
    if ($scr)
    {
        $p = array('c' => $scr['owner'], 'q' => strval(mel_int($in, 'season', -1)), 'e' => strval(mel_int($in, 'episode', -1)));
        $retry = mel_input('card_again', $p + $pn);
        $more = mel_input('card_down_src', $p + array('x' => $host, 'l' => $lp === false ? '0' : ''));
    }
    else
    {
        list($control, $p) = Mel::$reopen ? Mel::$reopen : array('play', mel_play_fields($in));
        $retry = mel_input($control, $p + $pn);
        $more = $other ? mel_src_popup($lang, $control, $p, '', $other) : null;
    }
    $buttons = array(mel_btn(mel_tr($lang, 'cat_retry'), 'k_icon_refresh-cw', $retry));
    if ($other)
        $buttons[] = mel_btn(mel_tr($lang, 'lp_other_src'), 'k_icon_layers', $more);
    $buttons[] = mel_btn_close($lang);
    return mel_ask(mel_tr($lang, $err), array($err === 'err_http' ? "$host · {$res['detail']}" : $host), 'k_icon_circle-x',
        'err', $buttons);
}

// The fields of play_action $in it is opened by again (mel_aio_down), as strings.
/**
 * @param stdClass $in
 * @return array<string, string>
 */
function mel_play_fields($in)
{
    $f = array();
    foreach (array('movie_str', 'series_type', 'season', 'episode', 'lang', 'supplier_info', 'selected_control_id') as $k)
    {
        if (isset($in->$k) && (is_string($in->$k) || is_int($in->$k)))
            $f[$k] = strval($in->$k);
    }
    return $f;
}

// play with p and n of a profile («Повторить» and «Другой источник» of the window of the shell of mel_aio_down): that
// play_action from the profile (mel_play_action), nothing remembered; the profile gone or not ready: its dialog
// (mel_src_watch_pick), no request. Not logged: its name.
/**
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_play_src($in)
{
    list($src, $err) = mel_src_watch_pick($in, isset($in->lang) && is_string($in->lang) ? $in->lang : '');
    if ($src === '' || $err)
        return $err;
    unset($in->p, $in->n);
    return mel_play_action($in, null, $src);
}

// List $st with the cursor on release $hash (mel_release_row), logged.
/**
 * @param MelState $st
 * @param string $hash
 * @return MelState
 */
function mel_list_cursor($st, $hash)
{
    list($s, $e, $n) = mel_ep_want($st['movie'], $st['s'], $st['e']);
    list($sel, $by) = mel_release_row($st['rows'], $hash, $s, $e, $n);
    mel_log("list: cursor on row $sel of " . count($st['rows']) . ", $by");
    return mel_gc_put_cursor($st, $sel, null);
}

// Opens the list of $st.
function mel_open_list($st)
{
    mel_list_set($st, 'open');
    if (MEL_JACRED)
    {
        $st['rows'] = mel_jacred($st['rows'], $st['movie'], $st['s'], $st['e']);
        Mel::$state = $st;
    }

    return array(
        GuiAction::handler_string_id => PLUGIN_OPEN_FOLDER_ACTION_ID,
        GuiAction::plugin_name => MEL_PLUGIN,
        GuiAction::data => array(
            PluginOpenFolderActionData::media_url => "streams:{$st['rid']}",
            PluginOpenFolderActionData::caption => mel_ep_name($st['movie'], $st['s'], $st['e'])));
}
