<?php
// The window «Файлы на диске» over the own card (owner 17.12.2026, the window of the kit MelKit::pick, as «Трейлеры»):
// the item of «Действия» (card_lib_files) whenever the title has a record in the index in a folder Melange plays now
// (mel_lib_title_has), the window of all its files on the disk (mel_lib_title_files: read anew at the open), one line a
// file: the check "watched" in a column at the left (the column only when a line has one), the plate of its quality,
// its file name (cut in the middle), «S1 E3» of a file of an episode of the card, its size; the bar of the progress
// under the line of an episode begun and of the current copy of the movie begun. The files in several folders: in
// groups, a group the files in a row of one folder, a head before each (the folder, no focus: the cursor skips it;
// owner 18.12.2026, D). ENTER on a line: a file of an episode of the card plays as that episode (card_lib_copy of its copy: the
// history, «Продолжить», the playlist, the markers, the next ones of its folder), a copy of the movie of the card as
// that copy; any other file (a bonus, a file of no number, a movie file on the card of a series) alone, from its start,
// not linked to the card (card_lib_file of its copy: no recent_uid). RETURN: the close, the card as it was.
// Needs library.php (mel_lib_title_has, mel_lib_title_files, mel_lib_start, mel_lib_se, mel_lib_copies_reg,
// mel_lib_storage_name, mel_lib_source_nf, MelLib), playback_lib.php (mel_lib_play, mel_lib_gone), view_card.php
// (mel_oc_scr_of, mel_oc_strip_on, mel_oc_watch_in), view_card_lib.php (mel_lib_copy_parts, mel_oc_lib_ep_cur,
// mel_oc_lib_cur), continue.php (mel_cp_badge), view_card_libwin.php (mel_lib_tails, mel_lib_cut_mid,
// mel_oc_movie_share), view_card_series.php (mel_oc_ep, mel_oc_prog, mel_oc_def_e), kit_win.php (MelKit::pick,
// MelKit::pick_head, MelKit::pick_head_w), kit_ovl.php (mel_ovl_pick_step, mel_ovl_pick_moved, mel_ovl_pick_of),
// view_gcomps.php (mel_gc_plural), kit_tokens.php (MEL_K_CHECK_W), torrserver.php (mel_ts_basename, mel_ts_dirname),
// main.php (mel_log), dialogs.php (mel_input), common.php (mel_tr), play_action.php (mel_movie).
// PHP 5.3.6, firmware API only. Types in the PHPDoc (MelCfItem, MelCfWin): phpstan-types.neon of the repository.

// The prefix of the ids of the window: cf_dim, cf_win, cf_facts, cf_list, cf_rows, cf_r<k> (a line of the list),
// cf_rule<k> (the rule over a head), cf_thumb, cf_foot.
define('MEL_CF_WIN', 'cf');
// The lines of the list shown (the heads of the groups too); more scroll with the cursor, the scroll bar and «N из M»
// under them.
define('MEL_CF_WIN_VIS', 10);

// The item «Файлы на диске» of «Действия» of card $c ($key) at place $pos of layout $l, after «Копия на диске»: a movie
// or a series whose title (Y of the screen, else the card of the Dune) has a record in the index, of any kind, in a
// folder Melange plays a file of now (mel_lib_title_has: no read of the index); none on a strip of posters or of the
// cast.
/**
 * @param string $key
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param MelOcPos $pos
 * @return list<MelKpItem>
 */
function mel_cf_menu_items($key, $c, $l, $pos)
{
    $type = $c['tile']['type'];
    if (($type !== 'movie' && $type !== 'series') || mel_oc_strip_on($l, $pos) !== '' ||
        !mel_lib_title_has($l['lib_y'], $c['dune']))
        return array();
    return array(array('id' => 'lib_files', 'label' => mel_tr($c['ui'], 'lib_files_menu'), 'icon' => 'k_icon_hard-drive',
        'act' => mel_input('card_lib_files', array('c' => $key))));
}

