<?php
// Playback: the stream check before the player, vod_play linked to the Dune
// card, the playlist of the season with lazy episodes, back from the player to
// the list, episodes by the left and right keys.
// Reads and writes Mel (state, next, playing, movies); reads Mel::$settings,
// Mel::$t0. Functions are global; the require order is in main.php.
// Types in the PHPDoc (MelState and others): phpstan-types.neon of the repository.

// A season with more episodes (by season_numbers) plays as one episode: a
// playlist item takes ~1.7 KB of memory (limit 128 MB).
define('MEL_EPISODES_MAX', 500);

// --- Playback.

// "S2 E4": the number of an episode for people (the log keeps "S02E04").
/**
 * @param int $s
 * @param int $e
 * @return string
 */
function mel_se($s, $e)
{
    return "S$s E$e";
}

// "Title · S2 E4" for an episode, the title for a movie.
/**
 * @param MelMovie $mv
 * @param int $s
 * @param int $e
 * @return string
 */
function mel_ep_name($mv, $s, $e)
{
    return $mv['title'] . ($e > 0 ? ' · ' . mel_ep_code($mv, $s, $e) : '');
}

// "S2 E4" of an episode; of an anime numbered on with its number of the meta (mel_cin_n): "S21 E32 (923)".
/**
 * @param MelMovie $mv
 * @param int $s
 * @param int $e
 * @return string
 */
function mel_ep_code($mv, $s, $e)
{
    $n = mel_cin_n($mv['cin'], $s, $e);
    return mel_se($s, $e) . ($n > 0 ? " ($n)" : '');
}

// The name of a playlist item: "S2 E4 · Зелёный свет" in a playlist of several
// (INFO shows the title of vod_info above it), alone mel_ep_name and the title:
// "Во все тяжкие · S2 E4 · Зелёный свет"; the title of the episode only of a
// list of the own card (titles), none without it. A movie: its title.
/**
 * @param MelMovie $mv
 * @param int $s
 * @param int $e
 * @param bool $list
 * @return string
 */
function mel_ser_name($mv, $s, $e, $list)
{
    $t = $e > 0 && isset($mv['titles']["$s:$e"]) ? ' · ' . $mv['titles']["$s:$e"] : '';
    return ($list && $e > 0 ? mel_ep_code($mv, $s, $e) : mel_ep_name($mv, $s, $e)) . $t;
}

// description of vod_info, for INFO of the player (as Online movies): a line
// of the release - video (resolution, picture), audio, size, voices, as the
// card of the list says them, empty parts left out. No annotation of the card.
/**
 * @param MelRow $r
 * @param string $lang
 * @return string
 */
function mel_info_desc($r, $lang)
{
    $parts = array(trim($r['resolution'] . ' ' . mel_badge_text($r['badges']['vis'])), $r['audio_full'],
        $r['size'] > 0 ? mel_size_str($r['size'], $lang) : '',
        isset($r['voices']) ? mel_voices_struct_text(mel_row_voices_struct($r), $lang, false) : '');
    return implode(' · ', array_filter(array_map('mel_clean', $parts), 'strlen'));
}

// An episode of the playlist without a URL: the player asks for it with
// get_vod_stream_url (mel_lazy_action). From MEL_FW_NEXT_URL_R linked as a ready one
// (mel_lazy_link): its URL may come in the reply there, the record then takes the uid of this item.
// $list: in a playlist of several (mel_ser_name). $mode: 'debrid' or 'ts', the
// way the playlist was started, mel_next keeps it; then the id of the profile of
// releases of the start (v2, spec §1.7: the next episode is an operation of its
// own, it asks the same AIOStreams; none - no such suffix, the main one).
/**
 * @param MelMovie $mv
 * @param int $s
 * @param int $e
 * @param string $hash
 * @param bool $list
 * @param string $mode
 * @return array<string, mixed>
 */
function mel_lazy_series($mv, $s, $e, $hash, $list, $mode)
{
    return array(
        PluginVodSeriesInfo::name => mel_ser_name($mv, $s, $e, $list),
        PluginVodSeriesInfo::playback_url => "aio_next:{$mv['dune_id']}:$s:$e:$hash:$mode" .
            (Mel::$settings['prof'] !== '' ? ':' . Mel::$settings['prof'] : ''),
        PluginVodSeriesInfo::playback_url_is_stream_url => false) + mel_lazy_link($mv, $s, $e, $hash);
}

// A playlist item of URL $url, linked to the card by $hash ('' - unlinked);
// $list: in a playlist of several (mel_ser_name).
/**
 * @param MelMovie $mv
 * @param int $s
 * @param int $e
 * @param string $url
 * @param string $hash
 * @param bool $list
 * @return array<string, mixed>
 */
function mel_vod_item($mv, $s, $e, $url, $hash, $list)
{
    $ser = array(
        PluginVodSeriesInfo::name => mel_ser_name($mv, $s, $e, $list),
        PluginVodSeriesInfo::playback_url => $url,
        PluginVodSeriesInfo::playback_url_is_stream_url => true);
    return $hash === '' ? $ser : $ser + mel_vod_link($mv, $s, $e, $hash);
}

// recent_uid of episode $e of season $s of card $id by $hash (an infoHash, the key of a voice of Lampac). Read back
// by history.php: mel_wh_pick (the release), mel_wh_progress, mel_wh_series (the progress of the episodes on the own
// card); mel_lazy_url expects it in the reply of a lazy episode.
// The rest of a uid of ours is one of five, each with a check of its own: <40 hex> an infoHash and nf-<12 hex> a row
// of none (mel_rel_key_ok, parse.php), lp-<path>-<8 hex> a voice of Lampac (mel_lp_key_parse, lampac.php),
// lib-<12 hex> a copy of the media library (mel_lib_key_ok, library.php: the uids of playback_lib.php), "m" the mark
// of an episode (mel_wh_mark_uid and mel_wh_marks, history.php). The prefixes nf-, lp-, lib- and "m" start with no
// hex digit and differ from each other: no rest passes two checks.
/**
 * @param string $id
 * @param int|string $s
 * @param int|string $e
 * @param string $hash
 * @return string
 */
function mel_vod_uid($id, $s, $e, $hash)
{
    return implode(':', array(MEL_SUP_ID, $id, $s, $e, $hash));
}

// The link of a playlist item, ready or lazy, to the card $mv by $hash: recent_uid and mdb_info.
/**
 * @param MelMovie $mv
 * @param int $s
 * @param int $e
 * @param string $hash
 * @return array<string, mixed>
 */
function mel_vod_link($mv, $s, $e, $hash)
{
    $ser = array(PluginVodSeriesInfo::recent_uid => mel_vod_uid($mv['dune_id'], $s, $e, $hash));
    $mdb = array(
        FileMovieInfo::movie_id => $mv['dune_id'],
        FileMovieInfo::title => $mv['title'],
        FileMovieInfo::icon_url => $mv['poster']);
    // As ActionFactory::file_movie_info of Online movies. A firmware PHP API
    // without the ratings (r22): not sent.
    if (defined('FileMovieInfo::rate_imdb'))
        $mdb[FileMovieInfo::rate_imdb] = $mv['rate_imdb'] !== '' ? $mv['rate_imdb'] : null;
    if (defined('FileMovieInfo::rate_content'))
        $mdb[FileMovieInfo::rate_content] = null;
    if ($e > 0)
    {
        $mdb[FileMovieInfo::s] = $s;
        $mdb[FileMovieInfo::e] = $e;
    }
    $ser[PluginVodSeriesInfo::mdb_info] = $mdb;
    return $ser;
}

// The link of a lazy item (mel_vod_link) from MEL_FW_NEXT_URL_R only: there its URL may come in the reply of
// get_vod_stream_url (mel_lazy_url). r24, older and an unknown firmware: none, as before (not seen with it on r24).
/**
 * @param MelMovie $mv
 * @param int $s
 * @param int $e
 * @param string $hash
 * @return array<string, mixed>
 */
function mel_lazy_link($mv, $s, $e, $hash)
{
    return mel_fw_r() >= MEL_FW_NEXT_URL_R ? mel_vod_link($mv, $s, $e, $hash) : array();
}

// What a playlist holds: season $s whole, the episodes of $others (season =>
// episode => anything, keys only), seasons ascending; after a season, E1 of
// the next one of season_numbers if it has none. A special ($s 0): the specials
// out $sp (mel_specials_valid) alone, no season before or after them (O5 of the
// owner 11.12.2026). -> list of array(season, episode).
/**
 * @param array<int, int> $seasons
 * @param int $s
 * @param array<int, array<int, mixed>> $others
 * @param list<int> $sp
 * @return list<array{int, int}>
 */
function mel_play_plan($seasons, $s, $others, $sp = array())
{
    $plan = array();
    if (!mel_wh_main_season($s))
    {
        foreach ($sp as $i)
            $plan[] = array(0, $i);
        return $plan;
    }
    $all = $others;
    $all[$s] = array_flip(range(1, $seasons[$s]));
    ksort($all);
    foreach ($all as $q => $eps)
    {
        foreach (array_keys($eps) as $i)
            $plan[] = array($q, $i);
        if (isset($seasons[$q + 1]) && !isset($all[$q + 1]))
            $plan[] = array($q + 1, 1);
    }
    return $plan;
}

// vod_play linked to the Dune card: recent_uid (prefix = our supplier id)
// gives [NN%] on the button, mdb_info the "Continue watching" row,
// recent_plugin/recent_action_params bring "Continue" back to play_action
// with wh_release and wh_mode in supplier_info. Without a dune id or a key of the release
// (mel_row_rel: the infoHash, else the key of a row of none - through Debrid only): unlinked.
// A linked episode plays in a playlist of its whole season (by season_numbers),
// the others lazy, then E1 of the next season; P+/P- and the autoplay work. A
// special of the own card: in a playlist of the specials out (specials of the movie).
// $ts (TorrServer, torrserver.php): array('url' => stream URL, 'eps' =>
// episode => URL of the other episodes of the season in the pack, 'others' =>
// season => episode => URL of the other seasons in it); with the markers of
// the settings off those go to the playlist as they are, on - lazy: a vod_play
// of its own gives each its markers (mel_next).
// $lazy: a lazy episode under the player (mel_next), a placeholder gets its
// dialog there. $pre: mel_precheck() of the row's URL already done. $from: rid
// of the screen under the player the caller notes (mel_playing; '' none: "Continue"),
// for the start by "Via <service>" of that dialog (mel_pre_failed).
// To the shell only as a reply of handle_user_input: mel_pf_check wraps it in pf_check where the shell needs it (main.php call_plugin).
/**
 * @param MelState $st
 * @param MelRow $r
 * @param int $pos
 * @param array{url: string, eps: array<int, string>, others: array<int, array<int, string>>}|null $ts
 * @param bool $lazy
 * @param MelPrecheck|null $pre
 * @param string $from
 * @return MelAction
 */
