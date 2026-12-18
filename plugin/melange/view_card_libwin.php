<?php
// The window of the copies on the disk W2 over the own card (spec §8.1-§8.3): its open over the screen of the card
// (mel_lib_win_open, "· сейчас" mel_lib_win_cur; of "Continue" of the native over the own card it opens by
// mel_lib_win_card of deep_link.php), its components (mel_lib_win_defs), its keys (mel_lib_win_input), the paths of
// its lines (mel_lib_win_paths: P1 by mel_lib_tails, mel_lib_common_len; mel_lib_cut_mid). Split out of
// view_card_lib.php (the line "С диска" and the plates of a copy there).
// Needs view_card_lib.php (mel_lib_copy_parts, mel_lib_plate_ids, mel_oc_lib_cur),
// library.php (mel_lib_se), view_card.php (MelOc, mel_oc_scr), view_card_series.php (mel_oc_ep, mel_oc_prog), kit.php
// (MelKit::pick, pick_text_w), kit_ovl.php, gcomps.php, playback_lib.php (mel_lib_place, mel_lib_ep_cid, mel_lib_ep_ctx),
// playback.php (mel_se), continue.php (mel_cp_badge), view_catalog.php (mel_catv_ui_lang), main.php.
// PHP 5.3.6, firmware API only. Types in the PHPDoc: phpstan-types.neon of the repository.

// The list of the window of the copies (MelKit::pick_list): the window MEL_K_DIALOG_W wide, a line MEL_K_DIALOG_ROW_H
// high.
/**
 * @return MelKitList
 */
function mel_lib_win_list()
{
    return MelKit::pick_list(MEL_K_DIALOG_W, MEL_K_DIALOG_ROW_H);
}

// The path of a line of the window of the copies (W2, spec §8.2): its text WIN_PATH_PX, its width WIN_PATH_W at most -
// the text of a line of MelKit::pick (pick_text_w).
define('MEL_LIB_WIN_PATH_PX', MEL_K_PX_CAPTION);
define('MEL_LIB_WIN_PATH_W', MelKit::pick_text_w(mel_lib_win_list()));

// The length of the common start of two paths, whole parts only (PathUtils::get_common_path_prefix_len of the shell).
/**
 * @param string $a
 * @param string $b
 * @return int
 */
function mel_lib_prefix_len($a, $b)
{
    $la = strlen($a);
    $lb = strlen($b);
    if ($la === 0 || $lb === 0 || $a[0] !== $b[0])
        return 0;
    $n = $a[0] === '/' ? 1 : 0;
    for (;;)
    {
        $na = strpos($a, '/', $n);
        $nb = strpos($b, '/', $n);
        if ($na === false || $na !== $nb || substr($a, $n, $na - $n) !== substr($b, $n, $nb - $n) ||
            $na + 1 >= $la || $na + 1 >= $lb)
            break;
        $n = $na + 1;
    }
    return $n;
}

// The length of the start of the paths the screen "Files" of the shell cuts off (PathUtils::get_common_file_prefix_len):
// their common start; of one path, all but its file and its folder.
/**
 * @param list<string> $paths
 * @return int
 */
function mel_lib_common_len($paths)
{
    if (!$paths)
        return 0;
    if (count($paths) === 1)
    {
        $p = $paths[0];
        $pos = strrpos($p, '/');
        if (!$pos)
            return 0;
        $pos = strrpos($p, '/', -(strlen($p) - $pos + 1));
        return $pos === false ? 0 : $pos + 1;
    }
    $n = mel_lib_prefix_len($paths[0], $paths[1]);
    for ($i = 2; $i < count($paths); $i++)
        $n = min($n, mel_lib_prefix_len($paths[0], $paths[$i]));
    return $n;
}

// The tails of the paths of copies $copies by their cid (P1, as the screen "Files" of the shell shows them): of a movie
// its path, of an episode ($series) the folder of its pack (dir) - the copies in one folder of the library without the
// start of the folders common to them all (mel_lib_common_len), in several "<caption of its folder>/<path>"; nothing
// left (an episode at the root of its folder of the library): the caption alone.
/**
 * @param list<MelLibCopy> $copies
 * @param bool $series
 * @return array<string, string>
 */
function mel_lib_tails($copies, $series)
{
    $folders = array();
    $paths = array();
    foreach ($copies as $c)
    {
        $folders[$c['folder']] = 1;
        $p = $series ? $c['dir'] : $c['path'];
        if (!in_array($p, $paths, true))
            $paths[] = $p;
    }
    $n = count($folders) > 1 ? -1 : mel_lib_common_len($paths);
    $out = array();
    foreach ($copies as $c)
    {
        $p = $series ? $c['dir'] : $c['path'];
        $t = $n >= 0 ? strval(substr($p, $n)) : ($p === '' ? '' : $c['caption'] . '/' . $p);
        $out[$c['cid']] = $t === '' ? $c['caption'] : $t;
    }
    return $out;
}