// The lines of the window of card $c ($key) of layout $l: all the files of its title on the disk (mel_lib_title_files of
// Y of the layout and of its card of the Dune; their order), each a MelCfItem:
//   f      the file (MelLibCopy);
//   kind   ep - a file of an episode of the card (its hash among the copies of lib_eps of the layout - the invariant of
//          the numberings - but those not confirmed of an episode with a confirmed one, mel_lib_copies_reg: hidden
//          from the card, decision 6 of the owner; such a file, by its id, is one of file even of the hash of a
//          confirmed one - a mirror in another folder), movie - of the movie of a movie card (among lib), file - any
//          other;
//   s, e   the episode of ep (-1 else);
//   k      the id of the copy OK plays: of ep and movie the copy of the card of that id, else of that hash (one of
//          mirrors), of file its own;
//   done   ep watched (mel_oc_prog of the history of the card, prog of the layout), movie - the movie watched; share -
//          ep begun, not watched: the part played (0 none); movie - only the current copy (mel_oc_lib_cur: of the latest
//          record of a copy) of the movie begun: as the window of the copies (mel_oc_movie_share);
//   dir    its folder to show when the files are in several (the head of its group): mel_cf_win_dirs.
// Logged: the count.
/**
 * @param string $key
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @return list<MelCfItem>
 */
function mel_cf_win_items($key, $c, $l)
{
    $files = mel_lib_title_files($l['lib_y'], $c['dune']);
    // hash => the copies of the card of it: kind (ep, movie), s, e (-1 of the movie), cids - the ids of the copies of
    // that hash of that episode, first - the first of them. An episode before the movie. $alt: the ids of the copies
    // not confirmed (alt) of the episodes, none of them a confirmed copy.
    $card = array();
    $alt = array();
    foreach ($l['lib_eps'] as $se => $copies)
    {
        list($s, $e) = array_map('intval', explode(':', strval($se)));
        foreach ($copies as $cp)
        {
            if (!empty($cp['alt']))
                $alt[$cp['cid']] = 1;
        }
        foreach (mel_lib_copies_reg($copies) as $cp)
        {
            $h = $cp['hash'];
            if (!isset($card[$h]))
                $card[$h] = array('kind' => 'ep', 's' => $s, 'e' => $e, 'cids' => array(), 'first' => $cp['cid']);
            if ($card[$h]['s'] === $s && $card[$h]['e'] === $e)
                $card[$h]['cids'][$cp['cid']] = 1;
        }
    }
    $movie = $c['tile']['type'] === 'movie' && $l['lib'];
    foreach ($movie ? $l['lib'] : array() as $cp)
    {
        $h = $cp['hash'];
        if (!isset($card[$h]))
            $card[$h] = array('kind' => 'movie', 's' => -1, 'e' => -1, 'cids' => array(), 'first' => $cp['cid']);
        if ($card[$h]['kind'] === 'movie')
            $card[$h]['cids'][$cp['cid']] = 1;
    }
    $mdone = false;
    $mshare = 0.0;
    $mcur = '';
    if ($movie)
    {
        $b = mel_cp_badge($l['hid'], 'movie');
        $mdone = $b && $b['watched'] && $b['e'] < 0;
        $mshare = mel_oc_movie_share($l['hid']);
        $cp = mel_oc_lib_cur($l['lib'], $l['hid']);
        $mcur = $cp ? $cp['cid'] : '';
    }
    foreach ($card as $x)
    {
        foreach (array_keys($x['cids']) as $cid)
            unset($alt[$cid]);
    }
    $dirs = mel_cf_win_dirs($files, $c['ui']);
    $out = array();
    foreach ($files as $f)
    {
        $kind = 'file';
        $s = $e = -1;
        $k = $f['cid'];
        if (isset($card[$f['hash']]) && !isset($alt[$k]))
        {
            $x = $card[$f['hash']];
            $kind = $x['kind'];
            $s = $x['s'];
            $e = $x['e'];
            $k = isset($x['cids'][$k]) ? $k : $x['first'];
        }
        $done = false;
        $share = 0.0;
        $ep = $kind === 'ep' ? mel_oc_ep($c, $s, $e) : null;
        $pr = $ep ? mel_oc_prog($c, $l['prog'], $ep) : null;
        if ($pr)
        {
            $done = $pr[2];
            $share = !$done && $pr[0] > 0 && $pr[1] > 0 ? min(1.0, $pr[0] / $pr[1]) : 0.0;
        }
        if ($kind === 'movie')
        {
            $done = $mdone;
            $share = $k === $mcur ? $mshare : 0.0;
        }
        $out[] = array('f' => $f, 'kind' => $kind, 's' => $s, 'e' => $e, 'k' => $k, 'done' => $done,
            'share' => (float) $share, 'dir' => $dirs[$f['folder'] . '|' . $f['dir']]);
    }
    $n = array('ep' => 0, 'movie' => 0, 'file' => 0);
    foreach ($out as $it)
        $n[$it['kind']]++;
    mel_log("card: own $key: files on the disk: " . count($out) . " ({$n['ep']} episodes, {$n['movie']} of the movie, " .
        "{$n['file']} alone)");
    return $out;
}

