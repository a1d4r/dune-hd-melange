<?php
// The screen of files of a pack of the section "На TorrServer" (two video files and more; its data: ts_list.php): a
// GComps screen of the UI kit, "tsf:<hash>" over the section (F1 + 3D of knowledge/melange/design-torrserver-section.md
// of the kitchen), the dense page of the list of releases (mel_gc_places; view_gcomps.php). On the left the poster
// (none: the plate of the section with the title, MelKit::no_poster), beside it the size of the torrent, its video
// files, the day it was added, under it its name, and the folder, the file and the size of the line in focus. On the
// right the title, in the place of the tabs the green tab "Свернуть все" / "Развернуть все" (a pack with groups and a
// remote with the colour keys; D of knowledge/melange/design-ui-kit-tsf-section-line.md), the lines of the groups of
// folders (MelKit::group_line; none: all in one folder) and the video files of the groups open, in the natural order
// of their paths, their names as they are, a check at those TorrServer marked viewed (/viewed, read when the screen
// opens and back from the player; failed - the marks of the screen before stay, on the open none); under them
// «P+ P−» and "12 / 73". The plugin draws and moves the focus as the list
// of releases: only the window of lines (mel_gc_cursor_changes), the position in sel_state. ENTER on a group: open or
// close it (the screen replaced, "tsf:<hash>:<n>"); the green key: all of them (mel_tsf_fold_all); on a file: its
// start (mel_tsl_start: the waiting dialog and the error dialog over the screen), the playlist from it on.
// Back from the player (the shell does not ask for the screen anew): the screen replaced, the marks read anew (failed -
// the marks of the screen before stay). The screen
// opens on the file started last from it (memory) when no file after it is marked viewed, else on the one after the last
// marked (mel_tsl_next_file), its group open. The same screen for a pack of a list of releases of a card where the
// file of the episode was not found (mel_tsf_card_keep, mel_tsf_card_open; from mel_ts_play, torrserver.php, and "Release
// files" of the dialog of a lazy episode, mel_next_files): an entry of its own, the folder of the season asked open, the
// "add" again before a start; the file plays as one of the section - no card, no mark of an episode. Its look (V4 of
// knowledge/melange/design-ts-file-pick.md of the kitchen): the title of the card alone the caption, in the place of the
// tabs a line that says why the list is here (mel_tsf_note), no day beside the poster, under it the name of the release.
// Needs ts_list.php, view_ts.php, view_ts_play.php, view_gcomps.php,
// kit.php, egg.php, main.php. PHP 5.3.6, firmware API only.

define('MEL_TSF_URL', 'tsf:');
// The step of the lines of the texts of the card (the day, the name, the values of the fields).
define('MEL_TSF_FIELD_LH', 32);
// A file in a group after its line; from the name to the size. The room of the check when the pack has one -
// MEL_K_CHECK_W.
define('MEL_TSF_INDENT', 46);
define('MEL_TSF_SIZE_GAP', 40);
// The label of a group at most, px.
define('MEL_TSF_GROUP_W', 700);
// The group of the fields of the line in focus in the card (mel_tsf_card_box): what a step of the cursor changes.
define('MEL_TSF_FIELDS', 'fields');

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
    // The pack of a list of releases of a card with no file of the episode asked, or its files opened from the panel
    // "Release files" (mel_tsf_card_keep), null none or a screen of the section opened, a line of it of the same hash
    // started (mel_tsl_enter) since: hash, e (its entry made of what the list has, not one of the list of
    // TorrServer), name (of the release, as its row of the list shows it), link (its magnet: the "add" before a start),
    // head (the title of the card with no episode: the caption of the screen), s, ep (the episode asked), dune (the card
    // of the Dune), pick (the id of the file mel_ts_file chose for the episode, -1 none). Handed to the screen when it is
    // built (mel_tsf_new: its card); read after that by the starts with no screen (mel_tsf_card_of).
    /** @var MelTsfCard|null */
    public static $card = null;
    // The n of the address of a screen replaced ("tsf:<hash>:<n>"): a new address, nothing of the old one reused.
    /** @var int */
    public static $gen = 0;
}

