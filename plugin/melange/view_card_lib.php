<?php
// The copies on the disk in the own card: the line of a copy of a movie over the buttons on its first screen and of an
// episode in its head on the kit (mel_oc_copy_line, stage 9 К2б, К3б; the same line in the info panel of the catalog:
// mel_lib_disk_line) - the badges the plates b2 of the list of releases (MelKit::b2).
// And the copies of the card: found (mel_oc_lib), the current one (mel_oc_lib_cur, of an episode mel_oc_lib_ep_cur),
// "Копия на диске…" of MENU, the start (mel_oc_lib_start, of an episode mel_oc_lib_start_ep; mel_oc_lib_input). The window of the copies W2 over the card:
// view_card_libwin.php.

// The data of copy $copy for its lines, apart from their layout (the line "С диска", the head of an episode, the
// window of the copies): quiet - the badges without the audio (the resolution, the source, the picture), ids - all of
// them, as the list of releases gives its tags (mel_lib_pf -> mel_badges with the path of the copy ->
// mel_gc_row_badges: the ids of the plates b2 of the UI Kit); ch - the id of the plate b2 of its channels, the best of
// them (owner 20.11.2026, spec §15: a plate in the own library, the list of releases writes them): ch-71 of 7.1 / 2.0
// (k_glyph_ch-71) - each layout of the tags of the indexer has its glyph in the kit (9.1 7.1 6.1 5.1 4.1 4.0 2.1 2.0
// 1.0); another one (5.0: not a tag of the indexer) none, not a plate of another layout and not text by the plates;
// size - mel_size_str ('' none); res, audio - the ids of the resolution and of the audio alone ('' none). A file of the
// index (the info panel) as a copy.
/**
 * @param MelLibFile $copy
 * @param string $lang
 * @return MelLibParts
 */
function mel_lib_copy_parts($copy, $lang)
{
    $pf = mel_lib_pf($copy);
    $cols = mel_gc_row_badges(mel_badges($pf, null, $copy['path']));
    $quiet = array_values(array_filter(array($cols['res'], $cols['src'], $cols['vis']), 'strlen'));
    $ch = $pf['audioChannels'];
    rsort($ch);
    $ch = $ch ? 'ch-' . str_replace('.', '', $ch[0]) : '';
    $pics = mel_k_pic();
    return array('quiet' => $quiet, 'ids' => $cols['audio'] !== '' ? array_merge($quiet, array($cols['audio'])) : $quiet,
        'ch' => isset($pics["k_glyph_$ch"]) ? $ch : '', 'size' => $copy['size'] > 0 ? mel_size_str($copy['size'], $lang) : '',
        'res' => $cols['res'], 'audio' => $cols['audio']);
}

// The line of copy $copy of a movie of $n copies on its first screen on the kit (stage 9 К2б, Q1 of F1 of
// spec/ui-kit-card.md; mel_oc_kit_page sets it): a group "lib" MEL_K_CARD_TEXT_W wide of mel_lib_disk_line with the
// tail "2 копии — MENU" (lib_copies, owner 20.11.2026). $room: the width it fits in (a test: narrower).
/**
 * @param string $lang
 * @param MelLibCopy $copy
 * @param int $n
 * @param int $room
 * @return MelKitItem
 */
function mel_oc_copy_line($lang, $copy, $n, $room = MEL_K_CARD_TEXT_W)
{
    return MelKit::group('lib', mel_lib_disk_line($lang, $copy, $n, 'lib_copies', $room), array('w' => MEL_K_CARD_TEXT_W));
}

// The line of the plates of copy $copy (a file of the index too: the info panel) of a title of $n copies, of the own
// card and of the info panel of the catalog alike (the owner 04.12 and 11.12.2026, B2b: «[диск 4K] [BluRay] [Vision]
// [dts-hd 7.1] [181.4 ГБ · 2 копии]», no word «С диска»): MelKit::copy_line of the plates of mel_lib_plate_parts and
// one plate of the size and with two copies or more the tail of the plural $key («2 копии — MENU» of the card:
// lib_copies; «2 копии» of the panel: disk_copies). Wider than $room: whole parts out - the size, then of the size and
// the tail the one that fits (owner 20.11.2026: the tail stays longer than the size), then neither, the channels, the
// audio (owner 19.11.2026); the disk, the resolution and the picture stay.
/**
 * @param string $lang
 * @param MelLibFile $copy
 * @param int $n
 * @param string $key
 * @param int $room
 * @return MelKitItem
 */