function mel_play($st, $r, $pos, $ts = null, $lazy = false, $pre = null, $from = '')
{
    $mv = $st['movie'];
    $s = $st['s'];
    $e = $st['e'];
    $keep = Mel::$keep_rel;
    Mel::$keep_rel = false;
    // A file cached on several services: the copy is chosen now, the main
    // service may have changed since the list (the page) - the release of a
    // file of several ones too (mel_row_pick_auto), but not one chosen
    // explicitly (mel_alt_start: $keep); "Via <service>" may have been
    // chosen: its release and its copy (mel_via_svc). With $pre the copy is
    // chosen already: a row not cached, or a fallback link.
    if (!$ts && !$pre)
    {
        $via = mel_via_svc($mv, $r);
        if ($via !== '')
            $r = mel_row_pick($r, $via);
        else
            $r = $keep ? mel_row_pick($r, Mel::$settings['debrid_main']) : mel_row_pick_auto($r, Mel::$settings['debrid_main']);
    }
    $url = $ts ? $ts['url'] : $r['url'];
    // The playback mode, not aio_mode (MEL_MODE_DEBRID): 'debrid' or 'ts'.
    $mode = $ts ? 'ts' : 'debrid';
    // A Debrid placeholder video (not cached, a limit), linked, would put
    // its progress on the card: it is not played at all. A redirect to the
    // Debrid CDN means the file is ready: linked whatever "cached" says.
    // Else linked only if cached; unknown status (null) is not. TorrServer
    // has no placeholder.
    $ready = false;
    if (!$ts && preg_match('~^https?://~i', $url))
    {
        if (!$pre)
            $pre = mel_precheck($url);
        // Refused, the same file from other add-ons: their links tried in a window (fallback.php). Under the player too
        // (a lazy episode, mel_next; a row not cached with its placeholder of mel_deb_precheck among them): the window
        // over the player, as its dialogs - the reply kept on r25 (mel_lazy_url), the reply of next below.
        $links = mel_fb_refused($pre) ? mel_fb_links($r) : array();
        if ($links)
            return mel_fb_open($st, $r, $pos, $lazy, $pre, $links, $from);
        if ($pre['class'] === 'placeholder')
            return mel_pre_failed($st, $r, $pos, $lazy, $pre, $from);
        if ($pre['class'] === 'stream')
        {
            $url = $pre['url'];
            $ready = true;
        }
    }
    // The key of the release in the uid and wh_release: the infoHash, else that of mel_nf_key (Debrid only: none through TorrServer).
    $rel = $ts ? $r['hash'] : mel_row_rel($r);
    $linked = $mv['dune_id'] !== '' && $rel !== '' && ($ts || $ready || $r['cached'] === true);
    $seasons = $mv['seasons'];
    $sp = isset($mv['specials']) ? $mv['specials'] : array();
    $season = $linked && $e > 0 && (!mel_wh_main_season($s) ? in_array($e, $sp, true) && count($sp) <= MEL_EPISODES_MAX :
        isset($seasons[$s]) && $e <= $seasons[$s] && $seasons[$s] <= MEL_EPISODES_MAX) && mel_rel_key_ok($rel);
    $others = $ts ? $ts['others'] : array();
    $plan = $season ? mel_play_plan($seasons, $s, $others, $sp) : array();
    if (count($plan) > MEL_EPISODES_MAX)
    {
        $others = array();
        $plan = mel_play_plan($seasons, $s, $others, $sp);
    }
    // A playlist of several: the title in vod_info, "S2 E4 · <episode>" in its items.
    $list = count($plan) > 1;
    // TorrServer: its URLs to the player with the login of the settings (mel_ts_player_url), the markers read as they are.
    // A file of the CDN of Debrid: on a Realtek box with the suffix of ExoPlayer or through the local proxy
    // (mel_px_play_url), the markers read the link. The precheck unclear: the link of the row, on a Realtek box with
    // the suffix of ExoPlayer (mel_px_unclear).
    $auth = $ts ? Mel::$settings['ts_auth'] : '';
    $play = $ready ? mel_px_play_url($url) : ($ts || !$pre ? mel_ts_player_url($url, $auth) :
        mel_px_unclear($url, isset($pre['why']) ? $pre['why'] : $pre['class']));
    $ser = mel_vod_item($mv, $s, $e, $play, $linked ? $rel : '', $list);
    if ($e > 0)
    {
        // A stream to read only when it is a file: the CDN of Debrid or TorrServer, its URL with &play (else no stream).
        $mk = mel_markers($mv['imdb'], $s, $e, mel_row_duration($r), $ts || $ready ? $url : '', $auth);
        if ($mk)
            $ser[PluginVodSeriesInfo::markers] = $mk;
        mel_cw_note($ser, $mk, $mv['dune_id'], $s, $e);
    }
    $series = array($ser);
    $ndx = 0;
    if ($season)
    {
        $urls = array();
        if ($ts && !Mel::$settings['markers'])
        {
            $urls = $others;
            $urls[$s] = $ts['eps'];
        }
        $series = array();
        foreach ($plan as $n => $p)
        {
            list($q, $i) = $p;
            if ($q === $s && $i === $e)
                $ndx = $n;
            $series[] = $q === $s && $i === $e ? $ser : (isset($urls[$q][$i]) ?
                mel_vod_item($mv, $q, $i, mel_ts_player_url($urls[$q][$i], $auth), $rel, $list) :
                mel_lazy_series($mv, $q, $i, $rel, $list, $mode));
        }
        mel_movie_save($mv, $st['lang']);
    }

    $info = array(
        PluginVodInfo::id => 'aio.' . mel_lpv_key($mv),
        PluginVodInfo::name => $list ? $mv['title'] : mel_ser_name($mv, $s, $e, false),
        // The second line of INFO: the release, as the card names it.
        PluginVodInfo::sub_name => mel_clean($r['label']),
        PluginVodInfo::poster_url => $mv['poster'],
        PluginVodInfo::series => $series,
        PluginVodInfo::initial_series_ndx => $ndx,
        PluginVodInfo::description => mel_info_desc($r, $st['lang']),
        // The fields Online movies always sends (lib/vod/movie.php get_vod_info).
        PluginVodInfo::buffering_ms => 3000,
        PluginVodInfo::keep_playing_on_reenter => true,
        PluginVodInfo::skip_dummy_player_on_error => false);
    // wh_pos is in seconds, as "pos" of the watch history (Online movies
    // multiplies it by 1000 the same way).
    if ($pos > 0)
        $info[PluginVodInfo::initial_position_ms] = $pos * 1000;
    // TorrServer: INFO opens the window of its numbers too. The actions and the
    // timer of the player are built by player_keys.php (the change_behaviour
    // replaces the whole map); ts_info.php gives the map for TorrServer: no
    // other actions here.
    $info += mel_tsi_vod($r, (bool) $ts, $st['lang']);
    if ($linked)
    {
        $info[PluginVodInfo::recent_plugin] = 'shell_ext';
        $info[PluginVodInfo::recent_action_params] = mel_recent_params($mv['dune_id'], $rel, $mode,
            Mel::$settings['prof']);
    }
    // A file cached on several services: which copy plays.
    $copy = !$ts && isset($r['copies'], $r['copy']) ? sprintf(', copy %d of %d: %s', $r['copy'] + 1, count($r['copies']),
        mel_row_svc($r)) : '';
    $resumed = mel_vod_note($info);
    mel_log('play: hash=' . ($r['hash'] !== '' ? $r['hash'] : '-') .
        " s=$s e=$e pos=$pos linked=" . ($linked ? 1 : 0) . ($r['hash'] === '' && $rel !== '' ? " key=$rel" : '') .
        ', playlist ' . count($series) . ($ts ? ', TorrServer' : '') . $copy .
        $resumed);
    return array(
        GuiAction::handler_string_id => PLUGIN_VOD_PLAY_ACTION_ID,
        GuiAction::data => array(PluginVodPlayActionData::vod_info => $info));
}

// The position of a start of the movie or episode of list state $st chosen by the user - a release of the list, through
// TorrServer too, a voice of Lampac, "Another release" - of key $key (the rest of the uid of its item: an infoHash, nf-…,
// lp-…; '' none): the place of the latest record of any source (mel_wh_place; the owner 03.12.2026: another release goes
// on from the same place, no window, as a copy on the disk), 0 when that record is of $key itself - the player offers
// "Continue" for its uid, as before - or watched (marked so after it too). Not the lazy episodes of a playlist, not
// "Continue" (positions of their own). A card of no dune id: no record, 0. One log line, of the record the place is of.
/**
 * @param MelState $st
 * @param string $key
 * @return int
 */
function mel_place($st, $key)
{
    $id = $st['movie']['dune_id'];
    if ($id === '')
        return 0;
    $s = $st['s'];
    $e = $st['e'];
    list($start, $pos, $last, $why) = mel_wh_place($id, $s, $e, $key, null, $st['movie']);
    if ($last === null)
        $of = 'no record';
    else if ($last === '')
        $of = 'a record of another supplier or a file';
    else
        $of = 'the record of ' . (mel_rel_key_ok($last) ? 'a release' : (mel_lp_key_parse($last) ? 'Lampac' :
            (mel_lib_key_ok($last) ? 'the disk' : 'ours'))) . " $last";
    mel_log('place' . ($e >= 1 ? " S{$s}E{$e}" : '') . ": $of, at $pos s" .
        ($why === 'by position' ? ', watched' : ($why === 'marked' ? ', marked watched' : '')) .
        ($start < $pos ? ', its own the latest -> from 0' : ''));
    return $start;
}

// Reply $a of handle_user_input as it goes to the shell: on a known firmware up to r24
// (MEL_FW_PF_CHECK_MAX_R; r22 too) every plugin_vod_play in it (at the top, the post_action of
// close_dialog_and_run, a button of a dialog) runs after the built-in pf_check, as the card of the
// Dune does before a supplier (movie_screen.php of shell_ext r22 and r24): plugin_name ours, no
// error_action. Else (r25 and on, an unknown firmware, an API without run_builtin) $a as it is.
// Here and not in mel_play/mel_ct_clip: their callers look at the vod_play itself.
/**
 * @param mixed $a
 * @return mixed
 */
function mel_pf_check($a)
{
    $r = mel_fw_r();
    return is_array($a) && $r > 0 && $r <= MEL_FW_PF_CHECK_MAX_R && class_exists('RunBuiltinActionData') ?
        mel_pf_wrap($a) : $a;
}

/**
 * @param array<mixed> $a
 * @return array<mixed>
 */
function mel_pf_wrap($a)
{
    if (isset($a[GuiAction::handler_string_id]) && $a[GuiAction::handler_string_id] === PLUGIN_VOD_PLAY_ACTION_ID)
    {
        mel_log('play: pf_check (r' . mel_fw_r() . ')');
        return array(
            GuiAction::handler_string_id => RUN_BUILTIN_ACTION_ID,
            GuiAction::data => array(
                RunBuiltinActionData::builtin_action_id => 'pf_check',
                RunBuiltinActionData::params => array('plugin_name' => MEL_PLUGIN),
                RunBuiltinActionData::post_action => $a,
                RunBuiltinActionData::error_action => null));
    }
    foreach ($a as $k => $v)
    {
        if (is_array($v))
            $a[$k] = mel_pf_wrap($v);
    }
    return $a;
}

// The service of "Via <service>" for row $r of card $mv (Mel::$via) when this release is the chosen one and the row has
// a copy of that service, '' none (else the main Debrid of the settings, mel_main_svc).
/**
 * @param MelMovie $mv
 * @param MelRow $r
 * @return string
 */
function mel_via_svc($mv, $r)
{
    $v = Mel::$via;
    if (!$v || $v['k'] !== $mv['dune_id'] || $v['hash'] !== mel_row_rel($r))
        return '';
    foreach (isset($r['copies']) ? $r['copies'] : array() as $c)
    {
        if ($c['svc'] === $v['svc'])
            return $v['svc'];
    }
    return '';
}

// The service whose copy row $r of card $mv plays: of "Via <service>" of this
// release (Mel::$via) if the row has a copy of it, else the main Debrid of the settings.
/**
 * @param MelMovie $mv
 * @param MelRow $r
 * @return string
 */
function mel_main_svc($mv, $r)
{
    $svc = mel_via_svc($mv, $r);
    return $svc !== '' ? $svc : Mel::$settings['debrid_main'];
}

// Keys of a placeholder another release of the same file may get past (mel_pre_twin): the file
// is not found, gone, archived or blocked in this release. Not a limit, a service down, the key
// or the account, a download to wait for: the same there.
/**
 * @param string $key
 * @return bool
 */
function mel_pre_twin_key($key)
{
    return in_array($key, array('err_pre_no_file', 'err_pre_placeholder', 'err_pre_infringing', 'err_pre_archive'), true);
}

// Characters of the name of an add-on in the text of an error at most (mel_pre_addon): a name that long or shorter stays whole,
// a longer one is cut to them, its "..." among them. For the title of a window of the shell, which does not wrap a
// long one; a dialog of ours wraps the text itself (mel_dialog_lines).
define('MEL_PRE_ADDON', 19);

// Add-on $addon (streamData.addon, the name "Details" shows) as the text of an error names it: one line of valid
// UTF-8 (mel_one_line), nothing invisible at its ends (mel_addon_name), no leading "%" (mel_no_tr_key), cut to
// MEL_PRE_ADDON. JacRed, the add-on built into AIOStreams: AIOStreams gives its links itself, named instead.
// '' - no name left.
/**
 * @param string $addon
 * @return string
 */
function mel_pre_addon($addon)
{
    $name = mel_one_line($addon);
    do
    {
        $was = $name;
        $name = mel_no_tr_key(mel_addon_name($name));
    }
    while ($name !== $was);
    if ($name === '')
        return '';
    if (strcasecmp($name, 'JacRed') === 0)
        $name = 'AIOStreams';
    if (mb_strlen($name, 'UTF-8') > MEL_PRE_ADDON)
        $name = rtrim(mb_substr($name, 0, MEL_PRE_ADDON - 3, 'UTF-8')) . '...';
    return $name;
}

// The text of placeholder key $key with add-on $addon of the row refused named in it (mel_pre_addon): of the general
// placeholder only - the add-on gave it, the Debrid may be fine. Null - another key or no name left: the text of the
// key as it is.
/**
 * @param string $lang
 * @param string $key
 * @param string $addon
 * @return string|null
 */
function mel_pre_named($lang, $key, $addon)
{
    if ($key !== 'err_pre_placeholder')
        return null;
    $name = mel_pre_addon($addon);
    if ($name === '')
        return null;
    return str_replace('{addon}', $name, mel_tr($lang, 'err_pre_placeholder_addon'));
}

// Row $r, row $i of $rows, refused: another release of its file, cached, a URL of Debrid, an infoHash of none of $bad
// (those refused on this start, its own among them) - the first of the other releases of the row (mel_twin_row), else
// the first row of $rows of the same file (mel_twin_same: the size in bytes, the episode and the voices of all the
// releases of each, as the rows of one file are one) -> array(the index of its row, of the release in it: -1 the row as
// it is); array(-1, -1) none. Not one not cached: its check gives "downloading", the chain stops before a cached one.
/**
 * @param list<MelRow> $rows
 * @param int $i
 * @param MelRow $r
 * @param list<string> $bad
 * @return array{int, int}
 */
function mel_pre_twin($rows, $i, $r, $bad)
{
    $top = isset($r['release']) ? $r['release'] : -1;
    foreach (isset($r['releases']) ? $r['releases'] : array() as $k => $x)
    {
        if ($k !== $top && $x['cached'] === true && $x['hash'] !== '' && !in_array($x['hash'], $bad, true) &&
            preg_match('~^https?://~i', $x['url']))
            return array($i, $k);
    }
    foreach ($rows as $n => $x)
    {
        if ($x['cached'] === true && !in_array($x['hash'], $bad, true) && mel_twin_same($r, $x))
            return array($n, -1);
    }
    return array(-1, -1);
}

// The language of a window of list $st: of the list, else (a start of play_action with none) of the shell.
/**
 * @param MelState $st
 * @return string
 */
function mel_st_lang($st)
{
    return $st['lang'] !== '' ? $st['lang'] : mel_catv_lang();
}