// The screen of files of torrent $hash, its files $files (kept: mel_tsl_files_keep), its entry $e (mel_tsf_caption;
// null: looked for) -> plugin_open_folder of "tsf:<hash>" (after the waiting dialog: closed first); it opens anew (the
// file of mel_tsl_next_file or started last).
/**
 * @param string $hash
 * @param list<MelTsFile> $files
 * @param MelTsEntry|null $e
 * @return MelAction
 */
function mel_tsf_open($hash, $files, $e = null)
{
    mel_tsl_files_keep($hash, $files);
    MelTsf::$s = null;
    MelTsf::$card = null;
    mel_log("ts section: files of $hash: the screen of files");
    return mel_catv_open_act(MEL_TSF_URL . $hash, mel_tsf_caption($hash, $e));
}

// The pack of row $i of list $st of a card, its files $files, kept for its screen of files (MelTsf::$card): an entry of
// what is at hand - the hash, the title and the poster TorrServer got with the "add" (mel_ts_open), the files and their
// size; never put in the list of the section (MelTsl::$list: the list read last). $pick: the id of the file mel_ts_file
// chose for the episode, -1 none (the screen opens on the folder of the season asked, as before).
/**
 * @param MelState $st
 * @param int $i
 * @param list<MelTsFile> $files
 * @param int $pick
 * @return void
 */
function mel_tsf_card_keep($st, $i, $files, $pick = -1)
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
        'head' => $st['movie']['title'], 's' => $st['s'], 'ep' => $st['e'], 'dune' => $st['movie']['dune_id'],
        'pick' => $pick);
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
    mel_log(sprintf('ts section: files of %s: the screen of files, S%02dE%02d of a card%s', $c['hash'], $c['s'], $c['ep'],
        $c['pick'] >= 0 ? ", pick {$c['pick']}" : ' not found'));
    return mel_catv_open_act(MEL_TSF_URL . $c['hash'], mel_tsf_caption($c['hash'], $c['e']));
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
// "get" after it says what is wrong; but no answer in its 5 s (curl 28) -> that error, for the start to wait for the
// torrent (mel_tsl_start), else ''. «Без торрентов»: nothing sent.
/**
 * @param MelTsfCard $c
 * @return string
 */
function mel_tsf_card_add($c)
{
    if (Mel::$settings['no_torrents'])
        return '';
    $t = microtime(true);
    $r = mel_ts_add($c['link'], $c['e']['title'], $c['e']['poster']);
    mel_log(sprintf('ts section: files screen of %s: add again: %s, %.2f s', $c['hash'],
        $r['err'] !== '' ? $r['err'] : "HTTP {$r['code']}", microtime(true) - $t));
    return $r['errno'] === 28 ? $r['err'] : '';
}

// The caption of the screen of files of torrent $hash: the title of the card of the pack kept of one (no episode: the
// title of its entry names the one asked, and beside a list of files reads as "this is it"), else of its entry $e
// already loaded (mel_tsf_open from the section or a start); null: of its entry in memory (the section), else of the
// copy of the row (a tile of the row opened it: mel_tsr_tile, no list read), else the name of the section.
/**
 * @param string $hash
 * @param MelTsEntry|null $e
 * @return string
 */
function mel_tsf_caption($hash, $e = null)
{
    $c = mel_tsf_card_of($hash);
    if ($c !== null)
        return $c['head'];
    if ($e !== null)
        return $e['title'];
    if (isset(MelTsl::$list[$hash]))
        return MelTsl::$list[$hash]['title'];
    $tile = mel_tsr_tile($hash);
    return $tile !== null ? $tile['e']['title'] : mel_tr(mel_catv_lang(), 'tsl_title');
}

// The file the screen opens on, its index in video files $v ($seen: the ids marked viewed): the one started last $last
// (its id, null none) when no file after it is marked, else mel_tsl_next_file.
/**
 * @param list<MelTsFile> $v
 * @param array<int, bool> $seen
 * @param int|null $last
 * @return int
 */
