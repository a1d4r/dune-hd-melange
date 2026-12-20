<?php
// The info panel of the rows on the kit (stage 9, round c6): the page of the block C1 in info_r of the shell
// (mel_catv_info), the same places as the first screen of the own card (mel_catv_c1_places), the line of the history
// under it (mel_catv_hist_row). The data of C1 of a tile: mel_catv_c1 (view_catalog.php). Measures and places of the
// kit only (MelKit), no coordinate: the frame of the shell round it is mel_catv_pane (view_catalog.php).

// The tick of the line of the history of a watched one (mel_catv_hist_row; the text of the line: mel_pg_info_text of
// progress.php): the picture of the shell, its size.
define('MEL_CATV_HIST_TICK', 'plugin_file://%shell_ext%/icons/watched_small.png');
define('MEL_CATV_HIST_TICK_W', 40);
define('MEL_CATV_HIST_TICK_H', 30);

// The line of the history of badge $b in the info panel of the catalog (stage 9, round c6), a row of the kit with no
// coordinate: the bar info MEL_K_INFO_BAR_W long (full when watched, none of it of the next episode) -s- the text of
// mel_pg_info_text (MEL_K_PX_SECONDARY, text 2), the tick of a watched movie or a series watched whole after it, as on
// its tile, then $tail (" · В избранном", a title of "Мой список"; '' none). A next episode not out yet: the clock
// in place of the bar. The text and the tail cut with "…" to the column (MEL_K_CARD_TEXT_W).
/**
 * @param MelPgBadge $b
 * @param string $lang
 * @param string $tail
 * @return MelKitItem
 */
function mel_catv_hist_row($b, $lang, $tail = '')
{
    $tk = $b['all'] || ($b['watched'] && $b['e'] < 0);
    $px = MEL_K_PX_SECONDARY;
    if (isset($b['soon']))
        $lead = MelKit::icon('k_icon_clock', MEL_K_ICON_HISTORY, MEL_K_C_TEXT2);
    else
        $lead = MelKit::bar('info', MEL_K_INFO_BAR_W, MEL_K_INFO_BAR_H, $tk || $b['watched'] ? 1
            : ($b['next'] || $b['len'] <= 0 ? 0 : min($b['pos'], $b['len']) / $b['len']));
    $w = MEL_K_CARD_TEXT_W;
    $text = mel_pg_info_text($b, $lang);
    if (!$tk)
        return MelKit::row(array($lead, MelKit::text($text . $tail, $px, MEL_K_C_TEXT2,
            array('w' => MelKit::room($w, array($lead), 's')))), 's', 'history');
    $tick = MelKit::image(MEL_CATV_HIST_TICK, MEL_CATV_HIST_TICK_W, MEL_CATV_HIST_TICK_H);
    $t = MelKit::text($text, $px, MEL_K_C_TEXT2, array('w' => MelKit::room($w, array($lead, $tick), 's')));
    $items = array($lead, $t, $tick);
    $gaps = array('s', 's', 'xs');
    if ($tail !== '')
        $items[] = MelKit::text($tail, $px, MEL_K_C_TEXT2, array('w' => max(0, MelKit::room($w, $items, $gaps))));
    return MelKit::row($items, $gaps, 'history');
}

// The place of the line of the history under the block C1 (mel_catv_hist_row): -s- and the highest such line (of a
// movie begun, of one watched: its tick), the same whatever the tile. Of a tile with no such line the description takes
// it (MelKit::facts, more; owner 11.12.2026). Measured once, out of the trace.
/**
 * @return int
 */
function mel_catv_hist_slot()
{
    static $h = 0;
    if ($h > 0)
        return $h;
    $hist = 0;
    foreach (array(false, true) as $w)
    {
        /** @var MelKitItem $row */
        $row = MelKit::untraced('mel_catv_hist_row', array(array('pos' => 1.0, 'len' => 2.0, 'watched' => $w, 's' => -1,
            'e' => -1, 'all' => false, 'next' => false), 'en'));
        $hist = max($hist, $row['bottom'] - $row['top']);
    }
    $h = MEL_K_GAP_S + $hist;
    return $h;
}