function mel_lib_disk_line($lang, $copy, $n, $key, $room = MEL_K_CARD_TEXT_W)
{
    $p = mel_lib_copy_parts($copy, $lang);
    $more = $n > 1 ? str_replace('{n}', strval($n), mel_gc_plural($lang, $n, $key)) : '';
    $on = array('more' => $more !== '', 'size' => true, 'ch' => true, 'audio' => true);
    $line = null;
    // One copy: no tail, so no step of the size and the tail.
    $steps = $more !== '' ? array(array(), array('size' => false), array('more' => false, 'size' => true),
        array('size' => false)) : array(array(), array('size' => false));
    foreach (array_merge($steps, array(array('ch' => false), array('audio' => false))) as $st)
    {
        $on = array_merge($on, $st);
        $tail = implode(' · ', array_filter(array($on['size'] ? $p['size'] : '', $on['more'] ? $more : ''), 'strlen'));
        $line = MelKit::copy_line(mel_lib_plate_parts($p, $on['audio'], $on['ch']), $tail);
        if ($line['x1'] - $line['x0'] <= $room)
            break;
    }
    return $line;
}

// The plates of copy_line of the data $p of a copy (mel_lib_copy_parts; B2b of the owner 11.12.2026): the disk with
// the resolution on its plate («[диск 4K]»; no resolution: the disk alone), the source and the picture each on its
// own, the audio with the channels on one («[dts-hd 7.1]»; either alone on its own) - no audio with $audio false, no
// channels with $ch false.
/**
 * @param MelLibParts $p
 * @param bool $audio
 * @param bool $ch
 * @return list<list<string>>
 */
function mel_lib_plate_parts($p, $audio = true, $ch = true)
{
    $out = array($p['res'] !== '' ? array('disk', $p['res']) : array('disk'));
    foreach ($p['quiet'] as $id)
    {
        if ($id !== $p['res'])
            $out[] = array($id);
    }
    $snd = array_values(array_filter(array($audio ? $p['audio'] : '', $ch ? $p['ch'] : ''), 'strlen'));
    if ($snd)
        $out[] = $snd;
    return $out;
}

// The ids of the plates b2 of the data $p of a copy (mel_lib_copy_parts) in their order, of the window of the copies:
// the badges (without the audio: not $audio), then the plate of the channels after the audio (spec §15; none: not $ch).
/**
 * @param MelLibParts $p
 * @param bool $audio
 * @param bool $ch
 * @return list<string>
 */
function mel_lib_plate_ids($p, $audio = true, $ch = true)
{
    $ids = $audio ? $p['ids'] : $p['quiet'];
    if ($ch && $p['ch'] !== '')
        $ids[] = $p['ch'];
    return $ids;
}

// The copies on the disk of card $c (library.php): the title found in the media library by the movie_str of its
// start (mel_oc_watch_in, mel_lib_title: the same as play_action looks for it by), Y found once for a movie and a
// series -> MelOcLib (the keys of nav, and fix): lib - the copies of a movie on the shares mounted now and on those the
// start mounts (mel_lib_copies; no share touched, none mounted), hid - H, the card of its history: of the Dune, else of
// the index when there are copies, lib_y - Y, the title in the index ('' none); of a series lib_eps, lib_cur - the
// copies of its episodes and the copy of each OK plays, fix - the files of its episodes for the history
// (mel_oc_lib_series). A movie: no episodes; another type, no Y, a series with no series in the index (not looked for):
// none of it.
/**
 * @param MelOcCard $c
 * @return MelOcLib
 */