// The folders of files $files (mel_lib_title_files) to show, the heads of their groups -> "<folder>|<dir>" (a group:
// the folder of the index and the folder of the path) => its label: the folder of its paths less the start common to
// them all (mel_lib_tails: of the files in several folders of the index "<caption>/<dir>"), none left - the name of
// its folder, at the root of the folder of the library its caption. Two groups of one label told apart (reviewer
// 18.12.2026): of one folder of the index (a folder in the folder of the start of one name: "X", "X/X") - every label
// after the name of that root, "<root>/<label>"; of several (one caption and one dir) - those groups by their source:
// "<source>/<the path of the folder of the index>/<dir>" (mel_cf_win_src, in language $ui).
/**
 * @param list<MelLibCopy> $files
 * @param string $ui
 * @return array<string, string>
 */
function mel_cf_win_dirs($files, $ui)
{
    $tails = mel_lib_tails($files, false);
    $out = array();
    $by = array();
    $root = '';
    foreach ($files as $f)
    {
        $g = $f['folder'] . '|' . $f['dir'];
        if (isset($out[$g]))
            continue;
        $d = mel_ts_dirname($tails[$f['cid']]);
        if ($d === '')
            $root = $d = $f['dir'] !== '' ? mel_ts_basename($f['dir']) : $f['caption'];
        else
            $by[$g] = $d;
        $out[$g] = $d;
    }
    $n = array_count_values($out);
    if (count($n) === count($out))
        return $out;
    $folders = array();
    foreach ($files as $f)
        $folders[$f['folder']] = 1;
    if (count($folders) === 1)
    {
        foreach ($by as $g => $d)
            $out[$g] = "$root/$d";
        return $out;
    }
    foreach ($out as $g => $d)
    {
        if ($n[$d] > 1)
        {
            list($fid, $dir) = explode('|', $g, 2);
            $out[$g] = mel_cf_win_src($fid, $dir, $ui);
        }
    }
    return $out;
}

// The label of folder $dir of folder $fid of the index by its source (mel_cf_win_dirs: two folders of the index of
// one caption): the name of the source - of the internal memory lib_files_internal (in language $ui), of a network
// folder its name in the settings (none: its server and share), of a storage its name, else its source_id less its
// scheme - then the path of the folder of the index on it, then $dir, by "/".
/**
 * @param string $fid
 * @param string $dir
 * @param string $ui
 * @return string
 */
function mel_cf_win_src($fid, $dir, $ui)
{
    $folder = MelLib::$folders[$fid];
    $name = mel_lib_storage_name($folder);
    $nf = $name === null ? mel_lib_source_nf($folder, MelLib::$nfs) : null;
    if ($folder['source_id'] === MEL_LIB_SDCARD_SID)
        $name = mel_tr($ui, 'lib_files_internal');
    else if ($nf)
        $name = $nf['name'] !== '' ? $nf['name'] : trim($nf['server'] . '/' . trim($nf['dir'], '/'), '/');
    if ($name === null || $name === '')
        $name = strval(preg_replace('@^[a-z_]+://@', '', $folder['source_id']));
    $parts = array($name, trim($folder['path'], '/'), $dir);
    return implode('/', array_filter($parts, 'strlen'));
}

// card_lib_files of card $c ($key) at place $pos of layout $l: the files of its title read anew (mel_cf_win_items);
// some - the window of them over the screen of the card (by its record at that place, mel_oc_scr_of), the cursor on the
// file of the episode the card offers (mel_cf_win_at); none now - the message of a file gone (mel_cf_gone). The lines
// of its list (rows): the files in their order; in several folders (folder of the index and dir of the file) before
// each run of the files of one folder its head (heads: the line -> dir of that run; labels: the line -> its label,
// mel_cf_win_labels, made once here for the lines and the facts to read). The top: the line of the cursor
// in the first page - 0, else that line in the middle of the page (the last page full). Logged: the groups, the file
// of the cursor.
/**
 * @param string $key
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param MelOcPos $pos
 * @return MelAction|null
 */
