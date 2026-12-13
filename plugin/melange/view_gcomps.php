<?php
// Stream list as a view_gcomps screen, 1920x1080, on the components of the UI kit (kit.php, r5 of the owner), a dense
// page of the kit (MelKit::page, its places mel_gc_places; spec/ui-kit-layout.md of the kitchen, stage 7):
// darkened fanart; on the left the poster, beside it the size, the bit rate and the cache status, under it a card
// of the selected release (the name in up to 3 lines, video, audio, voices, subtitles, languages, trackers); on the
// right the list: the cache status (the seeders of a P2P row), the plates b2 (resolution, source, picture, sound:
// the senior part, mel_badge_senior; each part a column), size, language flags, trackers if room is left, a bar of
// a release watched before; between the title and the list the sort tabs of the colour keys (a
// remote with them), the name of the source at the right; under the list the hint line (P+ P-, <- ->, MENU
// "Actions", INFO "Details") and "1 / 60" at the right. The plugin draws and moves the selection (the blue plate
// row_on) itself with change_gcomps; the position travels in sel_state {"sel":N,"top":T}, N and T of the lines of
// the screen (mel_gc_lv): the rows of the tier "Не подтверждены" (first in the rows), then those not of the film,
// each under a line of their group at the top, shown when it is unfolded; every action takes its row of the rows by
// mel_gc_row_of.
// Reads Mel (state, settings), writes the cursor keys of Mel::$state;
// mel_gc_sort replaces it by the list sorted anew.
// PHP 5.3.6, firmware API only.
// Types in the PHPDoc (MelGcComp and others): phpstan-types.neon of the repository.

require_once dirname(__FILE__) . '/gcomps.php';

// The list of releases is a dense page (MelKit::page, mel_gc_places): the column of the list the columns of the grid
// from MEL_GC_LIST_COL, MEL_GC_LW wide, to the right margin (its lines from the line list of the grid; the owner
// 30.11.2026, by the grid); the left column from the line top (the poster, the card mel_gc_cw() wide and MEL_GC_CARD_H
// high: it ends at MEL_GC_CARD_BOTTOM on any data) from the left margin to MEL_GC_COL_GAP before the list
// (MelKit::till; the owner 30.11.2026).
define('MEL_GC_LIST_COL', 5);
define('MEL_GC_LIST_COLS', MEL_K_GRID_COLS - MEL_GC_LIST_COL + 1);
define('MEL_GC_COL_GAP', 's');
// Its width as MelKit::span counts it (the kit is loaded after this file): the columns and the gutters between.
define('MEL_GC_LW', MEL_GC_LIST_COLS * MEL_K_GRID_COL + (MEL_GC_LIST_COLS - 1) * MEL_K_GRID_GUTTER_DENSE);
define('MEL_GC_PW', 288);      // poster, as the movie card
define('MEL_GC_PH', 432);
define('MEL_GC_ROW_H', 64);
define('MEL_GC_VIS', 12);      // visible rows: the list ends at y 962
// The window of rows on the screen (mel_gc_rows_span) moves by this many rows: a move of the window adds and removes as many.
define('MEL_GC_WIN_STEP', 6);
// The dense page of the list (MelKit::page: its panels MelKit::place_id of it and of a place) and its places
// (mel_gc_places): the head (the title, the tabs), the foot (the hint line).
define('MEL_GC_PAGE', 'gc');
define('MEL_GC_POSTER', 'poster');
define('MEL_GC_CARD', 'card');
define('MEL_GC_HEAD', 'head');
define('MEL_GC_TABS', 'tabs');     // a block of the place head (mel_gc_places), no place of its own; the group of the tabs
define('MEL_GC_FOOT', 'foot');
define('MEL_GC_LIST', 'list');
define('MEL_GC_BAR', 'bar');
define('MEL_GC_SCROLL_W', 6);      // the scroll bar of the list, its track and its thumb
define('MEL_GC_PAD', 16);      // row padding left and right: the rule, the bar of a row, the end of its trackers
define('MEL_GC_LINE_PAD', 12); // the cells of a line from its left: the icon column (mel_gc_cols)
// "rutracker +3" with a margin; less room: no tracker column (the card has them).
define('MEL_GC_TRACKER_MIN', 145);
define('MEL_GC_FLAG', 36);         // a flag of the skin, square
define('MEL_GC_FLAG_GAP', 6);
define('MEL_GC_SUBS_GAP', 12);    // the last flag or "?" -> the plate of the subtitles mark
define('MEL_GC_VX', 156);      // card values after the labels ("Субтитры")
define('MEL_GC_NAME_MAX', 400);    // characters of the name in the card, at most
// The steps of the lines of the card (of the code, not 37 of the mocks: with it "Трекеры" went, the owner
// 18.11.2026): a value and the status 36, the name and the voices 32.
define('MEL_GC_LH', 36);
define('MEL_GC_NAME_LH', 32);
define('MEL_GC_VOICES_LH', 32);
define('MEL_GC_NAME_LINES', 3);    // the name in the card: up to 3 lines by fact
define('MEL_GC_VOICES_LINES', 5);  // lines of the voices in the card, at most
define('MEL_GC_CHECK_LINES', 3);   // lines of "Сверка" in the card, at most (the owner 13.12.2026)
define('MEL_GC_CARD_BOTTOM', 1040);   // the card ends above this y on any data
define('MEL_GC_CARD_H', MEL_GC_CARD_BOTTOM - MEL_K_GRID_TOP);
define('MEL_GC_LANGS_MAX', 2);     // language flags of a row, the rest as "+N" (the owner 20.11.2026)
define('MEL_GC_STEPS', 5);     // change_gcomps animation steps (vendor default)

define('MEL_GC_TEXT', '#FFFFFFE0');
define('MEL_GC_TEXT2', '#FFAFAFA0');
define('MEL_GC_DIM', '#FF808080');
define('MEL_GC_SEL', '#D02850C0');
// Seeders of a P2P row in place of its "?" icon (mel_gc_seed_color). Bins as
// the ranked expressions of the P2P template (cgi/aio_template_p2p.json):
// 0-2, 3-9, 10-29, 30+, a bin starts at LOW, MID, HIGH; the template also
// ranks a high bit rate with few seeders lower, the colour does not.
define('MEL_GC_SEED_LOW', 3);
define('MEL_GC_SEED_MID', 10);
define('MEL_GC_SEED_HIGH', 30);
define('MEL_GC_SEED_MAX', 999);    // more: "999+"
// Progress bar of a release watched before, at the bottom of the plate of the focus (MEL_K_LIST_BAR_H high).
define('MEL_GC_BAR_MIN', 4);    // the white part at least, even for a second watched (the own card)

// Words of the list screen in language $lang of mel_gc_lang, by key.
/**
 * @param string $lang
 * @return MelGcText
 */
function mel_gc_text($lang)
{
    return array('lang' => $lang, 'page' => mel_tr($lang, 'gc_page'), 'pack' => mel_tr($lang, 'gc_pack'),
        'group' => mel_tr($lang, 'gc_group'), 'source' => mel_tr($lang, 'gc_source'),
        'cached' => mel_tr($lang, 'gc_cached'),
        'cached_in' => mel_tr($lang, 'gc_cached_in'), 'cached_and' => mel_tr($lang, 'gc_cached_and'),
        'download' => mel_tr($lang, 'gc_download'), 'unknown' => mel_tr($lang, 'gc_unknown'),
        'p2p' => mel_tr($lang, 'gc_peers'),
        'video' => mel_tr($lang, 'gc_video'), 'audio' => mel_tr($lang, 'gc_audio'),
        'voices' => mel_tr($lang, 'gc_voices'), 'subs' => mel_tr($lang, 'gc_subs'),
        'langs' => mel_tr($lang, 'gc_langs'), 'trackers' => mel_tr($lang, 'gc_trackers'),
        'addon' => mel_tr($lang, 'gc_addon'),
        'flip' => mel_tr($lang, 'gc_flip'),
        'actions' => mel_tr($lang, 'gc_actions'), 'details' => mel_tr($lang, 'gc_details'),
        'sort_aio' => mel_tr($lang, 'gc_sort_aio'), 'sort_seeds' => mel_tr($lang, 'gc_sort_seeds'),
        'sort_cached' => mel_tr($lang, 'gc_sort_cached'), 'sort_size' => mel_tr($lang, 'gc_sort_size'),
        'sort_date' => mel_tr($lang, 'gc_sort_date'), 'errors' => mel_tr($lang, 'gc_errors'),
        'tier' => mel_tr($lang, 'gc_tier'), 'tier_card' => mel_tr($lang, 'gc_tier_card'),
        'tier_show' => mel_tr($lang, 'gc_tier_show'), 'tier_hide' => mel_tr($lang, 'gc_tier_hide'),
        'check' => mel_tr($lang, 'gc_tier_check'), 'nm' => mel_tr($lang, 'gc_nm'),
        'nm_card' => mel_tr($lang, 'gc_nm_card'), 'nm_why' => mel_tr($lang, 'gc_nm_why'));
}

// The cache status of row $r: "В кэше <service>" (a file cached on several:
// "В кэше Real-Debrid\nи TorBox", the copy to play first, the others on a
// line of their own - mel_gc_status_k), "Нужно скачать", "P2P" (no URL:
// TorrServer plays it), "неизвестно".
/**
 * @param MelRow $r
 * @param MelGcText $tt
 * @return string
 */
function mel_gc_status($r, $tt)
{
    if ($r['cached'] === true)
    {
        $svc = array_values(array_filter(mel_row_services($r), 'strlen'));
        if (!$svc)
            return $tt['cached'];
        $s = str_replace('{svc}', $svc[0], $tt['cached_in']);
        return count($svc) > 1 ? $s . "\n" . str_replace('{svc}', implode(', ', array_slice($svc, 1)), $tt['cached_and']) : $s;
    }
    if ($r['cached'] === false)
        return $tt['download'];
    return mel_is_p2p($r) ? $tt['p2p'] : $tt['unknown'];
}

// Status $s of mel_gc_status in lines of at most $w at $px (MelKit::w): each of its lines wrapped after spaces
// only ("Real-Debrid" whole), no line ends with a comma. More than $max lines: the services after the first (the
// names of its second line, ", " apart) leave whole from the last, the one left last ends with "…" ("и TorBox…"; none
// left: the first, "TorBox…") - no name cut in its middle; the first service always there. A text of one part more
// than $max lines still: its last line ends with "…".
/**
 * @param string $s
 * @param int $px
 * @param int $w
 * @param int $max
 * @return list<string>
 */
function mel_gc_status_k($s, $px, $w, $max)
{
    $parts = array();
    foreach (explode("\n", $s) as $part)
        $parts[] = explode(', ', $part);
    $more = false;
    while (true)
    {
        $p = $parts;
        if ($more)
        {
            $k = count($p) - 1;
            $last = array_pop($p[$k]);
            $p[$k][] = $last . "\xE2\x80\xA6";
        }
        $lines = mel_gc_status_wrap($p, $px, $w);
        if (count($lines) <= $max || count($parts) === 1)
            break;
        $k = count($parts) - 1;
        array_pop($parts[$k]);
        if (!$parts[$k])
            array_pop($parts);
        $more = true;
    }
    $out = array();
    foreach (array_slice($lines, 0, $max) as $i => $l)
    {
        $l = rtrim($l, ' ,');
        $out[] = $i === $max - 1 && count($lines) > $max ? MelKit::ell($l, $px, '', $w) : MelKit::cut($l, $px, '', $w);
    }
    return $out;
}

// The lines of parts $parts of a status (mel_gc_status_k: its lines, each a list of items ", " apart), each part from a
// line of its own, wrapped after spaces only to $w at $px.
/**
 * @param list<list<string>> $parts
 * @param int $px
 * @param int $w
 * @return list<string>
 */
function mel_gc_status_wrap($parts, $px, $w)
{
    $lines = array();
    foreach ($parts as $part)
    {
        $cur = '';
        foreach (explode(' ', implode(', ', $part)) as $word)
        {
            if ($word === '')
                continue;
            if ($cur !== '' && MelKit::w("$cur $word", $px) > $w)
            {
                $lines[] = $cur;
                $cur = '';
            }
            $cur = $cur === '' ? $word : "$cur $word";
        }
        if ($cur !== '')
            $lines[] = $cur;
    }
    return $lines;
}

// --- Position.

/**
 * @param int $sel
 * @param int $top
 * @return string
 */
function mel_gc_state($sel, $top)
{
    return json_encode(array('sel' => $sel, 'top' => $top));
}

// sel_state -> array(sel, top), or null when it does not fit $n rows, $vis on the screen.
/**
 * @param mixed $s
 * @param int $n
 * @param int $vis
 * @return array{int, int}|null
 */
function mel_gc_parse($s, $n, $vis = MEL_GC_VIS)
{
    $j = is_string($s) && $s !== '' ? json_decode($s) : null;
    if (!is_object($j) || !isset($j->sel, $j->top) || !is_int($j->sel) || !is_int($j->top))
        return null;
    if ($j->sel < 0 || $j->sel >= $n || $j->top < 0 || $j->top > max(0, $n - $vis) ||
        $j->sel < $j->top || $j->sel >= $j->top + $vis)
        return null;
    return array($j->sel, $j->top);
}


// The cursor of a list of $n rows: of the shell's sel_state $raw, else its last one $gc (null
// none), else the first row (mel_gc_pos, mel_lpv_pos). -> array(sel, top).
/**
 * @param mixed $raw
 * @param int $n
 * @param array{int, int}|null $gc
 * @return array{int, int}
 */
function mel_gc_pos_in($raw, $n, $gc)
{
    $p = mel_gc_parse($raw, $n);
    if (!$p && $gc)
        $p = mel_gc_parse(mel_gc_state($gc[0], $gc[1]), $n);
    return $p ? $p : array(0, 0);
}

// The cursor of list $st, of its lines (mel_gc_lv): from the shell's sel_state $raw; else the last known position of
// this list; else the line a list opens on (mel_gc_first). -> array(sel, top).
/**
 * @param MelState $st
 * @param mixed $raw
 * @return array{int, int}
 */
function mel_gc_pos($st, $raw)
{
    $lv = mel_gc_lv($st);
    $p = mel_gc_parse($raw, $lv['l']);
    if (!$p && isset($st['gc']))
        $p = mel_gc_parse(mel_gc_state($st['gc'][0], $st['gc'][1]), $lv['l']);
    return $p ? $p : mel_gc_cursor(mel_gc_first($lv), $lv['l']);
}

// The row of $st['rows'] under the cursor of list $st (mel_gc_pos of sel_state $raw), -1 on the line of a group.
/**
 * @param MelState $st
 * @param mixed $raw
 * @return int
 */
function mel_gc_row_now($st, $raw)
{
    list($sel) = mel_gc_pos($st, $raw);
    return mel_gc_row_of(mel_gc_lv($st), $sel);
}

// --- The groups at the top of the list: the tier "Не подтверждены", then the rows not of the film; the lines of the
// screen over the rows.

// The lines of list $st: its rows of the groups come first, in their order (mel_rows_sort): those of the tier, then
// those not of the film ('nm', not of the tier); so their numbers are enough. A group with rows has a line of its own,
// its rows under it when it is unfolded; then the rows of the main list. Unfolded: 'tier_open' or 'nm_open' of the
// state (ENTER on the line of the group, mel_gc_put_cursor of a row of it); always the first group without a row of the
// main list (the tier, else the rows not of the film; mel_gc_fixed). -> array(g: the groups with rows, in order - k:
// 'tier' or 'nm', r: their first row, c: their rows, o: unfolded, h: the line of the group; m: the first row of the
// main list, n: rows, l: lines).
/**
 * @param MelState $st
 * @return MelGcLv
 */
function mel_gc_lv($st)
{
    $n = count($st['rows']);
    $t = 0;
    while ($t < $n && mel_row_part($st['rows'][$t]) === 0)
        $t++;
    $m = $t;
    while ($m < $n && mel_row_part($st['rows'][$m]) === 1)
        $m++;
    $g = array();
    $l = 0;
    foreach (array(array('tier', 0, $t, !empty($st['tier_open'])), array('nm', $t, $m - $t, !empty($st['nm_open']))) as $x)
    {
        if ($x[2] === 0)
            continue;
        $o = $x[3] || ($m === $n && !$g);
        $g[] = array('k' => $x[0], 'r' => $x[1], 'c' => $x[2], 'o' => $o, 'h' => $l);
        $l += 1 + ($o ? $x[2] : 0);
    }
    return array('g' => $g, 'm' => $m, 'n' => $n, 'l' => $l + $n - $m);
}

// Whether group $gi of lines $lv (mel_gc_lv) is unfolded always: the first one without a row of the main list.
/**
 * @param MelGcLv $lv
 * @param int $gi
 * @return bool
 */
function mel_gc_fixed($lv, $gi)
{
    return $gi === 0 && $lv['m'] === $lv['n'];
}

// The row of $st['rows'] of line $j of lines $lv (mel_gc_lv), -1 the line of a group or none.
/**
 * @param MelGcLv $lv
 * @param int $j
 * @return int
 */
function mel_gc_row_of($lv, $j)
{
    if ($j < 0 || $j >= $lv['l'])
        return -1;
    foreach ($lv['g'] as $g)
    {
        if ($j === $g['h'])
            return -1;
        if ($g['o'] && $j <= $g['h'] + $g['c'])
            return $g['r'] + $j - $g['h'] - 1;
    }
    return $j - $lv['l'] + $lv['n'];
}

// The line of row $i of lines $lv; a row of a group folded: the line of the group.
/**
 * @param MelGcLv $lv
 * @param int $i
 * @return int
 */
function mel_gc_line_of($lv, $i)
{
    foreach ($lv['g'] as $g)
    {
        if ($i >= $g['r'] && $i < $g['r'] + $g['c'])
            return $g['o'] ? $g['h'] + 1 + $i - $g['r'] : $g['h'];
    }
    return $i + $lv['l'] - $lv['n'];
}

// The group of lines $lv (mel_gc_lv) whose line line $j is: its index in $lv['g'], -1 none.
/**
 * @param MelGcLv $lv
 * @param int $j
 * @return int
 */
function mel_gc_group_of($lv, $j)
{
    foreach ($lv['g'] as $gi => $g)
    {
        if ($g['h'] === $j)
            return $gi;
    }
    return -1;
}

// The line a list of lines $lv opens on: the first row of the main list (the groups folded above it, or unfolded:
// after their rows); none: the first row of the first group (always unfolded, the line under it); no group: the first
// line.
/**
 * @param MelGcLv $lv
 * @return int
 */