function mel_oc_lib($c)
{
    $res = array('lib' => array(), 'hid' => $c['dune'], 'lib_eps' => array(), 'lib_y' => '', 'lib_cur' => array(),
        'fix' => array());
    $series = $c['tile']['type'] === 'series';
    if (!$series && $c['tile']['type'] !== 'movie')
        return $res;
    // No series in the index at all: a series has nothing to look for (spec §10: no movie_str, no Y).
    if ($series)
    {
        mel_lib_index();
        if (!MelLib::$eps)
            return $res;
    }
    $in = mel_oc_watch_in($c);
    $res['lib_y'] = $y = mel_lib_mid(mel_lib_title((array) json_decode(strval($in->movie_str), true), $series));
    if ($series)
        return mel_oc_lib_series($c, $res);
    if ($y === '')
        return $res;
    $res['lib'] = mel_lib_copies($y);
    mel_log("card: own movie:" . mel_cm_id($c['tile']) . ": library $y, " . count($res['lib']) . ' copies (' .
        count(MelLib::$by_mid[$y]) . ' in index), ' . mel_lib_mounted($res['lib']) . ' mounted now');
    if ($res['lib'])
        $res['hid'] = mel_lib_hid($c['dune'], $y);
    return $res;
}

// The series of card $c in the media library (mel_oc_lib, $res of it with Y): its episodes on the disk and the files
// of them (mel_oc_lib_eps); H by Y when there are copies, else the card of the Dune; of each episode the copy OK plays
// (mel_lib_ep_cid with $auto, as the line of the head shows it: of the history in memory, mel_lib_ep_ctx; of the
// mirrors of a record the copy of F, as the playlist and the start take it; no copy to take - the best, where OK gives
// the window and its "· сейчас" none, mel_lib_win_cur). The keys "s:e" of
// the copies are of the card, of the history and of the request at once (the invariant, mel_lib_ep_same).
/**
 * @param MelOcCard $c
 * @param MelOcLib $res
 * @return MelOcLib
 */
function mel_oc_lib_series($c, $res)
{
    $y = $res['lib_y'];
    list($eps, $fix) = mel_oc_lib_eps($c, $y);
    $hid = $eps ? mel_lib_hid($c['dune'], $y) : $c['dune'];
    $cur = array();
    $seasons = array();
    $n = $on = 0;
    $ctx = $eps ? mel_lib_ep_ctx($hid, $y) : array(array(), array(), false);
    foreach ($eps as $se => $copies)
    {
        list($cur[$se]) = mel_lib_ep_cid($copies, $ctx, $se, true);
        $seasons[$copies[0]['s']] = 1;
        $n += count($copies);
        $on += mel_lib_mounted($copies);
    }
    $all = array();
    foreach ($y !== '' && isset(MelLib::$eps[$y]) ? MelLib::$eps[$y] : array() as $r)
        $all[mel_lib_se($r['s'], $r['e'])] = 1;
    // No line with no series in the library at all (as a movie with none).
    if ($y !== '' || MelLib::$eps)
        mel_log('card: own series:' . mel_cm_id($c['tile']) . ': library ' . ($y !== '' ? $y : 'none') . ', ' .
            count($eps) . ' episodes on disk in ' . count($seasons) . ' seasons (' . count($all) .
            " in index), $on of $n copies mounted now");
    return array('hid' => $hid, 'lib_eps' => $eps, 'lib_cur' => $cur, 'fix' => $fix) + $res;
}

// The episodes of series $y of the index for card $c, by the invariant of the numberings (mel_lib_ep_same): the
// seasons of the meta of the card, season => the set of the numbers of its episodes (not 1..the last one: a season of
// E9-E16 has no E1-E8), of the episodes not out yet and of no date too (soon: a file of one on the disk has its mark on
// its still, though season_numbers leaves it out, mel_cm_out), and only a season the request asks as it is
// (mel_cm_req_s = s, checked here: a season numbered on by TMDB is none). -> array(their copies
// now "s:e" => copies, mel_lib_ep_copies - the season of the index is that of the card; the files of them for the
// history, hash => array(q, e) | 'skip', for mel_wh_series and mel_lib_place - q = s by the invariant, as they are). No
// meta or no Y: none.
/**
 * @param MelOcCard $c
 * @param string $y
 * @return array{array<string, list<MelLibCopy>>, array<string, array{int, int}|string>}
 */