function mel_cf_win_open($key, $c, $l, $pos)
{
    $items = mel_cf_win_items($key, $c, $l);
    if (!$items)
        return mel_cf_gone('no', $c['ui']);
    $dirs = array();
    $col = $sew = $fit = 0;
    $marked = false;
    foreach ($items as $it)
    {
        $dirs[$it['f']['folder'] . '|' . $it['f']['dir']] = 1;
        $p = mel_lib_copy_parts($it['f'], $c['ui']);
        if ($p['res'] !== '')
            $col = max($col, MelKit::b2_w($p['res']));
        if ($it['kind'] === 'ep')
            $sew = max($sew, MelKit::w(mel_se($it['s'], $it['e']), MEL_K_PX_ROW));
        $marked = $marked || $it['done'];
        // The name and the size whole, the parts of a line of a width of their own (mel_cf_win_w), measured as the
        // texts of mel_cf_win_parts are, none built.
        $fit = max($fit, MelKit::w(mel_clean(mel_utf8(mel_ts_basename($it['f']['path']))), MEL_K_PX_ROW,
            MEL_K_FACE_REGULAR) + ($p['size'] !== '' ? MEL_K_GAP_M + MelKit::w($p['size'], MEL_K_PX_SECONDARY,
            MEL_K_FACE_REGULAR) : 0));
    }
    $n = count($items);
    $rows = array();
    $heads = array();
    $last = null;
    foreach ($items as $i => $it)
    {
        $g = $it['f']['folder'] . '|' . $it['f']['dir'];
        if (count($dirs) > 1 && $g !== $last)
        {
            $heads[count($rows)] = $it['dir'];
            $rows[] = -1;
        }
        $last = $g;
        $rows[] = $i;
    }
    $nr = count($rows);
    $at = intval(array_search(mel_cf_win_at($c, $l, $items), $rows, true));
    $cw = array('items' => $items, 'rows' => $rows, 'heads' => $heads, 'at' => $at, 'top' => $at < MEL_CF_WIN_VIS ? 0 :
        min($at - intval(MEL_CF_WIN_VIS / 2), $nr - MEL_CF_WIN_VIS), 'ui' => $c['ui'], 'facts' =>
        mel_clean($c['tile']['name']) . " \xC2\xB7 " . str_replace('{n}', strval($n), mel_gc_plural($c['ui'], $n,
        'lib_files_count')), 'col' => $col, 'se_w' => $sew, 'marked' => $marked, 'w' => 0, 'labels' => array());
    $cw['w'] = mel_cf_win_w($cw, $fit);
    $cw['labels'] = mel_cf_win_labels($cw);
    mel_log("card: own $key: the window of the files, " . ($heads ? count($dirs) . ' folders, ' . count($heads) .
        ' groups' : 'one folder') . ', the cursor at ' . ($rows[$at] + 1));
    return mel_ovl_open(mel_oc_scr_of($key, $c, $l, $pos), array('cf' => $cw), mel_ovl_pick_map('cf_key', $key),
        mel_cf_win_defs($cw));
}

// The line of the cursor at the open of the window of lines $items of card $c of layout $l: of a series the file of the
// episode the card offers (the button «▶»: of season s of ep of the layout the episode of mel_oc_def_e) - the copy of
// it OK plays (mel_oc_lib_ep_cur), else another file of that episode; of a movie the current copy (mel_oc_lib_cur, as
// the window of the copies), else the first copy of the movie (not a bonus above it); none such - the first line.
/**
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param list<MelCfItem> $items
 * @return int
 */
function mel_cf_win_at($c, $l, $items)
{
    if ($c['tile']['type'] === 'movie')
    {
        $cur = mel_oc_lib_cur($l['lib'], $l['hid']);
        $at = -1;
        foreach ($items as $i => $it)
        {
            if ($it['kind'] !== 'movie')
                continue;
            if ($cur && $it['k'] === $cur['cid'])
                return $i;
            if ($at < 0)
                $at = $i;
        }
        return max(0, $at);
    }
    if (!$l['ep'] || $l['ep']['s'] < 0)
        return 0;
    $s = $l['ep']['s'];
    $e = mel_oc_def_e($c, $l, $s);
    $cur = mel_oc_lib_ep_cur($l, $s, $e);
    $at = -1;
    foreach ($items as $i => $it)
    {
        if ($it['kind'] !== 'ep' || $it['s'] !== $s || $it['e'] !== $e)
            continue;
        if ($cur && $it['f']['cid'] === $cur['cid'])
            return $i;
        if ($at < 0)
            $at = $i;
    }
    return max(0, $at);
}