// The paths of the lines of the window of copies $copies (of the episodes of a series: $series) by cid: their tails
// (mel_lib_tails) cut in the middle to the width of the window (mel_lib_cut_mid).
/**
 * @param list<MelLibCopy> $copies
 * @param bool $series
 * @return array<string, string>
 */
function mel_lib_win_paths($copies, $series)
{
    $out = array();
    foreach (mel_lib_tails($copies, $series) as $cid => $t)
        $out[$cid] = mel_lib_cut_mid($t, MEL_LIB_WIN_PATH_PX, MEL_LIB_WIN_PATH_W);
    return $out;
}

// Path $s at $px (the font of the kit, MelKit::w) wider than $w cut in the middle: its start up to the first "/" (its
// folder) kept, "…", then of its end as much as fits (mock_library_v4.py cut_mid); no "/" - "…" and the end. A start
// to the first "/" wider than half of $w (with "…"): no start kept by "/" - of the start as much as fits half of $w, "…",
// of the end the rest. Never wider than $w. Not wider: as it is. $no_head: no start kept by "/" either - half of $w of
// the start, "…", the end (a file name alone: its title and its end both seen, the window of the files).
/**
 * @param string $s
 * @param int $px
 * @param int $w
 * @param bool $no_head
 * @return string
 */
function mel_lib_cut_mid($s, $px, $w, $no_head = false)
{
    $s = preg_match('//u', $s) ? $s : mel_utf8($s);
    if (MelKit::w($s, $px) <= $w)
        return $s;
    $i = strpos($s, '/');
    $head = $i === false ? '' : substr($s, 0, $i + 1);
    // The width of a line is the sum of those of its glyphs (MelKit::w): the start grows from its first one, the end
    // from its last one.
    if ($no_head || MelKit::w($head . '…', $px) * 2 > $w)
    {
        $half = intval(($w - MelKit::w('…', $px)) / 2);
        $head = '';
        foreach (preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: array() as $ch)
        {
            $cw = MelKit::w($ch, $px);
            if ($cw > $half)
                break;
            $half -= $cw;
            $head .= $ch;
        }
    }
    $left = $w - MelKit::w($head . '…', $px);
    $chars = preg_split('//u', strval(substr($s, strlen($head))), -1, PREG_SPLIT_NO_EMPTY) ?: array();
    $tail = '';
    for ($k = count($chars) - 1; $k >= 0; $k--)
    {
        $cw = MelKit::w($chars[$k], $px);
        if ($cw > $left)
            break;
        $left -= $cw;
        $tail = $chars[$k] . $tail;
    }
    return $head . '…' . $tail;
}

// Folder $dir (folders with "/" between them: dir of a line of the window «Файлы на диске») at $px (the font of the
// kit, MelKit::w) to show $w wide, the first that fits: whole; its first folder, "/…/", its last one (three folders or
// more); "…/" and its last one; its last one cut in the middle (mel_lib_cut_mid, no_head). The last folder is the one
// that tells the groups apart (a season, Extras, the year of a release). The heads of the groups and the folder of the
// top line in the facts of that window (owner 18.12.2026, D).
/**
 * @param string $dir
 * @param int $px
 * @param int $w
 * @return string
 */
function mel_lib_dir_label($dir, $px, $w)
{
    if (MelKit::w($dir, $px) <= $w)
        return $dir;
    $p = strrpos($dir, '/');
    if ($p === false)
        return mel_lib_cut_mid($dir, $px, $w, true);
    $last = strval(substr($dir, $p + 1));
    $q = intval(strpos($dir, '/'));
    $s = substr($dir, 0, $q) . "/\xE2\x80\xA6/" . $last;
    if ($q < $p && MelKit::w($s, $px) <= $w)
        return $s;
    $s = "\xE2\x80\xA6/" . $last;
    if (MelKit::w($s, $px) <= $w)
        return $s;
    return mel_lib_cut_mid($last, $px, $w, true);
}