// The line of block C1 (mel_catv_c1) of tile $t in language $lang: the disk line of a title on the disk
// (mel_lib_tile_file, mel_lib_disk_line) and the TorrServer line of a tile of its row ($tsr); MelKit::c1_line keeps one
// of the two (TorrServer first: the panel of a tile of "На TorrServer" as it was). The info panel of the catalog and
// the panel of a part of a franchise (mel_cv_fr_pane).
/**
 * @param MelCatTile $t
 * @param string $lang
 * @param MelTsrTile|null $tsr
 * @param string|null $mid
 * @param MelPgBadge|null $b
 * @return array<string, mixed>
 */
function mel_catv_c1_over($t, $lang, $tsr, $mid, $b)
{
    /** @var MelKitFacts $over */
    $over = array();
    $file = $tsr === null && $mid !== null ? mel_lib_tile_file($t, $mid, $b) : null;
    if ($file)
        $over['disk'] = mel_lib_disk_line($lang, $file[0], $file[1], 'disk_copies');
    if ($tsr !== null)
    {
        $over['foot'] = mel_tsr_line_text($tsr, $lang);
        $over['foot_icon'] = MEL_TSR_LINE_ICON;
    }
    return MelKit::c1_line($over);
}

// The facts of block C1 (mel_catv_c1) of tile $t in language $lang with the line of the plates of the disk at its
// bottom of a title on the disk (mel_lib_tile_file by its movie $mid and badge $b of the history, mel_lib_disk_line;
// owner 04.12.2026) - the info panel of the catalog and the panel of a part of a franchise (mel_cv_fr_pane); $mid null
// - no line (a movie of the server not on the disk).
/**
 * @param MelCatTile $t
 * @param string|null $mid
 * @param MelPgBadge|null $b
 * @param string $lang
 * @return MelKitFacts
 */
function mel_catv_disk_c1($t, $mid, $b, $lang)
{
    return mel_catv_c1($t, $lang, mel_catv_c1_over($t, $lang, null, $mid, $b));
}

// The places of the block C1 on a wide page (MelKit::page) - of the info panel and of the first screen of the own card
// alike, so nothing jumps on the way from one to the other (stage 9, round c6): title, the title $name with no logo
// (MelKit::title_display) and under it $sub (the English name, the rest of the name of a torrent; MEL_K_PX_SECONDARY,
// text 3, 2 lines at most) when it is not the title (owner 04.12.2026: under the title with no logo, the card too),
// their bottom on the line logo of the grid, where the logo stands - none of them with $logo (the background has the
// logo in its place, mel_catv_card); c1, from the line content block C1 $block (the group of one height of the block
// C1, MelKit::facts - info_facts of the info panel, MEL_OC_C1 of the own card, there of a series the head of the
// episode in focus in its place, mel_oc_c1_block) and under it the blocks of $tail, each array(its gap to the block
// over it, the block or MelKit::spring, its gap none) - the line of the history -s- under C1 (none: the block C1 takes
// its place, mel_catv_hist_slot - the description longer, the line of the disk lower; owner 11.12.2026),
// of the own card the copy on the disk, the buttons, the head of the first row (mel_oc_kit_page); $to a line of the
// grid the place c1 goes down to at least, or array(line, gap) (MelKit::page, to; '' none). The column of both: 6
// columns from the first (MEL_K_CARD_TEXT_W).
/**
 * @param string $name
 * @param string $sub
 * @param bool $logo
 * @param MelKitItem $block
 * @param list<array{string, MelKitItem}> $tail
 * @param string|array{string, string} $to
 * @return list<array<string, mixed>>
 */
function mel_catv_c1_places($name, $sub, $logo, $block, $tail = array(), $to = '')
{
    $head = array();
    if (!$logo && $name !== '')
        $head[] = MelKit::title_display($name);
    if (!$logo && $sub !== '' && $sub !== $name)
        $head[] = MelKit::text($sub, MEL_K_PX_SECONDARY, MEL_K_C_TEXT3, array('w' => MEL_K_CARD_TEXT_W, 'lines' => 2));
    $col = array($block);
    $gaps = array();
    foreach ($tail as $t)
    {
        // A spring has no gap of its own (MelKit::stack_at): the pair round it keeps the gap after it.
        if ($t[1]['kind'] !== 'spring')
            $gaps[] = $t[0];
        $col[] = $t[1];
    }
    $c1 = array('id' => 'c1', 'cols' => array(1, 6), 'line' => 'content', 'gap' => $gaps ? $gaps : 'm', 'blocks' => $col);
    if ($to !== '')
        $c1['to'] = $to;
    return array(
        array('id' => 'title', 'cols' => array(1, 6), 'line' => 'logo',
            'gap' => MelKit::under($head ? $head[0] : null, 's'),
            'blocks' => $head),
        $c1);
}

