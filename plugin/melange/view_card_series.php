<?php
// The seasons and the episodes of a series on the own card (H3 of design-own-card.md): the episode to offer and the
// progress of the episodes by the history, the episode the focus goes to in the row, the tab of a season
// (mel_oc_season_k), ENTER on an episode not out yet,
// the marks "watched" of MENU, the retry of the meta. No screen: what its first screen on the kit shows (the line of the
// seasons, the row of the episodes, the head of the episode in focus, the tile of the retry) and its changes by the keys
// are of view_card_series_kit.php; the rest of the card of view_card.php.
// PHP 5.3.6, firmware API only. Types in the PHPDoc: phpstan-types.neon of the repository.

// --- The episodes.

// The episodes of season $s of the meta of card $c, none without.
/**
 * @param MelOcCard $c
 * @param int $s
 * @return list<MelCardEp>
 */
function mel_oc_eps($c, $s)
{
    return $c['meta'] && isset($c['meta']['seasons'][$s]) ? $c['meta']['seasons'][$s] : array();
}

// The progress of episode $ep of card $c in history $prog (mel_wh_series: by its key, mel_cm_hkey), null for none.
/**
 * @param MelOcCard $c
 * @param array<string, array{float, float, bool}> $prog
 * @param MelCardEp $ep
 * @return array{float, float, bool}|null
 */
function mel_oc_prog($c, $prog, $ep)
{
    $k = $c['meta'] ? mel_cm_hkey($c['meta'], $ep['s'], $ep['e']) : "{$ep['s']}:{$ep['e']}";
    return isset($prog[$k]) ? $prog[$k] : null;
}

// The episode to offer of a series card (mel_wh_pick of its history and its marks by the episodes
// of the meta, those not out too; without the meta as play_action without season_numbers): q, e - as
// asked, s - the season of the meta (-1: none has it; 0 the specials); hash, key, prof (the profile of the record, v2), kind of
// mel_wh_pick. The history of the card $hid (H of its copies on the disk, mel_oc_lib: else the card of the Dune), the
// native records of the files of the library by their episodes $fix (mel_oc_lib_eps, mel_wh_fix_se), its episodes on
// the disk $lib_eps (lib_eps of mel_oc_lib) - all given by every caller (mel_oc_lib_pick for a card with no layout): the
// screen, "Смотреть из…" and the link offer one episode. No record and no mark, or back after the last one watched
// (kind none, first: S1E1 of mel_wh_pick) - the episode to start at of the card (mel_oc_start), the rest as it is.
// -> array(it, the progress of its episodes, mel_wh_series).
/**
 * @param MelOcCard $c
 * @param array<string, array{int, int}|string> $fix
 * @param string $hid
 * @param array<string, list<MelLibCopy>> $lib_eps
 * @return array{MelOcEp, array<string, array{float, float, bool}>}
 */
function mel_oc_pick($c, $fix, $hid, $lib_eps)
{
    $m = $c['meta'];
    $h = $hid;
    $st = $h !== '' ? mel_wh_series($h, mel_wh_marked_set(), $fix) : array('w' => null, 'prog' => array(), 'marks' => array());
    $p = mel_wh_pick($st, $h, $m ? mel_cm_lists($m) : array());
    $x = $m && ($p['kind'] === 'none' || $p['kind'] === 'first') ? mel_oc_start($c, $lib_eps) : null;
    if ($x)
    {
        list($p['s'], $p['e']) = $x;
        $p['why'] .= ", the first {$x[2]}";
    }
    $s = $m ? mel_cm_season_of($m, $p['s'], $p['e']) : -1;
    $pe = $m && $s >= 0 ? mel_oc_ep($c, $s, $p['e']) : null;
    mel_log('card: own series: ' . ($p['rec'] !== '' ? "{$p['rec']}, " : '') . "S{$p['s']}E{$p['e']}" .
        ($pe && $pe['soon'] && !($x && $x[2] === 'on the disk') ? ' not out yet' : '') . ", {$p['why']}" .
        ($m && $s !== $p['s'] ? ($s < 0 ? ', not in the meta' : ", season $s of the meta") : ''));
    return array(array('q' => $p['s'], 'e' => $p['e'], 's' => $s, 'hash' => $p['hash'], 'key' => $p['key'],
        'prof' => $p['prof'], 'kind' => $p['kind']), $st['prog']);
}