function mel_gc_first($lv)
{
    return mel_gc_line_of($lv, $lv['m'] < $lv['n'] ? $lv['m'] : 0);
}

// List state $st with group $k ('tier', 'nm': a 'k' of mel_gc_lv) unfolded or not ($open).
/**
 * @param MelState $st
 * @param string $k
 * @param bool $open
 * @return MelState
 */
function mel_gc_open_set($st, $k, $open)
{
    if ($k === 'tier')
        $st['tier_open'] = $open;
    else
        $st['nm_open'] = $open;
    return $st;
}

// Position of a list put in with row $sel of $n selected: the row in the
// middle of the screen, as far as the list allows. -> array(sel, top).
/**
 * @param int $sel
 * @param int $n
 * @return array{int, int}
 */
function mel_gc_cursor($sel, $n)
{
    return array($sel, max(0, min($sel - intval(MEL_GC_VIS / 2), $n - MEL_GC_VIS)));
}

// List state $st put in with row $sel of $st['rows'] selected (mel_finish, mel_relist): a row of a folded group
// unfolds that group alone ('tier_open', 'nm_open'); -1 (or no such row): the line the list opens on (mel_gc_first).
// $was: the list it replaces (of the same title: another episode, the request anew, the sort), its groups folded or
// not taken over first, before the lines are counted; null: none (a list opened anew, its own flags). The cursor on
// its line as mel_gc_cursor, and its first view ignores the shell's sel_state.
/**
 * @param MelState $st
 * @param int $sel
 * @param MelState|null $was
 * @return MelState
 */
function mel_gc_put_cursor($st, $sel, $was)
{
    if ($was !== null)
    {
        $st['tier_open'] = !empty($was['tier_open']);
        $st['nm_open'] = !empty($was['nm_open']);
    }
    $lv = mel_gc_lv($st);
    foreach ($lv['g'] as $g)
    {
        if ($sel >= $g['r'] && $sel < $g['r'] + $g['c'] && !$g['o'])
        {
            $st = mel_gc_open_set($st, $g['k'], true);
            $lv = mel_gc_lv($st);
        }
    }
    $st['gc'] = mel_gc_cursor($sel >= 0 && $sel < $lv['n'] ? mel_gc_line_of($lv, $sel) : mel_gc_first($lv), $lv['l']);
    $st['gc_new'] = true;
    return $st;
}

// One key: up, down, pgup (P+), pgdn (P-), $vis rows on the screen. A page keeps the row on screen.
/**
 * @param int $sel
 * @param int $top
 * @param int $n
 * @param 'up'|'down'|'pgup'|'pgdn' $key
 * @param int $vis
 * @return array{int, int}
 */
function mel_gc_step($sel, $top, $n, $key, $vis = MEL_GC_VIS)
{
    $d = array('up' => -1, 'down' => 1, 'pgup' => -$vis, 'pgdn' => $vis);
    $max_top = max(0, $n - $vis);
    $nsel = max(0, min($n - 1, $sel + $d[$key]));
    $ntop = abs($d[$key]) > 1 ? max(0, min($max_top, $top + $d[$key])) : $top;
    if ($nsel < $ntop)
        $ntop = $nsel;
    else if ($nsel >= $ntop + $vis)
        $ntop = $nsel - $vis + 1;
    return array($nsel, $ntop);
}

// The rows of a list of $n rows on the screen with $top first visible, the span [first, past): array(first, past the
// last). A step costs the shell by all the components of the screen, so not all the rows: the visible ones and at
// least a page (MEL_GC_VIS)
// above and below them, so that the animated scroll of a page (P+, P-) or of a row never shows a row missing; the
// window moves by MEL_GC_WIN_STEP rows, 41 rows in all. Of the top only: a sel_state has always the same screen. $vis:
// the rows on the screen.
/**
 * @param int $top
 * @param int $n
 * @param int $vis
 * @return array{int, int}
 */
function mel_gc_rows_span($top, $n, $vis = MEL_GC_VIS)
{
    $b = $top - $top % MEL_GC_WIN_STEP;
    return array(max(0, $b - $vis), min($n, $b + MEL_GC_WIN_STEP - 1 + 2 * $vis));
}

// The lines that come into the window of lines (mel_gc_rows_span) of a list of $n lines, $vis on the screen, when its top goes
// from $top to $ntop: their j in order; the caller builds them for mel_gc_win_changes.
/**
 * @param int $top
 * @param int $ntop
 * @param int $n
 * @param int $vis
 * @return list<int>
 */
function mel_gc_win_new($top, $ntop, $n, $vis = MEL_GC_VIS)
{
    list($olo, $ohi) = mel_gc_rows_span($top, $n, $vis);
    list($lo, $hi) = mel_gc_rows_span($ntop, $n, $vis);
    $out = array();
    for ($j = $lo; $j < $hi; $j++)
    {
        if ($j < $olo || $j >= $ohi)
            $out[] = $j;
    }
    return $out;
}

// The changes of a list of $n lines ($vis on the screen: mel_gc_rows_geom) whose top went from $top to $ntop: the lines
// that leave the window (mel_gc_rows_span) removed, those that come in - $add, built of mel_gc_win_new - put in with the
// 'rows' change (after the line before them; above all, or a window apart from the old one - a jump of more than the
// window, none of its lines kept: after 'sel', over it), the thumb (mel_gc_thumb_geom). Both cursor lines stay in a
// step of a page at most: the window holds a page above and below the screen.
/**
 * @param int $top
 * @param int $ntop
 * @param int $n
 * @param list<MelGcComp> $add
 * @param int $vis
 * @return list<MelGcChange>
 */
function mel_gc_win_changes($top, $ntop, $n, $add, $vis = MEL_GC_VIS)
{
    list($olo, $ohi) = mel_gc_rows_span($top, $n, $vis);
    list($lo, $hi) = mel_gc_rows_span($ntop, $n, $vis);
    $ch = array();
    for ($j = $olo; $j < $ohi; $j++)
    {
        if ($j < $lo || $j >= $hi)
        {
            $x = mel_gc_change(mel_gc_line_id($j), null, GCOMP_TRANSITION_NONE);
            $x[ChangeGCompDef::remove] = true;
            $ch[] = $x;
        }
    }
    $x = mel_gc_change('rows', mel_gc_rows_geom($ntop, $n), GCOMP_TRANSITION_DEFAULT, $add ? $add : null);
    if ($add)
    {
        $x[ChangeGCompDef::children_merge_mode] = true;
        $x[ChangeGCompDef::children_insert_after_id] = $lo < $olo || $lo >= $ohi ? 'sel' : mel_gc_line_id($ohi - 1);
    }
    $ch[] = $x;
    $ch[] = mel_gc_change('thumb', mel_gc_thumb_geom($ntop, $n, $vis), GCOMP_TRANSITION_DEFAULT);
    return $ch;
}

// The key of a move of input $in (its 'd' of mel_gc_act: up, down, pgup, pgdn), null another.
/**
 * @param stdClass $in
 * @return 'up'|'down'|'pgup'|'pgdn'|null
 */
function mel_gc_key($in)
{
    $key = isset($in->d) && is_string($in->d) ? $in->d : '';
    return in_array($key, array('up', 'down', 'pgup', 'pgdn'), true) ? $key : null;
}

// Changes of a list of $n lines ($vis on the screen: mel_gc_row_geom) whose cursor went from line $sel to line $nsel,
// the first line on screen from $top to $ntop: the highlight; when the page moved - the panel 'rows' and the scroll
// thumb (mel_gc_thumb_geom), and the window of lines the list holds (mel_gc_rows_span) follows the top
// (mel_gc_win_changes), as the episodes of the own card (view_card_series.php); then the focus brightness moves with
// the line - line $sel out of focus (when still in the window), line $nsel in focus (mel_gc_line_change; a line that
// comes into the window is built so). $mk, the builder of a line of mel_gc_list_box: j, on -> the children of line j.
// The place of the list is that of the dense page (mel_gc_places, mel_gc_row_w): the caller gives none.
/**
 * @param int $sel
 * @param int $top
 * @param int $nsel
 * @param int $ntop
 * @param int $n
 * @param callable(int, bool): list<MelGcComp> $mk
 * @param int $vis
 * @return list<MelGcChange>
 */
function mel_gc_cursor_changes($sel, $top, $nsel, $ntop, $n, $mk, $vis = MEL_GC_VIS)
{
    $ch = array(mel_gc_change('sel', mel_gc_row_geom($nsel), GCOMP_TRANSITION_DEFAULT));
    $new = array();
    if ($ntop !== $top)
    {
        $add = array();
        foreach (mel_gc_win_new($top, $ntop, $n, $vis) as $j)
        {
            $add[] = mel_gc_line($j, call_user_func($mk, $j, $j === $nsel));
            $new[$j] = true;
        }
        $ch = array_merge($ch, mel_gc_win_changes($top, $ntop, $n, $add, $vis));
    }
    list($lo, $hi) = mel_gc_rows_span($ntop, $n, $vis);
    if ($sel !== $nsel && $sel >= $lo && $sel < $hi)
        $ch[] = mel_gc_line_change($sel, call_user_func($mk, $sel, false));
    if (!isset($new[$nsel]))
        $ch[] = mel_gc_line_change($nsel, call_user_func($mk, $nsel, true));
    return $ch;
}

// --- Row data.

// Language code of mel_lang_code -> flag of the base skin (gui_skin://flags/XX.png,
// checked against the r24 skin). Languages of several countries take the main
// one; codes without a flag (MULTI, LAT, Indian languages but Hindi) stay text.
/**
 * @return array<string, string>
 */
function mel_gc_flags()
{
    return array('RU' => 'RU', 'EN' => 'GB', 'UA' => 'UA', 'JA' => 'JP', 'ZH' => 'CN',
        'AR' => 'SA', 'PT' => 'PT', 'PT-BR' => 'BR', 'ES' => 'ES', 'FR' => 'FR', 'DE' => 'DE',
        'IT' => 'IT', 'KO' => 'KR', 'HI' => 'IN', 'BN' => 'BD', 'TH' => 'TH', 'VI' => 'VN',
        'ID' => 'ID', 'TR' => 'TR', 'HE' => 'IL', 'FA' => 'IR', 'EL' => 'GR', 'LT' => 'LT',
        'LV' => 'LV', 'ET' => 'EE', 'PL' => 'PL', 'CS' => 'CZ', 'SK' => 'SK', 'HU' => 'HU',
        'RO' => 'RO', 'BG' => 'BG', 'SR' => 'RS', 'HR' => 'HR', 'SL' => 'SI', 'NL' => 'NL',
        'DA' => 'DK', 'FI' => 'FI', 'SV' => 'SE', 'NO' => 'NO', 'MS' => 'MY');
}

// The icon of the cache status of row $r (Lucide, k_icon_*) and its colour: in the cache a lightning (zap) in
// green, to download an arrow (arrow-down-to-line) in grey, else (P2P too) a question mark (circle-help), dim, as
// the icons of the list before the kit. -> array(name, colour).
/**
 * @param MelRow $r
 * @return array{string, string}
 */
function mel_gc_status_icon($r)
{
    if ($r['cached'] === true)
        return array('k_icon_zap', MEL_K_C_OK);
    if ($r['cached'] === false)
        return array('k_icon_arrow-down-to-line', MEL_K_C_UNCACHED);
    return array('k_icon_circle-help', MEL_K_C_TEXT3);
}

// Seeders the list shows in place of the icon: those of a P2P row (no URL;
// its cache status means nothing), else null.
/**
 * @param MelRow $r
 * @return int|null
 */
function mel_gc_seeds($r)
{
    return mel_is_p2p($r) ? $r['seeders'] : null;
}

/**
 * @param int $n
 * @return string
 */
function mel_gc_seeds_str($n)
{
    return $n > MEL_GC_SEED_MAX ? MEL_GC_SEED_MAX . '+' : strval($n);
}

// Colour of the seeders by bins; the row in focus brighter, as its texts.
/**
 * @param int $n
 * @param bool $on
 * @return string
 */
function mel_gc_seed_color($n, $on)
{
    if ($n < MEL_GC_SEED_LOW)
        return $on ? MEL_K_C_TEXT2 : MEL_K_C_TEXT3;
    if ($n < MEL_GC_SEED_MID)
        return $on ? MEL_K_C_TEXT1 : MEL_K_C_TEXT2;
    return $n < MEL_GC_SEED_HIGH ? MEL_K_C_TEXT1 : MEL_K_C_OK;
}

// Languages of a row (confirmed ones of mel_row_langs, no service codes):
// those with a flag first, then the rest.
/**
 * @param list<string> $langs
 * @return list<string>
 */
function mel_gc_tail_langs($langs)
{
    $flags = mel_gc_flags();
    $out = array('flag' => array(), 'text' => array());
    foreach ($langs as $c)
        $out[isset($flags[$c]) ? 'flag' : 'text'][] = $c;
    return array_merge($out['flag'], $out['text']);
}

// The senior service code of $langs (MULTI > DUAL > DUB > ORIG), '' none: the one word of the language column.
/**
 * @param list<string> $langs
 * @return string
 */
function mel_gc_service_word($langs)
{
    foreach (array('MULTI', 'DUAL', 'DUB', 'ORIG') as $c)
    {
        if (in_array($c, $langs, true))
            return $c;
    }
    return '';
}

/**
 * @param MelState $st
 * @return 'ru'|'en'
 */
function mel_gc_lang($st)
{
    return $st['lang'] === 'ru' ? 'ru' : 'en';
}

// array(title with year, "S5 E3" of an episode (mel_ep_code), else ''). The number of
// releases is in the counter under the list.
/**
 * @param MelState $st
 * @return array{string, string}
 */
function mel_gc_title($st)
{
    $mv = $st['movie'];
    $title = $mv['title'] . (preg_match('/^[0-9]{4}$/', $mv['year']) ? " ({$mv['year']})" : '');
    return array($title, $st['e'] > 0 ? mel_ep_code($mv, $st['s'], $st['e']) : '');
}

// The row of the title of a screen of the dense page (a list: mel_gc_title; the files of a pack), MEL_GC_LW wide from
// its left: title $title (MEL_K_PX_PAGE_TITLE) at its left, whole when it fits; $ep, "S5 E3" of an episode
// (MEL_K_PX_STATUS_TITLE, text 2; '' none) at its right end; line $note in amber ('' none: mel_lpv_note) -l- before
// it, in the room the title leaves, 300 px at least (the title cut then); -l- at least between them. One row with a
// spring: the smaller texts on the baseline of the title. No coordinate: the root of the page sets it (mel_gc_places).
/**
 * @param string $title
 * @param string $ep
 * @param string $note
 * @return MelKitItem
 */
function mel_gc_head_row($title, $ep, $note)
{
    $w = MEL_GC_LW;
    $right = array();
    // Where the note ends: before "S5 E3".
    $nr = $w;
    if ($ep !== '')
    {
        $right[] = MelKit::text($ep, MEL_K_PX_STATUS_TITLE, MEL_K_C_TEXT2);
        $nr -= MelKit::w($ep, MEL_K_PX_STATUS_TITLE) + MEL_K_GAP_L;
    }
    $nw = 0;
    if ($note !== '')
    {
        $room = max(300, $nr - MelKit::w($title, MEL_K_PX_PAGE_TITLE) - MEL_K_GAP_L);
        $nt = MelKit::cut($note, MEL_K_PX_SECONDARY, '', $room);
        $nw = MelKit::w($nt, MEL_K_PX_SECONDARY);
        array_unshift($right, MelKit::text($nt, MEL_K_PX_SECONDARY, MEL_K_C_WARN));
    }
    $t = MelKit::text($title, MEL_K_PX_PAGE_TITLE, MEL_K_C_TEXT1, array('w' => $nr - ($nw > 0 ? $nw + MEL_K_GAP_L : 0)));
    return MelKit::row(array_merge(array($t, MelKit::spring()), $right), 'l', 'title', array('w' => $w));
}

// The word <$key>_one/_few/_many for $n: English 1 / else, Russian by the
// last digit (1, 2-4, else; 11-14 as 5).
/**
 * @param string $lang
 * @param int $n
 * @param string $key
 * @return string
 */
function mel_gc_plural($lang, $n, $key)
{
    if ($lang === 'en')
        $form = $n === 1 ? 'one' : 'many';
    else
    {
        $m = $n % 100 >= 11 && $n % 100 <= 14 ? 5 : $n % 10;
        $form = $m === 1 ? 'one' : ($m >= 2 && $m <= 4 ? 'few' : 'many');
    }
    return mel_tr($lang, "{$key}_$form");
}

// Languages of row $r (variant B, 19.11.2026): its confirmed ones (mel_row_voice_langs 'ok') as up to
// MEL_GC_LANGS_MAX flags of the skin, a code without a flag as text (MEL_K_PX_CAPTION), the rest as "+N"; one "?"
// (k_lang_q, in the slot of a flag) for all the guessed ones ('q'); the plate of the subtitles mark
// (mel_row_subs_mark, k_badge_subs-*) MEL_GC_SUBS_GAP after them, none when the language of the mark is among the
// confirmed ones (subtitles matter without the voice; the card and INFO keep them, mel_row_subs); after the plate "+N"
// of the other languages of the subtitles as the "+N" of the flags (the owner 06.12.2026). Without a language
// confirmed or guessed the senior service code of 'langs' (mel_gc_service_word) as a small plate in place of "?"
// (k_lang_multi, ...; the owner 20.11.2026, variant B). With a "+N" (more than MEL_GC_LANGS_MAX, or folded by $width) no "?" (the owner
// 20.11.2026; the card keeps "RU?"). What does not fit $width: the flags go into the "+N" first, the plate stays.
// -> array(flag|text|q|subs, value (flag, text, picture, badge id), width).
// A field of the row read here goes into mel_gc_cols_key too (mel_gc_cols counts the column of the languages by it).
/**
 * @param MelRow $r
 * @param int $width
 * @return list<array{'flag'|'text'|'q'|'subs', string, int}>
 */