function mel_oc_lib_eps($c, $y)
{
    $m = $c['meta'];
    if (!$m || $y === '')
        return array(array(), array());
    return mel_lib_ep_same(mel_lib_ep_copies($y), mel_lib_ep_hashes($y), mel_oc_lib_seasons($m), $m['cin']);
}

// The seasons of meta $m by the invariant of the numberings (mel_oc_lib_eps): season => the set of the numbers of its
// episodes (those not out and of no date too), only a season asked as it is (mel_cm_req_s = s).
/**
 * @param MelCardMeta $m
 * @return array<int, array<int, true>>
 */
function mel_oc_lib_seasons($m)
{
    $seasons = array();
    foreach ($m['seasons'] as $s => $eps)
    {
        if (!$eps || mel_cm_req_s($m, $s) !== $s)
            continue;
        foreach ($eps as $ep)
            $seasons[$s][$ep['e']] = true;
    }
    return $seasons;
}

// The uids of the native records of the files on the disk of card $c (C10, spec §7.5: the marks "watched" of the card
// on them too) - of every file of them in the index, mounted or not (mel_lib_native_uid: of the index alone, no share
// touched), each once: of a movie all its files; of a series the files of episodes $keys ("q:e" of the history,
// mel_cm_hkey) by the invariant of the numberings (mel_oc_lib_seasons, mel_lib_ep_same_one: "s:e" of the index is "q:e"
// then). Y of the screen shown (nav lib_y), else found anew (mel_oc_lib). No Y, a series of no meta: none.
/**
 * @param MelOcCard $c
 * @param list<string> $keys
 * @return list<string>
 */
function mel_oc_lib_native_uids($c, $keys = array())
{
    if (isset($c['nav']))
        $y = $c['nav']['lib_y'];
    else
    {
        $ol = mel_oc_lib($c);
        $y = $ol['lib_y'];
    }
    $m = $c['meta'];
    $series = $c['tile']['type'] === 'series';
    mel_lib_index();
    if ($y === '')
        return array();
    $files = array();
    if (!$series)
        $files = isset(MelLib::$by_mid[$y]) ? MelLib::$by_mid[$y] : array();
    else if ($m && isset(MelLib::$eps[$y]))
    {
        $want = array_flip($keys);
        $seasons = mel_oc_lib_seasons($m);
        foreach (MelLib::$eps[$y] as $r)
        {
            if (isset($want[mel_lib_se($r['s'], $r['e'])]) && mel_lib_ep_same_one($r['s'], $r['e'], $seasons, $m['cin']))
                $files[] = $r;
        }
    }
    $out = array();
    foreach ($files as $f)
    {
        $u = mel_lib_native_uid($f);
        if ($u !== '')
            $out[$u] = 1;
    }
    return array_keys($out);
}

// The episode to offer of series card $c and the progress of its episodes (mel_oc_pick) by the history of H with the
// native records of the files of its episodes on the disk (mel_oc_lib: hid, fix), as the screen of the card offers it
// ("▶ Продолжить") - for a card with no layout at hand: "Смотреть из…" of a tile (mel_oc_tile_watch), the link of
// streams (mel_dl_streams). The map of the files is not kept (nav has none).
/**
 * @param MelOcCard $c
 * @return array{MelOcEp, array<string, array{float, float, bool}>}
 */
function mel_oc_lib_pick($c)
{
    $ol = mel_oc_lib($c);
    return mel_oc_pick($c, $ol['fix'], $ol['hid'], $ol['lib_eps']);
}

// The copy of copies $lib of the latest record of a copy of the card of history $hid (mel_wh_lib_last), there; null
// none (no record, or its copy not among them): no copy is the current one then.
/**
 * @param list<MelLibCopy> $lib
 * @param string $hid
 * @return MelLibCopy|null
 */
