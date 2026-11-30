<?php
// The screen of files of a pack of the section "На TorrServer" (two video files and more; its data: ts_list.php): a
// GComps screen of the UI kit, "tsf:<hash>" over the section (F1 + 3D of knowledge/melange/design-torrserver-section.md
// of the kitchen). On the left the poster (none: the plate of the section with the title), the size of the torrent, its
// video files, the day it was added, its name, and the folder, the file and the size of the line in focus. On the right
// the title, the lines of the groups of folders (MelKit::group_line; none: all in one folder) and the video files of the
// groups open, in the natural order of their paths, their names as they are, a check at those TorrServer marked viewed
// (/viewed, read when the screen opens and back from the player); under them «P+ P−» and "12 / 73". The plugin draws and
// moves the focus as the list of releases (view_gcomps.php): only the window of lines (mel_gc_cursor_changes), the position
// in sel_state. ENTER on a group: open or close it (the screen replaced, "tsf:<hash>:<n>"); on a file: its start
// (mel_tsl_start: the waiting dialog and the error dialog over the screen), the playlist from it on.
// Back from the player (the shell does not ask for the screen anew): the screen replaced, the marks read anew. The screen
// opens on the file started last from it (memory) when no file after it is marked viewed, else on the one after the last
// marked (mel_tsl_next_file), its group open. The same screen for a pack of a list of releases of a card where the
// file of the episode was not found (mel_tsf_card_keep, mel_tsf_card_open; from mel_ts_play, torrserver.php, and "Release
// files" of the dialog of a lazy episode, mel_next_files): an entry of its own, the folder of the season asked open, the
// "add" again before a start; the file plays as one of the section - no card, no mark of an episode. Its look (V4 of
// knowledge/melange/design-ts-file-pick.md of the kitchen): the title of the card alone the caption, in place of the
// first line of the list a line that says why the list is here (mel_tsf_note), 12 lines under it, no day beside the
// poster, under it the name of the release.
// Needs ts_list.php, view_ts.php, view_ts_play.php, view_gcomps.php,
// kit.php, egg.php, main.php. PHP 5.3.6, firmware API only.

define('MEL_TSF_URL', 'tsf:');
// The list: its top, the lines on the screen (the 3D of the designer: 13 lines from y 130 to 962, the title above); of
// the pack of a card a line less, from a line lower (mel_tsf_vis, mel_tsf_ly).
define('MEL_TSF_LY', 130);
define('MEL_TSF_VIS', 13);
// The texts beside the poster, the values of the fields of the line in focus, the name of the torrent and the fields.
define('MEL_TSF_SIDE_X', MEL_GC_CX + MEL_GC_PW + MEL_GC_SIDE_GAP);
define('MEL_TSF_VX', 232);
define('MEL_TSF_NAME_MID', 526);
define('MEL_TSF_FIELDS_MID', 641);
define('MEL_TSF_FIELD_LH', 32);
// A file in a group after its line; the room of the check when the pack has one; from the name to the size.
define('MEL_TSF_INDENT', 46);
define('MEL_TSF_CHECK_W', 44);
define('MEL_TSF_SIZE_GAP', 40);
// The label of a group at most, px.
define('MEL_TSF_GROUP_W', 700);

class MelTsf
{
    // The screen of files shown last, null none (memory of php_server): hash, e (its entry), rid (the owner of its keys
    // and the screen), url (its address), v (the video files in order), runs, flat (mel_tsl_runs), open (the runs open),
    // lines (mel_tsl_lines), seen (the ids marked viewed), marked (one of v among them: the names move for the checks), sel,
    // top (of the lines), new (its next view takes sel and top, not the sel_state of the shell), card (the pack of a card
    // it is built for, null: a screen of the section).
    /** @var MelTsfScreen|null */
    public static $s = null;
    // The file started last from a screen of files, hash => file id.
    /** @var array<string, int> */
    public static $last = array();
    // The pack of a list of releases of a card with no file of the episode asked (mel_tsf_card_keep), null none or a
    // screen of the section opened, a line of it of the same hash started (mel_tsl_enter) since: hash, e (its entry made of what the list has, not one of the list of
    // TorrServer), name (of the release, as its row of the list shows it), link (its magnet: the "add" before a start),
    // head (the title of the card with no episode: the caption of the screen), s, ep (the episode asked), dune (the card
    // of the Dune). Handed to the screen when it is built (mel_tsf_new: its
    // card); read after that by the starts with no screen (mel_tsf_card_of).
    /** @var MelTsfCard|null */
    public static $card = null;
    // The n of the address of a screen replaced ("tsf:<hash>:<n>"): a new address, nothing of the old one reused.
    /** @var int */
    public static $gen = 0;
}

// The screen of files of torrent $hash, its files $files (kept: mel_tsl_files_keep) -> plugin_open_folder of "tsf:<hash>"
// (after the waiting dialog: closed first); it opens anew (the file of mel_tsl_next_file or started last).
/**
 * @param string $hash
 * @param list<MelTsFile> $files
 * @return MelAction
 */