// A placeholder of the stream check $pre (class placeholder) of row $r of list
// $st, started at $pos ($lazy: under the player; $from: mel_play). A file cached
// on several services (0.56.0): the service that refused names the dialog, its
// reason under it; a copy of a service not refused on this start yet - the button
// "Via <it>" (mel_pre_via). A reason of mel_pre_twin_key and another release of the
// file in the list (mel_pre_twin, not refused on this start) - the button "From
// another release" (pre_twin, of an episode too: mel_pre_twin_go), after "Via". A button: the start
// kept in Mel::$alt till then (rel: the release of the row refused, tried: the services refused of that release, bad:
// the infoHashes refused, both on this start). A row of one copy without the button: the
// error as before 0.56.0 (mel_error, mel_next_failed); with it, a dialog of the
// same text. Close, under the player "Stop", closes it. Over the list it was started
// from: the dialog of ours (mel_ask), the buttons in a line with their icons.
// refused of $pre: the add-ons that gave no video, the row's first (its fallback links tried, fallback.php) - the line
// «Не отдали видео: …» under the reason; then a row of one copy without the button has a dialog with Close too (mel_ask).
// The language: mel_st_lang.
/**
 * @param MelState $st
 * @param MelRow $r
 * @param int $pos
 * @param bool $lazy
 * @param MelPreFail $pre
 * @param string $from
 * @return MelAction
 */
function mel_pre_failed($st, $r, $pos, $lazy, $pre, $from)
{
    $lang = mel_st_lang($st);
    $ep = mel_se($st['s'], $st['e']);
    $key = $pre['key'];
    $detail = $pre['detail'];
    // The reason as a text where it names the add-on of the row; the key stays the reason (the log, the buttons).
    $named = mel_pre_named($lang, $key, $r['addon']);
    $refused = !empty($pre['refused']) ? mel_fb_refused_line($lang, $pre['refused']) : '';
    $i = mel_row_index($st, $r);
    $copies = isset($r['copies'], $r['copy']);
    $svc = mel_row_svc($r);
    $a = Mel::$alt;
    $same = $a && $a['st']['rid'] === $st['rid'];
    // The release of the row refused (mel_row_release; -1 a row of one): the services refused are of that release.
    $rel = isset($r['release']) ? $r['release'] : -1;
    $tried = $same && $a['i'] === $i && $a['rel'] === $rel ? $a['tried'] : array();
    if (!in_array($svc, $tried, true))
        $tried[] = $svc;
    $bad = $same ? $a['bad'] : array();
    if (!in_array($r['hash'], $bad, true))
        $bad[] = $r['hash'];
    $other = null;
    foreach ($copies ? $r['copies'] : array() as $c)
    {
        if (!$other && $c['svc'] !== '' && !in_array($c['svc'], $tried, true))
            $other = $c;
    }
    // The buttons: a row of the list only (its index kept in Mel::$alt).
    $via = $i >= 0 ? $other : null;
    list($twin, $tk) = $i >= 0 && mel_pre_twin_key($key) ? mel_pre_twin($st['rows'], $i, $r, $bad) : array(-1, -1);
    Mel::$alt = $via || $twin >= 0 ? array('st' => $st, 'i' => $i, 'rel' => $rel, 'pos' => $pos, 'lazy' => $lazy,
        'from' => $from, 'tried' => $tried, 'bad' => $bad, 'twin' => $twin, 'twin_k' => $tk) : null;
    if (!$copies && $twin < 0 && $lazy)
        return mel_next_failed($lang, $ep, $key, $detail, $refused !== '' ? array($refused) : array(), $named);
    if (!$copies && $twin < 0 && $refused === '')
        return mel_error($key, $detail, false, true, $named);
    if (!$copies && $twin < 0)
    {
        // mel_error takes no line more: the same title and log, the dialog with Close.
        mel_log("error: $key" . ($detail !== '' ? " ($detail)" : ''));
        return mel_ask($named !== null ? $named : mel_tr($lang, $key), array($detail), 'k_icon_circle-x', 'err',
            array(mel_btn_close($lang)), $refused);
    }
    $offer = array();
    if ($via)
        $offer[] = "via {$via['svc']}";
    if ($twin >= 0)
        $offer[] = $tk >= 0 ? "release $tk of row $twin" : "row $twin of the same file";
    mel_log("error: $key" . ($detail !== '' ? " ($detail)" : '') . ($copies ? sprintf(', copy %d of %d: %s',
        $r['copy'] + 1, count($r['copies']), $svc) : '') . ", row $i -> dialog, " .
        ($offer ? implode(', ', $offer) . ' offered' : 'no other copy left'));
    // $own picks the set of the buttons, not the look of the window (that is of mel_dlg_of: the dialog of ours over a
    // screen of ours, else the window of the shell). A start from the list on screen ($from its rid): the buttons are
    // own inputs of the list (gc_via, gc_twin), run after the close of the window (mel_ask). Else - under the player,
    // "Continue" with no list under it - those pressed while the window is open (pre_via, pre_twin).
    $own = !$lazy && $from !== '' && $from === $st['rid'];
    $bs = array();
    if ($via)
        $bs[] = mel_btn(str_replace('{svc}', $via['service'] !== '' ? $via['service'] : $via['svc'], mel_tr($lang, 'pre_via')),
            'k_icon_zap', mel_gc_act($own ? 'gc_via' : 'pre_via', $st['rid'], array('i' => strval($i), 'svc' => $via['svc'])));
    if ($twin >= 0)
        $bs[] = mel_btn(mel_tr($lang, 'pre_twin'), 'k_icon_film',
            mel_gc_act($own ? 'gc_twin' : 'pre_twin', $st['rid'], array('i' => strval($i), 'j' => strval($twin)) +
            ($tk >= 0 ? array('k' => strval($tk)) : array())));
    // The title and the paragraphs under it. Several copies: the service that refused, its reason, the detail; one
    // copy: the title of its error (mel_error), its detail.
    $title = $named !== null ? $named : mel_tr($lang, $key);
    $parts = array($detail);
    if ($copies)
    {
        $parts = array($title, $detail);
        $title = str_replace('{svc}', $r['service'] !== '' ? $r['service'] : $svc, mel_tr($lang, 'pre_svc_failed'));
    }
    // The add-ons that refused: a paragraph of its own in the dialog of ours, the last lines in that of the shell.
    if ($own)
    {
        $bs[] = mel_btn_close($lang);
        return mel_ask($title, $parts, 'k_icon_circle-x', 'err', $bs, $refused !== '' ? $refused : null);
    }
    if ($refused !== '')
        $parts[] = $refused;
    list($lines) = mel_msg_parts($parts);
    $buttons = array();
    foreach ($bs as $b)
        $buttons[$b['label']] = $b['act'];
    if ($lazy)
    {
        $buttons[mel_tr($lang, 'next_stop')] = mel_input('next_stop');
        // Under the title of the episode: the title of the error its first line.
        return mel_dialog(mel_tr($lang, 'next_failed', $ep),
            array_merge($copies ? array($title) : mel_dialog_lines($title), $lines), $buttons);
    }
    $buttons[mel_tr($lang, 'close')] = mel_close_and(null);
    return mel_dialog($title, $lines, $buttons);
}

// The index of row $r (a copy of it too, mel_row_pick) in the rows of list $st, by its ord; -1 none.
/**
 * @param MelState $st
 * @param MelRow $r
 * @return int
 */
function mel_row_index($st, $r)
{
    $i = -1;
    foreach ($st['rows'] as $n => $x)
    {
        if ($x['ord'] === $r['ord'])
            $i = $n;
    }
    return $i;
}

// Index $k of input $in of a dialog of mel_pre_failed ("0".."9999") -> it, -1 junk.
/**
 * @param stdClass $in
 * @param string $k
 * @return int
 */
function mel_alt_idx($in, $k)
{
    return isset($in->$k) && is_string($in->$k) && preg_match('/^[0-9]{1,4}$/D', $in->$k) ? intval($in->$k) : -1;
}

// Mel::$alt if input $in (rid, i: the row refused) is of its dialog, else null.
/**
 * @param stdClass $in
 * @return MelAlt|null
 */
function mel_alt_of($in)
{
    $a = Mel::$alt;
    return $a && isset($in->rid) && $in->rid === $a['st']['rid'] && mel_alt_idx($in, 'i') === $a['i'] ? $a : null;
}

// The start of row $r (row $sel of list $st, -1 none) of a list kept for a later input (Mel::$alt, Mel::$fb) as from
// that list: the pair of its profiles, mel_play ($pos, $lazy, $pre, $from as there); played - the states of a refusal
// gone (Mel::$alt, Mel::$fb), noted as the caller of the first start would (mel_playing: $from).
/**
 * @param MelState $st
 * @param MelRow $r
 * @param int $sel
 * @param int $pos
 * @param bool $lazy
 * @param MelPrecheck|null $pre
 * @param string $from
 * @return MelAction
 */
function mel_kept_start($st, $r, $sel, $pos, $lazy, $pre, $from)
{
    // The list of the start, not always the one on screen (mel_op_of_screen): the pair of its profiles (spec v2 §1.9).
    mel_op_use($st['prof'], $st['lp_prof']);
    $act = mel_play($st, $r, $pos, null, $lazy, $pre, $from);
    if ($act[GuiAction::handler_string_id] === PLUGIN_VOD_PLAY_ACTION_ID)
    {
        Mel::$alt = null;
        Mel::$fb = null;
        // The list on screen, if it is that one: its cursor now.
        mel_playing($from, Mel::$state && Mel::$state['rid'] === $st['rid'] ? Mel::$state : $st, $sel);
    }
    return $act;
}

// The start of row $sel of the list of Mel::$alt $a (a button of the dialog of mel_pre_failed) - $row in its place, if
// given (another release of it on top, mel_row_release): mel_kept_start (mel_playing: row $sel of the list as it is).
/**
 * @param MelAlt $a
 * @param int $sel
 * @param stdClass $in
 * @param MelRow|null $row
 * @return MelAction
 */
function mel_alt_start($a, $sel, $in, $row = null)
{
    $st = $a['st'];
    Mel::$keep_rel = $row !== null;
    return mel_alt_reply($in, mel_kept_start($st, $row ? $row : $st['rows'][$sel], $sel, $a['pos'], $a['lazy'], null,
        $a['from']));
}

// Reply $a to input $in of a button of the dialog of mel_pre_failed: a button of the window of the shell (pre_via,
// pre_twin) is pressed while it is open - the window closed, then $a; one of the list (gc_via, gc_twin) comes after
// the close of its window - $a as it is (an error or a dialog over the list again: the dialog of ours, mel_dlg_of).
/**
 * @param stdClass $in
 * @param MelAction $a
 * @return MelAction
 */
function mel_alt_reply($in, $a)
{
    return isset($in->control_id) && strpos($in->control_id, 'gc_') === 0 ? $a : mel_close_and($a);
}

// "Via <service>" of the dialog of mel_pre_failed (rid, i: the row, svc: the
// service of its copy): the start again on that copy of the release refused (rel of Mel::$alt on top,
// mel_row_release; Mel::$via: the next episodes of the release too), mel_alt_start. Not the dialog of Mel::$alt
// (another start since, a php_server restart), a service refused already: "the
// list expired".
/**
 * @param stdClass $in
 * @return MelAction
 */
function mel_pre_via($in)
{
    $a = mel_alt_of($in);
    $svc = isset($in->svc) && is_string($in->svc) ? $in->svc : '';
    $row = $a ? mel_row_release($a['st']['rows'][$a['i']], $a['rel']) : null;
    $ok = false;
    foreach ($row && isset($row['copies']) && !in_array($svc, $a['tried'], true) ? $row['copies'] : array() as $c)
        $ok = $ok || $c['svc'] === $svc;
    if (!$a || !$row || !$ok)
    {
        mel_log('via: not the dialog of the last start, nothing');
        return mel_alt_reply($in, mel_error('err_list_expired'));
    }
    $st = $a['st'];
    Mel::$via = array('k' => $st['movie']['dune_id'], 'hash' => mel_row_rel($row), 'svc' => $svc);
    mel_log(sprintf('via: %s, row %d: %s refused, %s chosen', mel_ep_tag($st), $a['i'], implode(', ', $a['tried']), $svc));
    return mel_alt_start($a, $a['i'], $in, $row);
}

// "The same episode from another release" of the dialog of mel_pre_failed (rid, i: the
// row refused, j: the row offered, k: the release of it, none - the row as it is; mel_pre_twin): the start of row j
// (with release k on top, mel_row_release) as from the list
// (the main Debrid, its stream check), mel_alt_start. Refused too: its dialog, the infoHashes
// refused on this start kept (Mel::$alt). Not the dialog of Mel::$alt: "the list expired".
/**
 * @param stdClass $in
 * @return MelAction
 */
function mel_pre_twin_go($in)
{
    $a = mel_alt_of($in);
    $j = mel_alt_idx($in, 'j');
    // No k: -1; junk: -2, never that of a dialog.
    $k = isset($in->k) ? mel_alt_idx($in, 'k') : -1;
    if (isset($in->k) && $k < 0)
        $k = -2;
    if (!$a || $j < 0 || $j !== $a['twin'] || $k !== $a['twin_k'] || !isset($a['st']['rows'][$j]))
    {
        mel_log('twin: not the dialog of the last start, nothing');
        return mel_alt_reply($in, mel_error('err_list_expired'));
    }
    // "Via" chosen for the release refused dropped on purpose: row j is of another
    // release, the main Debrid (mel_main_svc takes Via for a row of its hash only anyway).
    Mel::$via = null;
    $row = mel_row_release($a['st']['rows'][$j], $k);
    mel_log(sprintf('twin: %s, row %d refused, %s chosen', mel_ep_tag($a['st']), $a['i'],
        $k >= 0 ? "release $k of row $j" : "row $j of the same file"));
    // A start from the list on screen: row j from the place, as a release chosen there (mel_place). Under the player (a
    // lazy episode) and of "Continue" (no list): the position of that start.
    if (!$a['lazy'] && $a['from'] !== '')
        $a['pos'] = mel_place($a['st'], mel_row_rel($row));
    return mel_alt_start($a, $j, $in, $row);
}

// --- Time of the operation: handle_user_input and play_action have 60 s;
// the requests before the player (the stream check, the markers of
// segments.php) get what is left of this many seconds since Mel::$t0.
define('MEL_OP_BUDGET', 55);

