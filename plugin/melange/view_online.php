<?php
// "Онлайн" on the Dune, movies and episodes: the client is lampac.php. Here (the window "Ищу в <its source>…" of its search:
// online_search.php; a profile of Lampac of "Источник" of MENU: sources.php) the online list
// on the screen of the releases (the frame of view_gcomps.php, rows "Phantom · Дублированный"
// and a card of their own; of an episode a row a voice of its season), its MENU, ENTER (the start:
// online_play.php, as "Continue" of a record of it and play_action), the left and right keys and
// "Выбрать серию" of an episode, "Балансеры" (which balancers, their order: lampac_sources of the profile of
// Lampac; online_sources.php), the filter by voices (its panel "Озвучка": online_voices.php), the balancers by
// quality (the yellow key, mel_lpv_qsort) and the window of no such episode in the voice. The mark "online" of a title
// (data_dir/lampac_choice.json) is gone (v2): a record of the history leads to the online list.
// The list lives in Mel::$state beside the releases: 'lp' (MelLpView), 'lp_on' - the screen
// shows it, 'lp_only' - the releases were never asked, 'lp_note' - the yellow line of the
// releases; 'lp_prof' - the profile of Lampac of 'lp', 'prof' - of releases of 'rows' (v2, sources.php). The name of
// the profile of Lampac only in the card of a row ("Через: Lampac").
// PHP 5.3.6, firmware API only. Types (MelLpView, MelLpRun): phpstan-types.neon.

// Seconds between two searches of "Обновить": a poll of all balancers often gets the IP banned.
define('MEL_LPV_REFRESH', 30);
// Width of the column of the balancers at most, px.
define('MEL_LPV_SRC_W', 320);
// A row under the header of its balancer: its voice indented, px.
define('MEL_LPV_INDENT', 48);

class MelLpv
{
    // The search of the dialog of the shell on screen (mel_lpv_search_shell), null none; that of the wait window of ours
    // is the data of the window (mel_lpv_wait_kit).
    /** @var MelLpRun|null */
    public static $run = null;
    // The TMDB and KinoPoisk ids and the original language of the cards of play_action (movie_str: tmdb_id or
    // tmdbtv_id, kp_id, original_language) by dune id or IMDb: their search needs no /externalids; the title of Lampac
    // of their search (fix_title, mel_lp_search_start), when it gave one; the KinoPoisk id of the catalog server when
    // Lampac gave none (mel_lpv_kp_catalog). Memory only.
    /** @var array<string, MelLpvIds> */
    public static $ids = array();
    // The titles ("movie:tt…", "series:tmdb:…") whose KinoPoisk id the catalog server did not give (mel_lpv_kp_catalog):
    // not asked again. Memory only.
    /** @var array<string, bool> */
    public static $kp_miss = array();
    // When the catalog server failed to give the KinoPoisk id (net, timeout; mel_lpv_kp_meta), 0: it did not. The
    // searches within MEL_CATV_DOWN_S s do not wait for it again (mel_lpv_kp_is_down); MelCat::$down is not set: the
    // rows of the catalog stay. A reply of the server (not net, timeout) clears it. Memory only.
    /** @var int */
    public static $kp_down = 0;
    // The season of the last start of an episode (online_play.php): the dune id of its card (a key of
    // a voice is the same for two series), its key (mel_lp_season_key), s, the row of the voice, the
    // season in it (MelLpSeason), the id of the profile of Lampac ('' none: one of another server does not fit) - the
    // next episodes of its playlist take their link from it (lampac_next:). One, memory only.
    /** @var array{k: string, key: string, s: int, prof: string, row: MelLpRow, sea: MelLpSeason}|null */
    public static $season = null;
    // The episode a lazy one of the playlist played last (mel_lpv_next): the rid of the online list
    // under the player, s, e; back from the player the list goes to it (mel_lpv_finish). null none.
    /** @var array{rid: string, s: int, e: int}|null */
    public static $played = null;
    // The search window of "Балансеры" on screen (mel_lpv_srcs_apply): its sid and the list of the new choice, put in
    // when the window closes with no list of its own (Cancel, RETURN, no answer, nothing: mel_lpv_redraw). null none.
    /** @var array{sid: string, st: MelState}|null */
    public static $redraw = null;
    // The balancers by quality (mel_lpv_qsort), null not read yet.
    /** @var bool|null */
    public static $qsort = null;
    // mel_lp_now() of the start of the last search of php_server that put in a list (mel_lpv_result), null none:
    // «Обновить» of a list, live (mel_lpv_refresh) or not (mel_list_reopen), not within MEL_LPV_REFRESH s of it
    // (mel_lpv_refresh_wait).
    /** @var float|null */
    public static $searched = null;
}

// "Онлайн" for card $mv, episode $e of season $s (-1: none): a Lampac in the settings; of a series
// an episode Lampac has (mel_lpv_ep_on).
/**
 * @param MelMovie $mv
 * @param int $s
 * @param int $e
 * @return bool
 */
function mel_lpv_on($mv, $s = -1, $e = -1)
{
    return Mel::$settings['lp'] !== '' && (!$mv['series'] || mel_lpv_ep_on($s, $e));
}

// Lampac has episode $e of season $s of a series: an episode of a numbered season (its season asked; the balancers have
// no season 0 - a special plays the releases alone, spec own-card-specials Л7).
/**
 * @param int $s
 * @param int $e
 * @return bool
 */
function mel_lpv_ep_on($s, $e)
{
    return mel_wh_main_season($s) && $e >= 1;
}

// --- The title.

// The key of a card: of the Dune, else IMDb, else its TMDB (lpv_key of mel_movie: "tmdb:<id>", "tmdbtv:<id>"); '' none.
/**
 * @param MelMovie $mv
 * @return string
 */
function mel_lpv_key($mv)
{
    if ($mv['dune_id'] !== '')
        return $mv['dune_id'];
    return $mv['imdb'] !== '' ? $mv['imdb'] : (isset($mv['lpv_key']) ? $mv['lpv_key'] : '');
}

// The parameters of Lampac of card $mv (mel_lp_title): its title the one of Lampac kept (MelLpv::$ids) when that replaced
// this very title (the own card and the native one of the Dune share the key, not the title), else its own.
/**
 * @param MelMovie $mv
 * @return MelLpTitle
 */
function mel_lpv_title($mv)
{
    $k = mel_lpv_key($mv);
    $ids = isset(MelLpv::$ids[$k]) ? MelLpv::$ids[$k] : array();
    if (!isset($ids['title_of']) || $ids['title_of'] !== mel_lp_text($mv['title']))
        unset($ids['title']);
    unset($ids['title_of']);
    return mel_lp_title($ids + array('imdb' => $mv['imdb'], 'title' => $mv['title'], 'original_title' => $mv['native'],
        'year' => $mv['year'], 'serial' => $mv['series']));
}

// --- Words.

// Text $key with each {k} of $sub put in, in one pass: a value that reads as a mark itself (a profile named
// "{title}") stays as it is.
/**
 * @param string $lang
 * @param string $key
 * @param array<string, string|int> $sub
 * @return string
 */
function mel_lpv_tr($lang, $key, $sub = array())
{
    $s = mel_tr($lang, $key);
    $pairs = array();
    foreach ($sub as $k => $v)
        $pairs['{' . $k . '}'] = strval($v);
    return $pairs ? strtr($s, $pairs) : $s;
}

// The name of the profile of Lampac of id $id, as "Источник" and the line over the lists show it (mel_src_name); no
// such ready profile (gone on the page since): «Lampac».
/**
 * @param string $id
 * @return string
 */
function mel_lpv_src_name($id)
{
    $name = mel_src_name($id);
    return $name !== '' ? $name : 'Lampac';
}

// The words of reason $why (MelLpWhy codes, lampac.php), the address masked. The detail only where
// the text has {d} and it is short for people (http: the code, accsdb: the message of the
// provider); a curl error, an unknown type or method - only in the log (mel_lp_call, mel_lp_replies).
/**
 * @param string $lang
 * @param string $why
 * @param string $detail
 * @return string
 */
function mel_lpv_why($lang, $why, $detail)
{
    $key = "lp_why_$why";
    $s = mel_tr($lang, $key);
    if ($s === $key)
        $s = mel_tr($lang, 'lp_why_other');
    if ($detail === '')
        return str_replace(array(' ({d})', ': {d}', ' {d}'), '', $s);
    $detail = mel_mask(mel_lp_mask($detail, Mel::$settings['lp']));
    return str_replace('{d}', mel_cut(mel_one_line($detail), 80), $s);
}

// The yellow line of the releases of list $st (lp_note: "<its source> не отвечает — показаны раздачи") in the row of the title
// (mel_gc_head_row, view_gcomps.php), '' none.
/**
 * @param MelState $st
 * @return string
 */
function mel_lpv_note($st)
{
    return !empty($st['lp_on']) || empty($st['lp_note']) ? '' : strval($st['lp_note']);
}

// --- The online list on screen.

// The plate b2 of the quality a balancer claims ("2160p", "1080p", "4K"): its id (k_glyph_<id>), '' none.
/**
 * @param string $q
 * @return string
 */
function mel_lpv_badge($q)
{
    // 8K (4320p): no plate.
    $p = mel_lp_q_num($q);
    $id = $p === 2160 ? '4k' : ($p > 0 ? "{$p}p" : '');
    $pics = mel_k_pic();
    return isset($pics["k_glyph_$id"]) ? $id : '';
}

// --- The filter by voices (the red key, "Озвучка" of "Действия"): the rows of the voices chosen of all balancers. Its state
// 'flt' of the view: the keys of the voices (mel_lpv_voice_key) => their names, in the order of mel_lpv_voices when
// chosen; none: all. It lives with the list of the title (between the episodes too), not past it.

// The key of voice $name for the filter: its studios (mel_track_voice, by mel_voices_same: "Кубик в кубе" and
// "Кубик в Кубе" one), else a dub ("Дубляж [1080, Rus]" and "Дублированный" one; other types by the name:
// "Профессиональный многоголосый" is no "Любительский многоголосый"), else the original, else the name itself; a
// Ukrainian one apart (not by its subtitles: "Оригинал (укр. субтитры)" is the original).
/**
 * @param string $name
 * @return string
 */
function mel_lpv_voice_key($name)
{
    static $memo = array();
    if (isset($memo[$name]))
        return $memo[$name];
    $t = mel_track_voice($name);
    $ua = preg_match('/укр|ukr|україн/iu', preg_replace('/\S*\s*(?:суб|sub)\S*/iu', ' ', $name)) ? ':ua' : '';
    if ($t && $t['studios'])
    {
        $ks = array();
        foreach ($t['studios'] as $x)
            $ks[] = mel_voices_same($x);
        sort($ks);
        $k = 's:' . implode('|', $ks) . $ua;
    }
    else if ($t && $t['types'] === array('dub'))
        $k = 't:dub' . $ua;
    else if ($t && $t['orig'])
        $k = 'o' . $ua;
    else
        $k = 'n:' . mel_voices_key($name);
    if (count($memo) >= 1000)
        $memo = array();
    return $memo[$name] = $k;
}

// The voices of row $r by their key (mel_lpv_voice_key) -> name: its voice, else its tracks (Collaps).
/**
 * @param MelLpRow $r
 * @return array<string, string>
 */
function mel_lpv_row_voices($r)
{
    $out = array();
    foreach ($r['voice'] !== '' ? array($r['voice']) : (isset($r['tracks']) ? $r['tracks'] : array()) as $name)
    {
        $k = mel_lpv_voice_key($name);
        if (!isset($out[$k]))
            $out[$k] = $name;
    }
    return $out;
}

// The voices of the rows of view $v for the menu of the filter (not of a voice without the episode, mel_lpv_no_e): k (the
// key), name (of the first row, a dub of no studio "Дубляж"), n (its balancers); by n, else in the order of Lampac.
/**
 * @param MelLpView $v
 * @param string $lang
 * @return list<array{k: string, name: string, n: int}>
 */