// --- The window of the copies W2 (spec §8.1, §8.3; L1 of round c7, owner 04.12.2026) over the own card, in the overlay
// of its screen (kit_ovl.php): the window of the kit MelKit::pick (the shade dim_strong) - the title lib_win_title, of
// an episode its facts «<series> · S1 E3 · <title of the episode>», the lines of the copies (at most WIN_VIS shown,
// they scroll with the cursor), the hint under them.
define('MEL_LIB_WIN_VIS', 5);
// The prefix of the ids of the window: lw_dim, lw_win, lw_list, lw_rows, lw_r<i> (a line).
define('MEL_LIB_WIN', 'lw');

// The part played of the movie of the history H $hid begun, not watched (the badge of the history, mel_cp_badge: of the
// movie, not its next one), 0 none: the bar of its current copy in the window of the copies and in the window of the
// files (view_card_files.php).
/**
 * @param string $hid
 * @return float
 */
function mel_oc_movie_share($hid)
{
    $b = mel_cp_badge($hid, 'movie');
    return $b && !$b['watched'] && !$b['next'] && $b['e'] < 0 && $b['len'] > 0 ? min(1.0, $b['pos'] / $b['len']) : 0.0;
}

// The copy "· сейчас" of the window of the copies $copies of card $key (spec §8.3): of a movie the copy of the latest
// record of a copy of the card (mel_oc_lib_cur); of episode $s, $e the copy OK plays (решение лида 5 (а): of the folder
// it plays from) - the rule of OK of its copies on the screen (mel_lib_ep_cid of mel_lib_ep_ctx, no $auto), not lib_cur
// (the best of $auto): OK of no copy to take gives the window (the series never watched from the disk, no record and
// no F to go by) - none then. Not among $copies, no card shown: '' (none; the cursor on the first line).
/**
 * @param string $key
 * @param list<MelLibCopy> $copies
 * @param int $s
 * @param int $e
 * @return string
 */
function mel_lib_win_cur($key, $copies, $s = -1, $e = -1)
{
    if (!isset(MelOc::$cards[$key]['nav']))
        return '';
    $l = MelOc::$cards[$key]['nav'];
    if ($e < 1)
    {
        $cp = mel_oc_lib_cur($copies, $l['hid']);
        return $cp ? $cp['cid'] : '';
    }
    $se = mel_lib_se($s, $e);
    list($cid) = mel_lib_ep_cid(isset($l['lib_eps'][$se]) ? $l['lib_eps'][$se] : $copies,
        mel_lib_ep_ctx($l['hid'], $l['lib_y']), $se, false);
    foreach ($copies as $cp)
    {
        if ($cp['cid'] === $cid)
            return $cid;
    }
    return '';
}

// Open over the screen of card $key (its record mel_oc_scr: only so) the window of the copies $copies (2+, the best
// first) of its movie, of episode $s, $e of its series ($e >= 1), in mode $mode (first: the first "Смотреть"; menu: MENU
// "Копия на диске…"); the copy "· сейчас" by mel_lib_win_cur ($cur null; a cid or '' none - only the tests of the
// scroll give it): the cursor on it, else on the first line. A window to open by the first tick (lw_auto of "Continue",
// mel_lib_win_card) is off then: this one is it, it does not come again after its RETURN or the player.
// The bar of the line "сейчас" and the hint: of an episode the progress of its still (nav prog, mel_oc_prog), the hint
// lib_win_series; of a movie the progress of the line of its history (mel_cp_badge, as mel_oc_hist_badge), the hint of mode
// first lib_win_first, of menu the place the start of a copy takes (mel_lib_place, as mel_oc_lib_start): "Продолжит с
// того же места — 0:47:28" (lib_win_place), none (not begun or watched) lib_win_first. The facts under the title, of an
// episode only: «<the title of the card> · S1 E3 · <the title of the episode>», a part '' left out (no title of the
// episode: no dot after E3). No record of the screen: null.
/**
 * @param string $key
 * @param list<MelLibCopy> $copies
 * @param 'first'|'menu' $mode
 * @param int $s
 * @param int $e
 * @param string|null $cur
 * @return MelAction|null
 */