function mel_tsf_open($hash, $files)
{
    mel_tsl_files_keep($hash, $files);
    MelTsf::$s = null;
    MelTsf::$card = null;
    mel_log("ts section: files of $hash: the screen of files");
    return mel_catv_open_act(MEL_TSF_URL . $hash, mel_tsf_caption($hash));
}

// The pack of row $i of list $st of a card, its files $files with no file of the episode of the list, kept for its
// screen of files (MelTsf::$card): an entry of what is at hand - the hash, the title and the poster TorrServer got with
// the "add" (mel_ts_open), the files and their size; never put in the list of the section (MelTsl::$list: the list
// read last).
/**
 * @param MelState $st
 * @param int $i
 * @param list<MelTsFile> $files
 * @return void
 */
function mel_tsf_card_keep($st, $i, $files)
{
    $r = $st['rows'][$i];
    list($link) = mel_magnet($r);
    $e = mel_tsl_bare($r['hash']);
    $e['title'] = mel_ep_name($st['movie'], $st['s'], $st['e']);
    $e['raw_title'] = $e['title'];
    $e['poster'] = preg_match('~^https?://~', $st['movie']['poster']) ? $st['movie']['poster'] : '';
    $e['files'] = $files;
    foreach ($files as $f)
        $e['size'] += $f['size'];
    MelTsf::$card = array('hash' => $r['hash'], 'e' => $e, 'name' => mel_clean($r['label']), 'link' => $link,
        'head' => $st['movie']['title'], 's' => $st['s'], 'ep' => $st['e'], 'dune' => $st['movie']['dune_id']);
}

// The screen of files of the pack kept (mel_tsf_card_keep) -> plugin_open_folder of "tsf:<hash>" over the screen the
// start came from (after its wait: closed first); it opens anew, on the folder of the season asked (mel_tsf_new).
/**
 * @return MelAction
 */
function mel_tsf_card_open()
{
    $c = MelTsf::$card;
    if ($c === null)
        return mel_error('err_list_expired');
    MelTsf::$s = null;
    mel_log(sprintf('ts section: files of %s: the screen of files, S%02dE%02d of a card not found', $c['hash'], $c['s'], $c['ep']));
    return mel_catv_open_act(MEL_TSF_URL . $c['hash'], mel_tsf_caption($c['hash']));
}

// The pack kept of a card (MelTsf::$card) when it is torrent $hash, else null.
/**
 * @param string $hash
 * @return MelTsfCard|null
 */
function mel_tsf_card_of($hash)
{
    return MelTsf::$card !== null && MelTsf::$card['hash'] === $hash ? MelTsf::$card : null;
}

// The "add" of the pack kept of a card $c again before a start of a file of it, by the same link: not saved, TorrServer
// drops a torrent with no reader in ~30 s, and the "get" of the start would find none. Its reply in the log alone: the
// "get" after it says what is wrong. «Без торрентов»: nothing sent.
/**
 * @param MelTsfCard $c
 * @return void
 */
function mel_tsf_card_add($c)
{
    if (Mel::$settings['no_torrents'])
        return;
    $t = microtime(true);
    $r = mel_ts_add($c['link'], $c['e']['title'], $c['e']['poster']);
    mel_log(sprintf('ts section: files screen of %s: add again: %s, %.2f s', $c['hash'],
        $r['err'] !== '' ? $r['err'] : "HTTP {$r['code']}", microtime(true) - $t));
}

// The caption of the screen of files of torrent $hash: the title of the card of the pack kept of one (no episode: the
// title of its entry names the one asked, and beside a list of files reads as "this is it"), else of its entry in memory
// (the section), else of the copy of the row (a tile of the row opened it: mel_tsr_tile, no list read), else the name of
// the section.
/**
 * @param string $hash
 * @return string
 */
function mel_tsf_caption($hash)
{
    $c = mel_tsf_card_of($hash);
    if ($c !== null)
        return $c['head'];
    if (isset(MelTsl::$list[$hash]))
        return MelTsl::$list[$hash]['title'];
    $tile = mel_tsr_tile($hash);
    return $tile !== null ? $tile['e']['title'] : mel_tr(mel_catv_lang(), 'tsl_title');
}

// A new state of the screen of files of torrent $hash (MelTsf::$s): its entry (mel_tsl_find), its video files
// (mel_tsl_files_of), the marks read (mel_tsl_viewed), the line of the file it opens on - started last from it when no
// file after it is marked, else mel_tsl_next_file - its group open; null: the entry or its files not known (a restart of
// php_server), no video file. The pack kept of a card (mel_tsf_card_of): its entry and files, card - the pack itself
// (null: a screen of the section) -, and it opens on the first file of the first group whose last folder names the
// season asked (mel_ts_one_season); no such group - as above.
/**
 * @param string $hash
 * @return MelTsfScreen|null
 */