function mel_lpv_voices($v, $lang)
{
    $g = array();
    $done = mel_lpv_eps_done($v);
    foreach ($v['rows'] as $r)
    {
        // A voice without the episode: not on the screen, not in the menu.
        if (mel_lpv_no_e($v, $r, $done))
            continue;
        foreach (mel_lpv_row_voices($r) as $k => $name)
        {
            if (!isset($g[$k]))
                $g[$k] = array('k' => $k, 'name' => $k === 't:dub' ? mel_tr($lang, 'voices_dub') : $name, 'p' => array(), 'at' => count($g));
            $g[$k]['p'][$r['path']] = true;
        }
    }
    usort($g, function ($a, $b)
    {
        return count($a['p']) !== count($b['p']) ? count($b['p']) - count($a['p']) : $a['at'] - $b['at'];
    });
    $out = array();
    foreach ($g as $x)
        $out[] = array('k' => $x['k'], 'name' => $x['name'], 'n' => count($x['p']));
    return $out;
}

// The rows of view $v the screen shows, in its order, in one pass: those of a voice of its filter (mel_lpv_flt_has) and not
// of a voice without the episode (mel_lpv_no_e; the owner 11.12.2026), by balancer - its path (the rows of one path apart
// in the rows, "X ~ 2160p" and "X ~ 1080p" of "Ещё N", one balancer, as 'open' and the filter take them), a balancer of
// none such none; the rows of a balancer in their order; the balancers in the order of their first rows, or by quality
// (mel_lpv_qsort: the best of its rows shown first - mel_lp_q_num, what its line shows, mel_lpv_lines -, of none, "1080" too,
// last, of one quality in the order of the first rows). The rows stay as they are. $all: all the rows so (the filter and the
// episode not looked at; mel_lpv_line_at).
/**
 * @param MelLpView $v
 * @param bool $all
 * @return list<int>
 */
function mel_lpv_shown($v, $all = false)
{
    $by = array();
    $done = $all ? array() : mel_lpv_eps_done($v);
    foreach ($v['rows'] as $i => $r)
    {
        if (!$all && (!mel_lpv_flt_has($v, $r) || mel_lpv_no_e($v, $r, $done)))
            continue;
        $p = $r['path'];
        if (!isset($by[$p]))
            $by[$p] = array(0, count($by), array());
        $by[$p][0] = min($by[$p][0], -mel_lp_q_num($r['quality']));
        $by[$p][2][] = $i;
    }
    // By the quality, then by the first place: the rows never compared.
    if (mel_lpv_qsort())
        sort($by);
    $out = array();
    foreach ($by as $b)
        $out = array_merge($out, $b[2]);
    return $out;
}

// Row $r is of a voice of the filter of view $v (none: all; a row of tracks: one of them).
/**
 * @param MelLpView $v
 * @param MelLpRow $r
 * @return bool
 */
function mel_lpv_flt_has($v, $r)
{
    return !isset($v['flt']) || (bool) array_intersect_key(mel_lpv_row_voices($r), $v['flt']);
}

// --- The order of the balancers (the yellow key, MENU "Сортировать по качеству" / "Порядок как в Балансерах"): as the rows
// are (the order of "Балансеры", mel_lpv_srcs_pick), or by quality. One for all the lists, kept in data_dir/lampac_sort
// ("quality"; none or else: as the rows are), not settings.json (the page writes that one); the rows stay as they are.

// The balancers by quality.
/**
 * @return bool
 */
function mel_lpv_qsort()
{
    if (MelLpv::$qsort === null)
    {
        $f = mel_data_dir() . '/' . MEL_LP_SORT_FILE;
        MelLpv::$qsort = mel_data_dir() !== '' && is_file($f) &&
            trim((string) @file_get_contents($f, false, null, 0, 16), MEL_TRIM) === 'quality';
    }
    return MelLpv::$qsort;
}

// The balancers by quality $on or not, for this run of the plugin; false - not kept in data_dir (the caller logs it).
/**
 * @param bool $on
 * @return bool
 */
function mel_lpv_qsort_set($on)
{
    MelLpv::$qsort = $on;
    return mel_data_dir() !== '' && mel_write_file(mel_data_dir() . '/' . MEL_LP_SORT_FILE, $on ? 'quality' : 'sources');
}

// lp_qsort of the online list $st: the balancers by quality or as the rows are, for all the lists (mel_lpv_qsort_set); the
// cursor on the first line. Folded, unfolded and the filter as they were.
/**
 * @param MelState $st
 * @return MelAction
 */
function mel_lpv_qsort_flip($st)
{
    $on = !mel_lpv_qsort();
    $tag = $on ? 'by quality' : 'as the sources';
    if (!mel_lpv_qsort_set($on))
        mel_log("lampac: balancers $tag not saved, till the plugin restarts");
    $ns = $st;
    $ns['rid'] = mel_rid();
    // The cursor on the first line, as after "Обновить" (mel_lpv_result).
    $L = mel_lpv_lines($ns['lp']);
    $ns['lp']['gc'] = $L ? mel_lpv_put($ns['lp'], $L, $L[0]['i']) : array(0, 0);
    $ns['lp']['gc_new'] = true;
    mel_log("lampac: balancers $tag");
    return mel_list_replace($ns);
}

// The voice of row $r of view $v on screen: its voice, else its one track (mel_lp_row_voice); of tracks (Collaps)
// the one of the filter when one of them only is in it ("LostFilm — дорожкой в плеере"), else "Дорожками в плеере ·
// 7"; none "—".
/**
 * @param MelLpView $v
 * @param MelLpRow $r
 * @param string $lang
 * @return string
 */
function mel_lpv_voice_text($v, $r, $lang)
{
    $one = mel_lp_row_voice($r);
    if ($one !== '')
        return $one;
    $tr = isset($r['tracks']) ? $r['tracks'] : array();
    $vs = $tr && isset($v['flt']) ? array_intersect_key(mel_lpv_row_voices($r), $v['flt']) : array();
    if (count($vs) === 1)
        return mel_lpv_tr($lang, 'lp_track_one', array('name' => reset($vs)));
    return $tr ? mel_lpv_tr($lang, 'lp_tracks', array('n' => count($tr))) : "\xE2\x80\x94";
}

// View $v of list $st with its filter when a row has a voice of it (those there shown); else none, the yellow line
// "В S1 E5 нет LostFilm — показаны все", of more voices "В S1 E5 нет выбранных озвучек — показаны все" (flt_gone: the
// line is of it), the filter kept in flt_held (flt_held_e: the episode it went): a filter gone so comes back of itself on
// an episode with a row of it (←/→ of the season, "Ещё N", "Обновить"; the yellow line gone - the callers drop the one of
// flt_gone), the yellow line only on the episode it went (held and none of it on another: all shown, no line); a search
// of another season, a filter chosen (mel_lpv_flt_set) or dropped for a row (mel_lpv_flt_show) forget it. No row on the
// screen without it either (no voice has the episode, mel_lpv_none_ep): kept, for the episodes its voices have.
/**
 * @param MelLpView $v
 * @param MelState $st
 * @return MelLpView
 */
function mel_lpv_flt_keep($v, $st)
{
    $held = !isset($v['flt']) && isset($v['flt_held']);
    $at = isset($v['flt_held_e']) ? $v['flt_held_e'] : $st['e'];
    if ($held)
    {
        $v['flt'] = $v['flt_held'];
        mel_log('lampac: the filter ' . implode(', ', array_keys($v['flt'])) . ' held, tried on ' . mel_ep_tag($st));
    }
    unset($v['flt_held'], $v['flt_held_e']);
    if (!isset($v['flt']) || mel_lpv_shown($v))
        return $v;
    $any = $v;
    unset($any['flt']);
    if (!mel_lpv_shown($any))
        return $v;
    $v['flt_held'] = $v['flt'];
    unset($v['flt']);
    $v['flt_held_e'] = $held ? $at : $st['e'];
    if ($held && $at !== $st['e'])
    {
        mel_log('lampac: no voice of the filter held in ' . mel_ep_tag($st) . ', all shown, held still, no yellow line');
        return $v;
    }
    if (count($v['flt_held']) === 1)
        $key = $st['e'] > 0 ? 'lp_flt_gone' : 'lp_flt_gone_movie';
    else
        $key = $st['e'] > 0 ? 'lp_flt_gone_many' : 'lp_flt_gone_many_movie';
    $v['note'] = mel_lpv_tr($st['lang'], $key, array('se' => "S{$st['s']} E{$st['e']}", 'voice' => reset($v['flt_held'])));
    mel_log('lampac: no voice of the filter in ' . mel_ep_tag($st) . ', all shown, the filter held');
    $v['flt_gone'] = true;
    return $v;
}

// View $v with its row $i on screen: the filter dropped when it hides that one (all shown, no yellow line of it, the
// filter held by mel_lpv_flt_keep forgotten). A row of a voice without the episode (mel_lpv_no_e) is hidden with the
// filter or without it: the filter stays (the cursor near the row: mel_lpv_line_at).
/**
 * @param MelLpView $v
 * @param int $i
 * @return MelLpView
 */
function mel_lpv_flt_show($v, $i)
{
    if (!isset($v['flt']) || !isset($v['rows'][$i]) || mel_lpv_flt_has($v, $v['rows'][$i]) ||
        mel_lpv_no_e($v, $v['rows'][$i], mel_lpv_eps_done($v)))
        return $v;
    mel_log("lampac: row $i not of the filter " . implode(', ', array_keys($v['flt'])) . ', all shown');
    unset($v['flt'], $v['flt_gone'], $v['flt_held'], $v['flt_held_e']);
    return $v;
}

// The name of the filter of view $v: its first voice on the screen (mel_lpv_flt_seen; cut to $w px of the hints; 0:
// whole), "+N" of the others there ("LostFilm +2"); none "все".
/**
 * @param MelLpView $v
 * @param string $lang
 * @param int $w
 * @return string
 */
function mel_lpv_flt_name($v, $lang, $w = 0)
{
    if (!isset($v['flt']))
        return mel_tr($lang, 'lp_flt_any');
    $n = count(mel_lpv_flt_seen($v));
    $name = mel_lpv_flt_first($v);
    if ($w > 0)
        $name = MelKit::cut($name, MEL_K_PX_ROW, '', $w);
    return $n > 1 ? mel_lpv_tr($lang, 'lp_flt_more', array('name' => $name, 'n' => $n - 1)) : $name;
}

// The first voice of the filter of view $v on the screen (mel_lpv_flt_seen; mel_lpv_flt_name: the name of the filter), ''
// none.
/**
 * @param MelLpView $v
 * @return string
 */
function mel_lpv_flt_first($v)
{
    $on = mel_lpv_flt_seen($v);
    return $on ? strval(reset($on)) : '';
}

// The voices of the filter of view $v the screen has (those of mel_lpv_voices: not a voice without the episode,
// mel_lpv_no_e - it stays in the filter for the episodes it has), in the order of the filter; none of them there (no
// voice has the episode, mel_lpv_none_ep): all of the filter. No filter: none.
/**
 * @param MelLpView $v
 * @return array<string, string>
 */
function mel_lpv_flt_seen($v)
{
    if (!isset($v['flt']))
        return array();
    $on = array();
    foreach (mel_lpv_voices($v, 'en') as $x)
        $on[$x['k']] = true;
    $out = array_intersect_key($v['flt'], $on);
    return $out ? $out : $v['flt'];
}

// The row of the tabs of the online list $st, lines $L, MEL_GC_LW wide (mel_gc_tabs_line; MelKit::tabs in its group
// MEL_GC_TABS), in the order of the colour keys, each as its dot and its label, the one that is on on its plate: the
// filter, "Озвучка: все" or "Озвучка: LostFilm +2" (on), always with the chevron down - it opens a list (no voice in
// the list: none); the green key, "Свернуть все" (mel_lpv_fold_word), an action with no state (no balancer of 2 rows:
// none); the order, "Качество", on by quality (mel_lpv_qsort), no arrow (no row: none). A remote the firmware knows is
// without the colour keys: no dots, no green tab, of the order a state only - "По качеству" on by quality, else none
// (MENU has the items; mel_lpv_can). At the right the name of the source (mel_gc_from, no number of errors: MENU has
// them). No room: the green one in a short word ("Свернуть"), then the name of the filter shorter, 80 px at least; the
// order always, the name of the source shorter or none then. No coordinate: the root of the page sets it.
/**
 * @param MelState $st
 * @param list<MelLpLine> $L
 * @return MelKitItem
 */