// Seconds for a request of $what (a log prefix): what is left of the
// operation, at most $cap (all of it outside an operation), whole -> that, or
// 0 when it is under $min (logged: skipped).
/**
 * @param int $cap
 * @param int $min
 * @param string $what
 * @return int
 */
function mel_op_total($cap, $min, $what)
{
    $left = Mel::$t0 > 0 ? MEL_OP_BUDGET - (microtime(true) - Mel::$t0) : $cap;
    $total = (int) min($cap, floor($left));
    if ($total >= $min)
        return $total;
    mel_log(sprintf('%s: skipped, the operation took %.1f s', $what, MEL_OP_BUDGET - $left));
    return 0;
}

// --- Stream check before the player: one GET of the row's URL, no
// redirects followed. Debrid add-ons redirect to the CDN of the service when
// the file is ready, else to a placeholder video of their own host:
// AIOStreams /static/<file>.mp4, Torrentio /videos/<file>.mp4, MediaFusion
// /static/exceptions/<file>.mp4, StremThru /v0/store/_/static/<file>.mp4.
// The add-ons of ElfHosted redirect to slate.elfhosted.com instead, the
// reason in its title and body. Comet sends its placeholder as the body: 200,
// a video/* type (not an HLS playlist) and a Content-Length under 1 MB, no
// film is that small; the reason by the size of its video (mel_pre_comet).
// The keys err_pre_* of a placeholder (mel_pre_class, mel_pre_comet,
// mel_pre_file, mel_pre_slate): a new key - decide whether it needs the button
// "The same episode from another release", in mel_pre_twin_key.

define('MEL_PRE_CONNECT', 5);
define('MEL_PRE_TOTAL', 30);
// The check gets what is left of MEL_OP_BUDGET, nothing below this.
define('MEL_PRE_MIN', 3);
// A longer Location is not taken for a stream URL.
define('MEL_PRE_LOC_MAX', 4096);
// A 200 video body shorter than this is a placeholder.
define('MEL_PRE_BODY_MAX', 1048576);

// HTTP code $code, Location $loc, Content-Type $type and Content-Length
// $len (-1: none) of stream URL $url -> array('class' => 'stream' (with
// 'url' => the Location), 'placeholder' (with 'key' and 'detail' of its
// message, 'note' for the log) or 'unclear' (with 'why')). Only an absolute
// http(s) Location of another host, not the slate, not an archive, is a stream.
/**
 * @param string $url
 * @param int $code
 * @param string $loc
 * @param string $type
 * @param int $len
 * @return MelPrecheck
 */
function mel_pre_class($url, $code, $loc, $type, $len)
{
    if ($code === 200 && $len > 0 && $len < MEL_PRE_BODY_MAX)
    {
        $t = strtolower(trim(preg_replace('/;.*$/s', '', $type)));
        // Not an HLS playlist: small, yet a stream. Comet: the reason is not in the headers.
        if (substr($t, 0, 6) === 'video/' && strpos($t, 'mpegurl') === false)
            return mel_pre_comet($t, $len);
    }
    if ($code < 300 || $code > 399 || $loc === '')
        return array('class' => 'unclear', 'why' => "HTTP $code" . ($code >= 300 && $code <= 399 ? ', no Location' : ''));
    // The slate before the limits of a stream URL: a long one is still a placeholder.
    $p = preg_match('~^https?://~i', $loc) ? parse_url($loc) : false;
    if (is_array($p) && isset($p['host']) && strtolower($p['host']) === 'slate.elfhosted.com' &&
        !isset($p['user']) && !isset($p['pass']))
        return mel_pre_slate(isset($p['query']) ? $p['query'] : '');
    if (strlen($loc) > MEL_PRE_LOC_MAX || preg_match('/[^\x21-\x7e]/', $loc))
        return array('class' => 'unclear', 'why' => "HTTP $code, Location not a URL");
    $self = strtolower(strval(parse_url($url, PHP_URL_HOST)));
    if (preg_match('~^[a-z][a-z0-9+.\-]*:~i', $loc))
    {
        $p = parse_url($loc);
        if (!preg_match('~^https?://~i', $loc) || !is_array($p) || !isset($p['host']) || $p['host'] === '' ||
            isset($p['user']) || isset($p['pass']))
            return array('class' => 'unclear', 'why' => "HTTP $code, Location not http(s)");
        $host = strtolower($p['host']);
        $path = isset($p['path']) ? $p['path'] : '';
        if ($host !== $self)
        {
            // Real-Debrid gives some releases as one archive, the player can't open it.
            if (preg_match('/\.(rar|zip)$/iD', urldecode($path), $m))
                return array('class' => 'placeholder', 'key' => 'err_pre_archive', 'detail' => '',
                    'note' => 'archive .' . strtolower($m[1]) . " -> $host");
            return array('class' => 'stream', 'url' => $loc, 'host' => $host);
        }
    }
    else if (substr($loc, 0, 2) === '//')
        return array('class' => 'unclear', 'why' => "HTTP $code, Location not http(s)");
    else
        $path = preg_replace('/[?#].*$/s', '', $loc);
    if (preg_match('~(?:^|/)(?:static|videos)/(?:.*/)?([^/]+\.mp4)$~i', $path, $m))
        return mel_pre_file($m[1]);
    return array('class' => 'unclear', 'why' => "HTTP $code, same host, not a placeholder");
}

// Content-Length $len of a 200 body of video type $t (lower case, no
// parameters) -> its placeholder: of the reason of the placeholder video of
// Comet of this size, else the general one with the size. Sizes of
// comet/assets/status_videos (g0ldyy/comet a3b75ec, 18.11.2026); Comet sends
// the video of the first code of the error it has, else UNKNOWN. A size of
// several videos is one file under several names: 414298 (MAGNET_MUST_BE_PREMIUM,
// MUST_BE_PREMIUM, PAYMENT_REQUIRED: all "premium needed") is the account. Not
// here: 410511 and 416584 (names of other reasons, UNAVAILABLE_FOR_LEGAL_REASONS
// among them) and DEBRID_SYNC_* (not a refusal). The general key: a reason the
// viewer can do nothing about but another release.
/**
 * @param string $t
 * @param int $len
 * @return array{class: 'placeholder', key: string, detail: string, note: string}
 */
function mel_pre_comet($t, $len)
{
    static $keys = array(
        'err_pre_no_file' => array(400976 => 'GONE', 405654 => 'LINK_OFFLINE'),
        // PROXY_LIMIT_REACHED: the limit of streams of the proxy of Comet itself
        // per IP (comet/services/streaming/manager.py), not of the Debrid account; rare.
        'err_pre_limit' => array(408922 => 'MONTHLY_LIMIT', 415250 => 'STORE_LIMIT_EXCEEDED',
            416002 => 'FREE_TRIAL_LIMIT_REACHED', 416056 => 'COOLDOWN_LIMIT', 417188 => 'ACTIVE_LIMIT',
            419051 => 'TOO_MANY_REQUESTS', 434596 => 'PROXY_LIMIT_REACHED'),
        'err_pre_downloading' => array(433923 => 'MEDIA_NOT_CACHED_YET'),
        'err_pre_down' => array(415159 => 'SERVICE_UNAVAILABLE', 413419 => 'STORE_SERVER_DOWN',
            422926 => 'BAD_GATEWAY', 416182 => 'INTERNAL_SERVER_ERROR'),
        'err_pre_account' => array(406404 => 'AUTH_BAD_APIKEY', 406636 => 'AUTH_BLOCKED',
            407336 => 'AUTH_USER_BANNED', 406089 => 'ACCOUNT_INVALID', 409851 => 'AUTH_MISSING_APIKEY',
            410052 => 'AUTH_ERROR', 409719 => 'EXPIRED_TOKEN', 411630 => 'BAD_TOKEN', 411119 => 'UNAUTHORIZED',
            412188 => 'INVALID_ACCOUNT_OR_PASSWORD', 416228 => 'NO_AUTH', 407389 => 'INVALID_CLIENT',
            408125 => 'UNAUTHORIZED_CLIENT', 403784 => 'PLAN_RESTRICTED_FEATURE', 414298 => 'MUST_BE_PREMIUM'),
        // NOT_FOUND: TorBox through StremThru gave it for a file the release has,
        // the link not given for a while; not "no file".
        'err_pre_placeholder' => array(421667 => 'UNKNOWN', 413778 => 'NOT_FOUND', 417231 => 'BAD_REQUEST',
            420256 => 'CONFLICT', 415943 => 'METHOD_NOT_ALLOWED', 402648 => 'NOT_IMPLEMENTED',
            416790 => 'UNSUPPORTED_MEDIA_TYPE', 416961 => 'UNPROCESSABLE_ENTITY', 409183 => 'STORE_NAME_INVALID',
            419446 => 'STORE_MAGNET_INVALID', 414378 => 'FORBIDDEN', 414436 => 'LOCKED'));
    $note = mel_cut(preg_replace('/[^\x21-\x7e]+/', '', $t), 60) . " $len bytes";
    foreach ($keys as $key => $sizes)
    {
        if (isset($sizes[$len]))
            return array('class' => 'placeholder', 'key' => $key, 'detail' => '', 'note' => "$note, Comet {$sizes[$len]}");
    }
    return array('class' => 'placeholder', 'key' => 'err_pre_placeholder',
        'detail' => sprintf('HTTP 200, %d KB', max(1, round($len / 1024))), 'note' => $note);
}

// Name $file of a placeholder video of the add-on -> its placeholder.
/**
 * @param string $file
 * @return array{class: 'placeholder', key: string, detail: string, note: string}
 */
function mel_pre_file($file)
{
    $f = strtolower($file);
    // MediaFusion: content_infringing.mp4, Torrentio: failed_infringement_v3.mp4,
    // StremThru: 451.mp4, AIOStreams: unavailable_for_legal_reasons.mp4.
    if (strpos($f, 'infring') !== false || strpos($f, 'legal') !== false || $f === '451.mp4')
        $key = 'err_pre_infringing';
    // AIOStreams: downloading.mp4, MediaFusion: torrent_not_downloaded.mp4.
    else if (strpos($f, 'downloading') !== false || strpos($f, 'not_downloaded') !== false)
        $key = 'err_pre_downloading';
    // Torrentio: failed_rar_v3.mp4, AIOStreams: archive_only.mp4 (TorBox keeps the release as one archive).
    else if (strpos($f, 'failed_rar') !== false || strpos($f, 'archive') === 0)
        $key = 'err_pre_archive';
    // AIOStreams: no_matching_file.mp4.
    else if (strpos($f, 'no_matching_file') !== false)
        $key = 'err_pre_no_file';
    // Torrentio: limits_exceeded_v2.mp4, StremThru: store_limit_exceeded.mp4,
    // AIOStreams: 429.mp4 (the limit of TorBox).
    else if (strpos($f, 'limit') !== false || $f === '429.mp4')
        $key = 'err_pre_limit';
    else
        $key = 'err_pre_placeholder';
    $name = mel_cut($file, 100);
    return array('class' => 'placeholder', 'key' => $key, 'detail' => $key === 'err_pre_placeholder' ? $name : '',
        'note' => $name);
}

// Query of a slate.elfhosted.com Location -> its placeholder: infringing when
// title or body tell of a refusal as infringing / for legal reasons, else by
// the title: a limit, downloading, else the general one with the title
// (printable, no leading "%" (mel_no_tr_key), cut). Not its query
// in the note: sig and ts. Not parse_str: magic quotes.
/**
 * @param string $query
 * @return array{class: 'placeholder', key: string, detail: string, note: string}
 */
function mel_pre_slate($query)
{
    $q = array('title' => '', 'body' => '');
    foreach (explode('&', $query) as $kv)
    {
        $kv = explode('=', $kv, 2);
        if (isset($kv[1]) && isset($q[$kv[0]]) && $q[$kv[0]] === '')
            $q[$kv[0]] = urldecode($kv[1]);
    }
    $why = $q['title'] . ' ' . $q['body'];
    $title = preg_replace('/[\x00-\x20\x7f]+/', ' ', $q['title']);
    if (!preg_match('//u', $title))
        $title = preg_replace('/[\x80-\xff]+/', '', $title);
    $title = mel_cut(rtrim(mel_no_tr_key($title)), 100);
    // AIOStreams: "Debrid limit reached", "Proxy limit reached", "Too many
    // requests"; MediaFusion "Still downloading", AIOStreams "Still caching"
    // (not "download": AIOStreams "Download failed").
    if (stripos($why, 'infring') !== false || stripos($why, 'legal reason') !== false)
        $key = 'err_pre_infringing';
    else if (stripos($title, 'limit reached') !== false || stripos($title, 'too many requests') !== false)
        $key = 'err_pre_limit';
    else if (stripos($title, 'downloading') !== false || stripos($title, 'caching') !== false)
        $key = 'err_pre_downloading';
    else
        $key = 'err_pre_placeholder';
    return array('class' => 'placeholder', 'key' => $key,
        'detail' => $key === 'err_pre_placeholder' ? ($title !== '' ? $title : 'slate') : '',
        'note' => 'slate: ' . ($title !== '' ? $title : '-'));
}

// The check of stream URL $url, $total s at most (and what is left of the operation) -> mel_pre_class(), logged. The
// prefix "curl N:" / "HTTP N" of the why of unclear is read by mel_fb_refused (fallback.php): change it only with it.
/**
 * @param string $url
 * @param int $total
 * @return MelPrecheck
 */