function mel_tsf_new($hash)
{
    $c = mel_tsf_card_of($hash);
    if ($c !== null)
    {
        $e = $c['e'];
        $files = $e['files'];
    }
    else
    {
        list($e) = mel_tsl_find($hash);
        $files = mel_tsl_files_of($hash);
    }
    if ($e === null || $files === null)
        return null;
    $v = mel_tsl_videos_of($files);
    if (!$v)
        return null;
    $seen = mel_tsl_viewed($hash);
    $at = -1;
    $after = false;
    foreach (isset(MelTsf::$last[$hash]) ? $v : array() as $i => $f)
    {
        if ($f['id'] === MelTsf::$last[$hash])
            $at = $i;
        else if ($at >= 0 && isset($seen[$f['id']]))
            $after = true;
    }
    if ($at < 0 || $after)
        $at = mel_tsl_next_file($v, $seen);
    list($runs, $flat) = mel_tsl_runs($v);
    foreach ($c !== null ? $runs : array() as $r)
    {
        if (mel_ts_one_season(mel_ts_basename($r['dir'])) === $c['s'])
        {
            $at = $r['from'];
            break;
        }
    }
    $open = array(mel_tsl_run_of($runs, $at) => true);
    $lines = mel_tsl_lines($runs, $flat, $open);
    $sel = 0;
    foreach ($lines as $j => $l)
    {
        if ($l[0] === 'f' && $l[1] === $at)
            $sel = $j;
    }
    return array('hash' => $hash, 'e' => $e, 'rid' => mel_rid(), 'url' => '', 'v' => $v, 'runs' => $runs, 'flat' => $flat,
        'open' => $open, 'lines' => $lines, 'seen' => $seen, 'marked' => mel_tsf_marked($v, $seen), 'sel' => $sel,
        'top' => mel_tsf_top($sel, count($lines), mel_tsf_vis($c)), 'new' => false, 'card' => $c);
}

// The lines on the screen of a screen of files of pack $card of a card (null: of the section): its first line is the
// note (mel_tsf_note).
/**
 * @param MelTsfCard|null $card
 * @return int
 */
function mel_tsf_vis($card)
{
    return MEL_TSF_VIS - ($card !== null ? 1 : 0);
}

// The top of the list of $vis lines (mel_tsf_vis): its bottom never moves.
/**
 * @param int $vis
 * @return int
 */
function mel_tsf_ly($vis)
{
    return MEL_TSF_LY + (MEL_TSF_VIS - $vis) * MEL_GC_ROW_H;
}

// Stage 8 (c) removes the mel_tsf_old_* wrappers: the list of files on its old place, not yet that of the dense page
// (mel_gc_list) - its lines MEL_GC_LW wide from MEL_GC_LX, the bar 10 px right of them.
/**
 * @return MelKitList
 */
function mel_tsf_old_list()
{
    return array('w' => MEL_GC_LW, 'step' => MEL_GC_ROW_H, 'inset' => MEL_GC_PAD);
}

// Stage 8 (c) removes: mel_gc_row_geom on the old place (mel_tsf_old_list).
/**
 * @param int $i
 * @return MelGcGeom
 */
function mel_tsf_old_row_geom($i)
{
    return MelKit::list_line_place(mel_tsf_old_list(), $i);
}

// Stage 8 (c) removes: mel_gc_rows_geom on the old place (mel_tsf_old_list).
/**
 * @param int $top
 * @param int $n
 * @return MelGcGeom
 */
function mel_tsf_old_rows_geom($top, $n)
{
    return MelKit::list_place(mel_tsf_old_list(), $n, $top);
}

// Stage 8 (c) removes: mel_gc_sel on the old place (mel_tsf_old_list).
/**
 * @param int $sel
 * @return MelGcComp
 */
function mel_tsf_old_sel($sel)
{
    $p = MelKit::list_line(array(MelKit::plate('row_on', MEL_GC_LW, MEL_K_ROW_ON_H)), 0, 'sel',
        array('step' => MEL_GC_ROW_H));
    return mel_gc_panel('sel', mel_tsf_old_row_geom($sel), $p['defs']);
}

// Stage 8 (c) removes: mel_gc_thumb_geom on the old place, the bar 10 px right of the list, $vis lines from y $ly.
/**
 * @param int $top
 * @param int $n
 * @param int $vis
 * @param int $ly
 * @return MelGcGeom
 */
function mel_tsf_old_thumb_geom($top, $n, $vis, $ly)
{
    list($share, $part) = mel_gc_scroll($top, $n, $vis);
    list($h, $y) = MelKit::thumb($vis * MEL_GC_ROW_H, $share, $part);
    return mel_gc_at(MEL_GC_SCROLL_W, $h, MEL_GC_LX + MEL_GC_LW + 10, $ly + $y);
}