function mel_gc_lang_items($r, $width)
{
    $flags = mel_gc_flags();
    $vl = mel_row_voice_langs($r);
    $tail = mel_gc_tail_langs($vl['ok']);
    $q = $vl['q'] ? 'q' : ($vl['ok'] ? '' : strtolower(mel_gc_service_word($r['langs'])));
    // $end after the languages without a "+N", $plus_end after a "+N" (no "?").
    $end = $plus_end = array();
    if ($q !== '')
    {
        $name = 'k_lang_' . $q;
        $p = MelKit::pic($name);
        $end[] = array('q', $name, $p['w']);
    }
    $m = mel_row_subs_mark($r);
    // No mark beside the confirmed voice of its language (the owner 27.11.2026); a guessed one ("?") keeps it.
    $m = in_array($m, $vl['ok'], true) ? '' : strtolower($m);
    // A plate b2 (k_badge_subs-*); a mark of no picture: none.
    $w = $m !== '' ? MelKit::badges_w(array("subs-$m")) : 0;
    if ($w > 0)
    {
        $end[] = $plus_end[] = array('subs', "subs-$m", $w);
        $more = count(mel_row_subs($r)) - 1;
        if ($more > 0)
            $end[] = $plus_end[] = array('text', "+$more", MelKit::w("+$more", MEL_K_PX_CAPTION));
    }
    $items = array();
    foreach (array_slice($tail, 0, MEL_GC_LANGS_MAX) as $i => $c)
    {
        $it = isset($flags[$c]) ? array('flag', $flags[$c], MEL_GC_FLAG) :
            array('text', $c, MelKit::w($c, MEL_K_PX_CAPTION));
        $rest = count($tail) - $i - 1;
        $try = array_merge($items, array($it), $rest > 0 ?
            array_merge(array(array('text', "+$rest", MelKit::w("+$rest", MEL_K_PX_CAPTION))), $plus_end) : $end);
        if (mel_gc_items_w($try) > $width)
            break;
        $items[] = $it;
    }
    $rest = count($tail) - count($items);
    if ($rest <= 0)
        return array_merge($items, $end);
    $items[] = array('text', "+$rest", MelKit::w("+$rest", MEL_K_PX_CAPTION));
    return array_merge($items, $plus_end);
}

// The gap before language item $it of a row (mel_gc_lang_items): MEL_GC_SUBS_GAP before the plate of the
// subtitles, else MEL_GC_FLAG_GAP.
/**
 * @param array{'flag'|'text'|'q'|'subs', string, int} $it
 * @return int
 */
function mel_gc_item_gap($it)
{
    return $it[0] === 'subs' ? MEL_GC_SUBS_GAP : MEL_GC_FLAG_GAP;
}

/**
 * @param list<array{'flag'|'text'|'q'|'subs', string, int}> $items
 * @return int
 */
function mel_gc_items_w($items)
{
    $w = 0;
    foreach ($items as $i => $it)
        $w += ($i ? mel_gc_item_gap($it) : 0) + $it[2];
    return $w;
}

// "rutracker, bitru +2" if that fits $width at MEL_K_PX_SECONDARY, else
// "rutracker +3" with the name cut; the "+N" stays.
/**
 * @param MelRow $r
 * @param int $width
 * @return string
 */
function mel_gc_tracker($r, $width)
{
    $n = count($r['trackers']);
    if (!$n)
        return '';
    $px = MEL_K_PX_SECONDARY;
    if ($n > 1)
    {
        $two = mel_clean($r['trackers'][0]) . ', ' . mel_clean($r['trackers'][1]) . ($n > 2 ? ' +' . ($n - 2) : '');
        if (MelKit::w($two, $px) <= $width)
            return $two;
    }
    $more = $n > 1 ? ' +' . ($n - 1) : '';
    return MelKit::cut(mel_clean($r['trackers'][0]), $px, '', $width - MelKit::w($more, $px)) . $more;
}

// Badges of a row by column (b2, the owner 18.11.2026): resolution, source, picture, sound, one each (mel_badges),
// its senior part (mel_badge_senior: «Vision» without HDR10, «Atmos», else the codec) with a glyph k_glyph_*
// (mel_k_pic(); no other: ''). AI, IMAX and the editions only in the card (the field "Видео").
/**
 * @param MelBadges $b
 * @return array{res: string, src: string, vis: string, audio: string}
 */
function mel_gc_row_badges($b)
{
    $pics = mel_k_pic();
    $cols = array('res' => $b['res'], 'src' => $b['src'], 'vis' => $b['vis'],
        'audio' => $b['audio'] ? $b['audio'][0] : '');
    foreach ($cols as $k => $id)
    {
        $id = mel_badge_senior($id);
        $cols[$k] = $id !== '' && isset($pics["k_glyph_$id"]) ? $id : '';
    }
    return $cols;
}

// The facts of row $i of list $st in one line, for a window about it (the wait of a start through TorrServer, the
// owner 27.11.2026): the title with the year (mel_gc_title), the words of the plates of the row (mel_gc_row_badges,
// mel_badge_word: resolution, source, picture, sound), its size - «Джентльмены (2019) · 4K · Remux · Dolby Vision ·
// Atmos · 24.2 ГБ»; of an episode the title with no year, then its number, and of a season pack (the row: pack) the
// size of the whole release last - «Во все тяжкие · S2 E3 · 4K · WebRip · 3.4 ГБ · пак 55.2 ГБ» (the owner
// 27.11.2026, (28)); a series with no number of an episode: as an episode, without the number; what the row does not
// have is left out. Not cut here: the window does.
/**
 * @param MelState $st
 * @param int $i
 * @return string
 */
function mel_gc_facts($st, $i)
{
    $r = $st['rows'][$i];
    $lang = mel_gc_lang($st);
    list($title, $ep) = mel_gc_title($st);
    $series = $ep !== '' || $st['movie']['series'];
    $parts = $series ? array($st['movie']['title'], $ep) : array($title);
    foreach (mel_gc_row_badges($r['badges']) as $id)
        $parts[] = mel_badge_word($id);
    $parts[] = $r['size'] > 0 ? mel_size_str($r['size'], $lang) : '';
    $parts[] = $series && $r['pack'] > 0 ? mel_tr($lang, 'gc_pack') . ' ' . mel_size_str($r['pack'], $lang) : '';
    return implode(" \xC2\xB7 ", array_values(array_filter($parts, 'strlen')));
}

// Column x and width for this list, each by its widest value: the width of the cell of each line in it (MelKit::cell,
// mel_gc_row_items), the x where the line sets it - MEL_GC_LINE_PAD from the left of the line, -s- between the cells,
// what the trackers have left of the line (MEL_GC_PAD before its right end); empty columns take no room; the icon
// column as wide as the plate of the cache, wider only for wider seeders. A column of the badges for each part (the plate of every
// row as wide as the column, the glyph in its middle: the owner 20.11.2026,
// variant C), the size keep their width; the languages
// get what is left but MEL_GC_TRACKER_MIN of the trackers (or the expression
// name, or the add-on): their flags fold into "+N" first, the plate of the
// subtitles stays (the owner 19.11.2026; with a "+N" no "?": mel_gc_lang_items);
// the trackers get the rest if it is at least MEL_GC_TRACKER_MIN. $mark (a row of the list marked watched,
// mel_gc_marked): the column of the history icon MEL_K_ICON_LIST_HISTORY at the right end, -s- before it (variant C of
// the owner 04.12.2026), the rest end there.
// A field of a row read here goes into mel_gc_cols_key too: the columns kept by it (mel_gc_cols_full) stay right.
/**
 * @param list<MelRow> $rows
 * @param MelGcText $tt
 * @param bool $mark
 * @return MelGcCols
 */
function mel_gc_cols($rows, $tt, $mark = false)
{
    $max = array('res' => 0, 'src' => 0, 'vis' => 0, 'audio' => 0, 'size' => 0);
    $langs = 0;
    // The narrowest the languages go: all flags in "+N" (mel_gc_lang_items at no width).
    $lmin = 0;
    $any_tracker = false;
    $p = MelKit::pic('k_icon_cached');
    $icon = $p['w'];
    foreach ($rows as $r)
    {
        $n = mel_gc_seeds($r);
        if (!is_null($n))
            $icon = max($icon, MelKit::w(mel_gc_seeds_str($n), MEL_K_PX_SECONDARY));
        foreach (mel_gc_row_badges($r['badges']) as $k => $id)
            $max[$k] = max($max[$k], $id !== '' ? MelKit::b2_w($id) : 0);
        $max['size'] = max($max['size'], $r['size'] > 0 ?
            min(180, MelKit::w(mel_size_str($r['size'], $tt['lang']), MEL_K_PX_ROW)) : 0);
        $langs = max($langs, min(260, mel_gc_items_w(mel_gc_lang_items($r, PHP_INT_MAX))));
        $lmin = max($lmin, min(260, mel_gc_items_w(mel_gc_lang_items($r, 0))));
        $any_tracker = $any_tracker || $r['expr'] !== '' || $r['trackers'] || $r['addon'] !== '';
    }
    $cols = array('icon' => array(MEL_GC_LINE_PAD, $icon));
    $x = MEL_GC_LINE_PAD + $icon + MEL_K_GAP_S;
    foreach ($max as $k => $w)
    {
        if ($w > 0)
        {
            $cols[$k] = array($x, $w);
            $x += $w + MEL_K_GAP_S;
        }
    }
    $end = mel_gc_row_w() - MEL_GC_PAD;
    if ($mark)
    {
        $end -= MEL_K_ICON_LIST_HISTORY;
        $cols['mark'] = array($end, MEL_K_ICON_LIST_HISTORY);
        $end -= MEL_K_GAP_S;
    }
    // One flag at least, else no languages.
    if ($langs > 0 && $end - $x >= MEL_GC_FLAG)
    {
        $room = $end - $x - ($any_tracker ? MEL_K_GAP_S + MEL_GC_TRACKER_MIN : 0);
        $cols['langs'] = array($x, min($langs, $end - $x, max($room, $lmin, MEL_GC_FLAG)));
        $x += $cols['langs'][1] + MEL_K_GAP_S;
    }
    if ($any_tracker && $end - $x >= MEL_GC_TRACKER_MIN)
        $cols['tracker'] = array($x, $end - $x);
    return $cols;
}

// The columns of list $st: those of its last full view (gc_cols, mel_gc_folder_view), else those of a full view
// (mel_gc_cols_full) - they go over all the rows, the most of a step of the cursor before.
/**
 * @param MelState $st
 * @return MelGcCols
 */
function mel_gc_cols_st($st)
{
    return isset($st['gc_cols']) ? $st['gc_cols'] :
        mel_gc_cols_full($st, mel_gc_marked($st, isset($st['gc_prog']) ? $st['gc_prog'] : array()));
}

// The key of what mel_gc_cols counts the columns of list $st with mark $mark of: its language, the mark and, of every
// row, the fields it reads - mel_gc_seeds, the badges of mel_gc_row_badges (the ids it takes them of: by it the key
// costs 3 times as much), the size, those of mel_gc_lang_items (the voices, the languages, the subtitles and their
// mark), whether it has a tracker, an expression or an add-on. In no order: a sort keeps it. Another copy or release
// on top (the main Debrid, mel_row_seeded), the tracks of JacRed: another key. A field mel_gc_cols reads anew goes
// here too.
/**
 * @param MelState $st
 * @param bool $mark
 * @return string
 */
function mel_gc_cols_key($st, $mark)
{
    $k = array();
    foreach ($st['rows'] as $r)
    {
        $b = $r['badges'];
        $k[] = serialize(array(mel_gc_seeds($r), $b['res'], $b['src'], $b['vis'], $b['audio'] ? $b['audio'][0] : '',
            $r['size'], mel_row_voice_langs($r), $r['langs'], $r['subs'], !empty($r['voices']['ru_subs']),
            $r['expr'] !== '' || $r['trackers'] || $r['addon'] !== ''));
    }
    sort($k, SORT_STRING);
    return md5(mel_gc_lang($st) . ($mark ? '1' : '0') . "\n" . implode("\n", $k));
}

// The columns of a full view of list $st with mark $mark: mel_gc_cols once a list - kept with their key
// (Mel::$gc_cols_memo, mel_gc_cols_key; a list in place of another of the same key takes them - a sort), counted again
// when the key is another. They go over all the rows (about 0.1 ms a row in docker), the key over their fields only.
/**
 * @param MelState $st
 * @param bool $mark
 * @return MelGcCols
 */
function mel_gc_cols_full($st, $mark)
{
    $key = mel_gc_cols_key($st, $mark);
    if (Mel::$gc_cols_memo !== null && Mel::$gc_cols_memo[0] === $key)
        return Mel::$gc_cols_memo[1];
    $cols = mel_gc_cols($st['rows'], mel_gc_text(mel_gc_lang($st)), $mark);
    Mel::$gc_cols_memo = array($key, $cols);
    return $cols;
}

// --- Screen parts.

// A list of the dense page as MelKit::list_* take it, the one place of its numbers: lines MEL_GC_ROW_H high (step),
// mel_gc_row_w wide - the window, the panels of its lines and of their rows, the plate of the focus and what is in a
// line; the bar and the rules MEL_GC_PAD from both ends of a line (inset).
/**
 * @return MelKitList
 */
function mel_gc_list()
{
    return array('w' => mel_gc_row_w(), 'step' => MEL_GC_ROW_H, 'inset' => MEL_GC_PAD);
}

// The geometry of line $i of a list among its lines (MelKit::list_line_place of mel_gc_list).
/**
 * @param int $i
 * @return MelGcGeom
 */
function mel_gc_row_geom($i)
{
    return MelKit::list_line_place(mel_gc_list(), $i);
}

// The geometry of the panel of the $n lines of a list from line $top up (MelKit::list_place of mel_gc_list).
/**
 * @param int $top
 * @param int $n
 * @return MelGcGeom
 */
function mel_gc_rows_geom($top, $n)
{
    return MelKit::list_place(mel_gc_list(), $n, $top);
}

// The id of the panel of line $j of a list in panel 'rows' - the one place of it: the window (mel_gc_line), its moves
// (mel_gc_win_changes) and the lines redrawn (mel_gc_line_change).
/**
 * @param int $j
 * @return string
 */
function mel_gc_line_id($j)
{
    return "r$j";
}

// The panel of line $j of a list (mel_gc_line_id, mel_gc_row_geom), children $kids: what mel_gc_list_box and
// mel_gc_cursor_changes put in panel 'rows' of what a builder of a line gives.
/**
 * @param int $j
 * @param list<MelGcComp> $kids
 * @return MelGcComp
 */
function mel_gc_line($j, $kids)
{
    return mel_gc_panel(mel_gc_line_id($j), mel_gc_row_geom($j), $kids);
}

// The change of line $j of a list that puts children $kids in it (its place kept): a line redrawn - the focus, the
// bar of the share back from the player.
/**
 * @param int $j
 * @param list<MelGcComp> $kids
 * @return MelGcChange
 */
function mel_gc_line_change($j, $kids)
{
    return mel_gc_change(mel_gc_line_id($j), null, GCOMP_TRANSITION_NONE, $kids);
}

// Scrollbar thumb of a list of the dense page, $vis rows on the screen from row $top of $n (more than $vis): its
// geometry where a full view sets it - the thumb of its bar (mel_gc_bar) in the place of the bar of the page
// (mel_gc_places), built once (MelKit::page_thumb); a step moves it there. No such place: null, the thumb not moved
// (the kit logs it).
/**
 * @param int $top
 * @param int $n
 * @param int $vis
 * @return MelGcGeom|null
 */
function mel_gc_thumb_geom($top, $n, $vis = MEL_GC_VIS)
{
    static $page = array();
    if (!isset($page[$vis]))
        $page[$vis] = mel_gc_places(array(MEL_GC_BAR => mel_gc_bar(0, $vis + 1, $vis)));
    return MelKit::page_thumb($page[$vis], MelKit::place_id(MEL_GC_PAGE, MEL_GC_BAR), mel_gc_bar($top, $n, $vis));
}

// The scroll of a list of $n lines (more than $vis), $vis of them on the screen from line $top: array(share, part) of
// its bar (MelKit::bar scroll; MelKit::thumb) - the top of the last screen 1, the thumb as high as the share of the
// lines on the screen (whole px down; the least height of a thumb is that of the kit, MelKit::thumb). The bar
// (mel_gc_bar) takes both from here, of a full view and of a step (mel_gc_thumb_geom) alike.
/**
 * @param int $top
 * @param int $n
 * @param int $vis
 * @return array{float, float}
 */
function mel_gc_scroll($top, $n, $vis)
{
    $h = $vis * MEL_GC_ROW_H;
    return array($top / ($n - $vis), intval($h * $vis / $n) / $h);
}

// The width of a line of the list of releases - of its window, of the panels of its lines and of their rows, of its
// plate of the focus and of what is in it: its column (MEL_GC_LW, the place list of the page: mel_gc_places) less the
// scroll bar and MEL_K_GAP_XS before it.
/**
 * @return int
 */
function mel_gc_row_w()
{
    return MEL_GC_LW - MEL_GC_SCROLL_W - MEL_K_GAP_XS;
}

// The colour of status $cached (of mel_gc_status): green in the cache, grey to download, dim unknown.
/**
 * @param bool|null $cached
 * @return string
 */
function mel_gc_status_color($cached)
{
    return is_null($cached) ? MEL_K_C_TEXT3 : ($cached ? MEL_K_C_OK : MEL_K_C_UNCACHED);
}

// The status of the card: that of mel_gc_status; a P2P row with seeders adds
// them ("P2P · 79 сидов") in the colour of the number in the list row in focus.
// -> array(text, colour).
/**
 * @param MelRow $r
 * @param MelGcText $tt
 * @return array{string, string}
 */
function mel_gc_card_status($r, $tt)
{
    $status = mel_gc_status($r, $tt);
    $n = is_null($r['cached']) ? mel_gc_seeds($r) : null;
    if (is_null($n))
        return array($status, mel_gc_status_color($r['cached']));
    return array("$status · $n " . mel_gc_plural($tt['lang'], $n, 'gc_seeds'), mel_gc_seed_color($n, true));
}

// Children of the line of a row (mel_gc_line), one line of cells (MelKit::list_line, MEL_GC_LINE_PAD from its left,
// -s- apart, a cell of its column of mel_gc_cols each: MelKit::cell; a line with no value in a column: its cell empty) on the
// line of the row, the texts on one baseline: the cache status (a lightning on a green disc, the arrow, "?"; the
// seeders of a P2P row) in the middle of the icon column, the plates b2 as wide as their columns, the size at the
// right of its column, the flags (mel_gc_langs), the trackers (or the expression name; no trackers: the add-on
// dimmed). The row in focus on the blue plate (sel): its texts white (the seeders too: the colours of their bins only
// out of focus), the dim ones light; the disc of the lightning lighter. A release watched before ($share > 0): a bar
// at the bottom of the plate of the focus (MelKit::list_bar; none at 0). A row marked watched ($seen, mel_gc_seen):
// the history icon in the middle of its column (mel_gc_cols 'mark'), in text 2.
/**
 * @param MelRow $r
 * @param MelGcText $tt
 * @param MelGcCols $c
 * @param bool $on
 * @param float|int $share
 * @param bool $seen
 * @return list<MelGcComp>
 */