function mel_precheck($url, $total = MEL_PRE_TOTAL)
{
    $total = mel_op_total($total, MEL_PRE_MIN, 'precheck');
    if ($total === 0)
        return array('class' => 'unclear', 'why' => 'no time');
    $t = microtime(true);
    $err = '';
    list($code, $loc, $type, $len) = mel_http_peek($url, $err, min(MEL_PRE_CONNECT, $total), $total);
    $t = microtime(true) - $t;
    $pre = $err !== '' ? array('class' => 'unclear', 'why' => $err) : mel_pre_class($url, $code, $loc, $type, $len);
    // Not the URLs: the row's and the CDN's carry keys and tokens.
    if ($pre['class'] === 'stream')
        mel_log(sprintf('precheck: stream, HTTP %d -> %s, %.2f s', $code, $pre['host'], $t));
    else if ($pre['class'] === 'placeholder')
        mel_log(sprintf('precheck: placeholder, HTTP %d, %s, %.2f s', $code, $pre['note'], $t));
    else
        mel_log(sprintf('precheck: unclear (%s), %.2f s', $pre['why'], $t));
    return $pre;
}

// --- Back from the player to the list screen.

// Playback of row $sel of list state $st; $from: rid of the screen under the player. $sel -1: the release is not in the
// list (mel_finish_list of a pack: the new list has no row of it); its readers take the row by isset.
/**
 * @param string $from
 * @param MelState $st
 * @param int $sel
 * @return void
 */
function mel_playing($from, $st, $sel)
{
    Mel::$playing = array('from' => $from, 'st' => $st, 'sel' => $sel);
}

// vod_info $info of a playlist (mel_play, mel_lpv_ep_play, mel_lib_play) -> why its start resumes (Mel::$vod):
// 'a position' of Melange (initial_position_ms: "Continue" of a record), 'a record not watched' - the shell offers
// "Continue" for the uid of its item (mel_wh_resumes); else ''. Only when an item next to the start (after it, or
// before it for P-) is lazy and may get its URL (MEL_FW_NEXT_URL_R): a ready one (the pack of TorrServer, its markers
// off) is no question to Melange, the history not read for it. Ready items carry no closing credits: there are ready
// ones only with the markers off, so no item of their playlist has them, and 'credits' of Mel::$vod (kept until a new
// vod_play, not moved on by the ready items the shell plays) is right for them too.
/**
 * @param array<string, mixed> $info
 * @return string
 */
function mel_resumed($info)
{
    $series = $info[PluginVodInfo::series];
    $ndx = $info[PluginVodInfo::initial_series_ndx];
    $lazy = false;
    foreach (array($ndx - 1, $ndx + 1) as $i)
        $lazy = $lazy || (isset($series[$i]) && $series[$i][PluginVodSeriesInfo::playback_url_is_stream_url] === false);
    if (mel_fw_r() < MEL_FW_NEXT_URL_R || !$lazy)
        return '';
    if (isset($info[PluginVodInfo::initial_position_ms]) && $info[PluginVodInfo::initial_position_ms] > 0)
        return 'a position';
    $ser = $series[$ndx];
    return isset($ser[PluginVodSeriesInfo::recent_uid]) && mel_wh_resumes($ser[PluginVodSeriesInfo::recent_uid]) ?
        'a record not watched' : '';
}

// vod_info $info of a playlist -> Mel::$vod of it: why its start resumes (mel_resumed), whether its start item has
// closing credits (mel_credits).
/**
 * @param array<string, mixed> $info
 * @return MelVod
 */
function mel_vod($info)
{
    return array('resumed' => mel_resumed($info),
        'credits' => mel_credits($info[PluginVodInfo::series][$info[PluginVodInfo::initial_series_ndx]]));
}

// The start of vod_info $info (mel_play, mel_lpv_ep_play, mel_lib_play) noted in Mel::$vod (mel_vod) -> ", resumed:
// <why>" for the line of the start, ''. Under mel_lazy_url (Mel::$vod false) not noted: the URL of the item drops the
// vod_play, the old way notes it there (mel_vod_of) - no reading of the history on every lazy episode.
/**
 * @param array<string, mixed> $info
 * @return string
 */
function mel_vod_note($info)
{
    if (Mel::$vod === false)
        return '';
    Mel::$vod = mel_vod($info);
    return Mel::$vod['resumed'] !== '' ? ', resumed: ' . Mel::$vod['resumed'] : '';
}

// Reply $r of the handler of a lazy episode that goes to the shell as a new start (mel_lazy_url: the old way, a stop
// and a new start) noted in Mel::$vod: a vod_play - as mel_vod_note; else (a dialog) not resumed, no credits.
// -> why its start resumes, ''.
/**
 * @param mixed $r
 * @return string
 */
function mel_vod_of($r)
{
    $v = is_array($r) && isset($r[GuiAction::handler_string_id]) &&
        $r[GuiAction::handler_string_id] === PLUGIN_VOD_PLAY_ACTION_ID ? $r[GuiAction::data][PluginVodPlayActionData::vod_info] : null;
    Mel::$vod = $v ? mel_vod($v) : array('resumed' => '', 'credits' => false);
    return Mel::$vod['resumed'];
}

// Item $ser of a vod_info or a URL of a lazy episode -> whether its markers have closing credits (the shell moves on
// from it by them: its button "Next episode", its timer).
/**
 * @param array<string, mixed> $ser
 * @return bool
 */
function mel_credits($ser)
{
    if (!defined('PluginVodSeriesInfo::markers') || !defined('STREAM_MARKER_CLOSING_CREDITS') ||
        !isset($ser[PluginVodSeriesInfo::markers]) || !is_array($ser[PluginVodSeriesInfo::markers]))
        return false;
    foreach ($ser[PluginVodSeriesInfo::markers] as $m)
    {
        if ($m[StreamMarker::type] === STREAM_MARKER_CLOSING_CREDITS)
            return true;
    }
    return false;
}

// "S01E05", or "movie".
/**
 * @param MelState $st
 * @return string
 */
function mel_ep_tag($st)
{
    return $st['e'] > 0 ? sprintf('S%02dE%02d', $st['s'], $st['e']) : 'movie';
}

// menu_playback_finish of a live list screen. Only after a real stop, not a
// restart of the player (the flag, as Online movies has it on its screens).
/**
 * @param string $rid
 * @return MelAction
 */
function mel_finish_act($rid)
{
    $a = mel_gc_act('finish', $rid);
    $a[GuiAction::flags] = GUI_ACTION_FLAG_SKIP_ON_PLAY_RESTART;
    return $a;
}

// Back from the player to list screen $in->rid. If lazy episodes moved on
// (another episode of the same release played last), the screen is replaced
// by the list of that episode, cursor on the release: a new rid, so the old
// screen, if the shell keeps it, only says "outdated". Same episode: the
// shell keeps the screen and its cursor; only the progress bar of the
// release played may change (mel_gc_bar_update). The rows are those of "next", no
// request; of a state of one row (mel_ts_pack_state), one request of that episode, the release
// gone from it: the line a list opens on. The group of the tier of the new list folded or not as
// on the old screen, unfolded for a release of it (mel_gc_put_cursor).
// JacRed tracks of the old list go over by hash (one release). The tab "TV" built anew (mel_tv_flag) and the main
// screens of the catalog invalidated (mel_catv_after_player): the row "Continue" and the badges are of the history.
// The own cards of the card of the Dune of the list invalidated too (mel_oc_after_stop; also when the list is not that
// of the playback): the finish comes to the top screen only, the card under it would keep its old progress. Before all,
// the episodes stopped in their credits marked watched (mel_cw_apply).
/**
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_finish($in)
{
    // Of the list before mel_finish_list: it may put the state of another list.
    $dune = Mel::$state ? Mel::$state['movie']['dune_id'] : '';
    return mel_oc_after_stop(mel_finish_list($in), $dune);
}

// mel_finish of list $in->rid: the action of its screen.
/**
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_finish_list($in)
{
    $st = Mel::$state;
    // The online list (view_online.php): the bars of its rows.
    if ($st && !empty($st['lp_on']) && isset($st['lp'], $in->rid) && $in->rid === $st['rid'])
        return mel_lpv_finish($st);
    $p = Mel::$playing;
    $rid = mel_in_rid($in);
    if (!$st || $rid !== $st['rid'] || !$p || $p['from'] !== $rid)
    {
        mel_log('finish: not the screen of the playback, nothing to do');
        return null;
    }
    $ns = $p['st'];
    if ($ns['s'] === $st['s'] && $ns['e'] === $st['e'])
    {
        mel_log('finish: ' . mel_ep_tag($st) . ' as the list, screen kept');
        $pr = $ns['rows'];
        return mel_gc_bar_update($st, isset($pr[$p['sel']]) ? mel_row_rel($pr[$p['sel']]) : '');
    }
    $sel = $p['sel'];
    if (isset($ns['pack_only']))
    {
        $hash = mel_row_rel($ns['rows'][$sel]);
        $res = mel_next_fetch($ns['movie']['dune_id'], $ns['s'], $ns['e']);
        if (isset($res['error']))
        {
            mel_log('finish: list ' . mel_ep_tag($st) . ', played ' . mel_ep_tag($ns) . " -> no list: {$res['error']} {$res['detail']}, screen kept");
            return null;
        }
        $ns = $res['st'];
        // The row of the release, -1 none (mel_gc_put_cursor: the line a list opens on).
        $pick = mel_release_pick($ns['rows'], $hash, -1, -1);
        $sel = $pick['ts'];
    }
    $n = count($ns['rows']);
    $ns = mel_gc_put_cursor($ns, $sel, $st);
    $ns['rows'] = mel_carry_tracks($ns['rows'], $st['rows']);
    // The playback goes on from the new screen: if the event came while the
    // player only switched episodes, the next ones still find their screen.
    mel_playing($ns['rid'], $ns, $sel);
    mel_log('finish: list ' . mel_ep_tag($st) . ', played ' . mel_ep_tag($ns) . " -> screen replaced, row $sel of $n");
    return mel_list_replace($ns);
}

// The screen replaced by the one of $media_url: "Back" does not grow; a new
// media_url, so nothing cached of the old one is reused. $erase: screens
// taken off the top of the path first (3: the shell's episodes and seasons
// over the list, mel_chosen).
/**
 * @param string $media_url
 * @param string $caption
 * @param int $erase
 * @return MelAction
 */
function mel_replace_act($media_url, $caption, $erase = 1)
{
    return array(
        GuiAction::handler_string_id => PLUGIN_REPLACE_PATH_ACTION_ID,
        GuiAction::data => array(
            PluginReplacePathActionData::erase_count => $erase,
            PluginReplacePathActionData::elements => array(array(
                PluginPathElement::media_url => $media_url,
                PluginPathElement::caption => $caption,
                PluginPathElement::id => '')),
            // GComps selects by its sel_state ('gc'), not by sel_id.
            PluginReplacePathActionData::sel_id => null,
            PluginReplacePathActionData::post_action => null));
}

// List $ns becomes the live one (Mel::$state), its screen "streams:<rid>"
// replaces the list screen ($erase: as mel_replace_act) - that of the live list, of list $gone not live (its «Обновить»,
// mel_list_reopen) when not ''.
/**
 * @param MelState $ns
 * @param int $erase
 * @param string $gone
 * @return MelAction
 */
function mel_list_replace($ns, $erase = 1, $gone = '')
{
    // In place of the screen of $gone the live list stays under it, as when a list opens (mel_list_set).
    if ($gone !== '')
        mel_list_rec_drop($gone);
    mel_list_set($ns, $gone !== '' ? 'open' : 'replace');
    return mel_replace_act("streams:{$ns['rid']}", mel_ep_name($ns['movie'], $ns['s'], $ns['e']), $erase);
}

// --- Episodes by the left and right keys of the list screen (0.13.0).

// The episode after ($dir 1) or before ($dir -1) S$s E$e by season_numbers,
// as 0.9.0: the next one of the season, else E1 of the nearest later season;
// the one before, else the last of the nearest earlier season. No playlist
// here: no MEL_EPISODES_MAX. An episode past episodes_count (the card lags
// behind a running series) only goes back. A special ($s 0): the one after or
// before it of the specials out $sp (mel_specials_valid), never a season (O5).
// -> array(s, e) or null. Unlike mel_wh_next on purpose: nothing past
// episodes_count or after the last one.
/**
 * @param array<int, int> $seasons
 * @param int $s
 * @param int $e
 * @param int $dir
 * @param list<int> $sp
 * @return array{int, int}|null
 */
function mel_flip_ep($seasons, $s, $e, $dir, $sp = array())
{
    $from = sprintf('S%02dE%02d', $s, $e);
    if (!mel_wh_main_season($s))
    {
        $i = array_search($e, $sp, true);
        if ($i === false || !isset($sp[$i + $dir]))
        {
            mel_log("flip: $from, " . ($i === false ? 'not a special out' : ($dir > 0 ? 'the last' : 'the first') .
                ' special') . ', nothing');
            return null;
        }
        mel_log("flip: $from -> " . sprintf('S00E%02d', $sp[$i + $dir]) . ', specials');
        return array(0, $sp[$i + $dir]);
    }
    if (!isset($seasons[$s]))
    {
        mel_log("flip: $from, no data on season $s in season_numbers, nothing");
        return null;
    }
    if ($e > $seasons[$s] && $dir > 0)
    {
        mel_log("flip: $from, E$e beyond {$seasons[$s]} of season $s, nothing");
        return null;
    }
    if ($dir > 0 ? $e < $seasons[$s] : $e > 1)
    {
        mel_log("flip: $from -> " . sprintf('S%02dE%02d', $s, $e + $dir) . ', same season' .
            ($e > $seasons[$s] ? ", E$e beyond {$seasons[$s]} of season $s" : ''));
        return array($s, $e + $dir);
    }
    $near = null;
    foreach (array_keys($seasons) as $n)
    {
        if ($dir > 0 ? $n > $s && $near === null : $n < $s)
            $near = $n;
    }
    if ($near === null)
    {
        mel_log("flip: $from, " . ($dir > 0 ? 'last' : 'first') . ' episode of the series, nothing');
        return null;
    }
    $ne = $dir > 0 ? 1 : $seasons[$near];
    mel_log("flip: $from -> " . sprintf('S%02dE%02d', $near, $ne) . ', ' . ($dir > 0 ? 'next' : 'previous') . ' season');
    return array($near, $ne);
}