function mel_tsf_at($v, $seen, $last)
{
    $at = -1;
    $after = false;
    foreach ($last !== null ? $v : array() as $i => $f)
    {
        if ($f['id'] === $last)
            $at = $i;
        else if ($at >= 0 && isset($seen[$f['id']]))
            $after = true;
    }
    return $at < 0 || $after ? mel_tsl_next_file($v, $seen) : $at;
}

// A new state of the screen of files of torrent $hash (MelTsf::$s): its entry (mel_tsl_find), its video files
// (mel_tsl_files_of), the marks read (mel_tsl_viewed), the line of the file it opens on (mel_tsf_at), its group open;
// null: the entry or its files not known (a restart of php_server), no video file. The pack kept of a card
// (mel_tsf_card_of): its entry and files, card - the pack itself (null: a screen of the section) -, and it opens on the
// file pick of the card when it is among the video files (the file Melange chose for the episode; stronger than the mark
// viewed and the folder of the season), else by mel_tsf_at among the files of the groups whose last folder names the season
// asked (mel_ts_one_season), but for bonuses (mel_ts_bonus); no such group - as above.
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
    if ($seen === null)
        $seen = array();
    $last = isset(MelTsf::$last[$hash]) ? MelTsf::$last[$hash] : null;
    $at = mel_tsf_at($v, $seen, $last);
    list($runs, $flat) = mel_tsl_runs($v);
    $bonus = $c !== null ? mel_ts_bonus($v, $c['s']) : array();
    $own = array();
    foreach ($c !== null ? $runs : array() as $r)
    {
        if (!isset($bonus[$r['from']]) && mel_ts_one_season(mel_ts_basename($r['dir'])) === $c['s'])
            $own += array_slice($v, $r['from'], $r['n'], true);
    }
    if ($own)
    {
        $keys = array_keys($own);
        $at = $keys[mel_tsf_at(array_values($own), $seen, $last)];
    }
    if ($c !== null && $c['pick'] >= 0)
    {
        foreach ($v as $i => $f)
        {
            if ($f['id'] === $c['pick'])
            {
                $at = $i;
                break;
            }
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
        'top' => mel_tsf_top($sel, count($lines)), 'new' => false, 'card' => $c);
}

// The first line on the screen (MEL_GC_VIS lines) when line $sel of $n opens in focus: the top, or the focus on the
// third line when the list goes on above (3D).
/**
 * @param int $sel
 * @param int $n
 * @return int
 */