function mel_gc_row_items($r, $tt, $c, $on, $share = 0, $seen = false)
{
    $fg = $on ? MEL_K_C_ON_ACCENT : MEL_K_C_TEXT1;
    $fg2 = $on ? MEL_K_C_ON_ACCENT2 : MEL_K_C_TEXT2;
    $fg3 = $on ? MEL_K_C_ON_ACCENT2 : MEL_K_C_TEXT3;
    // The status (or the seeders).
    $n = mel_gc_seeds($r);
    if (!is_null($n))
        $i = MelKit::text(mel_gc_seeds_str($n), MEL_K_PX_SECONDARY, $on ? MEL_K_C_ON_ACCENT : mel_gc_seed_color($n, false));
    elseif ($r['cached'] === true)
    {
        // The lightning on its disc, one picture (k_icon_cached, -on in focus), as it is: no mix_color.
        $p = MelKit::pic($on ? 'k_icon_cached-on' : 'k_icon_cached');
        $i = MelKit::image($p['url'], $p['w'], $p['h']);
    }
    else
    {
        list($icon) = mel_gc_status_icon($r);
        $i = MelKit::icon($icon, MEL_K_ICON_LIST_DOWNLOAD, $fg3);
    }
    $it = array(MelKit::cell($i, $c['icon'][1], 'center'));
    $b = mel_gc_row_badges($r['badges']);
    foreach (array('res', 'src', 'vis', 'audio') as $k)
    {
        if (isset($c[$k]))
            $it[] = $b[$k] !== '' ? MelKit::b2($b[$k], $c[$k][1]) : MelKit::cell(null, $c[$k][1]);
    }
    if (isset($c['size']))
        $it[] = MelKit::cell($r['size'] > 0 ? MelKit::text(MelKit::cut(mel_size_str($r['size'], $tt['lang']), MEL_K_PX_ROW, '',
            $c['size'][1]), MEL_K_PX_ROW, $fg) : null, $c['size'][1], 'right');
    $gaps = array_fill(0, count($it), 's');
    if (isset($c['langs']))
    {
        list($li, $lg) = mel_gc_langs($r, $c['langs'][1], $fg2);
        $it = array_merge($it, $li);
        $gaps = array_merge($gaps, $lg, array('s'));
    }
    // The name of the AIOStreams expression in place of the trackers (the
    // card keeps them); no trackers (DMM Cast, some StremThru Torz): the
    // add-on, dimmed.
    if (($r['expr'] !== '' || $r['trackers'] || $r['addon'] !== '') && isset($c['tracker']))
    {
        $cw = $c['tracker'][1];
        $px = MEL_K_PX_SECONDARY;
        if ($r['expr'] !== '')
            $txt = MelKit::cut(mel_clean($r['expr']), $px, '', $cw);
        else if ($r['trackers'])
            $txt = mel_gc_tracker($r, $cw);
        else
            $txt = MelKit::cut(mel_clean($r['addon']), $px, '', $cw);
        $tr = MelKit::text($txt, $px, $r['expr'] !== '' || $r['trackers'] ? $fg2 : $fg3);
        $it[] = $seen && isset($c['mark']) ? MelKit::cell($tr, $cw) : $tr;
    }
    else
        $tr = null;
    if ($seen && isset($c['mark']))
        $it = mel_gc_mark_items($it, $gaps, $c, $c['mark'], $tr !== null, $fg2);
    // One line and one baseline for every row, whatever its first text (the seeders, the size).
    $line = MelKit::list_line($it, $gaps, 'row', array('step' => MEL_GC_ROW_H, 'pad' => MEL_GC_LINE_PAD,
        'px' => MEL_K_PX_ROW));
    if ($share <= 0)
        return $line['defs'];
    $bar = MelKit::list_bar(mel_gc_list(), MEL_K_LIST_BAR_H, $share);
    return array_merge($line['defs'], $bar['defs']);
}

// Items $it of the line of a row (mel_gc_row_items; the trackers in a cell of their column if $tracker) with the history
// icon in the middle of the column of the mark $mark of columns $c (mel_gc_cols), in $fg2, -s- after the column of the
// trackers - an empty cell of it when the row has none, with no such column an empty cell to the mark: the line a run of
// cells, no spring. $gaps (as of mel_gc_row_items, maybe one after the last item) between the items then.
/**
 * @param list<MelKitItem> $it
 * @param list<int|string> $gaps
 * @param MelGcCols $c
 * @param array{int, int} $mark
 * @param bool $tracker
 * @param string $fg2
 * @return list<MelKitItem>
 */
function mel_gc_mark_items($it, &$gaps, $c, $mark, $tracker, $fg2)
{
    $gaps = array_slice($gaps, 0, count($it) - 1);
    if (isset($c['tracker']) && !$tracker)
    {
        $it[] = MelKit::cell(null, $c['tracker'][1]);
        $gaps[] = 's';
    }
    elseif (!isset($c['tracker']))
    {
        // The end of the last column of the line, -s- to the empty cell, -s- after it.
        $e = 0;
        foreach ($c as $k => $col)
            $e = $k !== 'mark' ? max($e, $col[0] + $col[1]) : $e;
        $w = $mark[0] - $e - 2 * MEL_K_GAP_S;
        if ($w >= 0)
        {
            $it[] = MelKit::cell(null, $w);
            $gaps[] = 's';
        }
    }
    $it[] = MelKit::cell(MelKit::icon('k_icon_history', MEL_K_ICON_LIST_HISTORY, $fg2), $mark[1], 'center');
    $gaps[] = 's';
    return $it;
}

// The languages of row $r in its column $width wide (mel_gc_lang_items) as items of its line (mel_gc_row_items),
// MEL_GC_FLAG_GAP apart (MEL_GC_SUBS_GAP before the plate: mel_gc_item_gap) - the gaps of a flag inside the column;
// the flags and "?" (a picture as wide as it, MEL_GC_FLAG high), the plate of the subtitles (MelKit::badges), a code
// with no flag and "+N" (MEL_K_PX_CAPTION, in $fg2); what they leave of the column after them, an empty cell (the
// column of the next at one x in every line). -> array(items, the gaps between them).
/**
 * @param MelRow $r
 * @param int $width
 * @param string $fg2
 * @return array{list<MelKitItem>, list<int>}
 */
function mel_gc_langs($r, $width, $fg2)
{
    $items = array();
    $gaps = array();
    $l_items = mel_gc_lang_items($r, $width);
    foreach ($l_items as $i => $l)
    {
        if ($i)
            $gaps[] = mel_gc_item_gap($l);
        if ($l[0] === 'flag' || $l[0] === 'q')
        {
            // "?" (or the service word) in the slot of a flag, as a flag: its picture as wide as it is.
            $p = $l[0] === 'q' ? MelKit::pic($l[1]) : array('url' => "gui_skin://flags/{$l[1]}.png", 'w' => MEL_GC_FLAG);
            $items[] = MelKit::image($p['url'], $p['w'], MEL_GC_FLAG);
        }
        elseif ($l[0] === 'subs')
            $items[] = MelKit::badges(array($l[1]), 'badges subs');
        else
            $items[] = MelKit::text($l[1], MEL_K_PX_CAPTION, $fg2);
    }
    $rest = $width - mel_gc_items_w($l_items);
    if ($rest > 0 || !$items)
    {
        if ($items)
            $gaps[] = 0;
        $items[] = MelKit::cell(null, max(0, $rest));
    }
    return array($items, $gaps);
}

/**
 * @param int $i
 * @param MelRow $r
 * @param MelGcText $tt
 * @param MelGcCols $c
 * @param bool $on
 * @param float|int $share
 * @return MelGcComp
 */
function mel_gc_row($i, $r, $tt, $c, $on = false, $share = 0)
{
    return mel_gc_line($i, mel_gc_row_items($r, $tt, $c, $on, $share));
}

// The words of a group of kind $k (a 'k' of mel_gc_lv) by words $tt -> array(the label of its line, the word of its
// card, the key of the plural of its count for mel_gc_plural, the prefix of its log): of the tier "Не подтверждены",
// "не подтверждены", releases, "tier: "; of the rows not of the film "Трейлеры и доп. материалы", "не фильм", videos
// (files, often of a release of the film: not releases), "not film: ".
/**
 * @param string $k
 * @param MelGcText $tt
 * @return array{string, string, string, string}
 */
function mel_gc_group_words($k, $tt)
{
    return $k === 'tier' ? array($tt['tier'], $tt['tier_card'], 'gc_rel', 'tier: ') :
        array($tt['nm'], $tt['nm_card'], 'gc_vid', 'not film: ');
}

// Children of the line of group $gi of lines $lv: MelKit::group_line from the left of the first column of the plates
// (an empty cell of the icon column first, as in a row: mel_gc_row_items), its label (mel_gc_group_words) and count
// (mel_gc_group_count: "4 раздачи", "3 видео"), on the line of the row.
/**
 * @param MelGcLv $lv
 * @param int $gi
 * @param MelGcText $tt
 * @param MelGcCols $c
 * @param bool $on
 * @return list<MelGcComp>
 */
function mel_gc_group_items($lv, $gi, $tt, $c, $on)
{
    $gr = $lv['g'][$gi];
    list($label) = mel_gc_group_words($gr['k'], $tt);
    $g = MelKit::list_line(array(MelKit::cell(null, $c['icon'][1]), MelKit::group_line($label,
        mel_gc_group_count($tt, $gr['k'], $gr['c']), $gr['o'], $on)), 's', 'group line', array('step' => MEL_GC_ROW_H,
        'pad' => MEL_GC_LINE_PAD, 'px' => MEL_K_PX_ROW));
    return $g['defs'];
}

// Children of the panel of line $j (mel_gc_line) of lines $lv of list $st: a group (mel_gc_group_items) or its row
// (mel_gc_row_items, the share of mel_gc_share and the mark of mel_gc_seen of progress $prog).
/**
 * @param MelState $st
 * @param MelGcLv $lv
 * @param int $j
 * @param MelGcText $tt
 * @param MelGcCols $c
 * @param bool $on
 * @param MelProgress $prog
 * @return list<MelGcComp>
 */
function mel_gc_line_items($st, $lv, $j, $tt, $c, $on, $prog)
{
    $gi = mel_gc_group_of($lv, $j);
    if ($gi >= 0)
        return mel_gc_group_items($lv, $gi, $tt, $c, $on);
    $i = mel_gc_row_of($lv, $j);
    $r = $st['rows'][$i];
    return mel_gc_row_items($r, $tt, $c, $on, mel_gc_share($prog, $r, $st), mel_gc_seen($prog, $r, $st));
}

// The builder of a line of list $st (mel_gc_list_box, mel_gc_cursor_changes): j, on -> its children
// (mel_gc_line_items; $lv, $tt, $c, $prog as there).
/**
 * @param MelState $st
 * @param MelGcLv $lv
 * @param MelGcText $tt
 * @param MelGcCols $c
 * @param MelProgress $prog
 * @return callable(int, bool): list<MelGcComp>
 */
function mel_gc_line_mk($st, $lv, $tt, $c, $prog)
{
    return function ($j, $on) use ($st, $lv, $tt, $c, $prog)
    {
        return mel_gc_line_items($st, $lv, $j, $tt, $c, $on, $prog);
    };
}

// The rules of the groups of lines $lv in panel 'rows' (MelKit::list_rule: MEL_GC_PAD from the ends of a line), one
// after each group ('rule0', 'rule1'): folded, under the line of the group; unfolded, none under it, after its last
// row; none when no line follows (the frames D1, E1a, C1, E2a of the owner; top_1_open of not-movie-group: two folded,
// two rules). On the top edge of the line under it, above the plate of the focus of that line.
/**
 * @param MelGcLv $lv
 * @return list<MelGcComp>
 */
function mel_gc_rules($lv)
{
    $out = array();
    foreach ($lv['g'] as $gi => $g)
    {
        $j = $g['h'] + 1 + ($g['o'] ? $g['c'] : 0);
        if ($j >= $lv['l'])
            continue;
        $r = MelKit::list_rule(mel_gc_list(), "rule$gi", $j);
        $out = array_merge($out, $r['defs']);
    }
    return $out;
}

// Share of the release of row $r (mel_row_rel) of list $st watched before (mel_wh_progress) - of a row of several
// releases of its file the biggest of theirs (mel_row_rels) -, or 0 - of a row that does not take the bar of its
// release too (mel_row_takes_bar).
/**
 * @param MelProgress $prog
 * @param MelRow $r
 * @param MelState $st
 * @return float|int
 */
function mel_gc_share($prog, $r, $st)
{
    if (!mel_gc_seen($prog, $r, $st))
        return 0;
    $share = 0;
    foreach (mel_row_rels($r) as $k)
        $share = isset($prog[$k]) ? max($share, $prog[$k]) : $share;
    return $share;
}

// Row $r of list $st is marked watched (the history icon, the owner 04.12.2026): its release (mel_row_rel; of a row of
// several releases of its file any of them, mel_row_rels) is of progress $prog (mel_wh_seen: a share of this movie or
// episode, or the release of the latest record of the card) and the row takes the bar of it (mel_row_takes_bar) - the
// same rows as the bar and the cursor.
/**
 * @param MelProgress $prog
 * @param MelRow $r
 * @param MelState $st
 * @return bool
 */
function mel_gc_seen($prog, $r, $st)
{
    foreach (mel_row_rels($r) as $k)
    {
        if (isset($prog[$k]))
            return mel_row_takes_bar($st, $r);
    }
    return false;
}

// A row of list $st is marked watched by progress $prog (mel_gc_seen): its columns have the one of the icon (mel_gc_cols).
/**
 * @param MelState $st
 * @param MelProgress $prog
 * @return bool
 */
function mel_gc_marked($st, $prog)
{
    foreach ($prog ? $st['rows'] : array() as $r)
    {
        if (mel_gc_seen($prog, $r, $st))
            return true;
    }
    return false;
}

// The plate of the focus of the list (panel 'sel', moved by mel_gc_cursor_changes): row_on, MEL_K_ROW_ON_H high in
// the middle of row $sel (MelKit::list_line), as wide as a line (mel_gc_row_w).
/**
 * @param int $sel
 * @return MelGcComp
 */
function mel_gc_sel($sel)
{
    $p = MelKit::list_line(array(MelKit::plate('row_on', mel_gc_row_w(), MEL_K_ROW_ON_H)), 0, 'sel',
        array('step' => MEL_GC_ROW_H));
    return mel_gc_panel('sel', mel_gc_row_geom($sel), $p['defs']);
}

// A field of the card: label $label (MEL_K_PX_CAPTION, text 3) in a cell MEL_GC_VX - MEL_K_GAP_XS wide and -xs- its
// value $v (MEL_K_PX_SECONDARY, in $color, step $lh) from MEL_GC_VX, the first line on the baseline of the label: its
// lines as they are (mel_gc_field_lines), or a text wrapped by words to $n lines at most in the width of a value
// (mel_gc_value_w).
/**
 * @param string $label
 * @param string|list<string> $v
 * @param int $lh
 * @param string $color
 * @param int $n
 * @return MelKitItem
 */
function mel_gc_field($label, $v, $lh, $color = MEL_K_C_TEXT1, $n = 2)
{
    $l = MelKit::text($label, MEL_K_PX_CAPTION, MEL_K_C_TEXT3, array('w' => MEL_GC_VX - MEL_K_GAP_XS));
    $v = MelKit::text(is_array($v) ? $v : mel_gc_field_lines('', $v, $n, false), MEL_K_PX_SECONDARY, $color,
        array('w' => mel_gc_value_w(), 'ls' => $lh - MEL_K_PX_SECONDARY));
    // The rhythm of the card by the text of the row: the top of the capitals of its first (the label), the bottom
    // of its last.
    return MelKit::row(array(MelKit::cell($l, MEL_GC_VX - MEL_K_GAP_XS), $v), 'xs', 'field', array('by_text' => true));
}

// The width of the value of a field of the card (mel_gc_field): from MEL_GC_VX to the right of the card.
/**
 * @return int
 */
function mel_gc_value_w()
{
    return mel_gc_cw() - MEL_GC_VX;
}

// The lines of field $k of the card with value $v, $n at most, in the width of a value (mel_gc_value_w): video and
// audio by items of " · ", the voices by groups ($alone: "Дубляж: …" on lines of its own), the rest by words.
/**
 * @param string $k
 * @param string $v
 * @param int $n
 * @param bool $alone
 * @return list<string>
 */
function mel_gc_field_lines($k, $v, $n, $alone)
{
    $px = MEL_K_PX_SECONDARY;
    $w = mel_gc_value_w();
    if ($k === 'voices')
        return MelKit::wrap_groups($v, $px, '', $w, $n, $alone);
    if ($k === 'video' || $k === 'audio')
        return MelKit::wrap_items($v, $px, '', $w, $n);
    return MelKit::wrap($v, $px, '', $w, $n);
}

// The field "Языки" of the card of row $r (variant B): the confirmed languages (mel_row_voice_langs), then each
// guessed one with "?" ("JA, RU?"), no service code beside them; without a language the senior service code of
// 'langs' (mel_gc_service_word), as the language column of the row (the owner 11.12.2026).
/**
 * @param MelRow $r
 * @return string
 */
function mel_gc_langs_text($r)
{
    $vl = mel_row_voice_langs($r);
    $out = $vl['ok'];
    foreach ($vl['q'] as $c)
        $out[] = "$c?";
    return $out ? implode(', ', $out) : mel_gc_service_word($r['langs']);
}

// The visible bottom of blocks $blocks (texts) stacked from $top MEL_K_GAP_S apart.
/**
 * @param int $top
 * @param list<MelKitItem> $blocks
 * @return int
 */
function mel_gc_stack_end($top, $blocks)
{
    $end = $top - MEL_K_GAP_S;
    foreach ($blocks as $b)
        $end += MEL_K_GAP_S + $b['bottom'] - $b['top'];
    return $end;
}

// The fields of the card under the name, from $top (the top of their capitals), in the order of priority: "Сверка"
// of a row of the tier or not of the film ($check, mel_tier_text or gc_nm_why, in amber; '' none), video, audio, voices
// (of the audio tracks and the name), subtitles, languages, trackers (without them the add-on, unless $addon_side:
// beside the poster), each up to 2 lines (the voices MEL_GC_VOICES_LINES, "Сверка" MEL_GC_CHECK_LINES), MEL_K_GAP_S apart; the bottom of the last at
// $bottom at most. Video and audio are always there (a dash), the others only with data. What does not fit: the last field by priority goes whole
// (trackers or add-on, then languages), then the subtitles lose lines; "Сверка", video, audio and voices are never
// left out so (their lines only on a card that could not hold them at all). -> list of the blocks, not yet stacked.
/**
 * @param MelRow $r
 * @param MelGcText $tt
 * @param bool $addon_side
 * @param int $top
 * @param int $bottom
 * @param string $check
 * @return list<MelKitItem>
 */