// Stage 8 (c) removes: mel_gc_cursor_changes on the old place - its 'sel', 'rows' (and the lines that come in it) and
// 'thumb' moved there.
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
function mel_tsf_old_cursor_changes($sel, $top, $nsel, $ntop, $n, $mk, $vis)
{
    $ch = mel_gc_cursor_changes($sel, $top, $nsel, $ntop, $n, $mk, $vis);
    foreach ($ch as $k => $c)
    {
        $id = $c[ChangeGCompDef::id];
        if ($id === 'sel')
            $ch[$k][ChangeGCompDef::geom_def] = mel_tsf_old_row_geom($nsel);
        else if ($id === 'rows')
        {
            $ch[$k][ChangeGCompDef::geom_def] = mel_tsf_old_rows_geom($ntop, $n);
            $in = array();
            foreach (is_array($c[ChangeGCompDef::children]) ? $c[ChangeGCompDef::children] : array() as $l)
            {
                $j = isset($l[GComponentDef::id]) ? intval(substr($l[GComponentDef::id], 1)) : 0;
                $l[GComponentDef::geom_def] = mel_tsf_old_row_geom($j);
                $in[] = $l;
            }
            if ($in)
                $ch[$k][ChangeGCompDef::children] = $in;
        }
        else if ($id === 'thumb')
            $ch[$k][ChangeGCompDef::geom_def] = mel_tsf_old_thumb_geom($ntop, $n, $vis, mel_tsf_ly($vis));
    }
    return $ch;
}

// The first line on the screen of $vis lines when line $sel of $n opens in focus: the top, or the focus on the third
// line when the list goes on above (3D).
/**
 * @param int $sel
 * @param int $n
 * @param int $vis
 * @return int
 */
function mel_tsf_top($sel, $n, $vis)
{
    return $sel > $vis - 3 ? max(0, min($sel - 2, $n - $vis)) : 0;
}

// get_folder_view of "tsf:<hash>[:<n>]": the state kept of this torrent, its marks (its position: of the shell's
// sel_state, of its own after a replace), else a new one (mel_tsf_new: the marks read); none - «outdated». The time of
// the build in the log.
/**
 * @param string $media_url
 * @param mixed $sel_state
 * @return array<string, mixed>
 */
function mel_tsf_folder_view($media_url, $sel_state)
{
    $t0 = microtime(true);
    if (!preg_match('/^' . MEL_TSF_URL . '([0-9a-f]{40})(?::[0-9]{1,9})?$/D', $media_url, $m))
        return mel_lines_view(array(mel_expired_item()));
    $hash = $m[1];
    $s = MelTsf::$s;
    if ($s === null || $s['hash'] !== $hash)
        $s = mel_tsf_new($hash);
    else
    {
        $p = $s['new'] ? null : mel_gc_parse($sel_state, count($s['lines']), mel_tsf_vis($s['card']));
        if ($p)
            list($s['sel'], $s['top']) = $p;
    }
    if ($s === null)
    {
        mel_log("ts section: files screen of $hash: no entry or files in memory, outdated");
        return mel_lines_view(array(mel_expired_item()));
    }
    $s['new'] = false;
    $s['url'] = $media_url;
    MelTsf::$s = $s;
    $view = array(
        PluginFolderView::multiple_views_supported => false,
        PluginFolderView::archive => null,
        PluginFolderView::folder_type => null,
        PluginFolderView::view_kind => PLUGIN_FOLDER_VIEW_GCOMPS,
        PluginFolderView::data => array(
            PluginGCompsFolderView::window_def => mel_gc_window_def(mel_tsf_window($s), ''),
            PluginGCompsFolderView::sel_state => mel_gc_state($s['sel'], $s['top']),
            PluginGCompsFolderView::actions => mel_tsf_acts($s),
            PluginGCompsFolderView::timer => null));
    mel_log(sprintf('ts section: files screen: %d videos, %d lines, %.0f ms', count($s['v']), count($s['lines']),
        (microtime(true) - $t0) * 1000));
    return $view;
}

// The action map of screen $s: the moves, ENTER, back from the player (after a real stop only, not a restart of the
// player: as mel_finish_act), the colour keys of every screen (egg.php); RETURN is the shell's.
/**
 * @param MelTsfScreen $s
 * @return array<string, MelAction>
 */
function mel_tsf_acts($s)
{
    $p = array('o' => $s['rid'], 'h' => $s['hash']);
    $fin = mel_input('tsf_finish', $p);
    $fin[GuiAction::flags] = GUI_ACTION_FLAG_SKIP_ON_PLAY_RESTART;
    return array(
        GUI_EVENT_KEY_UP => mel_input('tsf_move', $p + array('d' => 'up')),
        GUI_EVENT_KEY_DOWN => mel_input('tsf_move', $p + array('d' => 'down')),
        GUI_EVENT_KEY_P_PLUS => mel_input('tsf_move', $p + array('d' => 'pgup')),
        GUI_EVENT_KEY_P_MINUS => mel_input('tsf_move', $p + array('d' => 'pgdn')),
        GUI_EVENT_KEY_ENTER => mel_input('tsf_pick', $p),
        GUI_EVENT_MENU_PLAYBACK_FINISH => $fin) + mel_egg_acts();
}

// The components of screen $s: the background, the side (mel_tsf_side), the card of the line in focus, the title, the window of lines in
// the clipping panel 'list', the scroll bar and the hint with more lines than the screen, the counter.
/**
 * @param MelTsfScreen $s
 * @return list<MelGcComp>
 */