// The list of the window of state $cw (MelKit::pick_list): its width, a line MEL_K_STEP_PANEL high, as «Трейлеры».
/**
 * @param MelCfWin $cw
 * @return MelKitList
 */
function mel_cf_win_list($cw)
{
    return MelKit::pick_list($cw['w'], MEL_K_STEP_PANEL);
}

// The width of the window of state $cw (MelKit::pick_w): the widest of its lines whole (mel_cf_win_parts with the name
// not cut) - the parts as wide in every line, by the columns of the window, and $fit, the widest name with its size
// (the size m after it; none unknown).
/**
 * @param MelCfWin $cw
 * @param int $fit
 * @return int
 */
function mel_cf_win_w($cw, $fit)
{
    return MelKit::pick_w(($cw['marked'] ? MEL_K_CHECK_W : 0) + ($cw['col'] > 0 ? $cw['col'] + MEL_K_GAP_M : 0) + $fit +
        ($cw['se_w'] > 0 ? MEL_K_GAP_M + $cw['se_w'] : 0));
}

// The parts of the line of $it in window $cw, on the focus $on:
//   left   the check "watched" (k_icon_check MEL_K_ICON_BUTTON, text 2) in a cell MEL_K_CHECK_W wide - only when the
//          window has one (marked; the line not watched: an empty cell) -0- the plate of its quality b2 in the column
//          col (none: an empty cell as wide, MelKit::cell; no column: none);
//   name   its file name (the last part of its path; MEL_K_PX_ROW, text 1), cut in the middle to $room when $room > 0
//          (mel_lib_cut_mid, no_head);
//   right  «S1 E3» of an episode (MEL_K_PX_ROW, text 2) in a cell se_w wide at its left (another line: an empty cell;
//          no episode in the window: none) -m- its size (MEL_K_PX_SECONDARY, text 3; none unknown);
//   gaps   one per pair of them in order: m after the plate, m from the name to the right ones (the least the spring
//          leaves), m between those.
// On the focus every text and the check on_accent.
/**
 * @param MelCfWin $cw
 * @param MelCfItem $it
 * @param bool $on
 * @param int $room
 * @return array{left: list<MelKitItem>, name: MelKitItem, right: list<MelKitItem>, gaps: list<int|string>}
 */
function mel_cf_win_parts($cw, $it, $on, $room)
{
    $c2 = $on ? MEL_K_C_ON_ACCENT : MEL_K_C_TEXT2;
    $p = mel_lib_copy_parts($it['f'], $cw['ui']);
    $left = array();
    $gaps = array();
    if ($cw['marked'])
    {
        $left[] = MelKit::cell($it['done'] ? MelKit::icon_slot('k_icon_check', MEL_K_ICON_BUTTON, $c2) : null,
            MEL_K_CHECK_W);
        $gaps[] = 0;
    }
    if ($cw['col'] > 0)
    {
        $left[] = $p['res'] !== '' ? MelKit::b2($p['res'], $cw['col']) : MelKit::cell(null, $cw['col']);
        $gaps[] = 'm';
    }
    $name = mel_ts_basename($it['f']['path']);
    if ($room > 0)
        $name = mel_lib_cut_mid($name, MEL_K_PX_ROW, $room, true);
    $text = MelKit::text($name, MEL_K_PX_ROW, $on ? MEL_K_C_ON_ACCENT : MEL_K_C_TEXT1);
    $right = array();
    if ($cw['se_w'] > 0)
        $right[] = MelKit::cell($it['kind'] === 'ep' ? MelKit::text(mel_se($it['s'], $it['e']), MEL_K_PX_ROW, $c2) : null,
            $cw['se_w']);
    if ($p['size'] !== '')
        $right[] = MelKit::text($p['size'], MEL_K_PX_SECONDARY, $on ? MEL_K_C_ON_ACCENT : MEL_K_C_TEXT3);
    if ($right)
        $gaps[] = 'm';
    if (count($right) > 1)
        $gaps[] = 'm';
    return array('left' => $left, 'name' => $text, 'right' => $right, 'gaps' => $gaps);
}