function mel_gc_fields($r, $tt, $addon_side, $top, $bottom, $check = '')
{
    $vs = mel_row_voices_struct($r);
    $alone = mel_voices_dub_first($vs);
    $b = $r['badges'];
    $video = array($r['resolution'], mel_badge_text($b['vis']), $b['ai'] ? 'AI' : '', mel_row_quality_text($r),
        implode(' ', $b['tags']));
    $fields = array(
        array('check', $check),
        array('video', implode(' · ', array_filter($video, 'strlen'))),
        array('audio', $r['audio_full']),
        // Subtitles have a field of their own.
        array('voices', mel_voices_struct_text($vs, $tt['lang'], false)),
        array('subs', mel_cut(implode(', ', mel_row_subs($r)), MEL_TEXT_MAX)),
        array('langs', mel_cut(mel_gc_langs_text($r), MEL_TEXT_MAX)),
        $r['trackers'] ? array('trackers', mel_cut(implode(', ', $r['trackers']), MEL_TEXT_MAX)) :
            array('addon', $addon_side ? '' : $r['addon']));
    $out = array();
    $opt = array();
    $at = $top;
    foreach ($fields as $f)
    {
        $v = mel_clean($f[1]);
        $ess = in_array($f[0], array('check', 'video', 'audio', 'voices'), true);
        // Video and audio are always there (a dash); the others only with data.
        if ($v === '' && $f[0] !== 'video' && $f[0] !== 'audio')
            continue;
        $v = $v !== '' ? $v : "\xE2\x80\x94";
        $lh = $f[0] === 'voices' ? MEL_GC_VOICES_LH : MEL_GC_LH;
        $max = $f[0] === 'voices' ? MEL_GC_VOICES_LINES : ($f[0] === 'check' ? MEL_GC_CHECK_LINES : 2);
        if ($ess)
        {
            // As many lines as fit, by the height of the field itself (no estimate of it here).
            for ($it = null; $max >= 1; $max--)
            {
                $it = mel_gc_field($tt[$f[0]], mel_gc_field_lines($f[0], $v, $max, $alone), $lh,
                    $f[0] === 'check' ? MEL_K_C_WARN : MEL_K_C_TEXT1);
                if ($at + $it['bottom'] - $it['top'] <= $bottom)
                    break;
                $it = null;
            }
            if ($it === null)
                continue;
            $out[] = $it;
            $at += $it['bottom'] - $it['top'] + MEL_K_GAP_S;
            continue;
        }
        $opt[] = array($f[0], $v, $lh, $max);
    }
    // The optional fields while they fit: from the end, a field whole; the subtitles line by line. Each block built
    // once (by field and lines), not again on every try.
    $built = array();
    while ($opt)
    {
        $its = array();
        foreach ($opt as $o)
        {
            $key = "{$o[0]}:{$o[3]}";
            if (!isset($built[$key]))
                $built[$key] = mel_gc_field($tt[$o[0]], mel_gc_field_lines($o[0], $o[1], $o[3], $alone), $o[2]);
            $its[] = $built[$key];
        }
        if (mel_gc_stack_end($at, $its) <= $bottom)
            return array_merge($out, $its);
        $o = array_pop($opt);
        if ($o[0] === 'subs' && $o[3] > 1)
            $opt[] = array($o[0], $o[1], $o[2], $o[3] - 1);
    }
    return $out;
}

// The card of row $sel of list $st (the left column, its top left that of the poster: mel_gc_places), stacks of the
// kit; null: an empty list (mel_gc_src), no card. Beside the poster (-m- after it, mel_gc_card_top; without a poster
// from the left edge), the column of the facts, from the top of the poster: the size (MEL_K_PX_LIST_LEAD), the bit
// rate and the size of a season pack (MEL_K_PX_SECONDARY, text 2), the cache status with its icon (MEL_K_PX_ROW, in
// the colour of the status), the release group and the source (platform of a WEB-DL, WEBRip or WEB-DLRip), labels
// MEL_K_PX_CAPTION in text 3; at the poster's bottom the add-on when it fits (a spring of the column, MEL_GC_PH high).
// Without a poster the column is as high as its facts, the add-on -s- under them (mel_gc_side_h). Under the column
// (-m-): the name (up to MEL_GC_NAME_LINES lines by fact, step MEL_GC_NAME_LH), then the fields (mel_gc_fields) -s-
// apart, above the bottom of the card (MEL_GC_CARD_H).
/**
 * @param MelState $st
 * @param int $sel
 * @return MelKitItem|null
 */
function mel_gc_card_box($st, $sel)
{
    // An empty list (mel_gc_src): no card.
    if (!isset($st['rows'][$sel]))
        return null;
    $r = $st['rows'][$sel];
    $tt = mel_gc_text(mel_gc_lang($st));
    $w = mel_gc_cw();
    $vls = MEL_GC_LH - MEL_K_PX_ROW;
    $poster = mel_img($st['movie']['poster']) !== '';
    $sw = mel_gc_side_w($poster);
    $side = array();
    $gaps = array();
    if ($r['size'] > 0)
        $side[] = MelKit::text(mel_size_str($r['size'], $tt['lang']), MEL_K_PX_LIST_LEAD, MEL_K_C_TEXT1,
            array('w' => $sw));
    foreach (array($r['rate'] > 0 ? mel_gc_rate($r['rate'], $r['rate_approx'], $tt['lang']) : '',
        $r['pack'] > 0 ? $tt['pack'] . ' ' . mel_size_str($r['pack'], $tt['lang']) : '') as $s)
    {
        if ($s === '')
            continue;
        if ($side)
            $gaps[] = 'xs';
        $side[] = MelKit::text($s, MEL_K_PX_SECONDARY, MEL_K_C_TEXT2, array('w' => $sw));
    }
    // The status (and the release group) in 4 lines together, so that the worst case holds beside the poster: a
    // file cached on several takes up to 3 ("В кэше" / "Real-Debrid" / "и TorBox"), then the release 1; else 2 each.
    // The icon (r5: the lightning) only of a known status, in the cache or to download; P2P and unknown none, as
    // before the kit. In a cell from the left of the column by its strokes, as every icon (owner 30.11.2026).
    list($status, $color) = mel_gc_card_status($r, $tt);
    list($icon, $icolor) = mel_gc_status_icon($r);
    $i = is_null($r['cached']) ? null : MelKit::icon($icon, MEL_K_ICON_CACHED, $icolor);
    $tw = $sw - ($i ? $i['x1'] - $i['x0'] + MEL_K_GAP_XS : 0);
    $sl = mel_gc_status_k($status, MEL_K_PX_ROW, $tw, 3);
    if ($side)
        $gaps[] = 's';
    $t = MelKit::text($sl, MEL_K_PX_ROW, $color, array('ls' => $vls));
    // The rhythm by the text, the icon on its line.
    $side[] = $i ? MelKit::row(array(MelKit::cell($i, $i['x1'] - $i['x0']), $t), 'xs', 'status', array('by_text' => true))
        : $t;
    if ($r['group'] !== '')
    {
        $side[] = MelKit::text($tt['group'], MEL_K_PX_CAPTION, MEL_K_C_TEXT3);
        $side[] = MelKit::text(mel_clean($r['group']), MEL_K_PX_ROW, MEL_K_C_TEXT2,
            array('w' => $sw, 'lines' => min(2, 4 - count($sl)), 'ls' => $vls));
        array_push($gaps, 's', 'xs');
    }
    // The platform of a WEB-DL, WEBRip or WEB-DLRip: one line, so that it fits beside the poster in the worst case.
    if ($r['network'] !== '')
    {
        $side[] = MelKit::text($tt['source'], MEL_K_PX_CAPTION, MEL_K_C_TEXT3);
        $side[] = MelKit::text(mel_clean($r['network']), MEL_K_PX_ROW, MEL_K_C_TEXT2, array('w' => $sw));
        array_push($gaps, 's', 'xs');
    }
    // The add-on at the poster's bottom (its baseline on it), when it fits -s- under the facts above; else under the
    // poster without trackers.
    $addon = mel_clean($r['addon']);
    $addon_side = false;
    if ($addon !== '')
    {
        $a = MelKit::stack(array(MelKit::text($tt['addon'], MEL_K_PX_CAPTION, MEL_K_C_TEXT3),
            MelKit::text($addon, MEL_K_PX_ROW, MEL_K_C_TEXT2, array('w' => $sw))), 'xs', 'addon');
        $addon_side = !$poster || MelKit::height(array_merge($side, array($a)), array_merge($gaps, array('s'))) <= MEL_GC_PH;
        if ($addon_side)
        {
            array_push($side, MelKit::spring(), $a);
            $gaps[] = 's';
        }
    }
    $top = mel_gc_card_top($poster, MelKit::stack($side, $gaps, 'side', array('h' => mel_gc_side_h($poster))));

    // Under the top (the poster, else the column): the name and the fields below it.
    $name = mel_clean($r['label']);
    if (mb_strlen($name, 'UTF-8') > MEL_GC_NAME_MAX)
        $name = rtrim(mb_substr($name, 0, MEL_GC_NAME_MAX, 'UTF-8')) . "\xE2\x80\xA6";
    $blocks = array($top, MelKit::text($name, MEL_K_PX_SECONDARY, MEL_K_C_TEXT1,
        array('w' => $w, 'lines' => MEL_GC_NAME_LINES, 'ls' => MEL_GC_NAME_LH - MEL_K_PX_SECONDARY)));
    // "Сверка": of a row of the tier its reason; of one not of the film (its group) the word of its file name.
    $check = !empty($r['tier']) && is_array($r['tier_why']) ?
        mel_tier_text($r['tier_why'], (bool) $st['movie']['series'], $tt['lang']) :
        ($r['nm'] !== '' ? str_replace('{w}', $r['nm'], $tt['nm_why']) : '');
    $blocks = array_merge($blocks, mel_gc_fields($r, $tt, $addon_side, $top['bottom'] - $top['top'] + MEL_K_GAP_M +
        $blocks[1]['bottom'] - $blocks[1]['top'] + MEL_K_GAP_S, MEL_GC_CARD_H - MEL_K_GAP_XS, $check));
    $gaps = array('m');
    for ($k = 2; $k < count($blocks); $k++)
        $gaps[] = 's';
    return MelKit::stack($blocks, $gaps, 'card');
}

// The top of a card of the left column: with a poster ($has_poster) the place of the poster (its picture is of the
// page: mel_gc_places, not of the card a step replaces) and -m- the column $col beside it, both from its top
// (MelKit::hang); without one the column alone, at the left edge. $col as wide as mel_gc_side_w at most.
/**
 * @param bool $has_poster
 * @param MelKitItem $col
 * @return MelKitItem
 */
function mel_gc_card_top($has_poster, $col)
{
    if (!$has_poster)
        return $col;
    return MelKit::row(array(MelKit::hang(MelKit::image('', MEL_GC_PW, MEL_GC_PH)), MelKit::hang($col)), 'm', 'card top');
}

// The width of the left column of the list, of the poster and the card (mel_gc_places): MelKit::till of it.
/**
 * @return int
 */
function mel_gc_cw()
{
    static $w = null;
    if ($w === null)
        list(, $w) = MelKit::till('dense', MEL_GC_LIST_COL, MEL_GC_COL_GAP);
    return $w;
}

// The width of the column beside the poster in a card of the left column (mel_gc_card_top): the card (mel_gc_cw) less
// the poster and the -m- after it; without a poster ($has_poster false) the whole card.
/**
 * @param bool $has_poster
 * @return int
 */
function mel_gc_side_w($has_poster)
{
    return mel_gc_cw() - ($has_poster ? MEL_GC_PW + MEL_K_GAP_M : 0);
}

// The height of that column (MelKit::stack $o['h']): as the poster beside it; without one ($has_poster false) 0, as
// high as what is in it - one stack from the top, no hole in the place of the poster (owner 11.12.2026).
/**
 * @param bool $has_poster
 * @return int
 */
function mel_gc_side_h($has_poster)
{
    return $has_poster ? MEL_GC_PH : 0;
}

// The group 'card' of card $it (mel_gc_card_box, mel_gc_group_box; null: none, the group empty): mel_gc_cw() x
// MEL_GC_CARD_H whatever is in it - a step of the cursor replaces its children alone (mel_gc_kids_change).
/**
 * @param MelKitItem|null $it
 * @return MelKitItem
 */
function mel_gc_card_group($it)
{
    return MelKit::group('card', $it !== null ? $it : MelKit::image('', 0, 0),
        array('w' => mel_gc_cw(), 'h' => MEL_GC_CARD_H));
}

// The count of $n rows of a group of kind $k (a 'k' of mel_gc_lv; mel_gc_group_words): of the tier "4 раздачи",
// "13 releases"; of the rows not of the film "3 видео", "3 videos".
/**
 * @param MelGcText $tt
 * @param string $k
 * @param int $n
 * @return string
 */
function mel_gc_group_count($tt, $k, $n)
{
    list(, , $pk) = mel_gc_group_words($k, $tt);
    return "$n " . mel_gc_plural($tt['lang'], $n, $pk);
}

// The card on the line of group $gi of lines $lv (mel_gc_lv) of list $st, beside the poster as the card of a
// release (mel_gc_card_top; MEL_K_GAP_S apart): "4 раздачи" ("3 видео", mel_gc_group_count) in the place of the size
// (MEL_K_PX_LIST_LEAD, text 1), "не подтверждены" ("не фильм") in that of the status (MEL_K_PX_ROW, text 2),
// "ENTER — показать" (unfolded: "ENTER — свернуть"; MEL_K_PX_SECONDARY, text 2) - none when ENTER does nothing there
// (the group always unfolded, mel_gc_fixed). Nothing under the poster.
/**
 * @param MelState $st
 * @param MelGcLv $lv
 * @param int $gi
 * @return MelKitItem
 */
function mel_gc_group_box($st, $lv, $gi)
{
    $tt = mel_gc_text(mel_gc_lang($st));
    $g = $lv['g'][$gi];
    $poster = mel_img($st['movie']['poster']) !== '';
    $o = array('w' => mel_gc_side_w($poster));
    list(, $card) = mel_gc_group_words($g['k'], $tt);
    $b = array(MelKit::text(mel_gc_group_count($tt, $g['k'], $g['c']), MEL_K_PX_LIST_LEAD, MEL_K_C_TEXT1, $o),
        MelKit::text($card, MEL_K_PX_ROW, MEL_K_C_TEXT2, $o));
    if (!mel_gc_fixed($lv, $gi))
        $b[] = MelKit::text($g['o'] ? $tt['tier_hide'] : $tt['tier_show'], MEL_K_PX_SECONDARY, MEL_K_C_TEXT2, $o);
    return mel_gc_card_top($poster, MelKit::stack($b, 's', 'side'));
}

// The card of line $j of lines $lv of list $st: of a group mel_gc_group_box, of a row mel_gc_card_box.
/**
 * @param MelState $st
 * @param MelGcLv $lv
 * @param int $j
 * @return MelKitItem|null
 */
function mel_gc_line_box($st, $lv, $j)
{
    $gi = mel_gc_group_of($lv, $j);
    return $gi >= 0 ? mel_gc_group_box($st, $lv, $gi) : mel_gc_card_box($st, mel_gc_row_of($lv, $j));
}

// Bit rate: "59 Мбит/с", "≈ 7.4 Mbps" (one decimal under 10).
/**
 * @param float $bps
 * @param bool $approx
 * @param string $lang
 * @return string
 */
function mel_gc_rate($bps, $approx, $lang)
{
    // By the rounded value: 9.96 -> "10", not "10.0".
    $m = $bps / 1e6;
    return ($approx ? "\xE2\x89\x88 " : '') . number_format($m, round($m, 1) < 10 ? 1 : 0, '.', '') . ' ' .
        mel_tr($lang, 'rate_mbps');
}

// Line $j of lines $lv -> array(its place from 1 among the releases on the screen, their number): the lines but those
// of the groups (a group folded: none of its rows). The counter (mel_gc_counter) and the caption of INFO
// (mel_info_open).
/**
 * @param MelGcLv $lv
 * @param int $j
 * @return array{0: int, 1: int}
 */
function mel_gc_place($lv, $j)
{
    // The lines of the groups up to $j.
    $k = 0;
    foreach ($lv['g'] as $g)
        $k += $g['h'] <= $j ? 1 : 0;
    return array($j - $k + 1, $lv['l'] - count($lv['g']));
}

// The counter (mel_gc_counter) on line $j of lines $lv: its place among the releases (mel_gc_place); on the line of
// the group none.
/**
 * @param MelGcLv $lv
 * @param int $j
 * @return MelKitItem
 */
function mel_gc_line_counter($lv, $j)
{
    list($p, $n) = mel_gc_place($lv, $j);
    return mel_gc_counter(mel_gc_group_of($lv, $j) >= 0 ? 0 : $p, $n);
}

// The width of the counter of a list of $n lines (mel_gc_counter): that of its widest counter ("88 / 60": its digits
// of any figure), whatever the line. Measured once for each $n while the process lives (php_server, as Mel::$state):
// a step of the cursor measures no text for it.
/**
 * @param int $n
 * @return int
 */
function mel_gc_count_w($n)
{
    static $memo = array();
    if (!isset($memo[$n]))
    {
        $w = 0;
        foreach (range(0, 9) as $d)
            $w = max($w, MelKit::w(str_repeat((string) $d, strlen((string) $n)) . " / $n", MEL_K_PX_HINT));
        $memo[$n] = $w;
    }
    return $memo[$n];
}

// The group 'counter' at the right of the hint line (mel_gc_foot): "$p / $n" (MEL_K_PX_HINT, text 2; $p past $n: $n,
// no line "0 / 0"), $p 0 - none (the line of a group), at the right of the width of the counters of $n
// (mel_gc_count_w). One width whatever the line: its geometry is of no focus, a step of the cursor replaces its
// children alone (mel_gc_kids); a group of that width (its edges its place in the trace, not the ink of the line).
/**
 * @param int $p
 * @param int $n
 * @return MelKitItem
 */
function mel_gc_counter($p, $n)
{
    $s = $p > 0 ? min($p, $n) . " / $n" : '';
    $w = mel_gc_count_w($n);
    return MelKit::group('counter', MelKit::row(array(MelKit::spring(), MelKit::text($s, MEL_K_PX_HINT, MEL_K_C_TEXT2)),
        0, 'counter', array('w' => $w)), array('w' => $w));
}