function mel_lpv_tabs($st, $L)
{
    $v = $st['lp'];
    $lang = mel_gc_lang($st);
    $keys = mel_gc_color_keys();
    // What the name of the source takes with its icon (mel_gc_from), the gap before it.
    $from = mel_src_in_menu() ? mel_src_name(mel_src_now($st)) : '';
    $room = MEL_GC_LW - ($from === '' ? 0 :
        min(300, MEL_K_ICON_SORT + MEL_K_KEY_DOT_GAP + MelKit::w($from, MEL_K_PX_ROW)) + MEL_K_HINT_GAP);
    $flt = mel_lpv_can($st, $L, 'red', 'tab');
    $green = mel_lpv_can($st, $L, 'green', 'tab');
    $yellow = mel_lpv_can($st, $L, 'yellow', 'tab');
    $qs = mel_lpv_qsort();
    $short = false;
    $nw = 360;
    while (true)
    {
        $tabs = array();
        if ($flt)
            $tabs[] = array('key' => $keys ? 'red' : '', 'state' => isset($v['flt']) ? 'on' : '', 'icon' => 'k_icon_chevron-down',
                'label' => mel_lpv_tr($lang, 'lp_flt_tab', array('name' => mel_lpv_flt_name($v, $lang, $nw))));
        $fold = $green ? mel_lpv_fold_word($L, $lang, $short) : '';
        if ($fold !== '')
            $tabs[] = array('key' => 'green', 'label' => $fold, 'icon' => '');
        if ($yellow)
            $tabs[] = array('key' => $keys ? 'yellow' : '', 'state' => $qs ? 'on' : '', 'icon' => '',
                'label' => mel_tr($lang, $keys ? 'lp_qsort_key' : 'lp_qsort_tab'));
        $t = MelKit::tabs($tabs);
        $over = $t['x1'] - $t['x0'] - $room;
        if ($over <= 0)
            break;
        if ($fold !== '' && !$short)
        {
            $short = true;
            continue;
        }
        // From the name as wide as it is, not from 360.
        $nw = min($nw, MelKit::w(mel_lpv_flt_first($v), MEL_K_PX_ROW));
        if (!$flt || !isset($v['flt']) || $nw <= 80)
            break;
        $nw = max(80, $nw - $over);
    }
    $t = $tabs ? $t : null;
    $src = mel_gc_from($st, MEL_GC_LW - ($t !== null ? $t['x1'] - $t['x0'] + MEL_K_HINT_GAP : 0));
    return mel_gc_tabs_line($t, $src !== null ? array($src) : array());
}

// Lines of the online list of view $v on screen (the rows of its filter, mel_lpv_shown): the rows of a balancer in a run of 2 and more
// after a line of it, shown under it when it is unfolded ('open' of the view: its path), else none; a row alone as one line; "Ещё N
// источников" last. A line: k (head: of a balancer unfolded; shut: folded; row: under a head; one: alone; more), i (the row; of a
// head and shut its first; of more the number of rows), n (of a head and shut its rows), q (the quality it shows: of a head and
// shut the best of its rows, of a row under it only another one, '' none). A balancer is a run of rows of one path here: right as
// mel_lpv_shown puts the rows of one path together (the rows of a path apart in the rows too).
/**
 * @param MelLpView $v
 * @return list<MelLpLine>
 */
function mel_lpv_lines($v)
{
    $ids = mel_lpv_shown($v);
    $out = array();
    $c = count($ids);
    for ($a = 0; $a < $c; $a = $b)
    {
        $b = $a + 1;
        while ($b < $c && $v['rows'][$ids[$b]]['path'] === $v['rows'][$ids[$a]]['path'])
            $b++;
        $best = '';
        for ($j = $a; $j < $b; $j++)
        {
            $q = $v['rows'][$ids[$j]]['quality'];
            if ($q !== '' && ($best === '' || mel_lp_q_num($q) > mel_lp_q_num($best)))
                $best = $q;
        }
        if ($b - $a > 1)
        {
            $open = isset($v['open'][$v['rows'][$ids[$a]]['path']]);
            $out[] = array('k' => $open ? 'head' : 'shut', 'i' => $ids[$a], 'n' => $b - $a, 'q' => $best);
            if (!$open)
                continue;
        }
        for ($j = $a; $j < $b; $j++)
        {
            $q = $v['rows'][$ids[$j]]['quality'];
            $same = $q === $best || (mel_lp_q_num($q) > 0 && mel_lp_q_num($q) === mel_lp_q_num($best));
            $out[] = array('k' => $b - $a > 1 ? 'row' : 'one', 'i' => $ids[$j], 'n' => 0, 'q' => $b - $a > 1 && $same ? '' : $q);
        }
    }
    if ($v['left'] > 0)
        $out[] = array('k' => 'more', 'i' => count($v['rows']), 'n' => 0, 'q' => '');
    return $out;
}

// The line of lines $L of view $v of row $i: its line (of a balancer folded: that one); a row not on the screen (of no voice
// of the filter, of a voice without the episode: mel_lpv_no_e) - the line of the nearest row of its balancer there (the
// one after it first), none - of the balancer after it, else of the one before, in the order of all the rows
// (mel_lpv_shown, $all; the owner 11.12.2026: the cursor on a row hidden by ←/→ goes to its neighbour, the balancer gone -
// to the next); a row past the rows "Ещё N", else the last line. Not by the numbers of the rows: by quality (mel_lpv_qsort)
// a balancer later in the rows comes first.
/**
 * @param MelLpView $v
 * @param list<MelLpLine> $L
 * @param int $i
 * @return int
 */
function mel_lpv_line_at($v, $L, $i)
{
    // The line of each row and of each balancer folded ("p:" its path).
    $at = array();
    $more = count($L) - 1;
    foreach ($L as $j => $l)
    {
        if ($l['k'] === 'more')
            $more = $j;
        else if ($l['k'] !== 'head')
            $at[$l['k'] === 'shut' ? 'p:' . $v['rows'][$l['i']]['path'] : $l['i']] = $j;
    }
    if (!isset($v['rows'][$i]))
        return $more;
    $all = mel_lpv_shown($v, true);
    $k = (int) array_search($i, $all, true);
    $path = $v['rows'][$i]['path'];
    $own = array();
    $rest = array();
    foreach (array_merge(array_slice($all, $k + 1), array_reverse(array_slice($all, 0, $k))) as $c)
    {
        if ($v['rows'][$c]['path'] === $path)
            $own[] = $c;
        else
            $rest[] = $c;
    }
    foreach (array_merge(array($i), $own, $rest) as $c)
    {
        if (isset($at[$c]))
            return $at[$c];
        if (isset($at['p:' . $v['rows'][$c]['path']]))
            return $at['p:' . $v['rows'][$c]['path']];
    }
    return $more;
}

// The row of line $j of lines $L, -1 for "Ещё N" and a line of a balancer.
/**
 * @param list<MelLpLine> $L
 * @param int $j
 * @return int
 */
function mel_lpv_row_of($L, $j)
{
    return isset($L[$j]) && ($L[$j]['k'] === 'row' || $L[$j]['k'] === 'one') ? $L[$j]['i'] : -1;
}

// Line $j of lines $L is of a balancer of 2 and more rows (head, shut).
/**
 * @param list<MelLpLine> $L
 * @param int $j
 * @return bool
 */
function mel_lpv_is_bal($L, $j)
{
    return isset($L[$j]) && ($L[$j]['k'] === 'head' || $L[$j]['k'] === 'shut');
}

// The line of the balancer of line $j of lines $L: of a row under a head that head, else $j.
/**
 * @param list<MelLpLine> $L
 * @param int $j
 * @return int
 */
function mel_lpv_bal_of($L, $j)
{
    if (isset($L[$j]) && $L[$j]['k'] === 'row')
    {
        while ($j > 0 && $L[$j]['k'] !== 'head')
            $j--;
    }
    return $j;
}

// The place of line $j of lines $L for the cursor in other lines of the list (mel_lpv_put_at): its row (of a line of a balancer
// its first, "Ещё N" the number of rows), whether the line is of a balancer.
/**
 * @param list<MelLpLine> $L
 * @param int $j
 * @return array{int, bool}
 */
function mel_lpv_mark($L, $j)
{
    return isset($L[$j]) ? array($L[$j]['i'], mel_lpv_is_bal($L, $j)) : array(0, false);
}

// The cursor of lines $L of view $v put on place $m (mel_lpv_mark): of a line of a balancer the line of the balancer of its
// row, else its row (mel_lpv_put).
/**
 * @param MelLpView $v
 * @param list<MelLpLine> $L
 * @param array{int, bool} $m
 * @return array{int, int}
 */
function mel_lpv_put_at($v, $L, $m)
{
    $j = max(0, mel_lpv_line_at($v, $L, $m[0]));
    return mel_lpv_put_line($L, $m[1] ? mel_lpv_bal_of($L, $j) : $j);
}

// Cursor $sel, $top of lines $L as the list keeps it: the top no further than the list allows (a top of more lines: a
// balancer folded); on the first row under a head that head on screen too.
/**
 * @param list<MelLpLine> $L
 * @param int $sel
 * @param int $top
 * @return array{int, int}
 */
function mel_lpv_fix($L, $sel, $top)
{
    $top = max(min($top, count($L) - MEL_GC_VIS), $sel - MEL_GC_VIS + 1);
    if ($sel > 0 && isset($L[$sel - 1]) && $L[$sel - 1]['k'] === 'head')
        $top = min($top, $sel - 1);
    return array($sel, max(0, min($top, $sel)));
}

// One key of lines $L (mel_gc_step).
/**
 * @param list<MelLpLine> $L
 * @param int $sel
 * @param int $top
 * @param 'up'|'down'|'pgup'|'pgdn' $key
 * @return array{int, int}
 */
function mel_lpv_step($L, $sel, $top, $key)
{
    list($nsel, $ntop) = mel_gc_step($sel, $top, count($L), $key);
    return mel_lpv_fix($L, $nsel, $ntop);
}

// The cursor of lines $L of view $v put on row $i (mel_lpv_line_at) in the middle of the screen, as far as the
// list allows. -> array(sel, top).
/**
 * @param MelLpView $v
 * @param list<MelLpLine> $L
 * @param int $i
 * @return array{int, int}
 */
function mel_lpv_put($v, $L, $i)
{
    return mel_lpv_put_line($L, max(0, mel_lpv_line_at($v, $L, $i)));
}

// The cursor of lines $L put on line $j in the middle of the screen, as far as the list allows. -> array(sel, top).
/**
 * @param list<MelLpLine> $L
 * @param int $j
 * @return array{int, int}
 */
function mel_lpv_put_line($L, $j)
{
    list($sel, $top) = mel_gc_cursor($j, count($L));
    return mel_lpv_fix($L, $sel, $top);
}

// The number of lines $L but "Ещё N" (of the counter).
/**
 * @param list<MelLpLine> $L
 * @return int
 */
function mel_lpv_count($L)
{
    $n = count($L);
    return $n > 0 && $L[$n - 1]['k'] === 'more' ? $n - 1 : $n;
}

// The counter of line $sel of lines $L of view $v (mel_gc_counter): of the lines but "Ещё N" (on it: the last); no
// line: "0 / 0", of a view whose balancers are all off (mel_lpv_all_off) or of an episode no voice has (mel_lpv_none_ep)
// none.
/**
 * @param MelLpView $v
 * @param list<MelLpLine> $L
 * @param int $sel
 * @return MelKitItem
 */
function mel_lpv_counter($v, $L, $sel)
{
    return mel_gc_counter(mel_lpv_all_off($v) || mel_lpv_none_ep($v) ? 0 : $sel + 1, mel_lpv_count($L));
}

// Whether the balancers of view $v are all off: no row, none of its sources on, some found off ("Балансеры"), none
// turned on there not asked yet (its 'unasked': mel_lpv_srcs_view, the search anew cancelled).
/**
 * @param MelLpView $v
 * @return bool
 */