function mel_tsf_window($s)
{
    $lang = mel_catv_lang();
    $n = count($s['lines']);
    $sel = $s['sel'];
    $top = $s['top'];
    // The background: the dark picture cat_card0 under the shade of the windows, not the picture of the screens with no
    // title (the settings on the TV, the kit error screen).
    $d = array_merge(MelKit::page_back('cat_card0', MEL_K_C_SCRIM), mel_tsf_side($s, $lang));
    $d[] = mel_gc_panel('card', mel_gc_at(1920, 1080, 0, 0), mel_tsf_card($s, $sel, $lang));
    $vis = mel_tsf_vis($s['card']);
    $ly = mel_tsf_ly($vis);
    if ($s['card'] !== null)
    {
        $head = $s['card']['head'];
        $d = array_merge($d, mel_tsf_note($s['card'], $lang));
    }
    else
        list($head) = mel_tsl_split($s['e']['title']);
    $t = MelKit::text_at(MelKit::cut($head, MEL_K_PX_LIST_LEAD, '', MEL_GC_LW - MEL_GC_PAD), MEL_K_PX_LIST_LEAD,
        MEL_K_C_TEXT1, MEL_GC_LX + 4, MEL_GC_TITLE_MID);
    $d = array_merge($d, $t['defs']);
    $in = array(mel_tsf_old_sel($sel));
    list($lo, $hi) = mel_gc_rows_span($top, $n, $vis);
    for ($j = $lo; $j < $hi; $j++)
        $in[] = mel_tsf_line($s, $j, $j === $sel, $lang);
    $d[] = mel_gc_panel('list', mel_gc_at(MEL_GC_LW, $vis * MEL_GC_ROW_H, MEL_GC_LX, $ly),
        array(mel_gc_panel('rows', mel_tsf_old_rows_geom($top, $n), $in, 0)), 0);
    if ($n > $vis)
    {
        $d[] = mel_gc_rect(mel_gc_at(6, $vis * MEL_GC_ROW_H, MEL_GC_LX + MEL_GC_LW + 10, $ly), MEL_K_C_SCROLL_TRACK);
        $d[] = mel_gc_rect(mel_tsf_old_thumb_geom($top, $n, $vis, $ly), MEL_K_C_SCROLL_THUMB, 'thumb');
        $h = MelKit::hint_at(array(array('pp', mel_tr($lang, 'gc_page'))), MEL_GC_LX, MEL_GC_HINT_MID);
        $d = array_merge($d, $h['defs']);
    }
    $right = MEL_GC_LX + MEL_GC_LW - MEL_GC_PAD;
    $d[] = mel_gc_panel('counter', mel_gc_at(MEL_GC_COUNT_W, MEL_K_KEY_H, $right - MEL_GC_COUNT_W,
        MEL_GC_HINT_MID - intval(MEL_K_KEY_H / 2)), mel_tsf_count($s, $sel));
    return $d;
}

// The note of the screen of files of pack $c of a card, in place of the first line of the list (not one of it: no
// focus, no scroll): the icon of "not found" and «Серия S1 E1 не найдена по именам файлов. Выберите файл», at the
// indent and in the size of a line of a file.
/**
 * @param MelTsfCard $c
 * @param string $lang
 * @return list<MelGcComp>
 */
function mel_tsf_note($c, $lang)
{
    $mid = MEL_TSF_LY + MEL_GC_ROW_H / 2;
    $x = MEL_GC_LX + MEL_GC_PAD;
    $i = MelKit::icon_at('k_icon_search-x', MEL_K_ICON_PANEL, MEL_K_C_TEXT2, $x + MEL_K_ICON_PANEL / 2, $mid);
    $t = MelKit::text_at(MelKit::cut(mel_tr($lang, 'tsf_card_note', mel_se($c['s'], $c['ep'])), MEL_K_PX_ROW, '',
        MEL_GC_LW - 2 * MEL_GC_PAD - MEL_TSF_INDENT), MEL_K_PX_ROW, MEL_K_C_TEXT1, $x + MEL_TSF_INDENT, $mid);
    $line = MelKit::line_at(array($i, $t), $mid, 'tsf_note');
    return $line['defs'];
}

// The side of screen $s, of no line: the poster (none http(s): the plate, mel_tsf_plate, of the pack of a card with its
// title alone, as the caption), beside it the size of the torrent (none: of its files), its video files, the day it was
// added (UTC, as the section), under it its name. Of the
// pack of a card: no day (added a second ago, if saved at all), under the poster the name of the release of its list.
/**
 * @param MelTsfScreen $s
 * @param string $lang
 * @return list<MelGcComp>
 */