// The children of the panel of id $id among the components of item $it (a group: MelKit::group; a page: its places,
// MelKit::place_id): what a change of it puts in that panel. No such panel: none.
/**
 * @param MelKitItem $it
 * @param string $id
 * @return list<MelGcComp>
 */
function mel_gc_kids($it, $id)
{
    foreach ($it['defs'] as $c)
    {
        if (isset($c[GComponentDef::id]) && $c[GComponentDef::id] === $id)
            return $c[GComponentDef::specific_def][GCompPanelDef::children];
    }
    return array();
}

// The change of the panel of id $id among the components of item $it that puts its children there (mel_gc_kids), its
// place kept: what a step of the cursor does to the card, the counter, a place of the page.
/**
 * @param MelKitItem $it
 * @param string $id
 * @return MelGcChange
 */
function mel_gc_kids_change($it, $id)
{
    return mel_gc_change($id, null, GCOMP_TRANSITION_NONE, mel_gc_kids($it, $id));
}

// The keys of the screen of the list of rid $rid: the cursor, ENTER, INFO, MENU "Действия" (mel_gc_menu, built for the
// row under the cursor), the colour keys of the sort (mel_gc_sort_act); $flip, an episode: left and right flip the episodes
// (mel_flip). By the rid only: the screen of a list gone has them too (mel_gc_menu).
/**
 * @param string $rid
 * @param bool $flip
 * @return array<string, MelAction>
 */
function mel_gc_keys($rid, $flip)
{
    $acts = array(
        GUI_EVENT_KEY_UP => mel_gc_act('gc_move', $rid, array('d' => 'up')),
        GUI_EVENT_KEY_DOWN => mel_gc_act('gc_move', $rid, array('d' => 'down')),
        GUI_EVENT_KEY_P_PLUS => mel_gc_act('gc_move', $rid, array('d' => 'pgup')),
        GUI_EVENT_KEY_P_MINUS => mel_gc_act('gc_move', $rid, array('d' => 'pgdn')),
        GUI_EVENT_KEY_ENTER => mel_gc_act('gc_pick', $rid),
        GUI_EVENT_KEY_INFO => mel_gc_act('gc_info', $rid),
        GUI_EVENT_MENU_PLAYBACK_FINISH => mel_finish_act($rid),
        GUI_EVENT_KEY_POPUP_MENU => mel_gc_act('gc_menu', $rid));
    if ($flip)
    {
        $acts[GUI_EVENT_KEY_LEFT] = mel_gc_act('gc_flip', $rid, array('d' => 'prev'));
        $acts[GUI_EVENT_KEY_RIGHT] = mel_gc_act('gc_flip', $rid, array('d' => 'next'));
    }
    foreach (mel_gc_sort_keys() as $k => $key)
        $acts[$key[0]] = mel_gc_sort_act($rid, $k);
    return $acts;
}

// The keys of list $st (mel_gc_keys) and the items of its hint line (MelKit::hint) with the cursor on line $sel of its
// lines (mel_gc_lv), one for both: «P+ P−» "Прокрутка" with more lines than the screen; an episode: left and right,
// "Серии"; MENU "Действия"; INFO "Сведения" not on the line of a group, where it does nothing.
// -> array(actions, hint items).
/**
 * @param MelState $st
 * @param int $sel
 * @return array{array<string, MelAction>, list<array{string, string}>}
 */
function mel_gc_screen($st, $sel)
{
    return array(mel_gc_keys($st['rid'], $st['e'] > 0),
        mel_gc_hints($st, mel_gc_lv($st), mel_gc_text(mel_gc_lang($st)), $sel));
}

// The hint items of mel_gc_screen with the cursor on line $sel of lines $lv of list $st, $tt its words: what the hint
// line (mel_gc_foot) shows and what a step of the cursor (mel_gc_input) builds it anew by.
/**
 * @param MelState $st
 * @param MelGcLv $lv
 * @param MelGcText $tt
 * @param int $sel
 * @return list<array{string, string}>
 */
function mel_gc_hints($st, $lv, $tt, $sel)
{
    $hint = $lv['l'] > MEL_GC_VIS ? array(array('pp', $tt['page'])) : array();
    if ($st['e'] > 0)
        $hint[] = array('lr', $tt['flip']);
    $hint[] = array('k_icon_menu', $tt['actions']);
    if (mel_gc_group_of($lv, $sel) < 0)
        $hint[] = array('k_key_info', $tt['details']);
    return $hint;
}

// The record of the screen of the list of rid $rid under an overlay (MelOvlScreen, kit_ovl.php), of its full view too
// (mel_gc_folder_view): owner the rid, its action map $acts (mel_gc_screen) with the keys Fav 2, Fav 1 and search
// mel_mlv_keys adds (the close puts the map back whole by change_behaviour; no RETURN), its timer $timer (null none;
// the online list: mel_lpv_screen), its sel_state $sel.
/**
 * @param string $rid
 * @param array<string, MelAction> $acts
 * @param string|null $sel
 * @param array<string, int>|null $timer
 * @return MelOvlScreen
 */
function mel_gc_scr($rid, $acts, $sel, $timer = null)
{
    return array('owner' => $rid, 'map' => $acts + mel_mlv_key_acts("streams:$rid"), 'timer' => $timer, 'sel' => $sel);
}

// The record (mel_gc_scr) of live list $st as its view has it - the online list (lp_on: mel_lpv_screen), else the list
// of releases (mel_gc_screen) - with the cursor of the shell's sel_state $raw, else its last one (mel_lpv_pos,
// mel_gc_pos). $keep: that cursor kept as the last one of the list (Mel::$state) - the menus: the actions of their
// items come with no sel_state of the shell. The one place the record of a live list is made for what opens over it
// (a panel, a dialog, a wait); its full view makes its own with the view. -> array(the record, sel, top).
/**
 * @param MelState $st
 * @param mixed $raw
 * @param bool $keep
 * @return array{MelOvlScreen, int, int}
 */
function mel_gc_scr_live($st, $raw, $keep = false)
{
    $timer = null;
    if (!empty($st['lp_on']) && isset($st['lp']))
    {
        list($sel, $top) = mel_lpv_pos($st['lp'], $raw);
        if ($keep)
            Mel::$state['lp']['gc'] = array($sel, $top);
        list($acts, , $timer) = mel_lpv_screen($st, mel_lpv_lines($st['lp']));
    }
    else
    {
        list($sel, $top) = mel_gc_pos($st, $raw);
        if ($keep)
            Mel::$state['gc'] = array($sel, $top);
        list($acts) = mel_gc_screen($st, $sel);
    }
    return array(mel_gc_scr($st['rid'], $acts, mel_gc_state($sel, $top), $timer), $sel, $top);
}

// The record (mel_gc_scr) of the screen of a list gone (replaced, php_server restarted) by its rid $rid: every key a
// list of its kind may have - of the online list when control $control of the input is its own (lp_): its colour keys,
// left and right of an episode too -, the sel_state $raw the shell sent. Each gives the window "Список устарел"
// (mel_list_gone; the owner 13.12.2026): back on the screen after its close, under it - gated (kit_ovl.php).
/**
 * @param string $rid
 * @param string $control
 * @param mixed $raw
 * @return MelOvlScreen
 */
function mel_gc_scr_gone($rid, $control, $raw)
{
    $keys = mel_gc_keys($rid, true);
    if (strpos($control, 'lp_') === 0)
        $keys = mel_lpv_keys($rid) + array(GUI_EVENT_KEY_A_RED => mel_gc_act('lp_flt_menu', $rid),
            GUI_EVENT_KEY_B_GREEN => mel_gc_act('lp_fold', $rid), GUI_EVENT_KEY_C_YELLOW => mel_gc_act('lp_qsort', $rid),
            GUI_EVENT_KEY_LEFT => mel_gc_act('lp_flip', $rid, array('d' => 'prev')),
            GUI_EVENT_KEY_RIGHT => mel_gc_act('lp_flip', $rid, array('d' => 'next')));
    return mel_gc_scr($rid, $keys, is_string($raw) ? $raw : null);
}

// The controls of the own inputs of the screen of a list (mel_gc_scr_in): the keys of its map, the actions of the
// items of its panels and of «Готово» of their check lists, of a button of its wait window (lp_wt_done) and of its
// dialog of a release that did not start (gc_via, gc_twin: mel_pre_failed) and of a source that failed (gc_src_errs:
// mel_gc_src_dialog) and of a search with nothing found (gc_src_menu: mel_lpv_result) - of the list
// of releases (gc_) and of the online list (lp_). Each is one the screen sends: a control here that no map, no panel and no chain of them has would be a name
// gone, its reply still thought shown over the list. Under the wait window of the screen none of them is done
// (mel_scr_under, main.php). Not here: lp_redraw, «Закрыть» of the dialog of ours a search of "Источники…" ends by
// (mel_lpv_msg, mel_lpv_end_msg) - no input of the list: it comes by its sid, with no rid, and its reply is the list replaced.
/**
 * @return list<string>
 */
function mel_gc_own()
{
    return array('gc_move', 'gc_pick', 'gc_info', 'gc_menu', 'gc_flip', 'gc_sort', 'gc_refresh', 'gc_main', 'gc_src',
        'gc_choose', 'gc_dl', 'gc_push', 'gc_ts', 'gc_via', 'gc_twin', 'gc_src_errs', 'gc_src_menu', 'gc_reopen', 'lp_move', 'lp_pick', 'lp_menu', 'lp_flt_menu', 'lp_flt_done', 'lp_fold',
        'lp_qsort', 'lp_flip', 'lp_choose', 'lp_refresh', 'lp_srcs_done', 'lp_wt_done', 'lp_push',
        'lp_dl', 'lp_reopen');
}

// The record of the screen (mel_gc_scr) of the list of releases or the online list whose own input $in of control
// $control is: a key of its map or the action of an item of its panel (it comes after the close) - the reply to it is
// shown over the list itself (mel_scr_of, main.php). null: no rid, or an input not of the screen - of a window of the
// shell over it (its ticks and buttons: ts_tick, fb_tick, fb_cancel, lp_tick, lp_cancel, lp_find, pre_via), of the player (finish, next,
// lp_next), of the screen of the seasons (gc_chosen, lp_chosen). A live list: mel_gc_scr_live, its cursor not kept
// (nothing follows a dialog but its close); a list gone: mel_gc_scr_gone.
/**
 * @param stdClass $in
 * @param string $control
 * @return MelOvlScreen|null
 */
function mel_gc_scr_in($in, $control)
{
    $rid = isset($in->rid) && is_string($in->rid) ? $in->rid : '';
    if ($rid === '' || !in_array($control, mel_gc_own(), true))
        return null;
    $raw = isset($in->parent_sel_state) ? $in->parent_sel_state : null;
    $st = Mel::$state;
    if (!$st || $st['rid'] !== $rid)
        return mel_gc_scr_gone($rid, $control, $raw);
    list($scr) = mel_gc_scr_live($st, $raw);
    return $scr;
}

// The hint line, $w wide (the column of the list, MEL_GC_LW) from its left: the hints $items (MelKit::hint; of the
// list: mel_gc_hints) at its left, the counter $counter (mel_gc_counter) at its right - one row with a spring. No
// coordinate: the root of the page sets it (mel_gc_places, mel_gc_foot_page).
/**
 * @param list<array{string, string}> $items
 * @param MelKitItem $counter
 * @param int $w
 * @return MelKitItem
 */
function mel_gc_foot($items, $counter, $w = MEL_GC_LW)
{
    return MelKit::row(array(MelKit::hint($items), MelKit::spring(), $counter), 'm', 'foot', array('w' => $w));
}

// The hint line alone (mel_gc_foot of $items and $counter) on the line bottom across the whole dense grid: a page of
// MEL_GC_PAGE with the place MEL_GC_FOOT only - the hint line of a screen not on the kit (INFO, mel_info_window).
/**
 * @param list<array{string, string}> $items
 * @param MelKitItem $counter
 * @return MelKitItem
 */
function mel_gc_foot_page($items, $counter)
{
    list(, $w) = MelKit::span('dense', 1, MEL_K_GRID_COLS);
    return MelKit::page('dense', MEL_GC_PAGE, array(), array(array('id' => MEL_GC_FOOT, 'cols' => array(1, MEL_K_GRID_COLS),
        'align' => 'fill', 'line' => 'bottom', 'blocks' => array(mel_gc_foot($items, $counter, $w)))));
}

// The dense page of a list (MelKit::page of MEL_GC_PAGE: mel_gc_window, mel_lpv_window), its places in the order they
// are drawn, $b: place => its block built (MelKitItem; none or null: no block there). The left column (to -s- before
// the list, mel_gc_cw wide) from the line top: MEL_GC_POSTER - the poster, given as its picture (mel_img; '' none)
// MEL_GC_PW x MEL_GC_PH, or a block; MEL_GC_CARD - the card over it (mel_gc_card_group: the place of the poster in it).
// The column of the list, the columns from MEL_GC_LIST_COL (MEL_GC_LW wide, to the right margin): MEL_GC_HEAD - the
// title and -s- under it (MelKit::under: a step less under a text than m) MEL_GC_TABS, the row of the tabs
// (mel_gc_head_row, mel_gc_tabs_row) from the line top, both in the place MEL_GC_HEAD (none with neither), its rows as
// wide (fill); MEL_GC_FOOT - the hint line (mel_gc_foot) on the line bottom, as wide; MEL_GC_LIST - the window of the
// lines (mel_gc_list_box, mel_gc_row_w wide) from the line list; MEL_GC_BAR - the scroll bar (mel_gc_bar) at the right
// margin, MEL_GC_SCROLL_W wide, from the same line. Another key: logged, not there. Under them the background $pic:
// that picture (mel_k_pic; '' none: the fanart of the window) under the shade MEL_K_C_SCRIM; null none - a step that
// changes the hints builds the page of the foot alone (mel_gc_input).
/**
 * @param array<string, MelKitItem|string|null> $b
 * @param string|null $pic
 * @return MelKitItem
 */
function mel_gc_places($b, $pic = null)
{
    $none = array_fill_keys(array(MEL_GC_POSTER, MEL_GC_CARD, MEL_GC_HEAD, MEL_GC_TABS, MEL_GC_FOOT, MEL_GC_LIST,
        MEL_GC_BAR), null);
    if (array_diff_key($b, $none))
        mel_log('gc: no such place of the list: ' . implode(', ', array_keys(array_diff_key($b, $none))));
    $b += $none;
    if (is_string($b[MEL_GC_POSTER]))
    {
        $p = mel_img($b[MEL_GC_POSTER]);
        $b[MEL_GC_POSTER] = $p !== '' ? MelKit::image($p, MEL_GC_PW, MEL_GC_PH, array('poster' => true)) : null;
    }
    $out = array();
    $lc = array(MEL_GC_LIST_COL, MEL_GC_LIST_COLS);
    foreach (array(MEL_GC_POSTER, MEL_GC_CARD) as $id)
    {
        if ($b[$id] !== null)
            $out[] = array('id' => $id, 'till' => array(MEL_GC_LIST_COL, MEL_GC_COL_GAP), 'line' => 'top',
                'blocks' => array($b[$id]));
    }
    /** @var MelKitItem|null $head */
    $head = $b[MEL_GC_HEAD];
    $top = array_values(array_filter(array($head, $b[MEL_GC_TABS]), 'is_array'));
    if ($top)
        $out[] = array('id' => MEL_GC_HEAD, 'cols' => $lc, 'align' => 'fill', 'line' => 'top',
            'blocks' => $top, 'gap' => $head !== null ? MelKit::under($head, 'm') : 's');
    if ($b[MEL_GC_FOOT] !== null)
        $out[] = array('id' => MEL_GC_FOOT, 'cols' => $lc, 'align' => 'fill', 'line' => 'bottom',
            'blocks' => array($b[MEL_GC_FOOT]));
    if ($b[MEL_GC_LIST] !== null)
        $out[] = array('id' => MEL_GC_LIST, 'cols' => $lc, 'line' => 'list', 'blocks' => array($b[MEL_GC_LIST]));
    if ($b[MEL_GC_BAR] !== null)
        $out[] = array('id' => MEL_GC_BAR, 'right' => MEL_GC_SCROLL_W, 'line' => 'list',
            'blocks' => array($b[MEL_GC_BAR]));
    return MelKit::page('dense', MEL_GC_PAGE, $pic !== null ? MelKit::page_back($pic, MEL_K_C_SCRIM) : array(), $out);
}

// The window of a list of $n lines, $vis of them high, with the cursor on line $sel, $top first on the screen
// (MelKit::list_box, mel_gc_row_w wide): the panel rows (mel_gc_rows_geom) moved up by $top lines, in it the plate of
// the focus (mel_gc_sel), the lines of the window (mel_gc_rows_span) - each the panel of line j (mel_gc_line), its
// children built by $mk: j, on (the line in focus) -> them (the same builder goes to mel_gc_cursor_changes) - and
// after them $more (the rules of a group). Of the list of releases (mel_gc_lines_box) and of the lists of stage 8.
/**
 * @param int $n
 * @param int $sel
 * @param int $top
 * @param callable(int, bool): list<MelGcComp> $mk
 * @param int $vis
 * @param list<MelGcComp> $more
 * @return MelKitItem
 */
function mel_gc_list_box($n, $sel, $top, $mk, $vis, $more = array())
{
    $in = array(mel_gc_sel($sel));
    list($lo, $hi) = mel_gc_rows_span($top, $n, $vis);
    for ($j = $lo; $j < $hi; $j++)
        $in[] = mel_gc_line($j, call_user_func($mk, $j, $j === $sel));
    return MelKit::list_box(mel_gc_list(), $vis,
        mel_gc_panel('rows', mel_gc_rows_geom($top, $n), $more ? array_merge($in, $more) : $in, 0));
}

// The window of the lines of list $st with the cursor on line $sel of its lines $lv, $top first on the screen, $tt its
// words, $cols its columns (mel_gc_list_box: its lines mel_gc_line_mk, the rules of the groups mel_gc_rules after them).
// An empty list (the source of a profile has no streams, mel_gc_src): the error on its first line (the panel empty: no
// line, no cursor), MEL_GC_PAD from the left.
/**
 * @param MelState $st
 * @param MelGcLv $lv
 * @param int $sel
 * @param int $top
 * @param MelGcText $tt
 * @param MelGcCols $cols
 * @return MelKitItem
 */