function mel_lib_win_open($key, $copies, $mode, $s = -1, $e = -1, $cur = null)
{
    $scr = mel_oc_scr($key);
    if (!$scr || !$copies || !isset(MelOc::$cards[$key]['nav']))
    {
        mel_log("card: own $key: the window of the copies not opened (" . (!$scr ? 'no screen' : 'no copies') . ')');
        return null;
    }
    unset(MelOc::$cards[$key]['lw_auto']);
    if ($cur === null)
        $cur = mel_lib_win_cur($key, $copies, $s, $e);
    $c = MelOc::$cards[$key];
    $l = $c['nav'];
    $at = 0;
    foreach ($copies as $i => $cp)
    {
        if ($cp['cid'] === $cur)
            $at = $i;
    }
    $share = 0.0;
    $foot = mel_tr($c['ui'], 'lib_win_first');
    $facts = '';
    if ($e >= 1)
    {
        $x = mel_oc_ep($c, $s, $e);
        $pr = $x ? mel_oc_prog($c, $l['prog'], $x) : null;
        if ($pr && !$pr[2] && $pr[1] > 0)
            $share = min(1.0, $pr[0] / $pr[1]);
        $foot = mel_tr($c['ui'], 'lib_win_series');
        $facts = implode(' · ', array_filter(array(mel_clean($c['tile']['name']), mel_se($s, $e),
            $x ? mel_clean($x['title']) : ''), 'strlen'));
    }
    else
    {
        $share = mel_oc_movie_share($l['hid']);
        if ($mode === 'menu')
        {
            list(, , $pos) = mel_lib_place($l['hid'], $copies, '');
            if ($pos > 0)
                $foot = str_replace('{time}', sprintf('%d:%02d:%02d', $pos / 3600, $pos / 60 % 60, $pos % 60),
                    mel_tr($c['ui'], 'lib_win_place'));
        }
    }
    $lw = array('copies' => $copies, 'at' => $at, 'mode' => $mode, 's' => $e >= 1 ? $s : -1, 'e' => $e >= 1 ? $e : -1,
        'cur' => $cur, 'top' => max(0, $at - MEL_LIB_WIN_VIS + 1), 'share' => $cur !== '' ? $share : 0.0,
        'facts' => $facts, 'foot' => $foot);
    mel_log("card: own $key: the window of " . count($copies) . " copies ($mode" . ($e >= 1 ? ", S{$s}E{$e}" : '') .
        ')' . ($cur !== '' ? ', the current one at ' . ($at + 1) : ''));
    return mel_ovl_open($scr, array('lw' => $lw), mel_ovl_pick_map('lw_key', $key), mel_lib_win_defs($lw, $c['ui']));
}

// The components of window $lw in language $lang, the children of the slot of the overlay: the shade lw_dim and the
// window lw_win of MelKit::pick - its lines (mel_lib_win_line) from line top, WIN_VIS of them at most shown.
/**
 * @param MelLibWin $lw
 * @param string $lang
 * @return list<MelGcComp>
 */
function mel_lib_win_defs($lw, $lang)
{
    $w = MelKit::pick(mel_lib_win_v($lw, $lang));
    return $w['defs'];
}

// Window $lw in language $lang as MelKit::pick takes it (mel_lib_win_defs) and mel_ovl_pick_moved redraws a step of it
// (mel_lib_win_key): line k - mel_lib_win_line; no scroll bar, no «N из M»: its foot is its hint.
/**
 * @param MelLibWin $lw
 * @param string $lang
 * @return MelKitPick
 */
function mel_lib_win_v($lw, $lang)
{
    $paths = mel_lib_win_paths($lw['copies'], $lw['e'] >= 1);
    return array('id' => MEL_LIB_WIN, 'dim' => 'dim_strong', 'title' => mel_tr($lang, 'lib_win_title'),
        'facts' => $lw['facts'], 'n' => count($lw['copies']), 'line' => function ($k) use ($lw, $paths, $lang)
        {
            return mel_lib_win_line($lw, $k, $paths, $lang);
        }, 'top' => $lw['top'], 'vis' => MEL_LIB_WIN_VIS, 'list' => mel_lib_win_list(), 'bar' => false,
        'foot' => $lw['foot']);
}

// Line $i of window $lw (the copy $lw['copies'][$i], its path of $paths by cid) in language $lang, a line of
// MelKit::pick (pick_line): on top its plates b2 (mel_lib_copy_parts, mel_lib_plate_ids: the plate of the channels after
// the audio; MEL_K_PLATE_GAP apart) - none of them, «Качество не распознано» (lib_win_unknown, text 3) -, "· сейчас" of
// the current one (lib_win_now; the rhythm m from the glyph of the last plate, xs after the text) and the size at the
// right, MEL_K_PX_ROW, text 2 (owner 20.11.2026: 30 px); under them the path P1 (MEL_LIB_WIN_PATH_PX, text 3); the
// focus - the plate of the line, its texts on_accent; the line of the current one - the bar of its progress.
/**
 * @param MelLibWin $lw
 * @param int $i
 * @param array<string, string> $paths
 * @param string $lang
 * @return MelKitItem
 */