function mel_oc_lib_cur($lib, $hid)
{
    $rec = mel_wh_lib_last($hid);
    return $rec ? mel_lib_copy_by_key($lib, $rec['key']) : null;
}

// The screen of copies $l (nav, or mel_oc_lib of a card) has copies of its title: of episode $s, $e ($e >= 1) of a
// series - of that episode (lib_eps), else of the movie (lib).
/**
 * @param array{lib: list<MelLibCopy>, lib_eps: array<string, list<MelLibCopy>>} $l
 * @param int $s
 * @param int $e
 * @return bool
 */
function mel_oc_lib_shown($l, $s = -1, $e = -1)
{
    return $e >= 1 ? !empty($l['lib_eps'][mel_lib_se($s, $e)]) : (bool) $l['lib'];
}

// The copy of episode $e of season $s of the card of layout $l its line shows (the head, B10): the one OK plays
// (lib_cur), else the first of its copies; null - the episode has none.
/**
 * @param array{lib_eps: array<string, list<MelLibCopy>>, lib_cur: array<string, string>} $l
 * @param int $s
 * @param int $e
 * @return MelLibCopy|null
 */
function mel_oc_lib_ep_cur($l, $s, $e)
{
    $se = mel_lib_se($s, $e);
    if (empty($l['lib_eps'][$se]))
        return null;
    $copies = $l['lib_eps'][$se];
    foreach ($copies as $cp)
    {
        if (isset($l['lib_cur'][$se]) && $cp['cid'] === $l['lib_cur'][$se])
            return $cp;
    }
    return $copies[0];
}

// The episodes of season $s with copies on the disk of the copies of episodes $lib_eps (nav lib_eps: "s:e" of the
// card, mel_lib_se; the season of the copies of a key is its season) - the count of the season (mel_oc_count_text).
/**
 * @param array<string, list<MelLibCopy>> $lib_eps
 * @param int $s
 * @return int
 */
function mel_oc_lib_on_disk($lib_eps, $s)
{
    $n = 0;
    foreach ($lib_eps as $copies)
    {
        if ($copies && $copies[0]['s'] === $s)
            $n++;
    }
    return $n;
}

// "Копия на диске" of "Действия" of card $c ($key) at place $pos of layout $l: a movie with two copies on the disk or more -
// card_lib_copies (the window W2 of them, mel_oc_lib_input); a series - of the episode in focus in the row, else of
// "Смотреть" (the episode offered, $l['ep']) with two copies or more, card_lib_copies with its s, e (the window W2 of
// it). None on a strip of posters or of the cast.
/**
 * @param string $key
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param MelOcPos $pos
 * @return list<MelKpItem>
 */
function mel_oc_lib_menu_items($key, $c, $l, $pos)
{
    if (mel_oc_strip_on($l, $pos) !== '')
        return array();
    $p = array('c' => $key);
    if ($l['lib_eps'])
    {
        list($s, $e) = $pos['z'] === 'row' ? array($pos['s'], $pos['e']) : ($l['ep'] ? array($l['ep']['s'], $l['ep']['e']) :
            array(0, 0));
        if (!mel_oc_lib_shown($l, $s, $e) || count($l['lib_eps'][mel_lib_se($s, $e)]) < 2)
            return array();
        $p += array('s' => strval($s), 'e' => strval($e));
    }
    else if (count($l['lib']) < 2)
        return array();
    return array(array('id' => 'lib', 'label' => mel_tr($c['ui'], 'lib_copy_menu'), 'icon' => 'k_icon_files',
        'act' => mel_input('card_lib_copies', $p)));
}

// The start of a copy on the disk of the movie of card $c ($key) of layout $l (C2-C4, C11 of the spec): its copies read
// anew (a share may be gone since the screen; mel_lib_copies), the copy and the place by the history of the card
// (mel_lib_place). The copy of id $k chosen in the window of the copies ('' - "Смотреть": the copy of the record, of
// its mirrors the first there; none - the copies by mel_lib_start: one plays, several - the window W2 of them over the
// screen, mode first (mel_lib_win_open; none - no screen of the card shown: nothing, logged there), none
// there - mel_lib_gone; the disk did not answer - with "Повторить": this start again, card_enter of the card or
// card_lib_copy of the copy; a network folder to wake first - the wake, then the same). Played (card_finish after the
// player) only when its file starts, as of an episode.
/**
 * @param string $key
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param string $k
 * @return MelAction|null
 */