// gc_flip (d = prev|next) of a live list of an episode: the list of the
// episode before or after it replaces the screen, as mel_finish does: "Back"
// goes to the card, the old rid is outdated. Cursor on the release of the
// current row (with the episode first), else on the line a list opens on; the group of the tier as it was.
// An error: a dialog, the screen and the state stay as they were. A list not live: the window "Список устарел"
// (mel_list_gone_key).
/**
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_flip($in)
{
    $st = Mel::$state;
    $d = isset($in->d) && is_string($in->d) ? $in->d : '';
    if (!$st || !isset($in->rid) || $in->rid !== $st['rid'])
    {
        mel_log('flip: not a live list');
        return mel_list_gone_key($in);
    }
    if ($d !== 'prev' && $d !== 'next')
    {
        mel_log('flip: a bad key, nothing');
        return null;
    }
    if ($st['e'] < 1)
    {
        mel_log('flip: a movie, nothing');
        return null;
    }
    $to = mel_flip_ep($st['movie']['seasons'], $st['s'], $st['e'], $d === 'next' ? 1 : -1,
        isset($st['movie']['specials']) ? $st['movie']['specials'] : array());
    if (!$to)
        return null;
    list($s, $e) = $to;
    $cur = mel_gc_row_now($st, isset($in->parent_sel_state) ? $in->parent_sel_state : null);
    $ep = sprintf('S%02dE%02d', $s, $e);
    return mel_relist_screen($st, $s, $e, $cur, 'flip: ' . mel_ep_tag($st) . " -> $ep", false,
        mel_tr($st['lang'], 'next_failed', mel_se($s, $e)), 1);
}

// gc_refresh (MENU "Refresh") of a live list, a movie or an episode: the same
// request anew, the screen replaced as by mel_flip, cursor on the same
// release, else the line a list opens on; the group of the tier as it was. An error: a dialog, the screen and the state
// stay as they were. A list not live: the window "Список устарел" (mel_list_gone_key).
/**
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_refresh($in)
{
    $st = Mel::$state;
    if (!$st || !isset($in->rid) || $in->rid !== $st['rid'])
    {
        mel_log('refresh: not a live list');
        return mel_list_gone_key($in);
    }
    $cur = mel_gc_row_now($st, isset($in->parent_sel_state) ? $in->parent_sel_state : null);
    return mel_relist_screen($st, $st['s'], $st['e'], $cur, 'refresh: ' . mel_ep_tag($st), true,
        mel_tr($st['lang'], 'refresh_failed'), 1);
}

// --- "Choose episode" in MENU of an episode list (0.28.0): the shell's own
// seasons and episodes screens (choose_season_episode of shell_ext, as Online
// movies has it); ENTER on an episode there runs our result_action, gc_chosen,
// with chosen_s, chosen_e and se_chosen_manually added to its params.

// gc_choose of a live list of an episode -> the shell's seasons screen.
// No chosen_s/chosen_e (the shell would pick the episode itself), no
// season_filter (AIOStreams does not say which seasons have releases).
/**
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_choose($in)
{
    $st = Mel::$state;
    if (!$st || !isset($in->rid) || $in->rid !== $st['rid'])
    {
        mel_log('choose: not a live list');
        return mel_list_gone($in);
    }
    if ($st['e'] < 1)
    {
        mel_log('choose: a movie, nothing');
        return null;
    }
    // The cursor of the list for gc_chosen: its parent_sel_state is the shell's.
    Mel::$state['gc'] = mel_gc_pos($st, isset($in->parent_sel_state) ? $in->parent_sel_state : null);
    mel_log('choose: ' . mel_ep_tag($st) . " of list {$st['rid']}, line " . Mel::$state['gc'][0] .
        ' -> seasons screen of the shell');
    return mel_choose_act($st['rid'], 'gc_chosen');
}

// The seasons screen of the shell over list $rid, ENTER on an episode there -> $control of it (gc_chosen;
// lp_chosen of the online list, view_online.php).
/**
 * @param string $rid
 * @param string $control
 * @return MelAction
 */
function mel_choose_act($rid, $control)
{
    return array(
        GuiAction::handler_string_id => PLUGIN_HANDLE_USER_INPUT_ACTION_ID,
        GuiAction::caption => null,
        GuiAction::plugin_name => 'shell_ext',
        GuiAction::data => null,
        GuiAction::params => array(
            'handler_id' => 'entry',
            'control_id' => 'choose_season_episode',
            'result_action' => json_encode(mel_gc_act($control, $rid))));
}

// chosen_s / chosen_e of the shell: an int or a string of digits, >= 1.
// -> the number or 0.
/**
 * @param stdClass $in
 * @param string $k
 * @param string $re
 * @return int
 */
function mel_chosen_num($in, $k, $re)
{
    $v = isset($in->$k) ? $in->$k : null;
    if (is_int($v))
        $v = strval($v);
    return is_string($v) && preg_match($re, $v) ? intval($v) : 0;
}

// gc_chosen: the list of the episode chosen replaces the list and the two
// screens of the shell over it ("Back" goes to the card), as mel_flip: the
// request tt:s:e, tracks by hash, cursor on the release of the list. The same
// episode: just anew. An error: a dialog over the episodes screen, the list
// and the state as they were.
/**
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_chosen($in)
{
    $st = Mel::$state;
    if (!$st || !isset($in->rid) || $in->rid !== $st['rid'])
    {
        mel_log('pick: not a live list');
        return mel_error('err_list_expired');
    }
    $s = mel_chosen_num($in, 'chosen_s', '/^[1-9][0-9]{0,3}$/D');
    $e = mel_chosen_num($in, 'chosen_e', '/^[1-9][0-9]{0,4}$/D');
    if ($st['e'] < 1 || !mel_wh_main_season($s) || $e < 1)
    {
        mel_log('pick: ' . ($st['e'] < 1 ? 'a movie' : 'no episode chosen (' .
            mel_cut(json_encode(array(isset($in->chosen_s) ? $in->chosen_s : null,
            isset($in->chosen_e) ? $in->chosen_e : null)), 100) . ')') . ', nothing');
        return null;
    }
    $how = isset($in->se_chosen_manually) && is_scalar($in->se_chosen_manually) ?
        mel_cut(strval($in->se_chosen_manually), 10) : '-';
    $cur = mel_gc_row_now($st, null);
    $ep = sprintf('S%02dE%02d', $s, $e);
    return mel_relist_screen($st, $s, $e, $cur, 'pick: ' . mel_ep_tag($st) . " -> $ep (manually $how)", false,
        mel_tr($st['lang'], 'next_failed', mel_se($s, $e)), 3);
}

// --- "Download in app" in MENU of the list (0.29.0): the magnet of the row
// to the system app chooser (torrent clients, remote clients, TorrServe).

// gc_dl of row i of a live list -> the system app chooser of an intent: URI of
// its magnet (mel_app_chooser).
/**
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_download($in)
{
    $st = Mel::$state;
    if (!$st || !isset($in->rid) || $in->rid !== $st['rid'])
    {
        mel_log('download: not a live list');
        return mel_list_gone($in);
    }
    if (Mel::$settings['no_torrents'])
        return mel_torrents_off($st['lang']);
    $i = isset($in->i) && is_string($in->i) && preg_match('/^[0-9]{1,3}$/D', $in->i) ? intval($in->i) : -1;
    if (!isset($st['rows'][$i]) || $st['rows'][$i]['hash'] === '')
    {
        mel_log('download: no row with infoHash, nothing');
        return null;
    }
    list($mg, $n, $src) = mel_magnet($st['rows'][$i]);
    // Trackers are not logged: a private one carries a passkey.
    mel_log('download: ' . mel_ep_tag($st) . ", row $i, hash {$st['rows'][$i]['hash']}, $n trackers ($src)" .
        ' -> app chooser');
    return mel_app_chooser('intent:' . substr($mg, 7) . '#Intent;scheme=magnet;action=android.intent.action.VIEW;end',
        'dl_no_app');
}

// launch_ext_app of intent: URI $uri -> the system app chooser: no package (no -p: old firmware lacks it). Its "'"
// as %27: the command quotes the URI with "'". The error $err (a key) when no app takes it or the shell keeps focus
// for delay s (delay 0 raced the chooser and showed the error over it, device 08.10.2026). Of the torrents
// (mel_download) and of the online list (mel_lpv_app).
/**
 * @param string $uri
 * @param string $err
 * @return MelAction
 */
function mel_app_chooser($uri, $err)
{
    $uri = str_replace("'", '%27', $uri);
    return array(
        GuiAction::handler_string_id => LAUNCH_EXT_APP_ACTION_ID,
        GuiAction::data => array(
            LaunchExtAppActionData::cmd => "am start '$uri'",
            LaunchExtAppActionData::ensure_playback_stopped => false,
            LaunchExtAppActionData::delay => 10,
            LaunchExtAppActionData::package => '',
            LaunchExtAppActionData::msg_toast => null,
            LaunchExtAppActionData::error_action => mel_error($err, '', false, false)));
}

// The list of S$s E$e (-1 -1: the movie) of the card of $st anew, the request
// of play_action. Tracks of the old list by hash first: JacRed then asks only
// for the rest. Cursor on release $hash (an episode: with it in its file
// first), else the line a list opens on (mel_gc_put_cursor); the group of the tier
// folded or not as in $st (a row of it under the cursor: unfolded; a reply of
// the tier only: a list of it, unfolded). -> array('error' => key, 'detail' => text,
// maybe 'errors') of mel_fetch or array('st' => new state, 'sel' => row (-1 none), 'by' =>
// why that row). A card of no IMDb and no TMDB (Lampac only, mel_rel_id): err_no_imdb_rel, no request.
/**
 * @param MelState $st
 * @param int $s
 * @param int $e
 * @param string $hash
 * @return array{error: string, detail: string, errors?: MelErrors}|array{st: MelState, sel: int, by: string}
 */
function mel_relist($st, $s, $e, $hash)
{
    $mv = $st['movie'];
    if (mel_rel_id($mv) === '')
        $res = array('error' => 'err_no_imdb_rel', 'detail' => '');
    // From the list screen the player may be near: no detour to the settings.
    else if (Mel::$settings['base'] === '')
        $res = array('error' => Mel::$settings['own'] ? 'err_set_address_own' : 'err_set_address', 'detail' => '');
    else
    {
        list($id, $cin) = mel_stream_ask($mv, $s, $e);
        // A reply of releases as that of play_action: room for its tree first (mel_lists_trim, lists.php).
        mel_lists_trim(true);
        $res = mel_fetch(Mel::$settings['base'], $id, $mv['series'], $cin, mel_mv_titles($mv));
    }
    if (isset($res['error']))
        return $res;
    $rows = mel_carry_tracks($res['rows'], $st['rows']);
    if (MEL_JACRED)
        $rows = mel_jacred($rows, $mv, $s, $e);
    $ns = mel_list_state($mv, $s, $e, $rows, $st['lang'], $res['errors']);
    list($ws, $we, $wn) = mel_ep_want($mv, $s, $e);
    list($sel, $by) = mel_release_row($ns['rows'], $hash, $ws, $we, $wn);
    return array('st' => mel_gc_put_cursor($ns, $sel, $st), 'sel' => $sel, 'by' => $by);
}

// The row of release $hash (mel_row_rel; of a row of several releases of its file any of them, mel_row_rels - the one
// on top plays) in $rows of S$s E$e: with the episode in its file
// first (mel_has_ep, by its number $n too), as mel_next (a release not in the cache has its hash in every reply,
// even a pack of another season), else any of it, else -1 (mel_gc_put_cursor: the line a list opens on); of rows
// alike a row of the main list before one of the group "Не подтверждены" (mel_row_part: a copy of the release of the
// tier, which the rows put first, would unfold the group; a row not of the film, nm: a sample of the release), and in
// the group a row of the film before one not of it (a trailer of the release of the tier). Found
// in the rows as the list has them: sorted. -> array(row, why that row)
/**
 * @param list<MelRow> $rows
 * @param string $hash
 * @param int $s
 * @param int $e
 * @param int $n
 * @return array{int, string}
 */
function mel_release_row($rows, $hash, $s, $e, $n = 0)
{
    $sel = -1;
    $by = 'no such release';
    $best = -1;
    $ep_rows = $e < 1 ? array() : mel_rel_ep_rows($rows, $hash, $s, $e, $n);
    foreach ($rows as $i => $r)
    {
        if ($hash === '' || !in_array($hash, mel_row_rels($r), true))
            continue;
        $ep = $e < 1 || in_array($i, $ep_rows, true);
        $rank = ($ep ? 4 : 0) + (mel_row_part($r) === 1 ? 2 : 0) + (empty($r['nm']) ? 1 : 0);
        if ($rank <= $best)
            continue;
        $best = $rank;
        $sel = $i;
        $by = $e < 1 ? 'same release' : ($ep ? 'same release with the episode' : 'same release, episode not in its file');
        if ($rank === 7)
            break;
    }
    return array($sel, $by);
}

// Rows $rows of release key $rel (mel_row_rel; a row of it by mel_row_rels) with episode S$s E$e in their file
// (mel_has_ep, by its number $n too): the rule "of the rows of a key - the one with the episode, else any" of
// mel_release_row, mel_row_takes_bar and the "Continue" branch of main.php. Empty: none of the key has the episode (a
// row of the key stands for any of its episodes); a movie ($e < 1): every row of the key.
/**
 * @param list<MelRow> $rows
 * @param string $rel
 * @param int $s
 * @param int $e
 * @param int $n
 * @return list<int>
 */