function mel_tsf_side($s, $lang)
{
    $e = $s['e'];
    $c = $s['card'];
    $poster = mel_img($e['poster']);
    $d = $poster !== '' ? array(mel_gc_image(mel_gc_at(MEL_GC_PW, MEL_GC_PH, MEL_GC_CX, MEL_GC_CY), $poster, true)) :
        mel_tsf_plate($c !== null ? $c['head'] : $e['title']);
    $size = $e['size'];
    if ($size <= 0)
    {
        $files = mel_tsl_files_of($s['hash']);
        foreach ($files === null ? $s['v'] : $files as $f)
            $size += $f['size'];
    }
    $n = count($s['v']);
    $w = MEL_GC_LX - MEL_K_GAP_XS - MEL_TSF_SIDE_X;
    $items = array(
        MelKit::text_at(MelKit::cut(mel_size_str($size, $lang), MEL_K_PX_LIST_LEAD, '', $w), MEL_K_PX_LIST_LEAD,
            MEL_K_C_TEXT1, MEL_TSF_SIDE_X, 77),
        MelKit::text_at($n . ' ' . mel_gc_plural($lang, $n, 'tsl_files'), MEL_K_PX_SECONDARY, MEL_K_C_TEXT2, MEL_TSF_SIDE_X, 118));
    if ($c === null)
        $items[] = MelKit::text_at(MelKit::wrap(mel_tsl_added($e, $lang, 'tsl_added_lc'), MEL_K_PX_SECONDARY, '', $w, 2),
            MEL_K_PX_SECONDARY, MEL_K_C_TEXT2, MEL_TSF_SIDE_X, 150, array('ls' => MEL_TSF_FIELD_LH - MEL_K_PX_SECONDARY));
    $items[] = MelKit::text_at(MelKit::wrap($c !== null ? $c['name'] : $e['title'], MEL_K_PX_SECONDARY, '', MEL_GC_CW, 3),
        MEL_K_PX_SECONDARY, MEL_K_C_TEXT2, MEL_GC_CX, MEL_TSF_NAME_MID, array('ls' => MEL_TSF_FIELD_LH - MEL_K_PX_SECONDARY));
    foreach ($items as $it)
        $d = array_merge($d, $it['defs']);
    return $d;
}

// The plate in place of a poster (as a tile of the section with none, 2E): the colour of the tiles with no picture, the
// icon of the section in the top left corner, title $title under it.
/**
 * @param string $title
 * @return list<MelGcComp>
 */
function mel_tsf_plate($title)
{
    $d = array(mel_gc_rect(mel_gc_at(MEL_GC_PW, MEL_GC_PH, MEL_GC_CX, MEL_GC_CY), MEL_K_C_NO_PHOTO),
        mel_gc_image(mel_gc_at(82, 82, MEL_GC_CX + 11, MEL_GC_CY + 11), MEL_TSL_ICON));
    $lines = MelKit::wrap($title, MEL_K_PX_ROW, '', MEL_GC_PW - 40, 8);
    $t = MelKit::text_at($lines ? $lines : array(''), MEL_K_PX_ROW, MEL_K_C_TEXT1, MEL_GC_CX + 20, MEL_GC_CY + 125,
        array('ls' => 10));
    return array_merge($d, $t['defs']);
}

// The card of line $j of screen $s (panel 'card', in the coordinates of the screen): of a file «Папка» (its group; none in
// one folder), «Файл» (its name whole, up to 4 lines broken at its dots too), «Размер»; of a group «Папка», «Размер».
/**
 * @param MelTsfScreen $s
 * @param int $j
 * @param string $lang
 * @return list<MelGcComp>
 */
function mel_tsf_card($s, $j, $lang)
{
    if (!isset($s['lines'][$j]))
        return array();
    list($kind, $i) = $s['lines'][$j];
    $run = $s['runs'][$kind === 'g' ? $i : mel_tsl_run_of($s['runs'], $i)];
    $vw = MEL_GC_CX + MEL_GC_CW - MEL_TSF_VX;
    $fields = array();
    if (!$s['flat'])
        $fields[] = array('info_folder', MelKit::wrap($run['dir'] !== '' ? $run['dir'] : mel_tr($lang, 'tsl_files_root'),
            MEL_K_PX_SECONDARY, '', $vw, 2));
    if ($kind === 'f')
        $fields[] = array('info_file', MelKit::wrap(mel_ts_basename($s['v'][$i]['path']), MEL_K_PX_SECONDARY, '', $vw, 4));
    $fields[] = array('info_size', array(mel_size_str($kind === 'f' ? $s['v'][$i]['size'] : $run['size'], $lang)));
    $d = array();
    $y = MEL_TSF_FIELDS_MID;
    foreach ($fields as $f)
    {
        $l = MelKit::text_at(mel_tr($lang, $f[0]), MEL_K_PX_CAPTION, MEL_K_C_TEXT3, MEL_GC_CX + 2, 0,
            array('w' => MEL_TSF_VX - MEL_GC_CX - MEL_K_GAP_XS));
        $v = MelKit::text_at($f[1], MEL_K_PX_SECONDARY, MEL_K_C_TEXT1, MEL_TSF_VX, 0,
            array('w' => $vw, 'ls' => MEL_TSF_FIELD_LH - MEL_K_PX_SECONDARY));
        // One line: the value on the baseline of its label.
        $row = MelKit::line_at(array($l, $v), $y, 'tsf field');
        $d = array_merge($d, $row['defs']);
        $y += MEL_TSF_FIELD_LH * count($f[1]) + 10;
    }
    return $d;
}

// The counter of line $j of screen $s: the place of its file among the video files ("12 / 73"); of a group none.
/**
 * @param MelTsfScreen $s
 * @param int $j
 * @return list<MelGcComp>
 */