// The line of file $i (of items) of window $cw, a line of MelKit::pick (pick_line, one line) of its list $l: the parts
// of its file (mel_cf_win_parts) in a row as wide as the text of a line - the left ones and the name from its start,
// the right ones at its end (a spring between); the name cut to what the rest leaves; the focus (the file of the line
// of the cursor) - the plate of the line; the bar of the progress under an episode begun (share).
/**
 * @param MelCfWin $cw
 * @param int $i
 * @param MelKitList $l
 * @return MelKitItem
 */
function mel_cf_win_line($cw, $i, $l)
{
    $it = $cw['items'][$i];
    $on = $i === $cw['rows'][$cw['at']];
    $tw = MelKit::pick_text_w($l);
    $p = mel_cf_win_parts($cw, $it, $on, 0);
    $rest = MelKit::room($tw, array_merge($p['left'], $p['right']), $p['gaps'] ? $p['gaps'] : 0);
    if ($p['name']['x1'] - $p['name']['x0'] > $rest)
        $p = mel_cf_win_parts($cw, $it, $on, max(1, $rest));
    return MelKit::pick_line(MelKit::row(array_merge($p['left'], array($p['name'], MelKit::spring()), $p['right']),
        $p['gaps'] ? $p['gaps'] : 0, 'cf line', array('w' => $tw)), null, $on, $it['share'], $l);
}

// Line $k of the list of window $cw (rows) of its list $l: a file - mel_cf_win_line; a head - MelKit::pick_head, the
// icon k_icon_folder, the label of its group (labels), the rule cf_rule<k> over it after the lines of
// another group (none over line 0).
/**
 * @param MelCfWin $cw
 * @param int $k
 * @param MelKitList $l
 * @return MelKitItem
 */
function mel_cf_win_row($cw, $k, $l)
{
    if ($cw['rows'][$k] >= 0)
        return mel_cf_win_line($cw, $cw['rows'][$k], $l);
    return MelKit::pick_head('k_icon_folder', $cw['labels'][$k], $k > 0 ? MEL_CF_WIN . "_rule$k" :
        '', $l);
}

// The labels of the heads of window $cw (heads), the line -> its label, made at its open (mel_cf_win_open) for the
// heads and the facts (MEL_K_PX_SECONDARY): mel_lib_dir_label as wide as the label of a head (MelKit::pick_head_w of
// mel_cf_win_list: the text of a line less the icon of a group and the gap). Cut as that of a head of another folder
// (reviewer 18.12.2026: labels told apart by their start, "server1 movies/<dir>" and "server2 movies/<dir>", "X" and
// "X/X") - its start kept instead (mel_lib_dir_head).
/**
 * @param MelCfWin $cw
 * @return array<int, string>
 */
function mel_cf_win_labels($cw)
{
    $w = MelKit::pick_head_w(mel_cf_win_list($cw));
    $end = array();
    $dirs = array();
    foreach ($cw['heads'] as $k => $d)
    {
        $end[$k] = mel_lib_dir_label($d, MEL_K_PX_SECONDARY, $w);
        $dirs[$end[$k]][$d] = 1;
    }
    $out = array();
    foreach ($end as $k => $s)
        $out[$k] = $s !== $cw['heads'][$k] && count($dirs[$s]) > 1 ? mel_lib_dir_head($cw['heads'][$k],
            MEL_K_PX_SECONDARY, $w) : $s;
    return $out;
}

// Folder $dir at $px wider than $w, its start kept (mel_cf_win_labels: labels of an end alike): its first folder and
// "/" - whole when it fits in what the rest whole leaves (and "/" before it), at least half of $w, else cut in the
// middle to that (mel_lib_cut_mid, no_head; reviewer 18.12.2026: a short rest, the first folders that differ in the
// middle kept apart) - then the rest cut in the middle in the room left; no "/" - the folder cut in the middle.
/**
 * @param string $dir
 * @param int $px
 * @param int $w
 * @return string
 */
