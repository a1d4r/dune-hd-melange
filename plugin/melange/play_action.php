<?php
// play_action of the supplier: its input (the movie, its pair of profiles, its titles and seasons, "Продолжить", the
// parameters of the watch history).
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