// The episode series card $c starts at with no history (owner 17.12.2026): the first one out of its meta by the seasons
// and the episodes, not of season 0 and not one not out yet; opened by its Dune ID (by_dune: the rows «На диске»,
// "Continue") the first such one of its episodes on the disk $lib_eps (mel_oc_lib) - one with a file there is out, a date
// of the meta or none -, none there - the first one out.
// -> array(q (mel_cm_req_s), e, "on the disk" | "out"); null: none, no meta.
/**
 * @param MelOcCard $c
 * @param array<string, list<MelLibCopy>> $lib_eps
 * @return array{int, int, string}|null
 */
function mel_oc_start($c, $lib_eps)
{
    $m = $c['meta'];
    $disk = !empty($c['by_dune']) && $lib_eps;
    $out = null;
    foreach ($m ? $m['seasons'] : array() as $s => $eps)
    {
        foreach (mel_wh_main_season($s) ? $eps : array() as $ep)
        {
            $on = $disk && isset($lib_eps[mel_lib_se($s, $ep['e'])]);
            if ($ep['soon'] && !$on)
                continue;
            $x = array(mel_cm_req_s($m, $s), $ep['e'], 'out');
            if (!$disk)
                return $x;
            if ($on)
                return array($x[0], $x[1], 'on the disk');
            if (!$out)
                $out = $x;
        }
    }
    return $out;
}

// The episode $e of season $s of card $c, null for none.
/**
 * @param MelOcCard $c
 * @param int $s
 * @param int $e
 * @return MelCardEp|null
 */
function mel_oc_ep($c, $s, $e)
{
    $eps = mel_oc_eps($c, $s);
    $i = mel_cm_ep_index($eps, $e);
    return $i >= 0 ? $eps[$i] : null;
}

// The episode of the head of a series at place $pos (H3): the one in focus in the row, kept in "down" below it (the
// head is above the clip there: DOWN and UP do not redraw it); null at the buttons and the tabs.
/**
 * @param MelOcCard $c
 * @param MelOcPos $pos
 * @return MelCardEp|null
 */
function mel_oc_ep_on($c, $pos)
{
    return $pos['z'] === 'row' || $pos['z'] === 'down' ? mel_oc_ep($c, $pos['s'], $pos['e']) : null;
}

// --- The place of the focus.

// The index of season $s among the seasons of layout $l (seasons: the numbers of the tabs of the line of its seasons,
// mel_oc_seasons_line). A season not among them - a place not checked against the layout (mel_oc_pos) - logged, 0.
/**
 * @param array{seasons: list<int>} $l
 * @param int $s
 * @return int
 */
function mel_oc_season_k($l, $s)
{
    $k = array_search($s, $l['seasons'], true);
    if ($k !== false)
        return intval($k);
    mel_log("card: own: season $s not among the seasons " . implode(',', $l['seasons']) . ' of the layout, the first');
    return 0;
}

// The episode of season $s the row puts the focus on: the one to offer if of this season, else
// the first not watched, else the first; 0 for no episodes.
/**
 * @param MelOcCard $c
 * @param array{ep: MelOcEp|null, prog: array<string, array{float, float, bool}>} $l
 * @param int $s
 * @return int
 */
function mel_oc_def_e($c, $l, $s)
{
    $eps = mel_oc_eps($c, $s);
    if ($l['ep'] && $l['ep']['s'] === $s && mel_cm_ep_index($eps, $l['ep']['e']) >= 0)
        return $l['ep']['e'];
    foreach ($eps as $ep)
    {
        $pr = mel_oc_prog($c, $l['prog'], $ep);
        if (!$pr || !$pr[2])
            return $ep['e'];
    }
    return $eps ? $eps[0]['e'] : 0;
}

// --- Keys.