function mel_rel_ep_rows($rows, $rel, $s, $e, $n = 0)
{
    $out = array();
    if ($rel === '')
        return $out;
    foreach ($rows as $i => $r)
    {
        if (in_array($rel, mel_row_rels($r), true) && ($e < 1 || mel_has_ep($r, $s, $e, $n)))
            $out[] = $i;
    }
    return $out;
}

// Row $r of list $st takes the bar of its release (mel_gc_share, mel_gc_bar_update), as the cursor does
// (mel_release_row: a row with the episode first). A key of mel_nf_key (mel_rel_nf) comes in several rows of one list,
// the files of one release: the episode, its opening, the extras - of them only those with the episode of the list in
// the file (mel_has_ep, mel_rel_ep_rows), if any has it (the key among its mel_row_rels: a row with an infoHash that
// absorbed the stream of the episode too); none has: all of them. An infoHash, a movie: every row of it, as before.
/**
 * @param MelState $st
 * @param MelRow $r
 * @return bool
 */
function mel_row_takes_bar($st, $r)
{
    $rel = mel_row_rel($r);
    list($s, $e, $n) = mel_ep_want($st['movie'], $st['s'], $st['e']);
    if ($e < 1 || !mel_rel_nf($rel) || mel_has_ep($r, $s, $e, $n))
        return true;
    return mel_rel_ep_rows($st['rows'], $rel, $s, $e, $n) === array();
}

// The dialog of a failed mel_relist: the error, its detail, Close; a reply of error
// streams only: their window instead.
/**
 * @param string $title
 * @param string $lang
 * @param array{error: string, detail: string, errors?: MelErrors} $res
 * @return MelAction
 */
function mel_relist_dialog($title, $lang, $res)
{
    $only = mel_errors_only_dialog($lang, $res);
    if ($only)
        return $only;
    return mel_msg($lang, $title, array(mel_tr($lang, $res['error']), $res['detail']));
}

// The list of S$s E$e of the card of live list $st anew (mel_relist, cursor
// on the release of row $cur) replaces the screen and $erase screens over it
// (mel_replace_act); an error: dialog $title, the screen and the state kept.
// $tag starts the log lines; $log_old: they show the old rows and row too.
/**
 * @param MelState $st
 * @param int $s
 * @param int $e
 * @param int $cur
 * @param string $tag
 * @param bool $log_old
 * @param string $title
 * @param int $erase
 * @return MelAction
 */
function mel_relist_screen($st, $s, $e, $cur, $tag, $log_old, $title, $erase)
{
    // An empty list (mel_gc_src): no release to keep.
    $r = mel_relist($st, $s, $e, isset($st['rows'][$cur]) ? mel_row_rel($st['rows'][$cur]) : '');
    if (isset($r['error']))
    {
        mel_log(sprintf('%s failed: %s, %.2f s, the screen kept', $tag, $r['error'], microtime(true) - Mel::$t0));
        return mel_relist_dialog($title, $st['lang'], $r);
    }
    $ns = $r['st'];
    mel_log(sprintf('%s, screen replaced, %s rows, row %s (%s), %.2f s', $tag,
        ($log_old ? count($st['rows']) . ' -> ' : '') . count($ns['rows']), ($log_old ? "$cur -> " : '') . $r['sel'], $r['by'],
        microtime(true) - Mel::$t0));
    return mel_list_replace($ns, $erase);
}

// --- Lazy episodes of the playlist (proven on the device 05.10.2026): the
// player's get_vod_stream_url gets an action, not a URL. Only
// handle_user_input of our own plugin works there (a new vod_play or a
// dialog from it); show_dialog, stop_playback or "error" right in
// error_action hang the player.

/**
 * @param string $key
 * @return string
 */
function mel_movie_path($key)
{
    $dir = mel_tmp_dir();
    return $dir !== '' ? "$dir/movie_$key.json" : '';
}

// Card data of a playlist with lazy episodes: memory and tmp_dir (RAM,
// cleared by a reboot), so that a restarted php_server still finds it.
/**
 * @param MelMovie $mv
 * @param string $lang
 * @return void
 */
function mel_movie_save($mv, $lang)
{
    $key = $mv['dune_id'];
    $d = array('movie' => $mv, 'lang' => $lang);
    Mel::$movies[$key] = $d;
    $path = mel_movie_path($key);
    if ($path === '' || (!is_dir(dirname($path)) && !mkdir(dirname($path), 0755, true)) ||
        file_put_contents($path, json_encode($d)) === false)
        mel_log('movie: not saved to tmp_dir');
}

// -> array('movie' => as mel_movie, 'lang' => ...) or null.
/**
 * @param string $key
 * @return MelLazyMovie|null
 */
function mel_movie_load($key)
{
    if (isset(Mel::$movies[$key]))
        return Mel::$movies[$key];
    $path = mel_movie_path($key);
    $d = $path !== '' && is_file($path) ? json_decode(strval(file_get_contents($path)), true) : null;
    $m = is_array($d) && isset($d['movie']) && is_array($d['movie']) ? $d['movie'] : null;
    $mv = $m && $key !== '' && mel_str($m, 'dune_id') === $key ? mel_movie_valid($m, true) : null;
    if (!$mv)
        return null;
    $r = array('movie' => $mv, 'lang' => mel_str($d, 'lang'));
    Mel::$movies[$key] = $r;
    return $r;
}

// The optional fields of card $mv from array $m: of movie_str with the prefix "aio_" (the English title there under
// $en_key, "aio_en_title"), or of a card saved in tmp_dir without one ($en_key "en"); checked: cin (the runs of the own
// card, else the runs file of its IMDb when $files), tail (its file too), titles, specials, own_card, en. -> $mv
/**
 * @param array<mixed> $m
 * @param string $prefix
 * @param string $en_key
 * @param MelMovie $mv
 * @param bool $files
 * @return MelMovie
 */
function mel_movie_opt($m, $prefix, $en_key, $mv, $files)
{
    $cin = mel_cin_valid(isset($m[$prefix . 'cin']) ? $m[$prefix . 'cin'] : null);
    if (!$cin && $files && $mv['series'] && $mv['imdb'] !== '')
        $cin = mel_cin_load($mv['imdb']);
    $mv['cin'] = $cin;
    $tail = mel_tail_valid(isset($m[$prefix . 'tail']) ? $m[$prefix . 'tail'] : null);
    if (!$tail && $files && $mv['series'] && $mv['imdb'] !== '')
        $tail = mel_tail_load($mv['imdb']);
    if ($tail)
        $mv['tail'] = $tail;
    $titles = mel_titles_valid(isset($m[$prefix . 'titles']) ? $m[$prefix . 'titles'] : null);
    if ($titles)
        $mv['titles'] = $titles;
    $sp = mel_specials_valid(isset($m[$prefix . 'specials']) ? $m[$prefix . 'specials'] : null);
    if ($sp)
        $mv['specials'] = $sp;
    if (isset($m[$prefix . 'own_card']) && $m[$prefix . 'own_card'] === true)
        $mv['own_card'] = true;
    $en = mel_str($m, $en_key);
    if ($en !== '')
        $mv['en'] = $en;
    return $mv;
}

// Card $m as a file of tmp_dir has it (mel_movie_save, mel_list_rec_put) -> the card (MelMovie) of series $series, its
// fields checked, lpv_key as mel_movie makes it; else null (a bad IMDb, TMDB or card of the Dune).
/**
 * @param array<mixed> $m
 * @param bool $series
 * @return MelMovie|null
 */
function mel_movie_valid($m, $series)
{
    // No IMDb: a card of its TMDB (mel_rel_id) or of Lampac only (mel_play_action), of its card of the Dune.
    $imdb = mel_str($m, 'imdb');
    $tmdb = mel_str($m, 'tmdb');
    $dune_id = mel_str($m, 'dune_id');
    if (($imdb !== '' && !preg_match('/^tt[0-9]{1,10}$/D', $imdb)) || ($tmdb !== '' && !preg_match('/^[0-9]{1,10}$/D', $tmdb)) ||
        ($dune_id !== '' && !preg_match('/^' . MEL_DUNE_ID . '$/D', $dune_id)))
        return null;
    $mv = array('series' => $series, 'seasons' => array());
    foreach (array('imdb', 'dune_id', 'title', 'native', 'year', 'poster', 'fanart', 'rate_imdb') as $f)
        $mv[$f] = mel_str($m, $f);
    if ($tmdb !== '')
        $mv['tmdb'] = $tmdb;
    if ($tmdb !== '' && isset($m['rel_tmdb']) && $m['rel_tmdb'] === true)
        $mv['rel_tmdb'] = true;
    foreach (mel_arr($m, 'seasons') as $n => $c)
    {
        if (intval($n) >= 1 && is_int($c) && $c >= 1)
            $mv['seasons'][intval($n)] = $c;
    }
    ksort($mv['seasons']);
    $mv['cin'] = array();
    $mv = mel_movie_opt($m, '', 'en', $mv, false);
    // No card of the Dune and no IMDb: the key of the card of its TMDB (mel_movie).
    if ($imdb === '' && $dune_id === '' && $tmdb !== '')
        $mv['lpv_key'] = mel_pg_tmdb_key($tmdb, $series);
    return $mv;
}

// Operation $op (get_vod_stream_url, get_vod_stream_info; '' - lazy_reply anew, mel_lazy_replied) of lazy episode $pb
// -> array(url, markers if any: get_vod_stream_info only; call_plugin makes the reply of $op), else error_action. The URL: from
// MEL_FW_NEXT_URL_R, either operation of Debrid, TorrServer, Lampac, the disk - their handler runs here (mel_lazy_url);
// the playlist goes on, the shell writes the record of the episode by the uid of its item. Else, an older
// firmware: handle_user_input next / lp_next / lib_next, its new vod_play or dialog. A bad $pb (the key of a row of no
// infoHash with mode ts too: mel_rel_nf): the error.
/**
 * @param mixed $pb
 * @param string $op
 * @return MelAction|MelLazyUrl
 */
function mel_lazy_action($pb, $op = '')
{
    // get_vod_stream_info by its literal: the r22 API has no PLUGIN_OP_GET_VOD_STREAM_INFO.
    $info = $op === 'get_vod_stream_info';
    $here = ($op === PLUGIN_OP_GET_VOD_STREAM_URL || $info) && mel_fw_r() >= MEL_FW_NEXT_URL_R;
    // An episode of "Онлайн" (online_play.php).
    if (is_string($pb) && strpos($pb, 'lampac_next:') === 0)
        $a = mel_lpv_lazy($pb, $here);
    // An episode of the disk (mel_lib_lazy_url).
    else if (is_string($pb) && strpos($pb, 'lib_next:') === 0)
        $a = mel_lib_lazy($pb, $here);
    else if (!is_string($pb) || !preg_match('/^aio_next:(' . MEL_DUNE_ID . '):(0|[1-9][0-9]{0,3}):([1-9][0-9]{0,4}):(' . MEL_REL_RE . '):(debrid|ts)' .
        '(?::([a-z0-9]{8}))?$/D', $pb, $m) || ($m[5] === 'ts' && mel_rel_nf($m[4])))
    {
        mel_log('lazy: bad playback_url ' . (is_string($pb) ? mel_cut(mel_mask($pb), 100) : gettype($pb)));
        return mel_error('err_list_expired', '', true);
    }
    else
    {
        $prof = isset($m[6]) ? $m[6] : '';
        mel_log("lazy: S{$m[2]}E{$m[3]} hash={$m[4]} mode={$m[5]}" . ($prof !== '' ? " profile $prof" : '') .
            ($here ? ' -> the URL here' : ' -> handle_user_input next'));
        $a = mel_input('next', array('k' => $m[1], 's' => $m[2], 'e' => $m[3], 'h' => $m[4], 'm' => $m[5], 'p' => $prof));
    }
    return $here && $a[GuiAction::handler_string_id] === PLUGIN_HANDLE_USER_INPUT_ACTION_ID ? mel_lazy_url($pb, $a, $info) : $a;
}

// Action $a of a lazy episode (mel_lazy_action): of handle_user_input (next, lp_next, lib_next) - its handler run now
// (mel_lazy_url, mel_lazy_replied), its reply; else (the error of a bad link) as it is.
/**
 * @param MelAction|string $a
 * @return mixed
 */
function mel_lazy_run($a)
{
    return is_array($a) && $a[GuiAction::handler_string_id] === PLUGIN_HANDLE_USER_INPUT_ACTION_ID ?
        mel_handle_user_input((object) $a[GuiAction::params]) : $a;
}

// Lazy episode $pb of handle_user_input $a (next, lp_next, lib_next; mel_lazy_action) under the player, its handler
// run in get_vod_stream_url ($info false) or get_vod_stream_info ($info true), the same time of the operation
// (MEL_OP_BUDGET) -> of the item of its vod_play (a ready link, the uid of the lazy item): array(url), no markers
// (get_vod_stream_url has no place for them); array(url, markers if any) for get_vod_stream_info (PluginStreamInfo,
// literals: none in r22).
// Else (a dialog, a placeholder, the window of TorrServer or of the fallback links, markers for get_vod_stream_url,
// not linked, an episode of another season, an item of no link) the reply kept (Mel::$lazy_reply), held
// (mel_lazy_hold) from the start of this operation (Mel::$t0): the search is past -> error_action lazy_reply: it gives
// that reply, no second search. A URL the shell may start from the position of a resumed start (mel_lazy_restart) is
// that reply too, its vod_play after a stop.
// The line "play: ... linked=1, playlist N" of mel_play is no sign of a vod_play sent: "lazy: ... -> URL" or
// "lazy: ... -> stream info" is.
/**
 * @param string $pb
 * @param MelAction $a
 * @param bool $info
 * @return MelAction|MelLazyUrl
 */