function mel_tsf_top($sel, $n)
{
    return $sel > MEL_GC_VIS - 3 ? max(0, min($sel - 2, $n - MEL_GC_VIS)) : 0;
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
    if (!preg_match('/^' . MEL_TSF_URL . '([^:]+)(?::[0-9]{1,9})?$/D', $media_url, $m) || !mel_tsl_is_hash($m[1]))
        return mel_lines_view(array(mel_expired_item()));
    $hash = $m[1];
    $s = MelTsf::$s;
    if ($s === null || $s['hash'] !== $hash)
        $s = mel_tsf_new($hash);
    else
    {
        $p = $s['new'] ? null : mel_gc_parse($sel_state, count($s['lines']));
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
// player: as mel_finish_act), the green key of a screen of the section with groups (mel_tsf_fold_all; its colour
// marked, it goes to the run of the colour keys too: egg.php), the colour keys of every screen (egg.php) - the green
// one of them then not; RETURN is the shell's.
/**
 * @param MelTsfScreen $s
 * @return array<string, MelAction>
 */
function mel_tsf_acts($s)
{
    $p = array('o' => $s['rid'], 'h' => $s['hash']);
    $fin = mel_input('tsf_finish', $p);
    $fin[GuiAction::flags] = GUI_ACTION_FLAG_SKIP_ON_PLAY_RESTART;
    $acts = array(
        GUI_EVENT_KEY_UP => mel_input('tsf_move', $p + array('d' => 'up')),
        GUI_EVENT_KEY_DOWN => mel_input('tsf_move', $p + array('d' => 'down')),
        GUI_EVENT_KEY_P_PLUS => mel_input('tsf_move', $p + array('d' => 'pgup')),
        GUI_EVENT_KEY_P_MINUS => mel_input('tsf_move', $p + array('d' => 'pgdn')),
        GUI_EVENT_KEY_ENTER => mel_input('tsf_pick', $p),
        GUI_EVENT_MENU_PLAYBACK_FINISH => $fin);
    if (mel_tsf_can_fold($s))
        $acts[GUI_EVENT_KEY_B_GREEN] = mel_input('tsf_fold', $p + array('ck' => mel_egg_ck(GUI_EVENT_KEY_B_GREEN)));
    return mel_egg_acts($acts);
}

// Screen $s folds and unfolds all its groups by the green key (mel_tsf_fold_all): of the section (the pack of a card
// has its note in the place of the tabs) with lines of groups.
/**
 * @param MelTsfScreen $s
 * @return bool
 */
function mel_tsf_can_fold($s)
{
    return $s['card'] === null && !$s['flat'];
}

// The words of the green key of screen $s, as of the online list (mel_lpv_fold_word): "Свернуть все" a group open,
// else "Развернуть все".
/**
 * @param MelTsfScreen $s
 * @param string $lang
 * @return string
 */
function mel_tsf_fold_word($s, $lang)
{
    return mel_tr($lang, $s['open'] ? 'lp_fold_all' : 'lp_unfold_all');
}

// The window of screen $s: the dense page of the list of releases (mel_gc_places) over the dark picture cat_card0 under
// the shade of the windows (not the picture of the screens with no title: the settings on the TV, the kit error
// screen) - the poster (none: MelKit::no_poster), the card of the line in focus (mel_tsf_card_box), the title
// (mel_gc_head_row), in the place of the tabs the note of the pack of a card (mel_tsf_note) or the row of the tabs
// (mel_tsf_tabs), the hint line («P+ P−» with more lines than the screen) with the counter (mel_tsf_counter), the
// window of the lines (mel_gc_list_box of mel_tsf_line_mk) and the scroll bar (mel_gc_bar).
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
    $c = $s['card'];
    $poster = mel_tsl_poster($s['e']);
    if ($c !== null)
        $head = $c['head'];
    else
        list($head) = mel_tsl_split($s['e']['title']);
    $hint = $n > MEL_GC_VIS ? array(array('pp', mel_tr($lang, 'gc_page'))) : array();
    $page = mel_gc_places(array(
        MEL_GC_POSTER => $poster !== '' ? $poster : MelKit::no_poster($c !== null ? $c['head'] : $s['e']['title'],
            MEL_TSL_ICON, MEL_GC_PW, MEL_GC_PH),
        MEL_GC_CARD => mel_tsf_card_box($s, $sel, $lang),
        MEL_GC_HEAD => mel_gc_head_row($head, '', ''),
        MEL_GC_TABS => $c !== null ? mel_tsf_note($c, $lang) : mel_tsf_tabs($s, $lang),
        MEL_GC_FOOT => mel_gc_foot($hint, mel_tsf_counter($s, $sel)),
        MEL_GC_LIST => mel_gc_list_box($n, $sel, $top, mel_tsf_line_mk($s, $lang), MEL_GC_VIS),
        MEL_GC_BAR => mel_gc_bar($top, $n, MEL_GC_VIS)), 'cat_card0');
    return $page['defs'];
}

// The row of the tabs of screen $s of the section (mel_gc_tabs_line): the green tab (mel_tsf_fold_word) of a pack with
// groups and a remote with the colour keys; else none, its place kept empty (as of the list of releases).
/**
 * @param MelTsfScreen $s
 * @param string $lang
 * @return MelKitItem
 */
function mel_tsf_tabs($s, $lang)
{
    $t = mel_tsf_can_fold($s) && mel_gc_color_keys() ?
        MelKit::tabs(array(array('key' => 'green', 'label' => mel_tsf_fold_word($s, $lang), 'icon' => ''))) : null;
    return mel_gc_tabs_line($t, array());
}

// The note of the screen of files of pack $c of a card, in the place of the tabs (the line of their labels: the empty
// row of tabs before it, MelKit::tabs of none, as wide as the pad of a line of the list): the icon of "not found" at the
// left of a line of a group and «Серия S1 E1 не найдена по именам файлов. Выберите файл» at the indent of a file, in
// its size; with the file of the card picked (pick >= 0): the icon of info and «Курсор на файле, который Melange выбрал
// для S1 E1».
/**
 * @param MelTsfCard $c
 * @param string $lang
 * @return MelKitItem
 */
function mel_tsf_note($c, $lang)
{
    $found = $c['pick'] >= 0;
    $key = $found ? 'tsf_card_pick' : 'tsf_card_note';
    $icon = $found ? 'k_icon_info' : 'k_icon_search-x';
    $i = MelKit::icon_slot($icon, MEL_K_ICON_PANEL, MEL_K_C_TEXT2);
    $o = array('w' => mel_gc_lw() - 2 * MEL_GC_PAD - MEL_TSF_INDENT);
    $t = MelKit::text(mel_tr($lang, $key, mel_se($c['s'], $c['ep'])), MEL_K_PX_ROW, MEL_K_C_TEXT1, $o);
    return MelKit::row(array(MelKit::cell(MelKit::tabs(array()), MEL_GC_PAD), MelKit::cell($i, MEL_TSF_INDENT), $t), 0,
        'tsf note');
}

// The group 'card' of line $j of screen $s (mel_gc_card_group), a stack as the card of a release: beside the poster
// (mel_gc_card_top; the plate in its place too) the size of the torrent (none: of its files; MEL_K_PX_LIST_LEAD), -s-
// its video files, -xs- the day it was added (UTC, as the section; 2 lines); -m- under it its name (3 lines); -l- the
// group MEL_TSF_FIELDS of the fields of the line (mel_tsf_fields), as wide as the card, to its bottom: one geometry a
// screen, a step of the cursor replaces its children alone. Of the pack of a card: no day (added a second ago, if saved
// at all), under the poster the name of the release of its list.
/**
 * @param MelTsfScreen $s
 * @param int $j
 * @param string $lang
 * @return MelKitItem
 */
function mel_tsf_card_box($s, $j, $lang)
{
    $blocks = mel_tsf_card_top($s, $lang);
    $h = MEL_GC_CARD_H - MEL_K_GAP_M - MEL_K_GAP_L;
    foreach ($blocks as $b)
        $h -= $b['bottom'] - $b['top'];
    $blocks[] = mel_tsf_fields($s, $j, $lang, $h);
    return mel_gc_card_group(MelKit::stack($blocks, array('m', 'l'), 'card'));
}

// The group MEL_TSF_FIELDS of the card, as wide as it and $h high (a step replaces its children alone: no $h there):
// the fields of line $j of screen $s (mel_gc_field, -s- apart) - of a file «Папка» (its group; none in one folder),
// «Файл» (its name whole, up to 4 lines), «Размер»; of a group «Папка», «Размер». No such line: none.
/**
 * @param MelTsfScreen $s
 * @param int $j
 * @param string $lang
 * @param int $h
 * @return MelKitItem
 */
function mel_tsf_fields($s, $j, $lang, $h = 0)
{
    $blocks = array();
    if (isset($s['lines'][$j]))
    {
        list($kind, $i) = $s['lines'][$j];
        $run = $s['runs'][$kind === 'g' ? $i : mel_tsl_run_of($s['runs'], $i)];
        $fields = array();
        if (!$s['flat'])
            $fields[] = array('info_folder', $run['dir'] !== '' ? $run['dir'] : mel_tr($lang, 'tsl_files_root'), 2);
        if ($kind === 'f')
            $fields[] = array('info_file', mel_ts_basename($s['v'][$i]['path']), 4);
        $fields[] = array('info_size', mel_size_str($kind === 'f' ? $s['v'][$i]['size'] : $run['size'], $lang), 1);
        foreach ($fields as $f)
            $blocks[] = mel_gc_field(mel_tr($lang, $f[0]), $f[1], MEL_TSF_FIELD_LH, MEL_K_C_TEXT1, $f[2]);
    }
    $it = $blocks ? MelKit::stack($blocks, 's', 'fields') : MelKit::image('', 0, 0);
    return MelKit::group(MEL_TSF_FIELDS, $it, array('w' => mel_gc_cw(), 'h' => max(0, $h)));
}

// The blocks of the card of screen $s of no line (mel_tsf_card_box): the top with the poster, the name under it.
/**
 * @param MelTsfScreen $s
 * @param string $lang
 * @return list<MelKitItem>
 */
function mel_tsf_card_top($s, $lang)
{
    $e = $s['e'];
    $c = $s['card'];
    $size = $e['size'];
    if ($size <= 0)
    {
        $files = mel_tsl_files_of($s['hash']);
        foreach ($files === null ? $s['v'] : $files as $f)
            $size += $f['size'];
    }
    $n = count($s['v']);
    $o = array('w' => mel_gc_side_w(true));
    $ls = array('ls' => MEL_TSF_FIELD_LH - MEL_K_PX_SECONDARY);
    $side = array(MelKit::text(mel_size_str($size, $lang), MEL_K_PX_LIST_LEAD, MEL_K_C_TEXT1, $o),
        MelKit::text($n . ' ' . mel_gc_plural($lang, $n, 'tsl_files'), MEL_K_PX_SECONDARY, MEL_K_C_TEXT2, $o));
    if ($c === null)
        $side[] = MelKit::text(mel_tsl_added($e, $lang, 'tsl_added_lc'), MEL_K_PX_SECONDARY, MEL_K_C_TEXT2,
            $o + $ls + array('lines' => 2));
    return array(mel_gc_card_top(true, MelKit::stack($side, array('s', 'xs'), 'side', array('h' => MEL_GC_PH))),
        MelKit::text($c !== null ? $c['name'] : $e['title'], MEL_K_PX_SECONDARY, MEL_K_C_TEXT2,
        array('w' => mel_gc_cw(), 'lines' => 3) + $ls));
}

// The counter of line $j of screen $s (mel_gc_counter): the place of its file among the video files ("12 / 73"); of a
// group none.
/**
 * @param MelTsfScreen $s
 * @param int $j
 * @return MelKitItem
 */
function mel_tsf_counter($s, $j)
{
    $f = isset($s['lines'][$j]) && $s['lines'][$j][0] === 'f';
    return mel_gc_counter($f ? $s['lines'][$j][1] + 1 : 0, count($s['v']));
}

// The builder of a line of screen $s (mel_gc_list_box, mel_gc_cursor_changes): j, on -> its children
// (mel_tsf_line_items).
/**
 * @param MelTsfScreen $s
 * @param string $lang
 * @return callable(int, bool): list<MelGcComp>
 */
function mel_tsf_line_mk($s, $lang)
{
    return function ($j, $on) use ($s, $lang)
    {
        return mel_tsf_line_items($s, $j, $on, $lang);
    };
}

// The children of line $j of screen $s, a line of the list (MelKit::list_line of mel_gc_list, from its pad): a group -
// its folder, "10 файлов · 280.4 ГБ", the chevron (MelKit::group_line), after a file or open after a line of a group a
// rule over it (MelKit::list_rule); a file - MEL_TSF_INDENT in (none in one folder), the check of a mark (the room
// of one when the pack has one), its name as it is (cut with "…"), its size at the right. $on: white on the plate of
// the focus.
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
    $list = mel_gc_list();
    $o = array('step' => MEL_GC_ROW_H, 'pad' => MEL_GC_PAD, 'px' => MEL_K_PX_ROW);
    if ($kind === 'g')
    {
        $r = $s['runs'][$i];
        $label = MelKit::cut($r['dir'] !== '' ? $r['dir'] : mel_tr($lang, 'tsl_files_root'), MEL_K_PX_ROW, '', MEL_TSF_GROUP_W);
        $count = $r['n'] . ' ' . mel_gc_plural($lang, $r['n'], 'tsl_files') . " \xC2\xB7 " . mel_size_str($r['size'], $lang);
        $d = array();
        $prev = $j > 0 ? $s['lines'][$j - 1][0] : '';
        if ($prev === 'f' || ($prev === 'g' && isset($s['open'][$i])))
        {
            $rule = MelKit::list_rule($list, "rule$j", 0);
            $d = $rule['defs'];
        }
        $g = MelKit::list_line(array(MelKit::group_line($label, $count, isset($s['open'][$i]), $on)), 's', 'group', $o);
        return array_merge($d, $g['defs']);
    }
    $f = $s['v'][$i];
    $c2 = $on ? MEL_K_C_ON_ACCENT2 : MEL_K_C_TEXT2;
    $size = MelKit::text(mel_size_str($f['size'], $lang), MEL_K_PX_ROW, $c2);
    $o['pad'] = MEL_GC_PAD + ($s['flat'] ? 0 : MEL_TSF_INDENT);
    $o['w'] = $list['w'] - MEL_GC_PAD - $o['pad'];
    $room = $o['w'] - ($size['x1'] - $size['x0']) - MEL_TSF_SIZE_GAP;
    $it = array();
    if ($s['marked'])
    {
        $seen = isset($s['seen'][$f['id']]) ? MelKit::icon_slot('k_icon_check', MEL_K_ICON_BUTTON, $c2) : null;
        $it[] = MelKit::cell($seen, MEL_K_CHECK_W);
        $room -= MEL_K_CHECK_W;
    }
    $it[] = MelKit::text(mel_ts_basename($f['path']), MEL_K_PX_ROW, $on ? MEL_K_C_ON_ACCENT : MEL_K_C_TEXT1,
        array('w' => $room));
    $it[] = MelKit::spring();
    $it[] = $size;
    $line = MelKit::list_line($it, 0, 'file', $o);
    return $line['defs'];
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
// the top (mel_gc_cursor_changes), the two lines, the fields of the card, the counter. ENTER on a group: open or close
// it, the screen replaced; on a file: its start (mel_tsl_start; of the pack kept of a card the "add" again first,
// mel_tsf_card_add), the file kept as started last. Back from the player: mel_tsf_finish.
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
        if (!mel_tsl_is_hash($h))
            return null;
        mel_log("ts section: files screen of $h: $control of a screen not kept, built anew");
        return mel_replace_act(MEL_TSF_URL . $h . ':' . ++MelTsf::$gen, mel_tsf_caption($h));
    }
    $n = count($s['lines']);
    $p = mel_gc_parse(isset($in->parent_sel_state) ? $in->parent_sel_state : null, $n);
    list($sel, $top) = $p ? $p : array($s['sel'], $s['top']);
    if ($control === 'tsf_pick')
        return mel_tsf_pick($s, $sel, $top);
    if ($control === 'tsf_fold')
        return mel_tsf_fold_all($s, $sel);
    if ($control === 'tsf_finish')
        return mel_tsf_finish($s, $sel, $top);
    $key = mel_gc_key($in);
    if ($key === null)
        return null;
    list($nsel, $ntop) = mel_gc_step($sel, $top, $n, $key);
    $s['sel'] = $nsel;
    $s['top'] = $ntop;
    MelTsf::$s = $s;
    if ($nsel === $sel)
        return null;
    $lang = mel_catv_lang();
    $ch = mel_gc_cursor_changes($sel, $top, $nsel, $ntop, $n, mel_tsf_line_mk($s, $lang));
    $ch[] = mel_gc_kids_change(mel_tsf_fields($s, $nsel, $lang), MEL_TSF_FIELDS);
    $ch[] = mel_gc_kids_change(mel_tsf_counter($s, $nsel), 'counter');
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
        $late = $s['card'] !== null ? mel_tsf_card_add($s['card']) : '';
        return mel_tsl_start($s['e'], $f['id'], 0, '', $late);
    }
    $open = $s['open'];
    if (isset($open[$i]))
        unset($open[$i]);
    else
        $open[$i] = true;
    list($s, $sel) = mel_tsf_regroup($s, $open, $i);
    // The first line kept while the group is on the screen.
    $top = max(0, min($top, count($s['lines']) - MEL_GC_VIS, $sel));
    if ($sel >= $top + MEL_GC_VIS)
        $top = $sel - MEL_GC_VIS + 1;
    return mel_tsf_relines($s, $sel, $top, "group $i " . (isset($open[$i]) ? 'opened' : 'closed'));
}