function mel_lpv_all_off($v)
{
    return !$v['rows'] && !$v['sources'] && !empty($v['off']) && empty($v['unasked']);
}

// The state in place of the lines of a list whose balancers are all off (mel_lpv_all_off; the owner 11.12.2026), in
// $lang (mel_lpv_state_box): the icon circle-minus, «Все балансеры выключены», what to do - the item "Балансеры" of
// "Действия".
/**
 * @param string $lang
 * @return MelKitItem
 */
function mel_lpv_off_box($lang)
{
    $how = mel_lpv_tr($lang, 'lp_off_how', array('actions' => mel_tr($lang, 'gc_actions'),
        'item' => mel_tr($lang, 'lp_srcs_menu')));
    return mel_lpv_state_box('k_icon_circle-minus', mel_tr($lang, 'lp_off_title'), $how, 'lp off');
}

// A state in place of the lines of a list ($id the ids of its items), as the column of a screen of an error
// (mel_ks_screen): the place of icon $icon (MEL_K_ICON_PAGE, text 2) -MEL_K_ICON_GAP_PAGE- the stack of $title
// (MEL_K_PX_STATUS_TITLE, text 1) -s- $how ('': none; MEL_K_PX_DESCRIPTION, text 2), each one line cut at the width of
// the lines. No coordinate: the place MEL_GC_LIST sets it (mel_gc_places).
/**
 * @param string $icon
 * @param string $title
 * @param string $how
 * @param string $id
 * @return MelKitItem
 */
function mel_lpv_state_box($icon, $title, $how, $id)
{
    $tw = mel_gc_row_w() - MEL_K_ICON_PAGE - MEL_K_ICON_GAP_PAGE;
    $texts = array(MelKit::text($title, MEL_K_PX_STATUS_TITLE, MEL_K_C_TEXT1, array('w' => $tw)));
    if ($how !== '')
        $texts[] = MelKit::text($how, MEL_K_PX_DESCRIPTION, MEL_K_C_TEXT2, array('w' => $tw));
    // The row goes by its texts: its line is that of the title, the icon on it.
    return MelKit::row(array(MelKit::icon_slot($icon, MEL_K_ICON_PAGE, MEL_K_C_TEXT2),
        MelKit::stack($texts, 's', "$id texts", array('align' => 'fill', 'w' => $tw))), MEL_K_ICON_GAP_PAGE, $id,
        array('by_text' => true));
}

// A colour key of the online list $st, lines $L, is there at place $at, one for the three places. $key: 'red' the
// filter by voices (a list with voices), 'green' all folded or unfolded (a line of a balancer of 2 rows), 'yellow' the
// order by quality (a list with rows on the screen). $at: 'key' the key is bound (mel_lpv_screen); 'tab' its tab is shown
// (mel_lpv_tabs) - the green one with the colour keys only, the yellow one without them only on (by quality); 'menu'
// its item of the panel "Действия" (mel_lpv_actions) - always, with the colour keys too.
/**
 * @param MelState $st
 * @param list<MelLpLine> $L
 * @param string $key
 * @param string $at
 * @return bool
 */
function mel_lpv_can($st, $L, $key, $at)
{
    if ($key === 'red')
        $can = (bool) mel_lpv_voices($st['lp'], mel_gc_lang($st));
    else if ($key === 'green')
        $can = mel_lpv_fold_state($L) !== '';
    else
        $can = mel_lpv_count($L) > 0;
    if ($at === 'tab' && $key === 'green')
        return $can && mel_gc_color_keys();
    if ($at === 'tab' && $key === 'yellow')
        return $can && (mel_gc_color_keys() || mel_lpv_qsort());
    return $can;
}

// --- Folding (ENTER on the line of a balancer, the green key, MENU "Развернуть все" / "Свернуть все"): the rows of a
// balancer shown under its line or not. Its state 'open' of the view: the paths of the balancers unfolded; none: all folded,
// as a list opens. It lives with the list of the title (between the episodes, "Обновить", back from the player), as 'flt'.

// Of lines $L: '' no line of a balancer, 'open' one unfolded, else 'shut'.
/**
 * @param list<MelLpLine> $L
 * @return string
 */
function mel_lpv_fold_state($L)
{
    $out = '';
    foreach ($L as $l)
    {
        if ($l['k'] === 'head')
            return 'open';
        if ($l['k'] === 'shut')
            $out = 'shut';
    }
    return $out;
}

// The words of the green key of lines $L: "Свернуть все" one unfolded, "Развернуть все" ($short: "Свернуть", "Развернуть");
// '' no line of a balancer.
/**
 * @param list<MelLpLine> $L
 * @param string $lang
 * @param bool $short
 * @return string
 */
function mel_lpv_fold_word($L, $lang, $short = false)
{
    $f = mel_lpv_fold_state($L);
    if ($f === '')
        return '';
    if ($f === 'open')
        return mel_tr($lang, $short ? 'lp_fold' : 'lp_fold_all');
    return mel_tr($lang, $short ? 'lp_unfold' : 'lp_unfold_all');
}

// lp_pick on line $sel of a balancer of the online list $st ($top the first line on screen): folded - its rows shown under
// it, the cursor on the first of them; unfolded - folded, the cursor on its line. The screen replaced from the state, no
// request (as mel_lpv_flt_set).
/**
 * @param MelState $st
 * @param int $sel
 * @param int $top
 * @return MelAction
 */
function mel_lpv_fold($st, $sel, $top)
{
    $L = mel_lpv_lines($st['lp']);
    $i = $L[$sel]['i'];
    $path = $st['lp']['rows'][$i]['path'];
    $open = $L[$sel]['k'] === 'shut';
    $ns = $st;
    $ns['rid'] = mel_rid();
    if ($open)
        $ns['lp']['open'][$path] = true;
    else
        unset($ns['lp']['open'][$path]);
    $nl = mel_lpv_lines($ns['lp']);
    $j = mel_lpv_bal_of($nl, max(0, mel_lpv_line_at($ns['lp'], $nl, $i)));
    $ns['lp']['gc'] = mel_lpv_fix($nl, $open && isset($nl[$j + 1]) ? $j + 1 : $j, $top);
    $ns['lp']['gc_new'] = true;
    mel_log("lampac: balancer $path " . ($open ? 'unfolded' : 'folded') . ", {$L[$sel]['n']} rows");
    return mel_list_replace($ns);
}

// lp_fold (the green key, MENU "Развернуть все" / "Свернуть все") of the online list $st, the cursor on line $sel: one
// unfolded - all folded, else all unfolded; the cursor on the line of the balancer it was on (on a row alone: on it). No line of
// a balancer: nothing.
/**
 * @param MelState $st
 * @param int $sel
 * @return MelAction|null
 */
function mel_lpv_fold_all($st, $sel)
{
    $L = mel_lpv_lines($st['lp']);
    $f = mel_lpv_fold_state($L);
    if ($f === '')
    {
        mel_log('lampac: fold: no balancer of 2 rows, nothing');
        return null;
    }
    $m = mel_lpv_mark($L, mel_lpv_bal_of($L, $sel));
    $ns = $st;
    $ns['rid'] = mel_rid();
    unset($ns['lp']['open']);
    if ($f === 'shut')
        $ns['lp']['open'] = mel_lpv_open_all($st['lp']);
    $nl = mel_lpv_lines($ns['lp']);
    $ns['lp']['gc'] = mel_lpv_put_at($ns['lp'], $nl, $m);
    $ns['lp']['gc_new'] = true;
    mel_log('lampac: all balancers ' . ($f === 'shut' ? 'unfolded' : 'folded'));
    return mel_list_replace($ns);
}

// 'open' of view $v with all its balancers unfolded.
/**
 * @param MelLpView $v
 * @return array<string, bool>
 */
function mel_lpv_open_all($v)
{
    $out = array();
    foreach ($v['rows'] as $r)
        $out[$r['path']] = true;
    return $out;
}

// Columns of lines $L of view $v: the plate of the quality (b2, as wide as the widest of the lines), the balancer, the
// voice of a line alone (after the widest name of those). -> array(x of the balancer, x of the voice of a line alone,
// the width of the plates; 0 none).
/**
 * @param MelLpView $v
 * @param list<MelLpLine> $L
 * @return array{int, int, int}
 */
function mel_lpv_cols($v, $L)
{
    $bw = 0;
    $sw = 0;
    foreach ($L as $l)
    {
        $b = mel_lpv_badge($l['q']);
        if ($b !== '')
            $bw = max($bw, MelKit::b2_w($b));
        if ($l['k'] === 'one')
            $sw = max($sw, min(MEL_LPV_SRC_W, MelKit::w($v['rows'][$l['i']]['src'], MEL_K_PX_ROW)));
    }
    $x = MEL_GC_PAD + ($bw > 0 ? $bw + MEL_K_GAP_M : 0);
    return array($x, $x + $sw + MEL_K_GAP_L, $bw);
}

// The columns of lines $L of view $v: those of its last full view (gc_cols, mel_lpv_folder_view), else counted
// (mel_lpv_cols) - they go over all the lines, a step does not count them again.
/**
 * @param MelLpView $v
 * @param list<MelLpLine> $L
 * @return array{int, int, int}
 */
function mel_lpv_cols_st($v, $L)
{
    return isset($v['gc_cols']) ? $v['gc_cols'] : mel_lpv_cols($v, $L);
}

// Children of line $j (mel_gc_line) of view $v, of its lines $L, $top the first line on screen, on the components
// of the kit as a row of the releases (mel_gc_row_items; $on: on the plate of the focus, its texts white), a line of
// the list (MelKit::list_line, mel_gc_list: MEL_GC_PAD from its ends; on the baseline of a text MEL_K_PX_ROW, whatever
// its first item): a rule over a block of an unfolded balancer and after it (none between the lines of the balancers
// folded and the rows alone; MelKit::list_rule); the quality of the line (mel_lpv_lines): its plate b2 in the column of
// the plates (from the pad to -m- before $c[0], mel_lpv_cols), else "до 4320p" at the right end; a balancer -
// MelKit::group_line from $c[0]: its name, the number of its rows dimmed ("12 потоков"), the chevron: down folded, up
// unfolded; a row under it - the voice MEL_LPV_INDENT after $c[0], on the first line of the screen the balancer dimmed
// before it (-l- at least after it); a row alone - the balancer from $c[0] and the voice from $c[1]; a row watched: the
// bar of the share (MelKit::list_bar). A row marked watched (mel_lpv_seen) the history icon -s- after its voice, a
// balancer folded with one inside after its chevron (variant C of the owner 04.12.2026). The line "Ещё N источников —
// Обновить", dimmed.
/**
 * @param MelLpView $v
 * @param list<MelLpLine> $L
 * @param int $j
 * @param array{int, int, int} $c
 * @param bool $on
 * @param int $top
 * @param string $lang
 * @param list<int>|null $shown mel_lpv_shown($v) when already counted for this draw, null none
 * @return list<MelGcComp>
 */