function mel_lib_dir_head($dir, $px, $w)
{
    $q = strpos($dir, '/');
    if ($q === false)
        return mel_lib_cut_mid($dir, $px, $w, true);
    $sl = MelKit::w('/', $px);
    $rest = strval(substr($dir, $q + 1));
    $head = mel_lib_cut_mid(substr($dir, 0, $q), $px, max(intval($w / 2), $w - MelKit::w('/' . $rest, $px)) - $sl,
        true) . '/';
    return $head . mel_lib_cut_mid($rest, $px, $w - MelKit::w($head, $px), true);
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

// The line under the title of window $cw: groups (heads), more lines than MEL_CF_WIN_VIS (the list scrolls) and the
// list moved from its start (top > 0: the head of the first group out of sight; owner 18.12.2026, p. 10) - the folder
// of the line top (the label of its group: of the head at it or above it, labels), with the icon k_icon_folder, as the
// head of the group pinned (owner 18.12.2026, D): anew with the top, not with the cursor; else «<title> · 14 файлов», no
// icon. -> array(the text, the icon: '' none).
/**
 * @param MelCfWin $cw
 * @return array{string, string}
 */
function mel_cf_win_facts($cw)
{
    if (!$cw['heads'] || count($cw['rows']) <= MEL_CF_WIN_VIS || $cw['top'] === 0)
        return array($cw['facts'], '');
    $g = 0;
    foreach (array_keys($cw['labels']) as $k)
    {
        if ($k <= $cw['top'])
            $g = $k;
    }
    return array($cw['labels'][$g], 'k_icon_folder');
}

// The components of window $cw, the children of the slot of the overlay: the shade cf_dim and the window cf_win of
// MelKit::pick - the title lib_files_title, the facts under it (mel_cf_win_facts), the lines of the list from line
// top (mel_cf_win_row; those of its window of lines, MelKit::pick_span), MEL_CF_WIN_VIS of them shown; more - the
// scroll bar and «N из M» under them (mel_ovl_pick_of: N the file of the line of the cursor, M the files - the heads
// not counted).
/**
 * @param MelCfWin $cw
 * @return list<MelGcComp>
 */
function mel_cf_win_defs($cw)
{
    $w = MelKit::pick(mel_cf_win_v($cw));
    return $w['defs'];
}

// The window of state $cw as MelKit::pick takes it (mel_cf_win_defs) and mel_ovl_pick_moved redraws a step of it
// (mel_cf_win_key): its lines those of rows, line k - mel_cf_win_row.
/**
 * @param MelCfWin $cw
 * @return MelKitPick
 */
function mel_cf_win_v($cw)
{
    $l = mel_cf_win_list($cw);
    list($facts, $icon) = mel_cf_win_facts($cw);
    return array('id' => MEL_CF_WIN, 'dim' => 'dim_strong', 'title' => mel_tr($cw['ui'], 'lib_files_title'),
        'facts' => $facts, 'facts_icon' => $icon, 'n' => count($cw['rows']), 'line' => function ($k) use ($cw, $l)
        {
            return mel_cf_win_row($cw, $k, $l);
        }, 'top' => $cw['top'], 'vis' => MEL_CF_WIN_VIS, 'list' => $l, 'bar' => true, 'foot' => mel_ovl_pick_of($cw['ui'],
        $cw['rows'][$cw['at']], count($cw['items']), count($cw['rows']) > MEL_CF_WIN_VIS));
}

// cf_key: a key of the open window of the files. A stale screen: close_and_run (mel_ovl_stale). A live one with no
// window (a key that came after the close, before its map was applied): none. Else mel_cf_win_key.
/**
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_cf_win_input($in)
{
    $a = mel_ovl_stale($in);
    if ($a)
        return $a;
    if (!mel_ovl_shown('cf'))
    {
        mel_log('card: the window of the files: a key after the close, none');
        return null;
    }
    return mel_cf_win_key(isset($in->k) && is_string($in->k) ? $in->k : '');
}

// Key $k of the open window of the files (MelOvl::$st['cf']) -> the reply, null for none:
//   up, down  the cursor to the next file that way, over a head (mel_ovl_pick_step, the heads skipped), to the first
//             and the last (no wrap); UP on the first file with the list scrolled - the cursor stays, the top to 0
//             (the head of the first group shown); the lines scroll with it, MEL_CF_WIN_VIS shown
//             (mel_ovl_pick_moved: the two lines redrawn by their children, when it scrolls cf_rows and the thumb
//             moved, the lines of the window of lines in and out, «N из M» anew); the facts anew when they changed
//             (cf_facts, mel_cf_win_facts: the folder of the line top; the top to 0 and from it - the title and the
//             count, the folder);
//   enter     the close, then of the file of the line of the cursor: ep - card_lib_copy of its copy and episode (k, s, e; from
//             files), the card plays the episode (mel_oc_lib_input); movie - card_lib_copy of its copy; file -
//             card_lib_file of its copy (k: mel_cf_play, alone, not linked);
//   return    the close, nothing played.
/**
 * @param string $k
 * @return MelAction|null
 */
function mel_cf_win_key($k)
{
    $st = mel_ovl_st();
    if (!$st || !isset($st['cf']))
        return null;
    $cw = $st['cf'];
    $owner = $st['scr']['owner'];
    if ($k === 'return')
    {
        mel_log("card: own $owner: the window of the files closed, nothing played");
        return mel_ovl_close();
    }
    $n = count($cw['items']);
    if ($k === 'enter')
    {
        $it = $cw['items'][$cw['rows'][$cw['at']]];
        mel_log("card: own $owner: the file at " . ($cw['rows'][$cw['at']] + 1) . " of $n, {$it['kind']}" . ($it['kind'] === 'ep' ?
            " S{$it['s']}E{$it['e']}" : ''));
        $p = array('c' => $owner, 'k' => $it['k']);
        if ($it['kind'] === 'file')
            return mel_ovl_close(mel_input('card_lib_file', $p));
        $p['from'] = 'files';
        if ($it['kind'] === 'ep')
            $p += array('s' => strval($it['s']), 'e' => strval($it['e']));
        return mel_ovl_close(mel_input('card_lib_copy', $p));
    }
    $s = mel_ovl_pick_step($cw['at'], $cw['top'], count($cw['rows']), MEL_CF_WIN_VIS, $k, array_fill_keys(
        array_keys($cw['heads']), true));
    if ($s === null)
        return null;
    $was = $cw;
    list($cw['at'], $cw['top']) = $s;
    $st['cf'] = $cw;
    mel_ovl_set($st);
    $v = mel_cf_win_v($cw);
    $ch = mel_ovl_pick_moved($v, $was, $cw['at']);
    if (array($v['facts'], $v['facts_icon']) !== mel_cf_win_facts($was))
        $ch[] = mel_gc_change(MEL_CF_WIN . '_facts', null, GCOMP_TRANSITION_NONE, MelKit::kids(MelKit::pick(array(
            'id' => MEL_CF_WIN, 'list' => $v['list'], 'facts' => $v['facts'], 'facts_icon' => $v['facts_icon'])),
            MEL_CF_WIN . '_facts'));
    return mel_ovl_change($ch, $st['scr']['sel']);
}

// card_lib_file of the copy $k (mel_cf_win_key: a file of no episode and no copy of the card) of card $c ($key) of
// layout $l: of the files of its title read anew (mel_lib_title_files) that copy alone, from its start, not linked
// to the card (mel_lib_play with no card of the Dune: no recent_uid, no record of the card, no «Продолжить»), checked
// and its share mounted as any copy (mel_lib_start); not there - the message of a file gone (mel_cf_gone:
// the disk did not answer - with «Повторить», this again). A bad id, no movie of the card: nothing.
/**
 * @param string $key
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param string $k
 * @return MelAction|null
 */
function mel_cf_play($key, $c, $l, $k)
{
    if (!mel_lib_cid_ok($k))
        return null;
    $mv = mel_movie(mel_oc_watch_in($c));
    if (!$mv)
        return null;
    $mv['dune_id'] = '';
    $copies = array();
    foreach (mel_lib_title_files($l['lib_y'], $c['dune']) as $f)
    {
        if ($f['cid'] === $k)
            $copies[] = $f;
    }
    mel_log("card: own $key: a file alone, " . ($copies ? $copies[0]['key'] : "$k not on the disk now"));
    if (!$copies)
        return mel_cf_gone('no', $c['ui']);
    $go = mel_lib_start($copies, $k, 0, 0, false);
    if (isset($go['copy']))
        return mel_lib_play($mv, $go, $c['ui']);
    return mel_cf_gone(isset($go['gone']) ? $go['gone'] : 'no', $c['ui'],
        mel_input('card_lib_file', array('c' => $key, 'k' => $k)));
}

// The message of a file of the window gone (mel_lib_gone of a file, the words of no movie): $why 'slow' with $retry -
// with «Повторить».
/**
 * @param string $why
 * @param string $lang
 * @param MelAction|null $retry
 * @return MelAction
 */
function mel_cf_gone($why, $lang, $retry = null)
{
    return mel_lib_gone($why, $lang, -1, -1, $retry, true);
}
