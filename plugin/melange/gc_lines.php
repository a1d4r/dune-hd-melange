<?php
// The lines of the list screen of releases (view_gcomps.php): its rows of the group "Не подтверждены" (mel_row_part
// 0: of the tier and those not of the film) first, a line of their group and their rows under it when unfolded, then
// the rows of the main list; the row of a line, the line of a row, the line a list opens on, the cursor of a list and
// the state of a list put in; the text of the field "Сверка" of a row of the tier (mel_tier_text). Pure functions, no
// drawing: the screen (view_gcomps.php), its keys and its pages.
// Required by main.php before view_gcomps.php. PHP 5.3.6, firmware API only.
// Types in the PHPDoc (MelGcLv): phpstan-types.neon of the repository.

// --- The group "Не подтверждены": the lines of the screen over the rows.
// "tier" in the names of the screen and the state (tier_open, mel_gc_tier_count, MelGcLv['t'], $tt['tier_*']) is this
// group, mel_row_part 0: the rows of the tier and those not of the film (nm) alike; mel_row_tier($r) of a row is the
// mark of the server only.

// Whether lines $lv (mel_gc_lv) have no row of the main list (the rows of the group only, none at all too): the group
// is then always unfolded (mel_gc_lv), ENTER on its line does nothing (mel_gc_fold), its card names no hint
// (mel_gc_group_box) and no rule stands under it (mel_gc_rules). t <= n: the loop of mel_gc_lv stops at n.
/**
 * @param MelGcLv $lv
 * @return bool
 */
function mel_gc_fixed($lv)
{
    return $lv['t'] === $lv['n'];
}

// The lines of list $st: its rows of the group come first (mel_row_part 0: of the tier and those not of the film;
// mel_rows_sort), so their number is enough; with one the first line is that of their group, its rows under it when it
// is unfolded, then the rows of the main list. Unfolded: 'tier_open' of the state (ENTER on the line of the group,
// mel_gc_put_cursor of a row of it); always without a row of the main list (mel_gc_fixed). -> array(t: rows of the
// group, o: unfolded, n: rows, l: lines).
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
    $lv = array('t' => $t, 'o' => false, 'n' => $n, 'l' => $n);
    $lv['o'] = $t > 0 && (mel_gc_fixed($lv) || !empty($st['tier_open']));
    $lv['l'] = $t === 0 ? $n : 1 + ($lv['o'] ? $n : $n - $t);
    return $lv;
}

// The row of $st['rows'] of line $j of lines $lv (mel_gc_lv), -1 the line of the group or none.
/**
 * @param MelGcLv $lv
 * @param int $j
 * @return int
 */
function mel_gc_row_of($lv, $j)
{
    if ($lv['t'] === 0)
        return $j >= 0 && $j < $lv['n'] ? $j : -1;
    if ($j <= 0 || $j >= $lv['l'])
        return -1;
    return $lv['o'] ? $j - 1 : $lv['t'] + $j - 1;
}

// The line of row $i of lines $lv; a row of the group folded: the line of the group.
/**
 * @param MelGcLv $lv
 * @param int $i
 * @return int
 */
function mel_gc_line_of($lv, $i)
{
    if ($lv['t'] === 0)
        return $i;
    if ($lv['o'])
        return $i + 1;
    return $i < $lv['t'] ? 0 : $i - $lv['t'] + 1;
}

// Whether line $j of lines $lv (mel_gc_lv) is that of the group.
/**
 * @param MelGcLv $lv
 * @param int $j
 * @return bool
 */
function mel_gc_on_group($lv, $j)
{
    return $lv['t'] > 0 && $j === 0;
}

// The line a list of lines $lv opens on: the first row of the main list (the group folded above it, or unfolded:
// after its rows); none (mel_gc_fixed): the first row of the group (unfolded, the line under it); no group: the first
// line.
/**
 * @param MelGcLv $lv
 * @return int
 */
function mel_gc_first($lv)
{
    return mel_gc_line_of($lv, mel_gc_fixed($lv) ? 0 : $lv['t']);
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

// List state $st put in with row $sel of $st['rows'] selected (mel_finish, mel_relist): a row of the group folded
// unfolds it ('tier_open'); -1 (or no such row): the line the list opens on (mel_gc_first). $was: the list it replaces
// (of the same title: another episode, the request anew, the sort), its group folded or not taken over first, before
// the lines are counted; null: none (a list opened anew, its own flag). The cursor on its line as mel_gc_cursor, and
// its first view ignores the shell's sel_state.
/**
 * @param MelState $st
 * @param int $sel
 * @param MelState|null $was
 * @return MelState
 */
function mel_gc_put_cursor($st, $sel, $was)
{
    if ($was !== null)
        $st['tier_open'] = !empty($was['tier_open']);
    $lv = mel_gc_lv($st);
    if ($sel >= 0 && $sel < $lv['t'] && !$lv['o'])
    {
        $st['tier_open'] = true;
        $lv = mel_gc_lv($st);
    }
    $st['gc'] = mel_gc_cursor($sel >= 0 && $sel < $lv['n'] ? mel_gc_line_of($lv, $sel) : mel_gc_first($lv), $lv['l']);
    $st['gc_new'] = true;
    return $st;
}

// The text of the field "Сверка" of a row of the tier: its reason $why (mel_tier_why) for a
// series ($series) or a film, in the language $lang. The years when the server gave both
// (the years of a series as "2022–2024"); "date" and "dub" by the series too; "part" with the title of
// the other part in the language of the screen (in Russian the Russian one, none - the English one), no
// title - without it; a code Melange does not know: the general text.
/**
 * @param MelTierWhy $why
 * @param bool $series
 * @param string $lang
 * @return string
 */
function mel_tier_text($why, $series, $lang)
{
    $c = $why['code'];
    $d = $why['data'];
    if ($c === 'year' && isset($d['ry'], $d['ty']))
        return str_replace(array('{r}', '{t}'), array(strval($d['ry']), $d['ty'] .
            (isset($d['te']) && $d['te'] > $d['ty'] ? '–' . $d['te'] : '')),
            mel_tr($lang, $series ? 'tier_why_year_series' : 'tier_why_year_film'));
    if ($c === 'date' || $c === 'dub')
        return mel_tr($lang, "tier_why_$c" . ($series ? '_series' : ''));
    if ($c === 'part')
    {
        $ru = isset($d['ru']) ? $d['ru'] : '';
        $en = isset($d['en']) ? $d['en'] : '';
        $p = $lang === 'ru' && $ru !== '' ? $ru : $en;
        return $p !== '' ? str_replace('{p}', $p, mel_tr($lang, 'tier_why_part')) : mel_tr($lang, 'tier_why_part_none');
    }
    return mel_tr($lang, in_array($c, array('year', 'title', 'pack', 'name'), true) ? "tier_why_$c" : 'tier_why_other');
}