// ENTER on an episode not out yet: "Серия выйдет 16 ноября" (a year not this one (UTC) - with it: "4 января 2027",
// owner 27.11.2026; no date: "not out yet"), no streams asked. Not an error
// (owner 27.11.2026): a window that asks (mel_ask) with the clock in grey and Close (in focus); to the screen of the card
// ($to, see mel_oc_ep_watch) "Всё равно искать" too - a date of the meta may be wrong: card_anyway of $to with s, e of
// the episode (mel_oc_anyway). No screen of the card (null): Close alone.
/**
 * @param MelCardEp $ep
 * @param string $lang
 * @param array<string, string>|null $to
 * @return MelAction
 */
function mel_oc_soon_msg($ep, $lang, $to = null)
{
    $t = $ep['date'] !== '' ? str_replace('{d}', mel_oc_day($ep['date'], $lang, false, substr($ep['date'], 0, 4) !== gmdate('Y')),
        mel_tr($lang, 'card_ep_soon')) : mel_tr($lang, 'card_ep_soon_nodate');
    mel_log('card: ' . ($to !== null ? "own {$to['c']}: " : '') . "S{$ep['s']}E{$ep['e']} not out yet, the message");
    $buttons = array(mel_btn_close($lang));
    if ($to !== null)
        $buttons[] = mel_btn(mel_tr($lang, 'card_ep_anyway'), 'k_icon_search',
            mel_input('card_anyway', $to + array('s' => strval($ep['s']), 'e' => strval($ep['e']))));
    return mel_ask($t, array(), 'k_icon_clock', '', $buttons);
}

// --- Marks "watched" (update_watched_marks of the shell, uids mel_wh_mark_uid).

// The episodes out before episode $e of season $s of the meta of card $c, in its order (the
// seasons from 1, the episodes ascending), by their keys (mel_cm_hkey): list of "q:e", $max at most (0: all).
/**
 * @param MelOcCard $c
 * @param int $s
 * @param int $e
 * @param int $max
 * @return list<string>
 */
function mel_oc_prev_eps($c, $s, $e, $max = 0)
{
    return $c['meta'] ? mel_cm_eps_before($c['meta'], $s, $e, $max) : array();
}

// The episodes out before episode $e of season $s of meta $m (all of them: PHP_INT_MAX, 0), as mel_oc_prev_eps.
/**
 * @param MelCardMeta $m
 * @param int $s
 * @param int $e
 * @param int $max
 * @return list<string>
 */
function mel_cm_eps_before($m, $s, $e, $max = 0)
{
    $out = array();
    foreach ($m['seasons'] as $sn => $eps)
    {
        if ($sn > $s)
            break;
        if (!mel_wh_main_season($sn))
            continue;
        foreach ($eps as $ep)
        {
            if ($sn === $s && $ep['e'] >= $e)
                break;
            if ($ep['soon'])
                continue;
            $out[] = mel_cm_hkey($m, $sn, $ep['e']);
            if ($max > 0 && count($out) >= $max)
                return $out;
        }
    }
    return $out;
}

// The items of "Действия" of an episode of series card $c ($key) with the focus at $pos in the row and
// the progress $prog of the screen: "Отметить просмотренной" (not watched, out),
// "Снять отметку" (watched by a mark: by the position no mark takes it off), "Отметить предыдущие"
// (an episode out before it). None elsewhere, without the meta or a card of the Dune (no history).
/**
 * @param string $key
 * @param MelOcCard $c
 * @param array<string, array{float, float, bool}> $prog
 * @param MelOcPos $pos
 * @return list<MelKpItem>
 */
function mel_oc_mark_items($key, $c, $prog, $pos)
{
    $x = $pos['z'] === 'row' && $c['dune'] !== '' && $c['meta'] ? mel_oc_ep($c, $pos['s'], $pos['e']) : null;
    if (!$x)
        return array();
    $pr = mel_oc_prog($c, $prog, $x);
    $w = '';
    if (!$pr || !$pr[2])
        $w = $x['soon'] ? '' : 'on';
    else if (!mel_wh_full($pr[0], $pr[1]))
        $w = 'off';
    $icons = array('on' => 'k_icon_circle-check', 'off' => 'k_icon_circle-minus', 'prev' => 'k_icon_check-check');
    $out = array();
    foreach (array($w, mel_oc_prev_eps($c, $pos['s'], $pos['e'], 1) ? 'prev' : '') as $k)
    {
        if ($k !== '')
            $out[] = array('id' => "mark_$k", 'label' => mel_tr($c['ui'], "card_mark_$k"), 'icon' => $icons[$k],
                'act' => mel_input('card_mark', array('c' => $key, 's' => strval($pos['s']),
                    'e' => strval($pos['e']), 'w' => $k)));
    }
    return $out;
}