function mel_tsf_count($s, $j)
{
    if (!isset($s['lines'][$j]) || $s['lines'][$j][0] !== 'f')
        return array();
    return mel_gc_count($s['lines'][$j][1], count($s['v']));
}

// Panel "r$j" of line $j of screen $s ($on: in focus).
/**
 * @param MelTsfScreen $s
 * @param int $j
 * @param bool $on
 * @param string $lang
 * @return MelGcComp
 */
function mel_tsf_line($s, $j, $on, $lang)
{
    return mel_gc_panel("r$j", mel_tsf_old_row_geom($j), mel_tsf_line_items($s, $j, $on, $lang));
}

// The children of line $j of screen $s: a group - its folder, "10 файлов · 280.4 ГБ", the chevron (MelKit::group_line),
// open and after a line of a group a rule above it (after a file: the rule under that one, not two); a file - the check
// of a mark, its name as it is (cut with "…"), its size at the right, the last of a group open before a line of a group a
// rule under it. $on: white on the plate of the focus.
/**
 * @param MelTsfScreen $s
 * @param int $j
 * @param bool $on
 * @param string $lang
 * @return list<MelGcComp>
 */
function mel_tsf_line_items($s, $j, $on, $lang)
{
    list($kind, $i) = $s['lines'][$j];
    $mid = MEL_GC_ROW_H / 2;
    $rule_w = MEL_GC_LW - 2 * MEL_GC_PAD;
    if ($kind === 'g')
    {
        $r = $s['runs'][$i];
        $label = MelKit::cut($r['dir'] !== '' ? $r['dir'] : mel_tr($lang, 'tsl_files_root'), MEL_K_PX_ROW, '', MEL_TSF_GROUP_W);
        $count = $r['n'] . ' ' . mel_gc_plural($lang, $r['n'], 'tsl_files') . " \xC2\xB7 " . mel_size_str($r['size'], $lang);
        $g = MelKit::group_line_at($label, $count, isset($s['open'][$i]), $on, MEL_GC_PAD, $mid);
        $d = $g['defs'];
        if (isset($s['open'][$i]) && $j > 0 && $s['lines'][$j - 1][0] === 'g')
            $d[] = mel_gc_rect(mel_gc_at($rule_w, MEL_K_LIST_RULE, MEL_GC_PAD, 0), MEL_K_C_LINE);
        return $d;
    }
    $f = $s['v'][$i];
    $c2 = $on ? MEL_K_C_ON_ACCENT2 : MEL_K_C_TEXT2;
    $size = mel_size_str($f['size'], $lang);
    $sx = MEL_GC_LW - MEL_GC_PAD - MelKit::w($size, MEL_K_PX_ROW);
    $x = MEL_GC_PAD + ($s['flat'] ? 0 : MEL_TSF_INDENT);
    $d = array();
    if (isset($s['seen'][$f['id']]))
    {
        $c = MelKit::icon_at('k_icon_check', MEL_K_ICON_BUTTON, $c2, $x + MEL_K_ICON_BUTTON / 2, $mid);
        $d = $c['defs'];
    }
    if ($s['marked'])
        $x += MEL_TSF_CHECK_W;
    $name = MelKit::text_at(MelKit::cut(mel_ts_basename($f['path']), MEL_K_PX_ROW, '', $sx - MEL_TSF_SIZE_GAP - $x), MEL_K_PX_ROW,
        $on ? MEL_K_C_ON_ACCENT : MEL_K_C_TEXT1, $x, $mid);
    $sz = MelKit::text_at($size, MEL_K_PX_ROW, $c2, $sx, $mid);
    $d = array_merge($d, $name['defs'], $sz['defs']);
    $next = isset($s['lines'][$j + 1]) ? $s['lines'][$j + 1] : null;
    if (!$s['flat'] && $next !== null && $next[0] === 'g')
        $d[] = mel_gc_rect(mel_gc_at($rule_w, MEL_K_LIST_RULE, MEL_GC_PAD, MEL_GC_ROW_H - MEL_K_LIST_RULE), MEL_K_C_LINE);
    return $d;
}

// One of video files $v is among the ids marked viewed $seen: the names of all move for the checks.
/**
 * @param list<MelTsFile> $v
 * @param array<int, bool> $seen
 * @return bool
 */
function mel_tsf_marked($v, $seen)
{
    foreach ($v as $f)
    {
        if (isset($seen[$f['id']]))
            return true;
    }
    return false;
}

// tsf_move, tsf_pick, tsf_finish of the screen of files: the position of the shell (parent_sel_state), else the one kept.
// A key of a screen not kept (a restart of php_server, another screen made since): the screen of files of its hash built
// anew in its place. A move: change_gcomps (none at an edge) - the plate of the focus, the window of lines that follows
// the top (mel_gc_cursor_changes), the two lines, the card, the counter. ENTER on a group: open or close it, the screen
// replaced; on a file: its start (mel_tsl_start; of the pack kept of a card the "add" again first, mel_tsf_card_add),
// the file kept as started last. Back from
// the player: mel_tsf_finish.
/**
 * @param stdClass $in
 * @param string $control
 * @return MelAction|null
 */