function mel_lazy_url($pb, $a, $info = false)
{
    $t = microtime(true);
    $p = $a[GuiAction::params];
    $ep = sprintf('S%02dE%02d', $p['s'], $p['e']);
    // The season of the playlist playing, of its start (Mel::$playing; before the handler moves it on): E1 of the next
    // season (mel_play_plan) comes with the playlist of its own season, the new vod_play. None (a restart of
    // php_server) - the same. Lampac: a playlist of one season (mel_lpv_ep_play), no such item. The disk: by the key in
    // the link of the item (mel_lib_lazy_key), not by the season.
    $season = Mel::$playing ? Mel::$playing['st']['s'] : -1;
    // The playlist playing (Mel::$vod), taken now. The vod_play of the handler not noted (false: mel_vod_note): its URL
    // given drops it, a new start notes it below.
    $vod = Mel::$vod;
    Mel::$vod = false;
    $r = mel_lazy_run($a);
    $c = $p['control_id'];
    // The rest of the uid of the item of the episode (mel_vod_link): the infoHash "h" of next, the key of the voice
    // "key" of lp_next, the key of the copy in $pb of lib_next ('' - no link: E1 of a season after those of the
    // playlist, an item of no copy; the copy checked there of another key - the uid of another item).
    $rest = $c === 'next' ? $p['h'] : ($c === 'lib_next' ? mel_lib_lazy_key($pb) : $p['key']);
    if ($c === 'next' && intval($p['s']) !== $season)
        $it = $season >= 0 ? 'another season' : 'no playlist known';
    else if ($rest === '')
        $it = mel_lazy_why($r, '', $info) === 'a dialog' ? 'a dialog' : 'no link in the item';
    else
        $it = mel_lazy_why($r, mel_vod_uid($p['k'], $p['s'], $p['e'], $rest), $info);
    $stop = is_array($it) ? mel_lazy_restart($vod) : '';
    if (is_array($it) && is_array($vod) && $stop === '')
    {
        // The position of a resumed start stays with the shell (its 'resumed' kept) until a new vod_play.
        Mel::$vod = array('resumed' => $vod['resumed'], 'credits' => mel_credits($it));
        // No markers: no key (as mel_play has its item; the shell plays {url} alone, next_probe_si 24.11.2026).
        $u = array('url' => $it[PluginVodSeriesInfo::playback_url]);
        if (isset($it[PluginVodSeriesInfo::markers]))
            $u['markers'] = $it[PluginVodSeriesInfo::markers];
        if ($info)
            mel_log(sprintf('lazy: %s -> stream info, %d markers, the playlist goes on, %.2f s', $ep,
                isset($u['markers']) ? count($u['markers']) : 0, microtime(true) - $t));
        else
            mel_log(sprintf('lazy: %s -> URL, the playlist goes on, %.2f s', $ep, microtime(true) - $t));
        return $u;
    }
    // Its vod_play goes to the shell, a new start (lazy_reply): noted now.
    $why = mel_vod_of($r);
    if ($stop !== '')
        mel_log(sprintf('lazy: %s -> a stop and a new start (%s), %.2f s', $ep, $stop, microtime(true) - $t));
    else if (is_string($it))
        mel_log(sprintf('lazy: %s -> the old way (%s), %.2f s', $ep, $it, microtime(true) - $t));
    if ($why !== '')
        mel_log("lazy: $ep: its vod_play resumes: $why");
    $r = mel_lazy_hold($r);
    // Through handle_user_input (lazy_reply) only: stop_playback right in error_action hangs the player. The stop
    // waited for, then the vod_play from the item: the shell writes its record (next_probe S, Dune 24.11.2026).
    if ($stop !== '')
        $r = mel_stop_then($r);
    Mel::$lazy_reply = array('pb' => $pb, 't' => mel_now(), 'a' => $r);
    return mel_input('lazy_reply', array('pb' => $pb, 'ep' => $ep));
}

// The playlist playing as mel_lazy_url took it, $vod (Mel::$vod: why it started resumed, whether the item given last
// has closing credits; not an array: not known) -> why the URL of its next lazy item would start from that position:
// the shell keeps it until a new vod_play and moves to that item from it by the credits (their button, its timer),
// the URL given then - not the end of the file, P+/P- (the code of the shell r25). Then a stop and a new start: the
// vod_play of the handler from that item, from 0. Nothing known (a restart of php_server under the player) - the
// same: a stop more rather than a start from the middle. Else ''.
/**
 * @param MelVod|false|null $vod
 * @return string
 */
function mel_lazy_restart($vod)
{
    if (!is_array($vod))
        return 'nothing known of the playlist';
    return $vod['resumed'] !== '' && $vod['credits'] ? 'the credits of a resumed playlist' : '';
}

// Reply $r of a lazy episode of uid $uid (mel_lazy_url) -> the item of the episode in its vod_play when that is a URL
// for get_vod_stream_url ($info false: not with markers, they would be lost) or for get_vod_stream_info ($info true: it
// carries them), else why not.
/**
 * @param mixed $r
 * @param string $uid
 * @param bool $info
 * @return array<string, mixed>|string
 */
function mel_lazy_why($r, $uid, $info = false)
{
    if (!is_array($r) || !isset($r[GuiAction::handler_string_id]) || $r[GuiAction::handler_string_id] !== PLUGIN_VOD_PLAY_ACTION_ID)
        return 'a dialog';
    $v = $r[GuiAction::data][PluginVodPlayActionData::vod_info];
    $ser = $v[PluginVodInfo::series][$v[PluginVodInfo::initial_series_ndx]];
    if (!isset($ser[PluginVodSeriesInfo::recent_uid]))
        return 'not linked';
    if ($ser[PluginVodSeriesInfo::recent_uid] !== $uid)
        return 'the uid of another item';
    if (!$info && isset($ser[PluginVodSeriesInfo::markers]))
        return 'markers ' . count($ser[PluginVodSeriesInfo::markers]);
    return $ser[PluginVodSeriesInfo::playback_url_is_stream_url] === true ? $ser : 'no stream URL';
}

// Seconds a reply kept by mel_lazy_url waits for its lazy_reply (the shell runs error_action at once).
define('MEL_LAZY_REPLY_MAX', 120);

// handle_user_input lazy_reply of lazy episode $in->pb, $in->ep "S03E02" (mel_lazy_url) -> the reply kept for it, once,
// as it is (held in its get_vod_stream_url or _info). None (a restart of php_server, another episode, older than
// MEL_LAZY_REPLY_MAX either way: the clock may go back) - its handler anew, as get_vod_stream_url of an older firmware
// has it (mel_lazy_action), held from now (mel_lazy_hold).
/**
 * @param stdClass $in
 * @return mixed
 */
function mel_lazy_replied($in)
{
    $k = Mel::$lazy_reply;
    Mel::$lazy_reply = null;
    $pb = isset($in->pb) && is_string($in->pb) ? $in->pb : '';
    $ep = isset($in->ep) && is_string($in->ep) ? mel_cut($in->ep, 12) : '?';
    $ago = $k ? mel_now() - $k['t'] : 0;
    if ($k && $k['pb'] === $pb && abs($ago) <= MEL_LAZY_REPLY_MAX)
    {
        mel_log(sprintf('lazy: the reply kept, %s, %.1f s ago', $ep, $ago));
        return $k['a'];
    }
    mel_log("lazy: no reply kept for $ep -> its handler anew");
    return mel_lazy_hold(mel_lazy_run(mel_lazy_action($pb)));
}

// Seconds from the start of the operation (Mel::$t0) a lazy episode under the player answers a new vod_play in, at the
// soonest: the native writes the record of the episode stopped ~0.9 s past its stop, and a vod_play before that takes
// it without recent_uid - the record is dropped (Dune 21.11.2026). Only a reply of handle_user_input (mel_lazy_hold):
// the URL of get_vod_stream_url or _info (mel_lazy_url) keeps the vod_info, the record is not dropped. Tests define it first.
if (!defined('MEL_NEXT_MIN'))
    define('MEL_NEXT_MIN', 1.5);

// Tests define their own mel_lazy_now() and mel_lazy_wait(): the clock of mel_lazy_hold (against Mel::$t0) and its
// wait.
if (!function_exists('mel_lazy_now'))
{
    /**
     * @return float
     */
    function mel_lazy_now()
    {
        return microtime(true);
    }
}
if (!function_exists('mel_lazy_wait'))
{
    /**
     * @param int $us
     * @return void
     */
    function mel_lazy_wait($us)
    {
        usleep($us);
    }
}

// Reply $a of handle_user_input of a lazy episode under the player (next, lp_next, lib_next, lazy_reply anew; the reply
// kept by mel_lazy_url; not its URL): a vod_play not sooner than MEL_NEXT_MIN from the start of the operation (Mel::$t0;
// $t0 given: that start - the operation that opened the window of the fallback links, mel_fb_step), a line; a dialog,
// a start 0 (none known), an operation longer already - at once. At most MEL_NEXT_MIN: the clock may go back (NTP).
// -> $a.
/**
 * @param mixed $a
 * @param float|null $t0
 * @return mixed
 */
function mel_lazy_hold($a, $t0 = null)
{
    $t0 = floatval($t0 !== null ? $t0 : Mel::$t0);
    if (!is_array($a) || !isset($a[GuiAction::handler_string_id]) ||
        $a[GuiAction::handler_string_id] !== PLUGIN_VOD_PLAY_ACTION_ID || $t0 <= 0)
        return $a;
    $left = min(MEL_NEXT_MIN - (mel_lazy_now() - $t0), MEL_NEXT_MIN);
    if ($left > 0)
    {
        mel_log(sprintf('lazy: waits %d ms for the record of the episode stopped', $left * 1000));
        mel_lazy_wait(intval($left * 1000000));
    }
    return $a;
}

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
    return mel_dialog(mel_tr($lang, 'next_failed', $ep),
        array_merge(mel_dialog_lines($text !== null ? $text : mel_tr($lang, $key)), mel_dialog_lines($detail), $labels),
        array(mel_tr($lang, 'next_stop') => mel_input('next_stop')));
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
    // A card of no IMDb and no TMDB (Lampac only, mel_rel_id): no releases, no request.
    if (mel_rel_id($mv) === '')
        return array('error' => 'err_no_imdb_rel', 'detail' => '', 'lang' => $saved['lang'], 'errors' => mel_no_errors());
    // Under the player: only the error with the way to the settings.
    if (Mel::$settings['base'] === '')
        return array('error' => Mel::$settings['own'] ? 'err_set_address_own' : 'err_set_address', 'detail' => '',
            'lang' => $saved['lang'], 'errors' => mel_no_errors());
    list($id, $cin) = mel_stream_ask($mv, $s, $e);
    // A reply of releases as that of play_action: room for its tree first (mel_lists_trim, lists.php).
    mel_lists_trim(true);
    $res = mel_fetch(Mel::$settings['base'], $id, true, $cin);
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
// over), if the operation has the time for it.
/**
 * @param string $key
 * @param int $s
 * @param int $e
 * @param string $hash
 * @param string $mode
 * @return array{0: array{error: string, detail: string, lang: string, errors: MelErrors}|array{lang: string, st: MelState, errors: MelErrors}, 1: array{deb: int, p2p: int, ts: int, rows: int, cached: int}|null, 2: bool}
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
            return array($res, $pick, $none);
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
    // the card by a valid key, else English (as mel_tr).
    $lang = isset($in->lang) && is_string($in->lang) ? $in->lang : '';
    if ($lang === '' && isset($in->k) && is_string($in->k) && preg_match('/^' . MEL_DUNE_ID . '$/D', $in->k))
    {
        $saved = mel_movie_load($in->k);
        $lang = $saved ? $saved['lang'] : '';
    }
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
        return mel_ts_open($st, 0, 0, Mel::$playing ? Mel::$playing['from'] : '', null, true);
    }
    list($res, $pick, $none) = mel_next_fetch_retry($key, $s, $e, $hash, $mode);
    $errors = $res['errors'];
    if (isset($res['error']))
    {
        // The error form: PHPStan widens the union of the two forms.
        /** @var array{error: string, detail: string, lang: string, errors: MelErrors} $res */
        $lang = $res['lang'] !== '' ? $res['lang'] : $lang;
        return mel_next_failed($lang, mel_se($s, $e), $res['error'] === 'err_no_streams' && $errors['lines'] ? 'err_sources_failed' : $res['error'],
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
        return mel_ts_open($st, $ts, 0, $from, null, true);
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
        if ($a[GuiAction::handler_string_id] === PLUGIN_VOD_PLAY_ACTION_ID)
            mel_playing($from, $st, $sel);
        return $a;
    }
    return mel_next_missing($st, $hash, $errors);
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
    $lang = $st['lang'];
    $se = mel_se($st['s'], $st['e']);
    $title = $errors['lines'] ? mel_tr($lang, 'next_sources_failed', $se) : mel_tr($lang, 'next_no_episode', $se);
    $buttons = array(
        mel_tr($lang, 'next_pick') => mel_input('next_pick', array('k' => $st['movie']['dune_id'], 's' => strval($st['s']),
            'e' => strval($st['e']), 'h' => $hash, 'rid' => $st['rid'], 'p' => Mel::$settings['prof'])));
    if ($files)
        $buttons[mel_tr($lang, 'next_files')] = mel_input('next_files', array('h' => $hash));
    $buttons[mel_tr($lang, 'next_stop')] = mel_input('next_stop');
    return mel_dialog($title, mel_errors_labels($lang, $errors), $buttons);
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
            return mel_stop_and(mel_oc_after_stop(mel_error($res['error'], $res['detail']), $p[0]));
        $st = $res['st'];
    }
    Mel::$next = null;
    mel_log(sprintf('next: -> list of S%02dE%02d', $st['s'], $st['e']));
    return mel_stop_and(mel_oc_after_stop(mel_open_list($st), $st['movie']['dune_id']));
}