// The green key on screen $s, the cursor on line $sel: a group open - all closed, else all open (as of the online
// list, mel_lpv_fold_all); the cursor on the line of the group it was in, in the middle of the screen as there
// (mel_gc_cursor). A screen that does not fold (mel_tsf_can_fold): nothing.
/**
 * @param MelTsfScreen $s
 * @param int $sel
 * @return MelAction|null
 */
function mel_tsf_fold_all($s, $sel)
{
    if (!mel_tsf_can_fold($s) || !isset($s['lines'][$sel]))
        return null;
    list($kind, $i) = $s['lines'][$sel];
    $g = $kind === 'g' ? $i : mel_tsl_run_of($s['runs'], $i);
    $open = $s['open'] ? array() : array_fill_keys(array_keys($s['runs']), true);
    list($s, $sel) = mel_tsf_regroup($s, $open, $g);
    list($sel, $top) = mel_gc_cursor($sel, count($s['lines']));
    return mel_tsf_relines($s, $sel, $top, $open ? 'all groups opened' : 'all groups closed');
}

// Screen $s with groups $open open: array(the screen with its lines anew, the line of group $g among them).
/**
 * @param MelTsfScreen $s
 * @param array<int, bool> $open
 * @param int $g
 * @return array{MelTsfScreen, int}
 */