function mel_lpv_row_items($v, $L, $j, $c, $on, $top, $lang, $shown = null)
{
    $list = mel_gc_list();
    // Between the pads of the line.
    $w = $list['w'] - 2 * MEL_GC_PAD;
    $o = array('step' => MEL_GC_ROW_H, 'pad' => MEL_GC_PAD, 'px' => MEL_K_PX_ROW, 'w' => $w);
    $fg = $on ? MEL_K_C_ON_ACCENT : MEL_K_C_TEXT1;
    $fg3 = $on ? MEL_K_C_ON_ACCENT2 : MEL_K_C_TEXT3;
    $l = $L[$j];
    if ($l['k'] === 'more')
    {
        $t = mel_lpv_tr($lang, 'lp_more', array('n' => $v['left'], 'sources' => mel_gc_plural($lang, $v['left'], 'lp_sources')));
        $t = MelKit::list_line(array(MelKit::text($t, MEL_K_PX_ROW, $fg3, array('w' => $w))), 'm', 'row', $o);
        return $t['defs'];
    }
    $r = $v['rows'][$l['i']];
    $d = array();
    $flat = array('one' => true, 'shut' => true);
    if ($j > 0 && $l['k'] !== 'row' && !(isset($flat[$l['k']]) && isset($flat[$L[$j - 1]['k']])))
    {
        $rule = MelKit::list_rule($list, "rule$j", 0);
        $d = $rule['defs'];
    }
    $it = array();
    $gaps = array();
    $b = mel_lpv_badge($l['q']);
    // The column of the plates, of a list with a plate in a line.
    if ($c[0] > MEL_GC_PAD)
    {
        $it[] = MelKit::cell($b !== '' ? MelKit::b2($b, $c[2]) : null, $c[0] - MEL_GC_PAD - MEL_K_GAP_M);
        $gaps[] = 'm';
    }
    // "до 2160p" at the right only of no plate (8K, a quality not known): the plate says it, the card too.
    $qt = null;
    $room = $w;
    if ($l['q'] !== '' && $b === '')
    {
        $qt = MelKit::text(mel_lpv_tr($lang, 'lp_side_q', array('q' => $l['q'])), MEL_K_PX_ROW, $fg);
        $room -= $qt['x1'] - $qt['x0'] + MEL_K_GAP_M;
    }
    $seen = mel_lpv_seen($v, $l, $shown);
    $mark = $seen ? MelKit::icon('k_icon_history', MEL_K_ICON_LIST_HISTORY, $on ? MEL_K_C_ON_ACCENT2 : MEL_K_C_TEXT2) : null;
    if ($mark)
        $room -= $mark['x1'] - $mark['x0'] + MEL_K_GAP_S;
    if ($l['k'] === 'head' || $l['k'] === 'shut')
        $it[] = MelKit::group_line(MelKit::cut($r['src'], MEL_K_PX_ROW, '', MEL_LPV_SRC_W),
            $l['n'] . ' ' . mel_gc_plural($lang, $l['n'], 'lp_streams'), $l['k'] === 'head', $on);
    else
    {
        // The balancer before the voice: the column of a row alone; above the voice of a row under it, the first on
        // the screen, dimmed; else none, the voice indented.
        $src = $l['k'] === 'one' || $j === $top ?
            MelKit::text($r['src'], MEL_K_PX_ROW, $l['k'] === 'one' ? $fg : $fg3, array('w' => MEL_LPV_SRC_W)) : null;
        $sw = $l['k'] === 'one' ? $c[1] - $c[0] : MEL_LPV_INDENT;
        if ($l['k'] === 'row' && $src !== null)
            $sw = max($sw, $src['x1'] - $src['x0'] + MEL_K_GAP_L);
        $it[] = MelKit::cell($src, $sw - MEL_K_GAP_L);
        $gaps[] = 'l';
        $it[] = MelKit::text(mel_lpv_voice_text($v, $r, $lang), MEL_K_PX_ROW, $fg,
            array('w' => max(40, MEL_GC_PAD + $room - $c[0] - $sw)));
    }
    if ($mark)
    {
        $it[] = $mark;
        $gaps[] = 's';
    }
    if ($qt)
    {
        $it[] = MelKit::spring();
        $it[] = $qt;
        $gaps[] = 'm';
    }
    $line = MelKit::list_line($it, $gaps ? $gaps : 'm', 'row', $o);
    $d = array_merge($d, $line['defs']);
    $share = ($l['k'] === 'row' || $l['k'] === 'one') && isset($v['gc_prog'][$r['key']]) ? $v['gc_prog'][$r['key']] : 0;
    if ($share > 0)
    {
        $bar = MelKit::list_bar($list, MEL_K_LIST_BAR_H, $share);
        $d = array_merge($d, $bar['defs']);
    }
    return $d;
}

// Line $l of view $v (mel_lpv_lines) is marked watched: a row of it (row, one) whose key is of the progress of the view
// (gc_prog, mel_wh_seen: a share of this movie or episode, or the key of the latest record of the card - the voice of
// the last episode of a series), a balancer folded (shut) with such a row among those the screen shows (mel_lpv_shown,
// counted once for a draw and given as $shown).
/**
 * @param MelLpView $v
 * @param MelLpLine $l
 * @param list<int>|null $shown mel_lpv_shown($v) when already counted, null none
 * @return bool
 */
function mel_lpv_seen($v, $l, $shown = null)
{
    $prog = isset($v['gc_prog']) ? $v['gc_prog'] : array();
    if (!$prog || !isset($v['rows'][$l['i']]))
        return false;
    if ($l['k'] === 'row' || $l['k'] === 'one')
        return isset($prog[$v['rows'][$l['i']]['key']]);
    if ($l['k'] !== 'shut')
        return false;
    $path = $v['rows'][$l['i']]['path'];
    if ($shown === null)
        $shown = mel_lpv_shown($v);
    foreach ($shown as $i)
    {
        if ($v['rows'][$i]['path'] === $path && isset($prog[$v['rows'][$i]['key']]))
            return true;
    }
    return false;
}

// The builder of a line of view $v of lines $L (mel_gc_list_box, mel_gc_cursor_changes), its columns $c, $top the first
// line on the screen: j, on -> its children (mel_lpv_row_items); $shown mel_lpv_shown($v) of the draw (none: counted).
/**
 * @param MelLpView $v
 * @param list<MelLpLine> $L
 * @param array{int, int, int} $c
 * @param int $top
 * @param string $lang
 * @param list<int>|null $shown
 * @return callable(int, bool): list<MelGcComp>
 */
function mel_lpv_line_mk($v, $L, $c, $top, $lang, $shown = null)
{
    if ($shown === null)
        $shown = mel_lpv_shown($v);
    return function ($j, $on) use ($v, $L, $c, $top, $lang, $shown)
    {
        return mel_lpv_row_items($v, $L, $j, $c, $on, $top, $lang, $shown);
    };
}

// The group 'card' of line $j of lines $L of view $v (mel_gc_card_group of mel_lpv_card): the left column of the page.
/**
 * @param MelState $st
 * @param MelLpView $v
 * @param list<MelLpLine> $L
 * @param int $j
 * @return MelKitItem
 */
function mel_lpv_card_box($st, $v, $L, $j)
{
    return mel_gc_card_group(isset($L[$j]) ? mel_lpv_card($st, $v, $L[$j]) : null);
}

// The card of line $l (mel_lpv_lines) of view $v, stacks of the kit as the card of a release
// (mel_gc_card_box): beside the poster (mel_gc_card_top, its column mel_gc_side_h high: without a poster as high as
// it) the balancer (MEL_K_PX_LIST_LEAD) and "до 2160p"; under it (-m-) the fields (mel_gc_field, -s- apart): the
// voice, the subtitles that do not go to the player. The quality and the profile of Lampac are not there: the line
// under the balancer and the source in the head say them (owner 11.12.2026). Of the line of a balancer (its quality
// $l['q'], '' none): no fields. The row "Ещё N" and none: no card, null.
/**
 * @param MelState $st
 * @param MelLpView $v
 * @param MelLpLine $l
 * @return MelKitItem|null
 */
function mel_lpv_card($st, $v, $l)
{
    $i = $l['i'];
    if (!isset($v['rows'][$i]))
        return null;
    $r = $v['rows'][$i];
    $bal = $l['k'] === 'head' || $l['k'] === 'shut';
    $q = $bal ? $l['q'] : $r['quality'];
    $lang = mel_gc_lang($st);
    $poster = mel_img($st['movie']['poster']) !== '';
    $so = array('w' => mel_gc_side_w($poster));
    $side = array(MelKit::text($r['src'], MEL_K_PX_LIST_LEAD, MEL_K_C_TEXT1, $so));
    if ($q !== '')
        $side[] = MelKit::text(mel_lpv_tr($lang, 'lp_side_q', array('q' => $q)), MEL_K_PX_ROW, MEL_K_C_TEXT2, $so);
    // Under the top (the poster, else the column).
    $blocks = array(mel_gc_card_top($poster, MelKit::stack($side, 's', 'side', array('h' => mel_gc_side_h($poster)))));
    $gaps = array();
    $fields = $bal ? array() : array(array('lp_card_voice', mel_lpv_voice_text($v, $r, $lang)));
    if ($r['subs'] > 0 && !$bal)
        $fields[] = array('lp_card_subs', mel_tr($lang, 'lp_card_subs_v'));
    foreach ($fields as $f)
    {
        $blocks[] = mel_gc_field(mel_tr($lang, $f[0]), $f[1], MEL_GC_LH);
        $gaps[] = $gaps ? 's' : 'm';
    }
    return MelKit::stack($blocks, $gaps, 'card');
}

// The window of the online list of $st (its view 'lp'), line $sel selected, $top the first on screen (mel_lpv_lines):
// the dense page of the list of releases (MEL_GC_PAGE, mel_gc_places; mel_gc_window) over the fanart darkened - the
// poster, the card (mel_lpv_card_box), the title with the yellow line of the view (mel_gc_head_row), the row of the
// tabs (mel_lpv_tabs), the hint line (mel_lpv_screen) with the counter (mel_lpv_counter), the window of the lines
// (mel_gc_list_box of mel_lpv_line_mk; none with no line, the balancers all off: mel_lpv_off_box, no voice of the
// episode: mel_lpv_none_box) and the scroll bar (mel_gc_bar) - then the slot of the
// overlay, the last: the panels of the list (mel_lpv_menu) open in it.
/**
 * @param MelState $st
 * @param int $sel
 * @param int $top
 * @return array<string, mixed>
 */
function mel_lpv_window($st, $sel, $top)
{
    $v = $st['lp'];
    $mv = $st['movie'];
    $lang = mel_gc_lang($st);
    $L = mel_lpv_lines($v);
    $n = count($L);
    list(, $hint) = mel_lpv_screen($st, $L);
    list($title, $ep) = mel_gc_title($st);
    $page = mel_gc_places(array(MEL_GC_POSTER => $mv['poster'], MEL_GC_CARD => mel_lpv_card_box($st, $v, $L, $sel),
        MEL_GC_HEAD => mel_gc_head_row($title, $ep, $v['note']), MEL_GC_TABS => mel_lpv_tabs($st, $L),
        MEL_GC_FOOT => mel_gc_foot($hint, mel_lpv_counter($v, $L, $sel)),
        MEL_GC_LIST => $n > 0 ? mel_gc_list_box($n, $sel, $top, mel_lpv_line_mk($v, $L, mel_lpv_cols_st($v, $L), $top,
            $lang), MEL_GC_VIS) : (mel_lpv_all_off($v) ? mel_lpv_off_box($lang) :
            (mel_lpv_none_ep($v) ? mel_lpv_none_box($st, $lang) : null)),
        MEL_GC_BAR => mel_gc_bar($top, $n, MEL_GC_VIS)), '');
    $d = $page['defs'];
    $d[] = mel_ovl_slot();
    return mel_gc_window_def($d, $mv['fanart']);
}

// The cursor of view $v (lines of mel_lpv_lines): of the shell's sel_state $raw, else its last one
// (mel_lpv_fix). -> array(sel, top).
/**
 * @param MelLpView $v
 * @param mixed $raw
 * @return array{int, int}
 */
function mel_lpv_pos($v, $raw)
{
    $L = mel_lpv_lines($v);
    list($sel, $top) = mel_gc_pos_in($raw, count($L), isset($v['gc']) ? $v['gc'] : null);
    return mel_lpv_fix($L, $sel, $top);
}

// The cursor of the online list $st of the shell's sel_state of input $in (mel_lpv_pos), kept as the last one of the
// live list (Mel::$state): what is built over or in place of the list starts from it. -> array(sel, top).
/**
 * @param stdClass $in
 * @param MelState $st
 * @return array{int, int}
 */
function mel_lpv_pos_keep($in, $st)
{
    $pos = mel_lpv_pos($st['lp'], isset($in->parent_sel_state) ? $in->parent_sel_state : null);
    Mel::$state['lp']['gc'] = $pos;
    return $pos;
}

// The keys of the screen of the online list of rid $rid every such list has: the cursor, ENTER, MENU, back from the
// player. By the rid only: the screen of a list gone has them too (mel_gc_scr_in).
/**
 * @param string $rid
 * @return array<string, MelAction>
 */