function mel_lib_win_line($lw, $i, $paths, $lang)
{
    $cp = $lw['copies'][$i];
    $on = $i === $lw['at'];
    $now = $cp['cid'] === $lw['cur'];
    $fg2 = $on ? MEL_K_C_ON_ACCENT : MEL_K_C_TEXT2;
    $parts = mel_lib_copy_parts($cp, $lang);
    $items = array();
    $gaps = array();
    foreach (mel_lib_plate_ids($parts) as $id)
    {
        $b = MelKit::b2($id);
        if ($b['defs'])
        {
            $items[] = $b;
            $gaps[] = MEL_K_PLATE_GAP;
        }
    }
    if ($items)
    {
        array_pop($gaps);
        $gaps[] = MEL_K_GAP_M - MEL_K_PLATE_PAD;
    }
    else
    {
        $items[] = MelKit::text(mel_tr($lang, 'lib_win_unknown'), MEL_K_PX_ROW, $on ? MEL_K_C_ON_ACCENT : MEL_K_C_TEXT3);
        $gaps[] = 'xs';
    }
    if ($now)
        $items[] = MelKit::text("\xC2\xB7 " . mel_tr($lang, 'lib_win_now'), MEL_K_PX_ROW, $fg2);
    else
        array_pop($gaps);
    $items[] = MelKit::spring();
    if ($parts['size'] !== '')
    {
        $gaps[] = 'm';
        $items[] = MelKit::text($parts['size'], MEL_K_PX_ROW, $fg2);
    }
    $top = MelKit::row($items, $gaps, 'lw top', array('w' => MEL_LIB_WIN_PATH_W));
    $path = MelKit::text(isset($paths[$cp['cid']]) ? $paths[$cp['cid']] : '', MEL_LIB_WIN_PATH_PX,
        $on ? MEL_K_C_ON_ACCENT : MEL_K_C_TEXT3, array('w' => MEL_LIB_WIN_PATH_W));
    return MelKit::pick_line($top, $path, $on, $now ? $lw['share'] : 0, mel_lib_win_list());
}

// lw_key: a key of the open window of the copies. A stale screen: close_and_run (mel_ovl_stale). A live one with no
// window (a key that came after the close, before its map was applied): none. Else mel_lib_win_key.
/**
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_lib_win_input($in)
{
    $a = mel_ovl_stale($in);
    if ($a)
        return $a;
    if (!mel_ovl_shown('lw'))
    {
        mel_log('card: the window of the copies: a key after the close, none');
        return null;
    }
    return mel_lib_win_key(isset($in->k) && is_string($in->k) ? $in->k : '');
}

// Key $k of the open window of the copies (MelOvl::$st['lw']) -> the reply, null for none:
//   up, down  the cursor a line, to the first and the last (no wrap); the lines scroll with it, WIN_VIS shown
//             (mel_ovl_pick_moved: the two lines redrawn by their children, lw_rows moved when it scrolls, the lines of
//             the window of lines in and out);
//   enter     the close, then card_lib_copy of the card (k: the id of the copy, from: the mode; of an episode s, e) -
//             the card plays it (mel_oc_lib_input);
//   return    the close, nothing played.
/**
 * @param string $k
 * @return MelAction|null
 */
function mel_lib_win_key($k)
{
    $st = mel_ovl_st();
    if (!$st || !isset($st['lw']))
        return null;
    $lw = $st['lw'];
    $owner = $st['scr']['owner'];
    if ($k === 'return')
    {
        mel_log("card: own $owner: the window of the copies closed, nothing played");
        return mel_ovl_close();
    }
    if ($k === 'enter')
    {
        $cp = $lw['copies'][$lw['at']];
        $p = array('c' => $owner, 'k' => $cp['cid'], 'from' => $lw['mode']);
        if ($lw['e'] >= 1)
            $p += array('s' => strval($lw['s']), 'e' => strval($lw['e']));
        mel_log("card: own $owner: the copy at " . ($lw['at'] + 1) . ' of the window of the copies');
        return mel_ovl_close(mel_input('card_lib_copy', $p));
    }
    $s = mel_ovl_pick_step($lw['at'], $lw['top'], count($lw['copies']), MEL_LIB_WIN_VIS, $k);
    if ($s === null)
        return null;
    $was = $lw;
    list($lw['at'], $lw['top']) = $s;
    $st['lw'] = $lw;
    mel_ovl_set($st);
    $lang = isset(MelOc::$cards[$owner]) ? MelOc::$cards[$owner]['ui'] : mel_catv_ui_lang();
    return mel_ovl_change(mel_ovl_pick_moved(mel_lib_win_v($lw, $lang), $was, $lw['at']), $st['scr']['sel']);
}