function mel_gc_lines_box($st, $lv, $sel, $top, $tt, $cols)
{
    $n = $lv['l'];
    $w = mel_gc_row_w();
    if ($n === 0)
    {
        $e = MelKit::list_line(array(MelKit::text(mel_tr($tt['lang'], 'err_no_streams'), MEL_K_PX_STATUS_TITLE,
            MEL_K_C_TEXT2, array('w' => $w - 2 * MEL_GC_PAD))), 0, 'empty', array('step' => MEL_GC_ROW_H,
            'pad' => MEL_GC_PAD));
        $in = array(mel_gc_panel('empty', mel_gc_row_geom(0), $e['defs']));
        return MelKit::list_box(mel_gc_list(), MEL_GC_VIS, mel_gc_panel('rows', mel_gc_rows_geom(0, 1), $in, 0));
    }
    $prog = isset($st['gc_prog']) ? $st['gc_prog'] : array();
    return mel_gc_list_box($n, $sel, $top, mel_gc_line_mk($st, $lv, $tt, $cols, $prog), MEL_GC_VIS, mel_gc_rules($lv));
}

// The scroll bar of a list of $n lines, $vis of them on the screen from line $top (MelKit::bar scroll: the track, the
// thumb 'thumb' - mel_gc_scroll, as a step moves it: mel_gc_thumb_geom); null with no more lines than the screen.
/**
 * @param int $top
 * @param int $n
 * @param int $vis
 * @return MelKitItem|null
 */
function mel_gc_bar($top, $n, $vis)
{
    if ($n <= $vis)
        return null;
    list($share, $part) = mel_gc_scroll($top, $n, $vis);
    return MelKit::bar('scroll', MEL_GC_SCROLL_W, $vis * MEL_GC_ROW_H, $share, array('part' => $part, 'id' => 'thumb'));
}

// The remote has the colour keys, as the vendor screens check it
// (dune_config.php of the firmware; an old one has none: the keys are there).
// Without them no sort tabs, the list where it is (their row empty).
/**
 * @return bool
 */
function mel_gc_color_keys()
{
    return !function_exists('dune_config_with_color_buttons') || dune_config_with_color_buttons();
}

// The colour keys of the sort in the order of the remote: key of
// mel_sort_keys => array(event, the colour of the key: its dot on the tab).
/**
 * @return array<string, array{string, string}>
 */
function mel_gc_sort_keys()
{
    return array('aio' => array(GUI_EVENT_KEY_A_RED, 'red'),
        'seeds' => array(GUI_EVENT_KEY_B_GREEN, 'green'),
        'size' => array(GUI_EVENT_KEY_C_YELLOW, 'yellow'),
        'date' => array(GUI_EVENT_KEY_D_BLUE, 'blue'));
}

// The action of sort $k (a key of mel_gc_sort_keys) of the list of rid $rid, of its colour key and of its item of the
// menu "Сортировка" alike: gc_sort, marked by the colour of the key ('ck': it goes to the run of egg.php).
/**
 * @param string $rid
 * @param string $k
 * @return MelAction
 */
function mel_gc_sort_act($rid, $k)
{
    $keys = mel_gc_sort_keys();
    return mel_gc_act('gc_sort', $rid, array('k' => $k, 'ck' => $keys[$k][1]));
}

// The key of mel_gc_text of the label of sort $k (a key of mel_sort_keys) of list $st: "sort_cached" of the
// green one in a Debrid list (mel_rows_debrid), else "sort_<k>".
/**
 * @param MelState $st
 * @param string $k
 * @return string
 */
function mel_gc_sort_word($st, $k)
{
    return $k === 'seeds' && mel_rows_debrid($st['rows']) ? 'sort_cached' : "sort_$k";
}

// The sort tabs over the list (MelKit::tabs; no coordinate; mel_gc_tabs_line puts them in their group): each colour
// key as its dot and its label, the green one "Cached" in a Debrid list (mel_rows_debrid); the sort of the list on its
// plate with its direction (an arrow: down by default, up reversed).
/**
 * @param MelState $st
 * @param MelGcText $tt
 * @return MelKitItem
 */
function mel_gc_sort_tabs($st, $tt)
{
    $tabs = array();
    foreach (mel_gc_sort_keys() as $k => $key)
        $tabs[] = array('key' => $key[1], 'label' => $tt[mel_gc_sort_word($st, $k)],
            'state' => $k === $st['sort'] ? 'on' : '', 'up' => $k === $st['sort'] && $st['sort_rev']);
    return MelKit::tabs($tabs);
}

// The row of the sort tabs of list $st, MEL_GC_LW wide from its left, $tt its words: the tabs (mel_gc_sort_tabs; a remote
// with no colour keys: their place kept empty, MEL_K_TAB_H high) at its left; at its right the number of the source
// errors in amber (mel_errors_shown; the online list has none, its MENU has them) and before it the name of the source
// (mel_gc_from) in what the tabs leave; -MEL_K_HINT_GAP- at least between them. The texts on the baseline of the labels
// of the tabs (their label_base: the tabs the reference of the row). No coordinate: the root of the page sets it
// (mel_gc_places).
/**
 * @param MelState $st
 * @param MelGcText $tt
 * @return MelKitItem
 */
function mel_gc_tabs_row($st, $tt)
{
    $tabs = mel_gc_color_keys() ? mel_gc_sort_tabs($st, $tt) : null;
    $room = MEL_GC_LW - ($tabs !== null ? $tabs['x1'] - $tabs['x0'] + MEL_K_HINT_GAP : 0);
    $right = array();
    if (mel_errors_shown($st['errors']))
    {
        $e = MelKit::text(str_replace('{n}', strval(mel_errors_total($st['errors'])), $tt['errors']),
            MEL_K_PX_SECONDARY, MEL_K_C_WARN);
        $right[] = $e;
        $room -= $e['x1'] - $e['x0'] + MEL_K_HINT_GAP;
    }
    $from = mel_gc_from($st, $room);
    if ($from !== null)
        array_unshift($right, $from);
    return mel_gc_tabs_line($tabs, $right);
}

// The row of the tabs of a list, MEL_GC_LW wide from its left: its tabs $tabs (MelKit::tabs) at its left in the group
// MEL_GC_TABS, one id of the tabs of every list (null: none - a remote with no colour keys, a list with no tab; their
// place kept empty, MEL_K_TAB_H high: MelKit::tabs of none, the row where it is with them), the items $right at its
// right end, -MEL_K_HINT_GAP- at least between them all; the texts on the baseline of the labels of the tabs (their
// label_base: the tabs the reference of the row). Of the list of releases (mel_gc_tabs_row), of the online list
// (mel_lpv_tabs, view_online.php) and of the files of a pack (mel_tsf_tabs, view_ts_files.php). No coordinate: the root
// of the page sets it (mel_gc_places).
/**
 * @param MelKitItem|null $tabs
 * @param list<MelKitItem> $right
 * @return MelKitItem
 */
function mel_gc_tabs_line($tabs, $right)
{
    return MelKit::row(array_merge(array($tabs !== null ? MelKit::group(MEL_GC_TABS, $tabs) : MelKit::tabs(array()),
        MelKit::spring()), $right), MEL_K_HINT_GAP, 'tabs row', array('w' => MEL_GC_LW));
}

// The name of the source of list $st after its icon (two ready profiles or more, sources.php: mel_src_name), in $room
// at most, 300 px at most (less than a few letters: none, null) - the right of the row of the tabs (mel_gc_tabs_row).
/**
 * @param MelState $st
 * @param int $room
 * @return MelKitItem|null
 */
function mel_gc_from($st, $room)
{
    $from = mel_src_in_menu() ? mel_src_name(mel_src_now($st)) : '';
    $room = min(300, $room);
    if ($from === '' || $room < 80)
        return null;
    $i = MelKit::icon('k_icon_layers', MEL_K_ICON_SORT, MEL_K_C_TEXT3);
    $t = MelKit::text($from, MEL_K_PX_ROW, MEL_K_C_TEXT2,
        array('w' => MelKit::room($room, array($i), MEL_K_KEY_DOT_GAP)));
    return MelKit::row(array($i, $t), MEL_K_KEY_DOT_GAP, 'from');
}

// The blocks of the place MEL_GC_HEAD of list $st, $tt its words (mel_gc_places): the title (mel_gc_head_row) and the
// row of the tabs with «Ошибки: N» (mel_gc_tabs_row) - of the full view (mel_gc_window) and of the count of the errors
// anew back from the player (mel_gc_bar_update).
/**
 * @param MelState $st
 * @param MelGcText $tt
 * @return array<string, MelKitItem>
 */
function mel_gc_head_blocks($st, $tt)
{
    list($title, $ep) = mel_gc_title($st);
    return array(MEL_GC_HEAD => mel_gc_head_row($title, $ep, mel_lpv_note($st)),
        MEL_GC_TABS => mel_gc_tabs_row($st, $tt));
}

// The window of list $st with the cursor on line $sel of its lines (mel_gc_lv), $top first on the screen: the dense
// page MEL_GC_PAGE (its places: mel_gc_places) over the fanart darkened (the shade MEL_K_C_SCRIM, the background of
// the page), then the slot of the overlay, the last: "Действия" (mel_gc_menu) opens in it.
/**
 * @param MelState $st
 * @param int $sel
 * @param int $top
 * @return array<string, mixed>
 */
function mel_gc_window($st, $sel, $top)
{
    $mv = $st['movie'];
    $lv = mel_gc_lv($st);
    $tt = mel_gc_text(mel_gc_lang($st));
    $cols = mel_gc_cols_st($st);
    $foot = mel_gc_foot(mel_gc_hints($st, $lv, $tt, $sel), mel_gc_line_counter($lv, $sel));
    $page = mel_gc_places(mel_gc_head_blocks($st, $tt) + array(MEL_GC_POSTER => $mv['poster'],
        MEL_GC_CARD => mel_gc_card_group(mel_gc_line_box($st, $lv, $sel)),
        MEL_GC_FOOT => $foot, MEL_GC_LIST => mel_gc_lines_box($st, $lv, $sel, $top, $tt, $cols),
        MEL_GC_BAR => mel_gc_bar($top, $lv['l'], MEL_GC_VIS)), '');
    $d = $page['defs'];
    $d[] = mel_ovl_slot();
    return mel_gc_window_def($d, $mv['fanart']);
}

// The window of children $d over fanart $fanart of a card (mel_img; none: black) of a list
// screen (mel_gc_window, mel_lpv_window).
/**
 * @param list<MelGcComp> $d
 * @param string $fanart
 * @return array<string, mixed>
 */
function mel_gc_window_def($d, $fanart)
{
    $fanart = mel_img($fanart);
    // Same key set as vendor GCompsFactory::get_window_def().
    return array(
        GCompWindowDef::background_color => 'rgb(0,0,0)',
        GCompWindowDef::background_url => $fanart !== '' ? $fanart : null,
        GCompWindowDef::async_loading_background => true,
        GCompWindowDef::comp_defs => $d,
        GCompWindowDef::ui_state => null,
        GCompWindowDef::not_loaded_background_url => null,
        GCompWindowDef::playback_bg_alpha => -1,
        GCompWindowDef::background_fit_def => array(
            ImageFitDef::base_halign_ratio => 0.62,
            ImageFitDef::base_valign_ratio => 0.5),
        GCompWindowDef::small_state_text => null,
        GCompWindowDef::opaque_background => false);
}

// change_gcomps of changes $ch of a list screen, its cursor then row $sel, $top first on screen.
/**
 * @param list<MelGcChange> $ch
 * @param int $sel
 * @param int $top
 * @return MelAction
 */
function mel_gc_changes_act($ch, $sel, $top)
{
    return array(
        GuiAction::handler_string_id => CHANGE_GCOMPS_ACTION_ID,
        GuiAction::data => array(
            ChangeGCompsActionData::change_defs => $ch,
            ChangeGCompsActionData::num_steps => MEL_GC_STEPS,
            ChangeGCompsActionData::sel_state => mel_gc_state($sel, $top)));
}

// --- Entry points from main.php.

// Back from the player to the kept screen of list $st (mel_finish): the
// progress read anew (expected: the shell writes the history before this
// event - one shell log, unverified; mel_wh_seen); the rows on the screen whose share or mark changed redrawn - the
// release played $hash (mel_row_rel; one may come in several rows: RD and TorBox; mel_row_takes_bar) and the one the
// mark leaves (a series: the release of the latest record goes to the one played); all of them when the column of the
// mark comes or goes (mel_gc_cols); the head when the count of the errors is not the one drawn (gc_errn); else null.
/**
 * @param MelState $st
 * @param string $hash
 * @return MelAction|null
 */
function mel_gc_bar_update($st, $hash)
{
    $old = isset($st['gc_prog']) ? $st['gc_prog'] : array();
    $prog = mel_wh_seen($st);
    Mel::$state['gc_prog'] = $prog;
    $rows = array();
    foreach ($st['rows'] as $k => $r)
    {
        if ($hash !== '' && in_array($hash, mel_row_rels($r), true) && mel_row_takes_bar($st, $r))
            $rows[] = $k;
    }
    if (!$rows)
        mel_log('finish: progress: the release played has no key or is not in the list');
    else
    {
        $was = isset($old[$hash]) ? $old[$hash] : 0;
        $now = isset($prog[$hash]) ? $prog[$hash] : 0;
        mel_log(sprintf('finish: progress %.1f%% -> %.1f%%, rows %s', $was * 100, $now * 100, implode(', ', $rows)));
    }
    $tt = mel_gc_text(mel_gc_lang($st));
    $was_cols = mel_gc_cols_st($st);
    $mark = mel_gc_marked($st, $prog);
    $cols = $was_cols;
    if ($mark !== isset($was_cols['mark']))
    {
        $cols = Mel::$state['gc_cols'] = mel_gc_cols_full($st, $mark);
        mel_log('finish: the column of the mark ' . ($mark ? 'comes' : 'goes') . ', the rows on the screen redrawn');
    }
    list($sel, $top) = mel_gc_pos($st, null);
    // Only the rows on the screen (mel_gc_rows_span; not those of the group folded); the others get the share when the
    // window comes to them.
    $lv = mel_gc_lv($st);
    list($lo, $hi) = mel_gc_rows_span($top, $lv['l']);
    $ch = array();
    for ($j = $lo; $j < $hi; $j++)
    {
        $i = mel_gc_row_of($lv, $j);
        if ($i < 0)
            continue;
        $r = $st['rows'][$i];
        $share = mel_gc_share($prog, $r, $st);
        $seen = mel_gc_seen($prog, $r, $st);
        if ($cols !== $was_cols || $share != mel_gc_share($old, $r, $st) || $seen !== mel_gc_seen($old, $r, $st))
            $ch[] = mel_gc_line_change($j, mel_gc_row_items($r, $tt, $cols, $j === $sel, $share, $seen));
    }
    // Errors added during the playback (an add-on that gave no video, mel_fb_refuse): the head anew.
    $head = mel_gc_head_change($st, 'finish');
    if ($head)
        $ch[] = $head;
    return $ch ? mel_gc_changes_act($ch, $sel, $top) : null;
}

// The head of live list $st with «Ошибки: N» anew, its place alone, when the count of its errors is not the one drawn
// (gc_errn): the change, that count noted as drawn, logged "<$what>: errors A -> B, the head redrawn"; else null. Back
// from the player (mel_gc_bar_update) and the ends of the fallback links over the list (mel_gc_head_act).
/**
 * @param MelState $st
 * @param string $what
 * @return MelGcChange|null
 */
function mel_gc_head_change($st, $what)
{
    $errn = mel_errors_total($st['errors']);
    if (!isset($st['gc_errn']) || $errn === $st['gc_errn'] || !Mel::$state)
        return null;
    Mel::$state['gc_errn'] = $errn;
    mel_log("$what: errors {$st['gc_errn']} -> $errn, the head redrawn");
    return mel_gc_kids_change(mel_gc_places(mel_gc_head_blocks($st, mel_gc_text(mel_gc_lang($st)))),
        MelKit::place_id(MEL_GC_PAGE, MEL_GC_HEAD));
}

// change_gcomps of the head of live list $st anew (mel_gc_head_change, logged as $what) at its last cursor - of the
// online list when it is the view (lp_on: mel_lpv_pos), else of the list of releases (mel_gc_pos), as
// mel_gc_scr_live; the count drawn the same: null. The ends of the fallback links over the list (mel_fb_head).
/**
 * @param MelState $st
 * @param string $what
 * @return MelAction|null
 */
function mel_gc_head_act($st, $what)
{
    $ch = mel_gc_head_change($st, $what);
    if (!$ch)
        return null;
    list($sel, $top) = !empty($st['lp_on']) && isset($st['lp']) ? mel_lpv_pos($st['lp'], null) : mel_gc_pos($st, null);
    return mel_gc_changes_act(array($ch), $sel, $top);
}

// get_folder_view of a live list ($st matches the media_url).
/**
 * @param MelState $st
 * @param mixed $sel_state
 * @return array<string, mixed>
 */
function mel_gc_folder_view($st, $sel_state)
{
    // First view of a list put in by mel_finish or mel_flip: its row, not a sel_state
    // the shell may carry over from the replaced screen.
    list($sel, $top) = mel_gc_pos($st, isset($st['gc_new']) ? null : $sel_state);
    unset(Mel::$state['gc_new']);
    Mel::$state['gc'] = array($sel, $top);
    // Progress read anew with every full screen (back from the player too);
    // kept for the rows that gc_move redraws.
    $st['gc_prog'] = Mel::$state['gc_prog'] = mel_wh_seen($st);
    // The columns too, for the steps (mel_gc_cols_st): counted once a list (mel_gc_cols_full).
    $st['gc_cols'] = Mel::$state['gc_cols'] = mel_gc_cols_full($st, mel_gc_marked($st, $st['gc_prog']));
    // The count of the errors drawn (mel_gc_tabs_row): back from the player another one redraws the head
    // (mel_gc_bar_update).
    Mel::$state['gc_errn'] = mel_errors_total($st['errors']);
    // A view anew under an open panel: its state is not that of this view (the close would put back the old map).
    mel_ovl_drop($st['rid']);
    list($acts) = mel_gc_screen($st, $sel);
    $scr = mel_gc_scr($st['rid'], $acts, mel_gc_state($sel, $top));
    return array(
        PluginFolderView::multiple_views_supported => false,
        PluginFolderView::archive => null,
        PluginFolderView::folder_type => null,
        PluginFolderView::view_kind => PLUGIN_FOLDER_VIEW_GCOMPS,
        PluginFolderView::data => array(
            PluginGCompsFolderView::window_def => mel_gc_window($st, $sel, $top),
            PluginGCompsFolderView::sel_state => $scr['sel'],
            PluginGCompsFolderView::actions => $scr['map'],
            PluginGCompsFolderView::timer => $scr['timer']));
}