function mel_lpv_keys($rid)
{
    return array(
        GUI_EVENT_KEY_UP => mel_gc_act('lp_move', $rid, array('d' => 'up')),
        GUI_EVENT_KEY_DOWN => mel_gc_act('lp_move', $rid, array('d' => 'down')),
        GUI_EVENT_KEY_P_PLUS => mel_gc_act('lp_move', $rid, array('d' => 'pgup')),
        GUI_EVENT_KEY_P_MINUS => mel_gc_act('lp_move', $rid, array('d' => 'pgdn')),
        GUI_EVENT_KEY_ENTER => mel_gc_act('lp_pick', $rid),
        GUI_EVENT_MENU_PLAYBACK_FINISH => mel_finish_act($rid),
        GUI_EVENT_KEY_POPUP_MENU => mel_gc_act('lp_menu', $rid));
}

// The keys of the online list $st of lines $L and the items of its hint line (MelKit::hint), one for both: the cursor,
// ENTER, MENU "Действия"; the green key (mel_lpv_fold_all), of a list with a balancer of 2 rows; «P+ P−» "Прокрутка" with more lines than the screen; the
// yellow key, the order of the balancers, of a list with rows (its tab, mel_lpv_tabs); the red key, the filter by
// voices, of a list with voices (mel_lpv_can); an episode: left and right flip the episodes of the season
// (mel_lpv_flip), "Серии"; the tick of its timer while voices are left to ask in the background (mel_lpv_eps_timer:
// lp_eps, online_eps.php). -> array(actions, hint items, that timer: GuiTimerDef or null - the one place of both).
/**
 * @param MelState $st
 * @param list<MelLpLine> $L
 * @return array{array<string, MelAction>, list<array{string, string}>, array<string, int>|null}
 */
function mel_lpv_screen($st, $L)
{
    $rid = $st['rid'];
    $tt = mel_gc_text(mel_gc_lang($st));
    $acts = mel_lpv_keys($rid);
    if (mel_lpv_can($st, $L, 'green', 'key'))
        $acts[GUI_EVENT_KEY_B_GREEN] = mel_gc_act('lp_fold', $rid);
    $hint = count($L) > MEL_GC_VIS ? array(array('pp', $tt['page'])) : array();
    if (mel_lpv_can($st, $L, 'yellow', 'key'))
        $acts[GUI_EVENT_KEY_C_YELLOW] = mel_gc_act('lp_qsort', $rid);
    if (mel_lpv_can($st, $L, 'red', 'key'))
        $acts[GUI_EVENT_KEY_A_RED] = mel_gc_act('lp_flt_menu', $rid);
    if ($st['e'] > 0)
    {
        $acts[GUI_EVENT_KEY_LEFT] = mel_gc_act('lp_flip', $rid, array('d' => 'prev'));
        $acts[GUI_EVENT_KEY_RIGHT] = mel_gc_act('lp_flip', $rid, array('d' => 'next'));
        $hint[] = array('lr', $tt['flip']);
    }
    $timer = mel_lpv_eps_timer($st);
    if ($timer)
        $acts[GUI_EVENT_TIMER] = mel_input('lp_eps', array('rid' => $rid), MEL_WAIT_DELAY);
    $hint[] = array('k_icon_menu', $tt['actions']);
    return array($acts, $hint, $timer);
}

// get_folder_view of the online list of $st (lp_on).
/**
 * @param MelState $st
 * @param mixed $sel_state
 * @return array<string, mixed>
 */
function mel_lpv_folder_view($st, $sel_state)
{
    // The first view of a view put in: its row, not a sel_state of the screen it replaced.
    list($sel, $top) = mel_lpv_pos($st['lp'], isset($st['lp']['gc_new']) ? null : $sel_state);
    unset(Mel::$state['lp']['gc_new']);
    Mel::$state['lp']['gc'] = array($sel, $top);
    $st['lp']['gc_prog'] = Mel::$state['lp']['gc_prog'] = mel_wh_seen($st);
    // The columns, counted once a full view (mel_lpv_cols_st).
    $L = mel_lpv_lines($st['lp']);
    $st['lp']['gc_cols'] = Mel::$state['lp']['gc_cols'] = mel_lpv_cols($st['lp'], $L);
    // A view anew under an open panel: its state is not that of this view (the close would put back the old map).
    mel_ovl_drop($st['rid']);
    list($acts, , $timer) = mel_lpv_screen($st, $L);
    $scr = mel_gc_scr($st['rid'], $acts, mel_gc_state($sel, $top), $timer);
    return array(
        PluginFolderView::multiple_views_supported => false,
        PluginFolderView::archive => null,
        PluginFolderView::folder_type => null,
        PluginFolderView::view_kind => PLUGIN_FOLDER_VIEW_GCOMPS,
        PluginFolderView::data => array(
            PluginGCompsFolderView::window_def => mel_lpv_window($st, $sel, $top),
            PluginGCompsFolderView::sel_state => $scr['sel'],
            PluginGCompsFolderView::actions => $scr['map'],
            PluginGCompsFolderView::timer => $scr['timer']));
}

// lp_move of the online list: the cursor (mel_lpv_step), the window of lines after the top (mel_gc_cursor_changes), the
// line the cursor left and the one it came to, the first line of the screen when it moved (mel_lpv_row_items), the card,
// the counter.
/**
 * @param stdClass $in
 * @param MelState $st
 * @return MelAction|null
 */
function mel_lpv_move($in, $st)
{
    $key = mel_gc_key($in);
    if ($key === null)
        return null;
    $v = $st['lp'];
    $L = mel_lpv_lines($v);
    $n = count($L);
    list($sel, $top) = mel_lpv_pos($v, isset($in->parent_sel_state) ? $in->parent_sel_state : null);
    list($nsel, $ntop) = mel_lpv_step($L, $sel, $top, $key);
    Mel::$state['lp']['gc'] = array($nsel, $ntop);
    if ($nsel === $sel && $ntop === $top)
        return null;
    $lang = mel_gc_lang($st);
    $c = mel_lpv_cols_st($v, $L);
    $shown = mel_lpv_shown($v);
    // A line that comes into the window: as the new top shows it. The window, the plate of the focus and the thumb
    // as the list of releases moves them (mel_gc_input).
    $ch = mel_gc_cursor_changes($sel, $top, $nsel, $ntop, $n, mel_lpv_line_mk($v, $L, $c, $ntop, $lang, $shown));
    // The first line of the screen before and after: the balancer over the voice comes or goes (mel_lpv_row_items).
    foreach (array_diff(array_unique(array($top, $ntop)), array($sel, $nsel)) as $j)
        $ch[] = mel_gc_line_change($j, mel_lpv_row_items($v, $L, $j, $c, false, $ntop, $lang, $shown));
    $ch[] = mel_gc_kids_change(mel_lpv_card_box($st, $v, $L, $nsel), 'card');
    $ch[] = mel_gc_kids_change(mel_lpv_counter($v, $L, $nsel), 'counter');
    return mel_gc_changes_act($ch, $nsel, $ntop);
}

// Back from the player (mel_finish): lazy episodes played another episode of the season of the list
// (MelLpv::$played) - the list of that one, its rows and cursor kept (as mel_finish of the releases);
// else the lines on the screen whose share or mark (mel_lpv_seen) changed, else nothing; the player started by the
// list (MelLpvEps::$play: no tick of the background under it) - the timer of the background again with them, while
// voices are left to ask (mel_lpv_eps_arm).
/**
 * @param MelState $st
 * @return MelAction|null
 */
function mel_lpv_finish($st)
{
    $p = MelLpv::$played;
    MelLpv::$played = null;
    $bg = MelLpvEps::$play !== null;
    MelLpvEps::$play = null;
    if ($p && $p['rid'] === $st['rid'] && $p['s'] === $st['s'] && $p['e'] !== $st['e'])
    {
        $ns = mel_lpv_ep_state($st, $p['s'], $p['e']);
        mel_log('lampac: finish: list ' . mel_ep_tag($st) . ', played ' . mel_ep_tag($ns) . ' -> screen replaced');
        return mel_list_replace($ns);
    }
    $v = $st['lp'];
    $old = isset($v['gc_prog']) ? $v['gc_prog'] : array();
    $v['gc_prog'] = Mel::$state['lp']['gc_prog'] = mel_wh_seen($st);
    list($sel, $top) = mel_lpv_pos($v, null);
    $lang = mel_gc_lang($st);
    $L = mel_lpv_lines($v);
    $c = mel_lpv_cols_st($v, $L);
    // Only the lines on the screen (mel_gc_rows_span); the others get the share when the window comes to them.
    list($lo, $hi) = mel_gc_rows_span($top, count($L));
    $ch = array();
    $ov = array('gc_prog' => $old) + $v;
    $shown = mel_lpv_shown($v);
    for ($j = $lo; $j < $hi; $j++)
    {
        $i = mel_lpv_row_of($L, $j);
        $key = $i >= 0 ? $v['rows'][$i]['key'] : '';
        $was = isset($old[$key]) ? $old[$key] : 0;
        $now = isset($v['gc_prog'][$key]) ? $v['gc_prog'][$key] : 0;
        // A balancer folded: its mark alone.
        if ($was != $now || mel_lpv_seen($v, $L[$j], $shown) !== mel_lpv_seen($ov, $L[$j], $shown))
            $ch[] = mel_gc_line_change($j, mel_lpv_row_items($v, $L, $j, $c, $j === $sel, $top, $lang, $shown));
    }
    mel_log('lampac: finish, ' . count($ch) . ' rows redrawn');
    $a = $ch ? mel_gc_changes_act($ch, $sel, $top) : null;
    return $bg ? mel_lpv_eps_arm(null, $a) : $a;
}

// --- "Действия" of the online list: the side panel of the kit (kit_panel.php) over it, opened by MENU.

// The panel "Действия" of the online list $st of lines $L with row $i under the cursor (-1: a line of a balancer, "Ещё
// N"), four groups:
//   of the row under the cursor: "Открыть в приложении" (lp_dl: the system app chooser, mel_lpv_app), "Скачать на
//     сервер" (a submenu of the MeTube servers, mel_srv_lp_panel: those set, the row has a link to give);
//   of the view of the list (mel_lpv_can 'menu': with the colour keys too): "Озвучка" with the name of the filter on
//     the right (a list with voices; its check list, mel_lpv_flt_panel, a submenu; the red key opens it alone),
//     "Балансеры" (a choice of them saved, lp_src; a check list with "Переместить", mel_lpv_srcs_panel), "Развернуть все" /
//     "Свернуть все" (a balancer of 2 rows; as the green key), "Сортировать по качеству" / "Порядок как в Балансерах" (a
//     list with rows; as the yellow key);
//   of the list: "Обновить список" (mel_lpv_refresh), an episode: "Выбрать серию", "Источник" (two ready profiles, of a
//     card of no IMDb and no TMDB, mel_rel_id, those of Lampac; mel_src_item), "Ошибки балансеров" (reasons of the view; a submenu,
//     mel_errors_panel);
//   "Настройки Melange".
/**
 * @param MelState $st
 * @param list<MelLpLine> $L
 * @param int $i
 * @return MelKpDesc
 */