function mel_oc_lib_start($key, $c, $l, $k = '')
{
    $mv = mel_movie(mel_oc_watch_in($c));
    if (!$mv || !$l['lib'])
        return null;
    $mv['dune_id'] = mel_lib_hid($mv['dune_id'], $l['hid']);
    $copies = mel_lib_copies($l['lib'][0]['mid']);
    mel_log("card: own $key: watch a copy on the disk");
    list($first, $first_pos, $pos) = mel_lib_place($l['hid'], $copies, $k);
    $go = mel_lib_start($copies, $first, $first_pos, $pos, false, array(), mel_oc_lib_retry_act($key, $k));
    if (isset($go['wake']))
        return $go['wake'];
    if (isset($go['copy']))
    {
        MelOc::$cards[$key]['played'] = true;
        return mel_lib_play($mv, $go, $c['ui']);
    }
    return isset($go['pick']) ? mel_lib_win_open($key, $go['pick'], 'first') :
        mel_lib_gone($go['gone'], $c['ui'], -1, -1, mel_oc_lib_retry_act($key, $k));
}

// The start again of "Повторить" of mel_lib_gone (the disk did not answer) of card $key: of the copy of id $k chosen in
// the window of the copies - card_lib_copy of it (from "retry"; of episode $s, $e); none chosen - card_enter of the card,
// at the place of the screen kept (MelOc pos).
/**
 * @param string $key
 * @param string $k
 * @param int $s
 * @param int $e
 * @return MelAction
 */
function mel_oc_lib_retry_act($key, $k, $s = -1, $e = -1)
{
    if ($k === '')
        return mel_input('card_enter', array('c' => $key));
    $p = array('c' => $key, 'k' => $k, 'from' => 'retry');
    if ($e >= 1)
        $p += array('s' => strval($s), 'e' => strval($e));
    return mel_input('card_lib_copy', $p);
}

// The start of a copy on the disk of episode $e of season $s of the series of card $c ($key) of layout $l (C2, C4 of the
// spec, §7.5): the copies of its episodes and the files of them read anew (mel_oc_lib_eps: a share may be gone since the
// screen; the map of the files is not in nav), the season as asked is $s (the invariant: a key of lib_eps is of a season
// asked as it is). The copy of id $k chosen in the window of the copies (card_lib_copy) from the place of the episode
// (mel_lib_place; the choice goes into the history - the next episodes of its folder, owner 3); '' (OK on the still,
// "▶ Смотреть / Продолжить"): the copy and the place by the history of H (mel_lib_ep_ctx -> mel_lib_ep_place). Then
// mel_lib_start (of the mirrors of a record the copy of F first): the file there - vod_play of the playlist of its
// season (mel_lib_play), played (card_finish after the player); several left or none to take - the window of the copies
// of the episode over the screen (mel_lib_win_open, mode first; its "· сейчас" mel_lib_win_cur; none - no
// screen of the card shown: nothing, logged there); none there - mel_lib_gone of the episode (the disk did not answer - with
// "Повторить", mel_oc_lib_retry_act); a network folder to wake first - the wake, then the same. No episode on the
// disk now: as none there. No movie of the card: null.
/**
 * @param string $key
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param int $s
 * @param int $e
 * @param string $k
 * @return MelAction|null
 */