// card_mark of MENU of an episode (mel_oc_mark_items: s, e of the meta, w: on, off, prev) of series
// card $c ($key) -> update_watched_marks (mel_pg_mark_act): on/off the episode, prev the episodes out before it
// (mel_oc_prev_eps), the mark of the own card of each and the uids of the records of our releases of it
// (mel_wh_mark_ids), and the native uids of its files on the disk, mounted or not (C10, mel_oc_lib_native_uids); then
// mel_oc_mark_post, the focus on the episode (the shell has written watched_files.txt by then). Nothing for a bad input.
// The log: the counts (", N native uids" with files only), no path.
/**
 * @param string $key
 * @param MelOcCard $c
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_oc_mark($key, $c, $in)
{
    $w = mel_catv_in($in, 'w');
    $s = mel_catv_in($in, 's');
    $e = mel_catv_in($in, 'e');
    if (!in_array($w, array('on', 'off', 'prev'), true) || !preg_match('/^[0-9]{1,5}$/D', $s) || !preg_match('/^[0-9]{1,5}$/D', $e) ||
        $c['dune'] === '' || !$c['meta'])
        return null;
    $s = intval($s);
    $e = intval($e);
    if (!mel_oc_ep($c, $s, $e))
        return null;
    $keys = $w === 'prev' ? mel_oc_prev_eps($c, $s, $e) : array(mel_cm_hkey($c['meta'], $s, $e));
    if (!$keys)
        return null;
    $ids = mel_wh_mark_ids($c['dune'], $keys);
    $nat = mel_oc_lib_native_uids($c, $keys);
    MelOc::$cards[$key]['pos'] = mel_oc_pos_ep($c['pos'], $s, $e);
    mel_log("card: own $key: mark $w on S{$s}E{$e}: " . count($keys) . ' episodes, ' . (count($ids) - count($keys)) .
        ' uids of records' . ($nat ? ', ' . count($nat) . ' native uids' : ''));
    return mel_pg_mark_act(array_merge($ids, $nat), array(), $w !== 'off', mel_oc_mark_post($key, $c));
}

// ENTER on the tile of the retry of series card $c ($key; mel_oc_series_blocks): the meta asked again; got - the card
// anew with it (mel_oc_build: the tile filled of it, its rows of posters; the card of the Dune as it was, its rating
// of Kinopoisk not asked), the screen replaced by it, the focus in the row the tile was a cell of (its episode by
// mel_oc_pos: that of the card, else mel_oc_def_e), whatever the seasons; else the message. A card by_dune: the meta by
// the pair of its card of the Dune, as its ENTER (mel_oc_pair_meta: its tile and IMDb of it); the series not found on
// the server - the window of it, OK the card of the Dune (mel_oc_pair_ask).
/**
 * @param string $key
 * @param MelOcCard $c
 * @return MelAction
 */
function mel_oc_retry($key, $c)
{
    $p = !empty($c['by_dune']) && $c['dune'] !== '' ? mel_oc_pair_meta($c['tile'], $c['dune']) : null;
    if ($p && mel_oc_pair_none($p['why']))
        return mel_oc_pair_ask($c['dune'], true);
    $g = $p ? $p['g'] : mel_cm_get($c['tile']);
    if (!$g['meta'])
        return mel_error('cat_row_failed', $g['err']);
    $card = mel_oc_build($key, $p ? $p['tile'] : $c['tile'], $g['meta'], mel_card_id_known($c['dune']), $c['lang']);
    MelOc::$cards[$key]['pos'] = array_merge($card['pos'], array('z' => 'row', 'b' => $c['pos']['b']));
    mel_log("card: own $key: meta again, the screen anew");
    return mel_replace_act("card:$key", $c['tile']['name']);
}