function mel_lpv_actions($st, $L, $i)
{
    $lang = $st['lang'];
    $rid = $st['rid'];
    $tt = mel_gc_text(mel_gc_lang($st));
    $rowg = array();
    if ($i >= 0 && isset($st['lp']['rows'][$i]))
        $rowg[] = array('id' => 'app', 'label' => mel_tr($lang, 'dl_menu'), 'icon' => 'k_icon_external-link',
            'act' => mel_gc_act('lp_dl', $rid, array('i' => strval($i))));
    $srv = $i >= 0 ? mel_srv_lp_panel($st, $i) : null;
    if ($srv)
        $rowg[] = array('id' => 'srv', 'label' => mel_tr($lang, 'srv_menu'), 'icon' => 'k_icon_hard-drive',
            'menu' => $srv);
    $view = array();
    if (mel_lpv_can($st, $L, 'red', 'menu'))
    {
        $label = mel_tr($lang, 'lp_flt_title');
        $view[] = array('id' => 'flt', 'label' => $label, 'icon' => 'k_icon_audio-lines',
            'value' => MelKit::panel_value($label, mel_lpv_flt_name($st['lp'], $lang)),
            'menu' => mel_lpv_flt_panel($st));
    }
    $srcs = mel_lpv_srcs_panel($st);
    if ($srcs)
        $view[] = array('id' => 'srcs', 'label' => mel_tr($lang, 'lp_srcs_menu'), 'icon' => 'k_icon_list-checks',
            'menu' => $srcs);
    if (mel_lpv_can($st, $L, 'green', 'menu'))
        $view[] = array('id' => 'fold', 'label' => mel_lpv_fold_word($L, $lang),
            'icon' => mel_lpv_fold_state($L) === 'open' ? 'k_icon_chevrons-up' : 'k_icon_chevrons-down',
            'act' => mel_gc_act('lp_fold', $rid));
    if (mel_lpv_can($st, $L, 'yellow', 'menu'))
        $view[] = array('id' => 'qsort', 'label' => mel_tr($lang, mel_lpv_qsort() ? 'lp_qsort_off' : 'lp_qsort_on'),
            'icon' => 'k_icon_arrow-up-down', 'act' => mel_gc_act('lp_qsort', $rid));
    $list = array(array('id' => 'refresh', 'label' => mel_tr($lang, 'refresh_list'), 'icon' => 'k_icon_refresh-cw',
        'act' => mel_gc_act('lp_refresh', $rid)));
    if (mel_gc_can_choose($st))
        $list[] = array('id' => 'choose', 'label' => mel_tr($lang, 'choose_menu'), 'icon' => 'k_icon_list-video',
            'act' => mel_gc_act('lp_choose', $rid));
    $src = mel_gc_src_sub($st);
    if ($src)
        $list[] = $src;
    $errors = mel_lpv_errors_of($st);
    if ($errors['lines'])
        $list[] = array('id' => 'errors', 'label' => mel_tr($lang, 'lp_errors_menu'), 'icon' => 'k_icon_triangle-alert',
            'menu' => mel_errors_panel(mel_tr($lang, 'lp_errors_menu'), $lang, $errors));
    $groups = $rowg ? array($rowg) : array();
    if ($view)
        $groups[] = $view;
    $groups[] = $list;
    $groups[] = array(mel_setup_item($lang));
    return array('title' => $tt['actions'], 'groups' => $groups);
}

// «Готово» of a check list of the online list in language $lang (mel_lpv_flt_panel, mel_lpv_srcs_panel): its label,
// the count "Выбрано: {n} из {m}", its action - $control of the list of rid $rid, which takes the choice (mel_kp_done).
/**
 * @param string $lang
 * @param string $control
 * @param string $rid
 * @return array{label: string, count: string, act: MelAction}
 */
function mel_lpv_done($lang, $control, $rid)
{
    return array('label' => mel_tr($lang, 'kp_done'), 'count' => mel_tr($lang, 'kp_count'),
        'act' => mel_gc_act($control, $rid));
}

// lp_menu (MENU) of the online list $st -> the panel "Действия" over its screen (mel_kp_open; mel_lpv_actions) for the
// row under the cursor, the cursor kept as the last one of the list (the actions of the items come with no sel_state of
// the shell).
/**
 * @param stdClass $in
 * @param MelState $st
 * @return MelAction|null
 */
function mel_lpv_menu($in, $st)
{
    list($scr, $sel, $top) = mel_gc_scr_live($st, isset($in->parent_sel_state) ? $in->parent_sel_state : null, true);
    // The cursor of "Балансеры" (mel_lpv_srcs_panel) is by that of the list.
    $st['lp']['gc'] = array($sel, $top);
    $L = mel_lpv_lines($st['lp']);
    return mel_kp_open($scr, mel_lpv_actions($st, $L, mel_lpv_row_of($L, $sel)));
}

// "Ошибки балансеров" of the online list of $st: a line a reason of a balancer ("Filmix: не
// отвечает"), once each; those only through the Lampa app as one line of their number.
/**
 * @param MelState $st
 * @return MelErrors
 */
function mel_lpv_errors_of($st)
{
    $v = $st['lp'];
    $lang = mel_gc_lang($st);
    $lines = array();
    $rch = mel_lpv_rch_n($v);
    foreach ($v['why'] as $w)
    {
        if ($w['why'] === 'rch')
            continue;
        $lines[] = ($w['src'] !== '' ? $w['src'] : $w['path']) . ': ' . mel_lpv_why($lang, $w['why'], $w['detail']);
    }
    $lines = array_values(array_unique($lines));
    if ($rch > 0)
        $lines[] = mel_lpv_tr($lang, 'lp_hidden_rch', array('n' => $rch, 'sources' => mel_gc_plural($lang, $rch, 'lp_sources')));
    return array('lines' => array_slice($lines, 0, MEL_ERRORS_MAX), 'more' => max(0, count($lines) - MEL_ERRORS_MAX));
}

// --- MENU and the keys of the lists.

// lp_refresh ("Обновить") of the online list $st: a new search, not within MEL_LPV_REFRESH s of its search nor of the
// last one of php_server (mel_lpv_refresh_wait; a message then); $scr, the record of its screen: the wait window of ours
// over it (mel_lpv_search_open; "Повторить" of its window of no answer: lp_refresh again).
/**
 * @param MelState $st
 * @param MelOvlScreen|null $scr
 * @return MelAction
 */
function mel_lpv_refresh($st, $scr = null)
{
    $wait = mel_lpv_refresh_wait($st['lang'], $st['lp']['t']);
    if ($wait !== null)
        return $wait;
    return mel_lpv_search_open($st, 'replace', array('scr' => $scr, 'retry' => mel_gc_act('lp_refresh', $st['rid']),
        'other_src' => mel_gc_src_menu_act($st)));
}

// «Обновить» of an online list, live (mel_lpv_refresh) or not (mel_list_reopen), within MEL_LPV_REFRESH s of the later
// of its search ($since, null none: the list not live, its record only) and the last search of php_server
// (MelLpv::$searched; a search of another list since - RETURN to this one): the window «Обновить можно через N с» in
// language $lang - not an error (owner 27.11.2026): the hourglass in grey, Close; null: it may search now.
/**
 * @param string $lang
 * @param float|null $since
 * @return MelAction|null
 */
function mel_lpv_refresh_wait($lang, $since)
{
    $last = MelLpv::$searched !== null && ($since === null || MelLpv::$searched > $since) ? MelLpv::$searched : $since;
    $wait = $last !== null ? (int) ceil(MEL_LPV_REFRESH - (mel_lp_now() - $last)) : 0;
    if ($wait <= 0)
        return null;
    mel_log("lampac: refresh in $wait s");
    return mel_ask(mel_lpv_tr($lang, 'lp_refresh_wait', array('n' => $wait)), array(), 'k_icon_hourglass', '',
        array(mel_btn_close($lang)));
}

// lp_pick (ENTER) of the online list $st: the line of a balancer - folded or unfolded (mel_lpv_fold); the row "Ещё N" - the
// replies of the sources left; a row - its link and the player; a row of a season (an episode): its episode first (mel_lpv_episode),
// none in the voice - a window, the list stays.
/**
 * @param stdClass $in
 * @param MelState $st
 * @return MelAction|null
 */
function mel_lpv_pick($in, $st)
{
    $v = $st['lp'];
    list($sel, $top) = mel_lpv_pos_keep($in, $st);
    $L = mel_lpv_lines($v);
    if (mel_lpv_is_bal($L, $sel))
        return mel_lpv_fold($st, $sel, $top);
    $i = mel_lpv_row_of($L, $sel);
    if ($i < 0)
    {
        if ($v['left'] <= 0)
            return null;
        list($scr) = mel_gc_scr_live($st, isset($in->parent_sel_state) ? $in->parent_sel_state : null);
        return mel_lpv_search_open($st, 'replace', array('more' => true, 'scr' => $scr));
    }
    $r = $v['rows'][$i];
    $base = Mel::$settings['lp'];
    $left = Mel::$t0 > 0 ? MEL_OP_BUDGET - (microtime(true) - Mel::$t0) : MEL_OP_BUDGET;
    $deadline = mel_lp_now() + $left;
    mel_log("lampac: row $i of " . count($v['rows']) . ": {$r['path']}, {$r['method']}" . ($st['e'] > 0 ? ', ' . mel_ep_tag($st) : ''));
    $s = $st['e'] > 0 ? $st['s'] : 0;
    $e = $st['e'] > 0 ? $st['e'] : 0;
    $f = mel_lp_found($r, null, -1, -1);
    if ($r['method'] === 'season')
    {
        $f = mel_lpv_episode($base, $v, $r, $s, $e, $deadline);
        $no = mel_lpv_no_ep($st, $r, $f);
        // The reply of the season kept on the row (eps, eps_t), as of the background: not asked again; only when the
        // lines of the list stay as they were ($L; mel_lpv_no_e: a voice without the episode hidden, the row itself
        // or its balancer checked by this write) - the screen is not replaced here, its row and lines stay as they
        // were (the background asks again).
        if ($f['sea'] !== null)
        {
            $x = mel_lp_eps_put($r, $f['sea'], $s);
            $v['rows'][$i] = $x;
            if (mel_lpv_lines($v) === $L)
                Mel::$state['lp']['rows'][$i] = $x;
        }
        if ($no)
            return $no;
    }
    // A voice chosen: from the place of the latest record of the movie or episode (mel_place).
    $a = mel_lpv_ep_play($st['movie'], $st['lang'], $f, $st['s'], $st['e'], $f['row'] ? mel_place($st, $f['row']['key']) : 0,
        $deadline);
    if (isset($a[0]))
        return mel_lpv_failed($st['lang'], $r, $a[0], $a[1]);
    MelLpv::$played = null;
    MelLpvEps::$play = $st['rid'];
    return $a;
}

// Episode $e of season $s of row $r of a voice of a season (method season) of view $v: the season by
// the link of the row (spec §5.3: never a link of our own), in its voice (mel_lp_voice_ep: Lampac made
// another one active - the link of the voice among voice[]; none of the row - no_voice), the episode,
// before deadline $deadline (MEL_LPV_CHECK_MIN s kept for the check of the link) -> MelLpFound.
/**
 * @param string $base
 * @param MelLpView $v
 * @param MelLpRow $r
 * @param int $s
 * @param int $e
 * @param float $deadline
 * @return MelLpFound
 */
function mel_lpv_episode($base, $v, $r, $s, $e, $deadline)
{
    $src = mel_lpv_src_of($base, $v, $r['path']);
    if ($src === null || !mel_wh_main_season($s) || $e < 1)
        return mel_lp_not_found('bad_key', '', $r['voice']);
    // The episodes of the voice known (the reply of the list, mel_lp_season_rows), none of $e: no request.
    $no = isset($r['eps']) ? mel_lp_ep_why($r['eps'], $e) : array('why' => '', 'detail' => '');
    if (isset($r['eps']) && $no['why'] !== '')
    {
        mel_log("lampac: {$r['path']}: the episodes of the voice known, no request");
        $f = mel_lp_not_found($no['why'], $no['detail'], $r['voice']);
        $f['have'] = $r['eps'];
        return $f;
    }
    $total = min(2 * MEL_LP_REPLY_MAX, $deadline - mel_lp_now() - MEL_LPV_CHECK_MIN);
    $t0 = mel_lp_now();
    $sea = mel_lp_season_get($base, $src, $r['url'], $total, $s);
    return mel_lp_voice_ep($base, $src, $r['key'], $sea, $s, $e, $total - (mel_lp_now() - $t0));
}

// The source of path $path of view $v (its sources), else of Lampac $base (mel_lp_source_of); null none.
/**
 * @param string $base
 * @param MelLpView $v
 * @param string $path
 * @return MelLpSource|null
 */
function mel_lpv_src_of($base, $v, $path)
{
    $src = mel_lp_source_of($base, $path);
    foreach ($v['sources'] as $x)
    {
        if ($x['path'] === $path)
            $src = $x;
    }
    return $src;
}