function mel_tsf_input($in, $control)
{
    $s = MelTsf::$s;
    $o = isset($in->o) && is_string($in->o) ? $in->o : '';
    $h = isset($in->h) && is_string($in->h) ? $in->h : '';
    if ($s === null || $s['rid'] !== $o)
    {
        if (!preg_match('/^[0-9a-f]{40}$/D', $h))
            return null;
        mel_log("ts section: files screen of $h: $control of a screen not kept, built anew");
        return mel_replace_act(MEL_TSF_URL . $h . ':' . ++MelTsf::$gen, mel_tsf_caption($h));
    }
    $n = count($s['lines']);
    $vis = mel_tsf_vis($s['card']);
    $p = mel_gc_parse(isset($in->parent_sel_state) ? $in->parent_sel_state : null, $n, $vis);
    list($sel, $top) = $p ? $p : array($s['sel'], $s['top']);
    if ($control === 'tsf_pick')
        return mel_tsf_pick($s, $sel, $top);
    if ($control === 'tsf_finish')
        return mel_tsf_finish($s, $sel, $top);
    $key = mel_gc_key($in);
    if ($key === null)
        return null;
    list($nsel, $ntop) = mel_gc_step($sel, $top, $n, $key, $vis);
    $s['sel'] = $nsel;
    $s['top'] = $ntop;
    MelTsf::$s = $s;
    if ($nsel === $sel)
        return null;
    $lang = mel_catv_lang();
    $ch = mel_tsf_old_cursor_changes($sel, $top, $nsel, $ntop, $n, function ($j, $on) use ($s, $lang)
    {
        return mel_tsf_line_items($s, $j, $on, $lang);
    }, $vis);
    $ch[] = mel_gc_change('card', null, GCOMP_TRANSITION_NONE, mel_tsf_card($s, $nsel, $lang));
    $ch[] = mel_gc_change('counter', null, GCOMP_TRANSITION_NONE, mel_tsf_count($s, $nsel));
    return mel_gc_changes_act($ch, $nsel, $ntop);
}

// ENTER on line $sel of screen $s ($top first on the screen): a group open or closed - the lines anew, the focus on it,
// the screen replaced ("tsf:<hash>:<n>", its next view by the kept position); a file - its start (mel_tsl_start: the
// waiting dialog, the error dialog over the screen), kept as started last.
/**
 * @param MelTsfScreen $s
 * @param int $sel
 * @param int $top
 * @return MelAction|null
 */
function mel_tsf_pick($s, $sel, $top)
{
    if (!isset($s['lines'][$sel]))
        return null;
    list($kind, $i) = $s['lines'][$sel];
    $s['sel'] = $sel;
    $s['top'] = $top;
    if ($kind === 'f')
    {
        $f = $s['v'][$i];
        MelTsf::$last[$s['hash']] = $f['id'];
        MelTsf::$s = $s;
        mel_log("ts section: files screen of {$s['hash']}: file {$f['id']}, line $sel");
        if ($s['card'] !== null)
            mel_tsf_card_add($s['card']);
        return mel_tsl_start($s['e'], $f['id'], 0, '');
    }
    if (isset($s['open'][$i]))
        unset($s['open'][$i]);
    else
        $s['open'][$i] = true;
    $s['lines'] = mel_tsl_lines($s['runs'], $s['flat'], $s['open']);
    $n = count($s['lines']);
    $vis = mel_tsf_vis($s['card']);
    $s['top'] = max(0, min($top, $n - $vis, $sel));
    if ($sel >= $s['top'] + $vis)
        $s['top'] = $sel - $vis + 1;
    $s['new'] = true;
    MelTsf::$s = $s;
    mel_log("ts section: files screen of {$s['hash']}: group $i " . (isset($s['open'][$i]) ? 'opened' : 'closed') .
        ", $n lines, the screen replaced");
    return mel_replace_act(MEL_TSF_URL . $s['hash'] . ':' . ++MelTsf::$gen, mel_tsf_caption($s['hash']));
}

// Back from the player to screen $s, line $sel in focus, $top first (menu_playback_finish; the shell keeps the screen as
// it was, its checks too): the marks read anew (mel_tsl_viewed), the screen replaced by the same one at the same
// position ("tsf:<hash>:<n>").
/**
 * @param MelTsfScreen $s
 * @param int $sel
 * @param int $top
 * @return MelAction
 */
function mel_tsf_finish($s, $sel, $top)
{
    $s['seen'] = mel_tsl_viewed($s['hash']);
    $s['marked'] = mel_tsf_marked($s['v'], $s['seen']);
    $s['sel'] = $sel;
    $s['top'] = $top;
    $s['new'] = true;
    MelTsf::$s = $s;
    mel_log("ts section: files screen of {$s['hash']}: back from the player, line $sel, the screen replaced");
    return mel_replace_act(MEL_TSF_URL . $s['hash'] . ':' . ++MelTsf::$gen, mel_tsf_caption($s['hash']));
}