// A sort for the log: "size", "size reversed".
/**
 * @param string $k
 * @param bool $rev
 * @return string
 */
function mel_sort_tag($k, $rev)
{
    return $k . ($rev ? ' reversed' : '');
}

// gc_sort (k: a key of mel_sort_keys) of a live list: its rows in that
// order, by default descending (mel_rows_sort); the key of the list's sort
// again: the other way round. The sort kept for new lists (mel_sort_set;
// not written: this list only); the screen replaced as by mel_refresh (a new
// rid), the groups folded or not as they were, the cursor on the line a list opens on (mel_gc_first). A bad
// key: nothing; a list not live: the window "Список устарел" (mel_list_gone_key).
/**
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_gc_sort($in)
{
    $st = Mel::$state;
    $k = isset($in->k) && is_string($in->k) ? $in->k : '';
    if (!$st || !isset($in->rid) || $in->rid !== $st['rid'])
    {
        mel_log('sort: not a live list');
        return mel_list_gone_key($in);
    }
    if (!in_array($k, mel_sort_keys(), true))
    {
        mel_log('sort: a bad key, nothing');
        return null;
    }
    $rev = $k === $st['sort'] && !$st['sort_rev'];
    $tag = mel_sort_tag($k, $rev);
    // mel_list_state sorts by the settings: the new sort, saved or not.
    if (!mel_sort_set($k, $rev))
        mel_log("sort: $tag not saved, this list only");
    $ns = mel_list_state($st['movie'], $st['s'], $st['e'], $st['rows'], $st['lang'], $st['errors']);
    mel_log('sort: ' . mel_sort_tag($st['sort'], $st['sort_rev']) . " -> $tag, " . mel_ep_tag($st) . ', ' .
        count($st['rows']) . ' rows, screen replaced');
    return mel_list_replace(mel_gc_put_cursor($ns, -1, $st));
}

// The details of a release in MENU of a list too (0.61.0; of the online list its colour keys): "Пульт без цветных
// кнопок" of the settings, or a remote the firmware knows is without the colour keys (no sort tabs then). The sort is
// in MENU of the list of releases always.
/**
 * @return bool
 */
function mel_gc_keys_in_menu()
{
    return Mel::$settings['no_color_keys'] || !mel_gc_color_keys();
}

// The main Debrid of list $st for its MENU (0.56.0): array(now, the other one)
// of mel_debrid_mains, by a row with copies of both; null - no such row,
// the choice changes nothing there. Now: of the settings, else the service first
// in the reply of such a row (it plays).
/**
 * @param MelState $st
 * @return array{string, string}|null
 */
function mel_gc_main_pair($st)
{
    $pair = array_keys(mel_debrid_mains());
    foreach ($st['rows'] as $r)
    {
        $svcs = array();
        foreach (isset($r['copies']) ? $r['copies'] : array() as $c)
        {
            if (in_array($c['svc'], $pair, true))
                $svcs[] = $c['svc'];
        }
        if (count(array_unique($svcs)) < 2)
            continue;
        $now = Mel::$settings['debrid_main'] !== '' ? Mel::$settings['debrid_main'] : $svcs[0];
        return array($now, $now === $pair[0] ? $pair[1] : $pair[0]);
    }
    return null;
}

// gc_main (k: an id of mel_debrid_mains, a line of the menu "Main Debrid", mel_gc_main_menu) of a live
// list: k the main Debrid at once (mel_debrid_main_write), the copies of k on
// top, the screen replaced (a new rid), the cursor kept. Not written (the next
// operation reads the file again: the old one would play), a bad id, k the main one of the list already
// (mel_gc_main_pair): nothing; a list not live: the window "Список устарел" (mel_list_gone_key).
/**
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_gc_main($in)
{
    $st = Mel::$state;
    $k = isset($in->k) && is_string($in->k) ? $in->k : '';
    if (!$st || !isset($in->rid) || $in->rid !== $st['rid'])
    {
        mel_log('debrid main: not a live list');
        return mel_list_gone_key($in);
    }
    if (!array_key_exists($k, mel_debrid_mains()))
    {
        mel_log('debrid main: a bad service, nothing');
        return null;
    }
    // The main one of the list chosen in its menu again (mel_gc_main_menu).
    $pair = mel_gc_main_pair($st);
    if ($pair && $pair[0] === $k)
    {
        mel_log("debrid main: $k is the main one already, nothing");
        return null;
    }
    $was = Mel::$settings['debrid_main'] !== '' ? Mel::$settings['debrid_main'] : 'first in the reply';
    if (!mel_debrid_main_write($k))
    {
        mel_log("debrid main: $was -> $k not saved (a write error), nothing changed");
        return null;
    }
    Mel::$settings['debrid_main'] = $k;
    $ns = mel_list_state($st['movie'], $st['s'], $st['e'], $st['rows'], $st['lang'], $st['errors']);
    mel_log("debrid main: $was -> $k, " . mel_ep_tag($st) . ', screen replaced');
    $cur = isset($st['gc']) ? mel_gc_row_of(mel_gc_lv($st), $st['gc'][0]) : -1;
    return mel_list_replace(mel_gc_put_cursor($ns, $cur, $st));
}

// --- "Действия" of the list: the side panel of the kit (kit_panel.php) over it, opened by MENU.

// "Выбрать серию" of MENU of list $st (the releases and the online list): an episode, with a card of the Dune (without
// one the choice would end in "illegal state" of the shell), not opened from the own card (the seasons of the last
// native series would come; chosen there).
/**
 * @param MelState $st
 * @return bool
 */
function mel_gc_can_choose($st)
{
    return $st['e'] > 0 && $st['movie']['dune_id'] !== '' && empty($st['movie']['own_card']);
}

// The submenu "Сортировка" of the panel of list $st: the sorts in the order of the colour keys, each gc_sort as its key
// (the sort of the list again: the other way round, said under the lines); the sort of the list picked, with its
// direction (down by default, up reversed, as its tab).
/**
 * @param MelState $st
 * @param MelGcText $tt
 * @return MelKpSubDesc
 */
function mel_gc_sort_menu($st, $tt)
{
    $items = array();
    foreach (mel_sort_keys() as $k)
    {
        $it = array('id' => "sort_$k", 'label' => $tt[mel_gc_sort_word($st, $k)], 'picked' => $k === $st['sort'],
            'act' => mel_gc_sort_act($st['rid'], $k));
        if ($k === $st['sort'])
            $it['way'] = $st['sort_rev'] ? 'k_icon_arrow-up' : 'k_icon_arrow-down';
        $items[] = $it;
    }
    return array('title' => mel_tr($st['lang'], 'sort_menu'), 'groups' => array($items),
        'note' => mel_tr($st['lang'], 'sort_note'));
}

// The submenu "Основной Debrid" of the panel of list $st with main Debrid $now (mel_gc_main_pair): the services of
// mel_debrid_mains, each gc_main with its id, the main one picked (chosen again: nothing, mel_gc_main).
/**
 * @param MelState $st
 * @param string $now
 * @return MelKpSubDesc
 */
function mel_gc_main_menu($st, $now)
{
    $items = array();
    foreach (array_keys(mel_debrid_mains()) as $k)
        $items[] = array('id' => "main_$k", 'label' => mel_service_name($k), 'picked' => $k === $now,
            'act' => mel_gc_act('gc_main', $st['rid'], array('k' => $k)));
    return array('title' => mel_tr($st['lang'], 'main_title'), 'groups' => array($items));
}

// The panel "Действия" of live list $st with the cursor on row $row of its rows (-1: the line of a group, no item of
// a release), three groups:
//   of the release under the cursor: with mel_gc_keys_in_menu "Сведения о раздаче" (as INFO); a row with infoHash, not
//     with "no torrents": "Смотреть через TorrServer" (mel_ts_menu), "Открыть в приложении" (mel_download) and, with a
//     server in the settings, "Скачать на сервер" (a submenu, mel_srv_panel); 'i' of those is the row;
//   of the list: "Сортировка" (always; a submenu, mel_gc_sort_menu) and "Источник" (two ready profiles, of a card of
//     no IMDb and no TMDB, mel_rel_id, those of Lampac; mel_src_item) with their value on the right, "Обновить
//     список" (mel_refresh), an episode: "Выбрать серию" (mel_choose), copies of Real-Debrid and TorBox in the list:
//     "Сменить основной Debrid" (a submenu, mel_gc_main_menu), source errors of the reply if shown (a submenu, mel_errors_panel);
//   "Настройки Melange".
/**
 * @param MelState $st
 * @param int $row
 * @return MelKpDesc
 */
function mel_gc_actions($st, $row)
{
    $lang = $st['lang'];
    $rid = $st['rid'];
    $tt = mel_gc_text(mel_gc_lang($st));
    $i = array('i' => strval($row));
    $one = array();
    if ($row >= 0 && mel_gc_keys_in_menu())
        $one[] = array('id' => 'info', 'label' => mel_tr($lang, 'info_menu'), 'icon' => 'k_icon_info',
            'act' => mel_gc_act('gc_info', $rid, $i));
    if (isset($st['rows'][$row]) && $st['rows'][$row]['hash'] !== '' && !Mel::$settings['no_torrents'])
    {
        $one[] = array('id' => 'ts', 'label' => mel_tr($lang, 'ts_menu'), 'icon' => 'k_icon_monitor-play',
            'act' => mel_gc_act('gc_ts', $rid, $i));
        $one[] = array('id' => 'app', 'label' => mel_tr($lang, 'dl_menu'), 'icon' => 'k_icon_external-link',
            'act' => mel_gc_act('gc_dl', $rid, $i));
        $srv = mel_srv_panel($st, $row);
        if ($srv)
            $one[] = array('id' => 'srv', 'label' => mel_tr($lang, 'srv_menu'), 'icon' => 'k_icon_hard-drive',
                'menu' => $srv);
    }
    $list = array(array('id' => 'sort', 'label' => mel_tr($lang, 'sort_menu'), 'icon' => 'k_icon_arrow-up-down',
        'value' => $tt[mel_gc_sort_word($st, $st['sort'])], 'menu' => mel_gc_sort_menu($st, $tt)));
    $src = mel_gc_src_sub($st);
    if ($src)
        $list[] = $src;
    $list[] = array('id' => 'refresh', 'label' => mel_tr($lang, 'refresh_list'), 'icon' => 'k_icon_refresh-cw',
        'act' => mel_gc_act('gc_refresh', $rid));
    if (mel_gc_can_choose($st))
        $list[] = array('id' => 'choose', 'label' => mel_tr($lang, 'choose_menu'), 'icon' => 'k_icon_list-video',
            'act' => mel_gc_act('gc_choose', $rid));
    $main = mel_gc_main_pair($st);
    if ($main)
        $list[] = array('id' => 'main', 'label' => mel_tr($lang, 'main_change_menu'), 'icon' => 'k_icon_zap',
            'menu' => mel_gc_main_menu($st, $main[0]));
    if (mel_errors_shown($st['errors']))
        $list[] = array('id' => 'errors', 'label' => mel_tr($lang, 'errors_menu'), 'icon' => 'k_icon_triangle-alert',
            'menu' => mel_errors_panel(mel_tr($lang, 'errors_menu'), $lang, $st['errors']));
    $groups = $one ? array($one, $list) : array($list);
    $groups[] = array(mel_setup_item($lang));
    return array('title' => $tt['actions'], 'groups' => $groups);
}

// gc_menu (MENU) of a list -> the panel "Действия" over its screen (mel_kp_open; mel_gc_actions), built for the row
// under the cursor, the cursor kept as the last one of the list (the actions of the items come with no sel_state of
// the shell). A screen of a list not live (replaced, php_server restarted): the window "Список устарел", as ENTER
// (mel_list_gone; the owner 12.12.2026). No rid (no screen sends it): nothing.
/**
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_gc_menu($in)
{
    $st = Mel::$state;
    $raw = isset($in->parent_sel_state) ? $in->parent_sel_state : null;
    if (!isset($in->rid) || !is_string($in->rid) || $in->rid === '')
    {
        mel_log('menu: no rid, nothing');
        return null;
    }
    if (!$st || $in->rid !== $st['rid'])
    {
        mel_log('menu: list outdated');
        return mel_list_gone($in);
    }
    list($scr, $sel) = mel_gc_scr_live($st, $raw, true);
    // The items of a release take its row; on the line of a group (-1) none of them.
    return mel_kp_open($scr, mel_gc_actions($st, mel_gc_row_of(mel_gc_lv($st), $sel)));
}

// ENTER on the line of group $gi of list $st (lines $lv): folded - unfolded, the cursor on its first row; unfolded -
// folded, the cursor on its line; the other group as it was. Always unfolded (mel_gc_fixed): nothing. The screen
// replaced from the state (a new rid), no request, as a balancer of the online list (mel_lpv_fold).
/**
 * @param MelState $st
 * @param MelGcLv $lv
 * @param int $gi
 * @return MelAction|null
 */
function mel_gc_fold($st, $lv, $gi)
{
    if (mel_gc_fixed($lv, $gi))
        return null;
    $g = $lv['g'][$gi];
    $ns = mel_gc_open_set($st, $g['k'], !$g['o']);
    $ns['rid'] = mel_rid();
    // Folded: the line of the group; unfolded: that of its first row (the groups before it as they were: its line the
    // same).
    $nl = mel_gc_lv($ns);
    $ns['gc'] = mel_gc_cursor($g['h'] + ($g['o'] ? 0 : 1), $nl['l']);
    $ns['gc_new'] = true;
    list(, , , $pre) = mel_gc_group_words($g['k'], mel_gc_text(mel_gc_lang($st)));
    mel_log($pre . ($g['o'] ? 'folded' : 'unfolded') .
        ", {$g['c']} rows, screen replaced");
    return mel_list_replace($ns);
}

// gc_move -> change_gcomps (null at an edge); gc_pick -> playback; gc_info ->
// the details screen (back on this one, mel_gc_pos finds the line in 'gc'); from MENU
// (mel_gc_menu) gc_info has the row in 'i', a row not in the list: outdated. All by the lines of the screen
// (mel_gc_lv): a release by its row of $st['rows']; on the line of a group ENTER folds or unfolds it (mel_gc_fold),
// INFO nothing. A list not live: the window "Список устарел" (mel_list_gone; of gc_move mel_list_gone_key). Under the
// open overlay of the list no key of its map comes here (the gate, kit_ovl.php).
/**
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_gc_input($in)
{
    $st = Mel::$state;
    $live = $st && isset($in->rid) && $in->rid === $st['rid'];
    $raw = isset($in->parent_sel_state) ? $in->parent_sel_state : null;
    if ($in->control_id === 'gc_pick' || $in->control_id === 'gc_info')
    {
        if (!$live)
            return mel_list_gone($in);
        // An empty list (mel_gc_src): no row to play or to show.
        if (!$st['rows'])
            return null;
        $lv = mel_gc_lv($st);
        list($sel, $top) = mel_gc_pos($st, $raw);
        if ($in->control_id === 'gc_info' && isset($in->i))
        {
            $i = is_string($in->i) && preg_match('/^[0-9]{1,3}$/D', $in->i) ? intval($in->i) : -1;
            if (!isset($st['rows'][$i]))
            {
                mel_log('info: menu of no live row');
                return mel_error('err_list_expired');
            }
            if ($i !== mel_gc_row_of($lv, $sel))
                list($sel, $top) = mel_gc_cursor(mel_gc_line_of($lv, $i), $lv['l']);
        }
        Mel::$state['gc'] = array($sel, $top);
        $gi = mel_gc_group_of($lv, $sel);
        if ($gi >= 0)
            return $in->control_id === 'gc_pick' ? mel_gc_fold($st, $lv, $gi) : null;
        $row = mel_gc_row_of($lv, $sel);
        if ($in->control_id === 'gc_info')
            return mel_info_open($st, $row);
        // A new start: the main Debrid again, not one of "Via <service>" before. mel_start_new forgets Mel::$alt,
        // Mel::$via and Mel::$fb of the start before; its other call is in mel_play_action (main.php).
        mel_start_new();
        // A release chosen: from the place of the latest record of the movie or episode (mel_place).
        $r = $st['rows'][$row];
        // A P2P stream (no URL, infoHash only): through TorrServer.
        if (mel_is_p2p($r))
        {
            list($scr) = mel_gc_scr_live(Mel::$state, $raw);
            return mel_ts_open(Mel::$state, $row, mel_place($st, mel_row_rel($r)), $st['rid'], $scr);
        }
        $a = mel_play($st, $r, mel_place($st, mel_row_rel($r)), null, false, null, $st['rid']);
        if ($a[GuiAction::handler_string_id] === PLUGIN_VOD_PLAY_ACTION_ID)
            mel_playing($st['rid'], Mel::$state, $row);
        return $a;
    }

    // The arrows of a list gone: the window "Список устарел", as ENTER (the owner 13.12.2026).
    if (!$live)
        return mel_list_gone_key($in);
    $key = mel_gc_key($in);
    if ($key === null)
        return null;
    $lv = mel_gc_lv($st);
    $n = $lv['l'];
    list($sel, $top) = mel_gc_pos($st, $raw);
    list($nsel, $ntop) = mel_gc_step($sel, $top, $n, $key);
    Mel::$state['gc'] = array($nsel, $ntop);
    if ($nsel === $sel)
        return null;

    $tt = mel_gc_text(mel_gc_lang($st));
    $cols = mel_gc_cols_st($st);
    $prog = isset($st['gc_prog']) ? $st['gc_prog'] : array();
    // The window of lines follows the top, the focus brightness moves with the line (mel_gc_cursor_changes).
    $ch = mel_gc_cursor_changes($sel, $top, $nsel, $ntop, $n, mel_gc_line_mk($st, $lv, $tt, $cols, $prog));
    $ch[] = mel_gc_kids_change(mel_gc_card_group(mel_gc_line_box($st, $lv, $nsel)), 'card');
    // Other hints (mel_gc_hints: to the group or off it, "Сведения" goes or comes back) - the hint line anew, its
    // counter too, the place of the page alone; else the counter.
    $cnt = mel_gc_line_counter($lv, $nsel);
    $hint = mel_gc_hints($st, $lv, $tt, $nsel);
    if ($hint !== mel_gc_hints($st, $lv, $tt, $sel))
    {
        $foot = mel_gc_places(array(MEL_GC_FOOT => mel_gc_foot($hint, $cnt)));
        $id = MelKit::place_id(MEL_GC_PAGE, MEL_GC_FOOT);
        $ch[] = mel_gc_kids_change($foot, $id);
    }
    else
        $ch[] = mel_gc_kids_change($cnt, 'counter');
    return mel_gc_changes_act($ch, $nsel, $ntop);
}