function mel_oc_lib_start_ep($key, $c, $l, $s, $e, $k = '')
{
    $y = $l['lib_y'];
    $mv = mel_movie(mel_oc_watch_in($c, $s, $e));
    if (!$mv || $y === '')
        return null;
    $hid = $l['hid'];
    $mv['dune_id'] = $hid;
    list($eps, $fix) = mel_oc_lib_eps($c, $y);
    $se = mel_lib_se($s, $e);
    $copies = isset($eps[$se]) ? $eps[$se] : array();
    mel_log("card: own $key: watch S{$s}E{$e} on the disk, " . count($copies) . ' copies' . ($k !== '' ? ", $k chosen" : ''));
    $ctx = mel_lib_ep_ctx($hid, $y);
    if ($k !== '')
        list($first, $first_pos, $pos) = mel_lib_place($hid, $copies, $k, $s, $e, $fix);
    else
        list($first, $first_pos, $pos) = mel_lib_ep_place($hid, $copies, $s, $e, $ctx, $fix);
    $go = mel_lib_start($copies, $first, $first_pos, $pos, false, $ctx[1], mel_oc_lib_retry_act($key, $k, $s, $e));
    if (isset($go['wake']))
        return $go['wake'];
    if (isset($go['copy']))
    {
        MelOc::$cards[$key]['played'] = true;
        return mel_lib_play($mv, $go, $c['ui'], array('y' => $y, 'q' => $s, 'e' => $e, 'eps' => $eps));
    }
    if (isset($go['pick']))
        return mel_lib_win_open($key, $go['pick'], 'first', $s, $e);
    return mel_lib_gone($go['gone'], $c['ui'], $s, $e, mel_oc_lib_retry_act($key, $k, $s, $e));
}

// card_lib_copies (MENU "Копия на диске…") and card_lib_copy (k: the id of the copy of the window of the copies; from:
// first - of "Смотреть", menu - of MENU, retry - of "Повторить", mel_oc_lib_retry_act, files - of the window «Файлы на
// диске», view_card_files.php) of card $c ($key) of layout
// $l: of its movie, of episode s, e of its series (C4, spec §7.5; both given, numbers). Only of a title (an episode) with copies on the screen shown (mel_oc_lib_shown;
// not by the copies now). MENU: the copies read anew (of an episode mel_oc_lib_eps), the window W2
// of them over the screen, mode menu (mel_lib_win_open: "· сейчас" and the cursor by mel_lib_win_cur; none - on the
// first); none now - lib_gone, of an episode its message (mel_lib_gone). A copy (k, of the window): mel_oc_lib_start,
// of an episode mel_oc_lib_start_ep - from the place of mel_lib_place (of an episode the latest record of it of any
// supplier; owner 3: the record of it makes its folder the one of the next episodes). A bad input: nothing.
/**
 * @param string $key
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param stdClass $in
 * @param string $control
 * @return MelAction|null
 */
function mel_oc_lib_input($key, $c, $l, $in, $control)
{
    $s = $e = -1;
    $is = mel_catv_in($in, 's');
    $ie = mel_catv_in($in, 'e');
    if ($is !== '' || $ie !== '')
    {
        if (!preg_match('/^[0-9]{1,5}$/D', $is) || !preg_match('/^[0-9]{1,5}$/D', $ie) || intval($ie) < 1)
            return null;
        $s = intval($is);
        $e = intval($ie);
    }
    if (!mel_oc_lib_shown($l, $s, $e))
        return null;
    $tag = $e >= 1 ? " of S{$s}E{$e}" : '';
    if ($control === 'card_lib_copy')
    {
        $k = mel_catv_in($in, 'k');
        if (!mel_lib_cid_ok($k))
            return null;
        mel_log("card: own $key: copy $k$tag of the window (" . mel_catv_in($in, 'from') . ')');
        return $e >= 1 ? mel_oc_lib_start_ep($key, $c, $l, $s, $e, $k) : mel_oc_lib_start($key, $c, $l, $k);
    }
    if ($e >= 1)
    {
        list($eps) = mel_oc_lib_eps($c, $l['lib_y']);
        $se = mel_lib_se($s, $e);
        $copies = isset($eps[$se]) ? $eps[$se] : array();
    }
    else
        $copies = mel_lib_copies($l['lib'][0]['mid']);
    if (!$copies)
        return mel_lib_gone('no', $c['ui'], $s, $e);
    return mel_lib_win_open($key, $copies, 'menu', $s, $e);
}