// Row $i of the online list $st as an action of the panel "Действия" on it takes it ("Открыть в приложении", "Скачать на
// сервер"), before deadline $deadline: a row of no line shown (the panel older than the list) - the window "список
// устарел"; a row of a season - its episode first, as ENTER (mel_lpv_episode; the windows of no episode, mel_lpv_no_ep,
// and of no season, mel_lpv_failed), with the tracks of the row on screen (mel_lpv_of_ep: its voice,
// mel_lp_row_voice) -> array(the row, null) or array(null, the window).
/**
 * @param MelState $st
 * @param int $i
 * @param float $deadline
 * @return array{0: MelLpRow|null, 1: MelAction|null}
 */
function mel_lpv_act_row($st, $i, $deadline)
{
    $L = mel_lpv_lines($st['lp']);
    $shown = false;
    foreach ($L as $j => $l)
        $shown = $shown || mel_lpv_row_of($L, $j) === $i;
    // -1 is the row of a line of a balancer.
    if ($i < 0 || !$shown)
    {
        mel_log("lampac: row $i of no line shown");
        return array(null, mel_error('err_list_expired'));
    }
    $r = $st['lp']['rows'][$i];
    if ($r['method'] !== 'season')
        return array($r, null);
    $f = mel_lpv_episode(Mel::$settings['lp'], $st['lp'], $r, $st['e'] > 0 ? $st['s'] : 0, max(0, $st['e']), $deadline);
    $no = mel_lpv_no_ep($st, $r, $f);
    if ($no)
        return array(null, $no);
    if ($f['row'] === null)
        return array(null, mel_lpv_failed($st['lang'], $r, $f['why'], $f['detail']));
    // The row of the reply of the season has tracks_by only.
    $row = $f['row'];
    if (isset($r['tracks']))
        $row['tracks'] = $r['tracks'];
    return array($row, null);
}

// The window of no episode of list $st in the voice of row $r of a season, by $f of mel_lpv_episode (why no_episode,
// no_episodes); null: not that (ENTER, mel_lpv_act_row).
/**
 * @param MelState $st
 * @param MelLpRow $r
 * @param MelLpFound $f
 * @return MelAction|null
 */
function mel_lpv_no_ep($st, $r, $f)
{
    if ($f['why'] !== 'no_episode' && $f['why'] !== 'no_episodes')
        return null;
    $s = $st['e'] > 0 ? $st['s'] : 0;
    $e = max(0, $st['e']);
    mel_log("lampac: {$r['path']}: no " . mel_ep_tag($st) . " in the voice ({$f['detail']})");
    return mel_msg($st['lang'], mel_lpv_tr($st['lang'], 'lp_no_ep_title', array('se' => "S{$s}E{$e}")),
        array(mel_lpv_no_ep_text($st['lang'], $r['src'], $r['voice'], $s, $e, $f['why'], $f['have'])));
}

// The words of no episode $e of season $s ($why no_episode: of those $have; no_episodes: none at all)
// in voice $voice of balancer $src ('': the balancer has no voices): "В озвучке LostFilm нет S1E9,
// есть 1–7", "В озвучке LostFilm нет серий", "У Collaps нет S1E9, есть 1–7".
/**
 * @param string $lang
 * @param string $src
 * @param string $voice
 * @param int $s
 * @param int $e
 * @param string $why
 * @param list<int> $have
 * @return string
 */
function mel_lpv_no_ep_text($lang, $src, $voice, $s, $e, $why, $have)
{
    $key = ($why === 'no_episode' ? 'lp_no_ep' : 'lp_no_eps') . ($voice !== '' ? '' : '_src');
    return mel_lpv_tr($lang, $key, array('voice' => mel_cut($voice, 40), 'src' => $src, 'se' => "S{$s}E{$e}",
        'have' => mel_lp_ranges($have)));
}

// The window of row $r that gave no link to play: its reason; the list stays.
/**
 * @param string $lang
 * @param MelLpRow $r
 * @param string $why
 * @param string $detail
 * @return MelAction
 */
function mel_lpv_failed($lang, $r, $why, $detail)
{
    mel_log("lampac: {$r['path']}: no link to play ($why)");
    return mel_msg($lang, mel_lpv_tr($lang, 'lp_failed', array('src' => $r['src'])), array(mel_lpv_why($lang, $why, $detail)));
}

// --- The episodes of the online list: the left and right keys, "Выбрать серию".

// List $st as of episode $e of season $s, its rows the same (of the season): a new rid, the cursor
// kept (on its row when the lines change: the tracks of Collaps of the episode, the filter gone; its row hidden, a voice
// without the episode - near it, mel_lpv_line_at), the folding too; the
// releases, of another episode, asked anew when chosen (lp_only).
/**
 * @param MelState $st
 * @param int $s
 * @param int $e
 * @return MelState
 */
function mel_lpv_ep_state($st, $s, $e)
{
    $ns = $st;
    $ns['rid'] = mel_rid();
    $ns['s'] = $s;
    $ns['e'] = $e;
    $ns['rows'] = array();
    $ns['errors'] = mel_no_errors();
    $ns['lp_only'] = true;
    // The same season: the tracks of the episode (Collaps), the filter of them, the cursor (mel_lpv_at_ep).
    if ($s === $st['s'])
    {
        // The yellow line of a filter gone of the episode before: not of this one.
        if (!empty($ns['lp']['flt_gone']))
            $ns['lp']['note'] = '';
        unset($ns['lp']['flt_gone']);
        return mel_lpv_at_ep($st, $ns, $e);
    }
    if (isset($st['lp']['gc']))
        $ns['lp']['gc_new'] = true;
    return $ns;
}

// lp_flip (d prev|next) of the online list $st of an episode: the episode before or after it in its
// season (the rows are of the season: no request), the screen replaced (mel_flip of the releases). Past
// the first or the last episode of the season (season_numbers; none known: back only): nothing - the
// rows of another season are another search.
/**
 * @param stdClass $in
 * @param MelState $st
 * @return MelAction|null
 */
function mel_lpv_flip($in, $st)
{
    $d = isset($in->d) && is_string($in->d) ? $in->d : '';
    if ($st['e'] < 1 || ($d !== 'prev' && $d !== 'next'))
        return null;
    list($sel, $top) = mel_lpv_pos_keep($in, $st);
    $st['lp']['gc'] = array($sel, $top);
    $n = isset($st['movie']['seasons'][$st['s']]) ? $st['movie']['seasons'][$st['s']] : 0;
    $e = $st['e'] + ($d === 'next' ? 1 : -1);
    if ($e < 1 || ($d === 'next' && $e > $n))
    {
        mel_log('lampac: flip: ' . mel_ep_tag($st) . ', ' . ($e < 1 ? 'the first' : "the last ($n)") . ' of the season, nothing');
        return null;
    }
    $ns = mel_lpv_ep_state($st, $st['s'], $e);
    mel_log('lampac: flip: ' . mel_ep_tag($st) . ' -> ' . mel_ep_tag($ns) . ', the rows kept, row ' . $sel);
    return mel_list_replace($ns);
}

// lp_chosen of "Выбрать серию" (mel_choose_act) of the online list $st: an episode of its season -
// the list of it (as mel_lpv_flip); of another season - the search of that season ('chosen'); the
// screens of the shell taken off with the list.
/**
 * @param stdClass $in
 * @param MelState $st
 * @return MelAction|null
 */
function mel_lpv_chosen($in, $st)
{
    $s = mel_chosen_num($in, 'chosen_s', '/^[1-9][0-9]{0,3}$/D');
    $e = mel_chosen_num($in, 'chosen_e', '/^[1-9][0-9]{0,4}$/D');
    if ($st['e'] < 1 || !mel_wh_main_season($s) || $e < 1)
    {
        mel_log('lampac: chosen: no episode, nothing');
        return null;
    }
    $ns = mel_lpv_ep_state($st, $s, $e);
    mel_log('lampac: chosen: ' . mel_ep_tag($st) . ' -> ' . mel_ep_tag($ns) . ($s === $st['s'] ? ', the rows kept' : ', the search'));
    if ($s === $st['s'])
        return mel_list_replace($ns, 3);
    unset($ns['lp']['gc'], $ns['lp']['gc_new']);
    return mel_lpv_search_open($ns, 'chosen');
}

// --- The dispatcher of lp_* (main.php).

/**
 * @param stdClass $in
 * @param string $control
 * @return MelAction|null
 */
function mel_lpv_input($in, $control)
{
    // «Готово» of a check list: its choice is taken first, whatever the list is by now (given once; left, it would
    // stay in the state of the overlay).
    $choice = null;
    if ($control === 'lp_flt_done' || $control === 'lp_srcs_done')
        $choice = mel_kp_done(isset($in->rid) && is_string($in->rid) ? $in->rid : '');
    if ($control === 'lp_tick')
        return mel_lpv_tick($in);
    // The tick of the episodes of the voices (online_eps.php): of a list gone - nothing, no window.
    if ($control === 'lp_eps')
        return mel_lpv_eps_tick($in);
    // Under the player (mel_lpv_lazy): no list.
    if ($control === 'lp_next')
        return mel_lpv_next($in);
    if ($control === 'lp_wt_done')
        return mel_lpv_wait_done(isset($in->rid) && is_string($in->rid) ? $in->rid : '');
    if ($control === 'lp_redraw')
        return mel_lpv_redraw($in);
    if ($control === 'lp_cancel')
    {
        if (MelLpv::$run && isset($in->sid) && $in->sid === MelLpv::$run['sid'])
            mel_lpv_run_end();
        mel_log('lampac: the search cancelled');
        return mel_close_and(mel_lpv_redraw($in));
    }
    $st = Mel::$state;
    if (mel_lpv_eps_stale($in, $st))
    {
        // Still a key: the quiet window of the new screen from now.
        mel_lpv_eps_key();
        mel_log("lampac: $control of the screen the background replaced, not done");
        return null;
    }
    if ($control === 'lp_reopen')
        return mel_list_reopen($in);
    if (!$st || !isset($in->rid) || $in->rid !== $st['rid'])
    {
        mel_log("lampac: $control of no live list");
        // The arrows too (the owner 13.12.2026), as gc_move; lp_wt_done is no key, it is done above.
        if ($control === 'lp_move' || $control === 'lp_flip')
            return mel_list_gone_key($in);
        return in_array($control, mel_gc_own(), true) ? mel_list_gone($in) : mel_error('err_list_expired');
    }
    // A key of the list: no tick of the background in the quiet window after it.
    mel_lpv_eps_key();
    if ($control === 'lp_find')
        return mel_lpv_find($st, null);
    if (empty($st['lp_on']) || !isset($st['lp']))
        return null;
    if ($control === 'lp_move')
        return mel_lpv_move($in, $st);
    if ($control === 'lp_pick')
        return mel_lpv_pick($in, $st);
    if ($control === 'lp_menu')
        return mel_lpv_menu($in, $st);
    if ($control === 'lp_push')
        return mel_srv_lp_push($in, $st);
    if ($control === 'lp_dl')
        return mel_lpv_app($in, $st);
    if ($control === 'lp_flt_menu')
        return mel_lpv_flt_open($in, $st);
    if ($control === 'lp_flt_done')
        return mel_lpv_flt_apply($st, $choice);
    if ($control === 'lp_fold')
    {
        list($sel) = mel_lpv_pos_keep($in, $st);
        return mel_lpv_fold_all($st, $sel);
    }
    if ($control === 'lp_qsort')
        return $st['lp']['rows'] ? mel_lpv_qsort_flip($st) : null;
    if ($control === 'lp_flip')
        return mel_lpv_flip($in, $st);
    if ($control === 'lp_choose')
    {
        if ($st['e'] < 1)
            return null;
        mel_lpv_pos_keep($in, $st);
        mel_log('lampac: choose: ' . mel_ep_tag($st) . ' -> seasons screen of the shell');
        return mel_choose_act($st['rid'], 'lp_chosen');
    }
    if ($control === 'lp_chosen')
        return mel_lpv_chosen($in, $st);
    if ($control === 'lp_refresh' || $control === 'lp_srcs_done')
    {
        // A search from the screen: the wait window of ours over it, by its record.
        list($scr) = mel_gc_scr_live($st, isset($in->parent_sel_state) ? $in->parent_sel_state : null);
        return $control === 'lp_refresh' ? mel_lpv_refresh($st, $scr) : mel_lpv_srcs_apply($st, $choice, $scr);
    }
    return null;
}