// The info panel of the rows on the kit (stage 9, round c6): a wide page in info_r of the shell (MelKit::page with its
// corner where the shell shows it on the screen of its folder_key: mel_catv_pane_at of mel_catv_key_titles and the mode
// of the tile), the places of mel_catv_c1_places: the title with no logo on the line logo (none when the background
// has the logo in its place, mel_catv_card), the English name of the tile under it (native_title of dunemdb_cache.php:
// of a title not in English, as those of the catalog are in any interface); the block C1 of the tile (mel_catv_c1)
// from the line content, of one height whatever the tile, with the line of the plates of the disk at its bottom of a
// title on the disk (mel_lib_tile_file, mel_lib_disk_line; owner 04.12 and 11.12.2026, B2b; none of a tile of "На
// TorrServer"); -s- under it (owner 11.12.2026: s, not m - 4 px lower than before the line of the disk)
// the line of the history of a card watched or begun (mel_catv_hist_row; a title of "Мой список" with " · В избранном"
// at its end, one not watched with these words alone); none - the block C1 takes its place (mel_catv_hist_slot: the
// description the lines that fit there more, the line of the disk that much lower; owner 11.12.2026). Not a tile of a
// title:
// - a tile of "На TorrServer" not known by the history (2C, mel_tsr_info): its title, the rest of its name under it,
//   «3 файла · 61.3 ГБ» and «Добавлено 3 октября», the picture of TorrServer; a known one is the tile of its movie with
//   the line of TorrServer (the icon L2, mel_tsr_line_text) the foot of its block C1, over the line of the history
//   (owner 26.11.2026, decision 11);
// - "Show all": the name of the row, «Показать все» its line of facts;
// - the hint of an empty "Мой список": its name and what it is for, the description;
// - a folder or a franchise of the tab "Подборки": of the copy of the file of the folders (mel_fv_info).
// null without a tile (mel_catv_tile) or a row in memory or a copy (mel_catv_all_list: a stub, a message). No label
// with an empty text: whether the shell takes one is not known (MelKit::facts leaves out what is empty).
/**
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_catv_info($in)
{
    $id = mel_catv_in($in, 'item_id');
    // A folder "fold:<id>", a franchise "fr:<rid>" or "Show all" of a group "fgrp:<id>" of the tab "Подборки"
    // (view_folders.php, loaded for them only).
    list(, $bare) = mel_catv_id_mode($id);
    if (mel_catv_is_fold_tile($bare))
    {
        require_once dirname(__FILE__) . '/view_folders.php';
        return mel_fv_info($in, $id);
    }
    // A tile of "На TorrServer" (view_ts_row.php): its tile of the copy, the card of its movie by the history.
    $hash = mel_tsl_hash_of($id);
    if ($hash !== '')
    {
        $tsr = mel_tsr_tile($hash);
        $mid = mel_tsr_mid($hash);
        $t = $mid !== '' ? mel_cp_tile($mid) : null;
    }
    else
    {
        $tsr = null;
        $mid = mel_cp_mid_of($id);
        $t = mel_catv_tile($id, mel_tv_is_key(mel_catv_in($in, 'folder_key')));
    }
    // A tile of "На TorrServer" not known by the history.
    $ts_plain = $hash !== '' && !$t;
    $more_url = mel_catv_more_url($id);
    $more = $more_url !== '' ? mel_catv_all_list($more_url, false) : null;
    $lang = mel_catv_ui_lang();
    $sub = '';
    // The badge of the history of the tile; of a tile of the row "На диске": of the card its tile has (mel_disk_badge).
    $disk = $t && $mid === '' ? mel_disk_mid_of($id) : '';
    $b = $t ? ($mid !== '' ? mel_cp_badge($mid, $t['type']) : ($disk !== '' ? mel_disk_badge($disk, $t) :
        mel_pg_tile_badge($t))) : null;
    // Not known: 2C (mel_tsr_info), the picture of TorrServer; no history, no "Мой список".
    if ($ts_plain)
        list($name, $sub, $d) = mel_tsr_info($tsr, $lang);
    else if ($t)
    {
        $name = $t['name'];
        $sub = $t['englishTitle'];
        // The line of the disk (owner 04.12 and 11.12.2026, B2b) of a title on the disk, the tab "TV" too: not of a tile
        // of "На TorrServer" (the line of TorrServer in its place, the panel as it was; MelKit::c1_line).
        $d = mel_catv_c1($t, $lang, mel_catv_c1_over($t, $lang, $tsr, $mid !== '' ? $mid : $disk, $b));
    }
    // "Show all" of the row "На диске" (mel_disk_all_type): the name of the row, no listing of it.
    else if ($more || mel_disk_all_type($id) !== null)
    {
        $name = $more ? $more['st']['row']['name'] : mel_tr($lang, 'disk_row');
        $d = array('facts' => array(mel_tr($lang, 'cat_more')));
    }
    // The hint of an empty "Мой список": its name and what it is for (the tile has the short words).
    else if (mel_mlv_is_hint($id))
    {
        $name = mel_tr($lang, 'ml_title');
        $d = array('desc' => mel_tr($lang, 'ml_hint'));
    }
    else
        return null;
    list($on) = mel_catv_id_mode($id);
    $card = $ts_plain ? mel_tsr_card($on) : mel_catv_card($t, $on);
    // A title of "Мой список": " · В избранном" after the line of its history; in the list with no history the words
    // alone there.
    $ml = $t && mel_ml_in($t, $mid) !== '' ? mel_tr($lang, 'ml_in') : '';
    $under = null;
    if ($b)
        $under = mel_catv_hist_row($b, $lang, $ml !== '' ? " · $ml" : '');
    else if ($ml !== '')
        $under = MelKit::text($ml, MEL_K_PX_SECONDARY, MEL_K_C_TEXT2, array('w' => MEL_K_CARD_TEXT_W));
    if (!$under)
        $d['more'] = mel_catv_hist_slot();
    $places = mel_catv_c1_places($name, $sub, $card['logo'], MelKit::facts('info_facts', $d),
        $under ? array(array('s', $under)) : array());
    return mel_catv_info_act($in, $id, $places, $card, $on);
}

// The info panel of tile $id of the input $in (cat_info): the page of places $places (MelKit::page) at its corner of the
// screen of its folder_key (mel_catv_pane_at in the mode $on of the id), the background $card (mel_catv_card).
/**
 * @param stdClass $in
 * @param string $id
 * @param list<array<string, mixed>> $places
 * @param array{bg: string, nl: string|null, mask: string|null, logo: bool} $card
 * @param bool $on
 * @return MelAction
 */
function mel_catv_info_act($in, $id, $places, $card, $on)
{
    $page = MelKit::page('wide', 'info', array(), $places, mel_catv_pane_at(mel_catv_key_titles(mel_catv_in($in,
        'folder_key')), $on));
    $info = array(
        PluginRowsInfo::info_defs => array(mel_catv_pane($page['defs'])),
        PluginRowsInfo::bg_url => $card['bg'],
        PluginRowsInfo::nl_bg_url => $card['nl'],
        PluginRowsInfo::mask_url => $card['mask'],
        PluginRowsInfo::bg_poster_mode => false,
        PluginRowsInfo::playback_urls => null,
        PluginRowsInfo::item_id => $id);
    if (mel_catv_in($in, 'folder_key') !== '')
        $info[PluginRowsInfo::folder_key] = mel_catv_in($in, 'folder_key');
    return array(
        GuiAction::handler_string_id => PLUGIN_UPDATE_ROWS_INFO_ACTION_ID,
        GuiAction::data => array(
            PluginUpdateRowsInfoActionData::info => $info,
            PluginUpdateRowsInfoActionData::post_action => null));
}