function mel_tsf_regroup($s, $open, $g)
{
    $s['open'] = $open;
    $s['lines'] = mel_tsl_lines($s['runs'], $s['flat'], $open);
    return array($s, (int) array_search(array('g', $g), $s['lines'], true));
}

// Screen $s with its lines anew (mel_tsf_regroup): the cursor on line $sel, $top first on the screen, the screen
// replaced ("tsf:<hash>:<n>", its next view by the kept position); $what to the log.
/**
 * @param MelTsfScreen $s
 * @param int $sel
 * @param int $top
 * @param string $what
 * @return MelAction
 */
function mel_tsf_relines($s, $sel, $top, $what)
{
    $s['sel'] = $sel;
    $s['top'] = $top;
    $s['new'] = true;
    MelTsf::$s = $s;
    mel_log("ts section: files screen of {$s['hash']}: $what, " . count($s['lines']) . ' lines, the screen replaced');
    return mel_replace_act(MEL_TSF_URL . $s['hash'] . ':' . ++MelTsf::$gen, mel_tsf_caption($s['hash'], $s['e']));
}

// Back from the player to screen $s, line $sel in focus, $top first (menu_playback_finish; the shell keeps the screen as
// it was, its checks too): the marks read anew (mel_tsl_viewed; failed - the marks of the screen before stay), the
// screen replaced by the same one at the same position ("tsf:<hash>:<n>").
/**
 * @param MelTsfScreen $s
 * @param int $sel
 * @param int $top
 * @return MelAction
 */
function mel_tsf_finish($s, $sel, $top)
{
    $seen = mel_tsl_viewed($s['hash']);
    if ($seen !== null)
    {
        $s['seen'] = $seen;
        $s['marked'] = mel_tsf_marked($s['v'], $seen);
    }
    $s['sel'] = $sel;
    $s['top'] = $top;
    $s['new'] = true;
    MelTsf::$s = $s;
    mel_log("ts section: files screen of {$s['hash']}: back from the player, line $sel, the screen replaced");
    return mel_replace_act(MEL_TSF_URL . $s['hash'] . ':' . ++MelTsf::$gen, mel_tsf_caption($s['hash'], $s['e']));
}
