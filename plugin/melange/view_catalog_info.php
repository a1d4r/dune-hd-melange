<?php
// The info panel of the rows on the kit (stage 9, round c6): the page of the block C1 in info_r of the shell
// (mel_catv_info), the same places as the first screen of the own card (mel_catv_c1_places), the line of the history
// under it (mel_catv_hist_row). The data of C1 of a tile: mel_catv_c1 (view_catalog.php). Measures and places of the
// kit only (MelKit), no coordinate: the frame of the shell round it is mel_catv_pane (view_catalog.php).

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
    $room = MEL_K_CARD_TEXT_W - ($lead['x1'] - $lead['x0']) - MEL_K_GAP_S;
    $text = mel_pg_info_text($b, $lang);
    if (!$tk)
        return MelKit::row(array($lead, MelKit::text($text . $tail, $px, MEL_K_C_TEXT2, array('w' => $room))), 's',
            'history');
    $tick = MEL_K_GAP_S + MEL_PG_INFO_TICK_PW;
    $t = MelKit::text($text, $px, MEL_K_C_TEXT2, array('w' => $room - $tick));
    $items = array($lead, $t, MelKit::image(MEL_PG_INFO_TICK, MEL_PG_INFO_TICK_PW, MEL_PG_INFO_TICK_PH));
    if ($tail !== '')
        $items[] = MelKit::text($tail, $px, MEL_K_C_TEXT2,
            array('w' => max(0, $room - ($t['x1'] - $t['x0']) - $tick - MEL_K_GAP_XS)));
    return MelKit::row($items, array('s', 's', 'xs'), 'history');
}

// The places of the block C1 on a wide page (MelKit::page) - of the info panel and of the first screen of the own card
// alike, so nothing jumps on the way from one to the other (stage 9, round c6): title, the title $name with no logo
// (MelKit::title_display) and under it $sub (the English name, the rest of the name of a torrent; MEL_K_PX_SECONDARY,
// text 3, 2 lines at most) when it is not the title (owner 04.12.2026: under the title with no logo, the card too),
// their bottom on the line logo of the grid, where the logo stands - none of them with $logo (the background has the
// logo in its place, mel_catv_card); c1, from the line content the block C1 of $d (MelKit::facts, the group {$id}_facts
// of one height) and under it the blocks of $tail, each array(its gap to the block over it, the block or
// MelKit::spring, its gap none) - the line of the history -m- under C1 (none: its place empty), of the own card the
// copy on the disk, the buttons, the head of the first row (mel_oc_kit_page); $to a line of the grid the place c1
// goes down to at least, or array(line, gap) (MelKit::page, to; '' none); $block the block of c1 in place of that of $d
// (a group of its height: the head of an episode of the own card, mel_oc_c1_block; null none). The column of both: 6
// columns from the first (MEL_K_CARD_TEXT_W).
/**
 * @param string $id
 * @param string $name
 * @param string $sub
 * @param bool $logo
 * @param array{ratings?: list<array{string, string, string}>, age?: string, facts?: list<string>, genres?: list<string>, countries?: list<string>, lines?: list<string>, people_label?: string, people?: list<string>, desc?: string, foot?: string, foot_icon?: string} $d
 * @param list<array{string, MelKitItem}> $tail
 * @param string|array{string, string} $to
 * @param MelKitItem|null $block
 * @return list<array<string, mixed>>
 */
function mel_catv_c1_places($id, $name, $sub, $logo, $d, $tail = array(), $to = '', $block = null)
{
    $head = array();
    if (!$logo && $name !== '')
        $head[] = MelKit::title_display($name);
    if (!$logo && $sub !== '' && $sub !== $name)
        $head[] = MelKit::text($sub, MEL_K_PX_SECONDARY, MEL_K_C_TEXT3, array('w' => MEL_K_CARD_TEXT_W, 'lines' => 2));
    $col = array($block !== null ? $block : MelKit::facts("{$id}_facts", $d));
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
// from the line content, of one height whatever the tile; -m- under it
// the line of the history of a card watched or begun (mel_catv_hist_row; a title of "Мой список" with " · В избранном"
// at its end, one not watched with these words alone), none - its place empty. Not a tile of a title:
// - a tile of "На TorrServer" not known by the history (2C, mel_tsr_info): its title, the rest of its name under it,
//   «3 файла · 61.3 ГБ» and «Добавлено 3 октября», the picture of TorrServer; a known one is the tile of its movie with
//   the line of TorrServer (the icon L2, mel_tsr_line_text) the foot of its block C1, over the line of the history
//   (owner 26.11.2026, decision 11);
// - "Show all": the name of the row, «Показать все» its line of facts;
// - the hint of an empty "Мой список": its name and what it is for, the description.
// null without a tile (mel_catv_tile) or a row in memory or a copy (mel_catv_all_list: a stub, a message). No label
// with an empty text: whether the shell takes one is not known (MelKit::facts leaves out what is empty).
/**
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_catv_info($in)
{
    $id = mel_catv_in($in, 'item_id');
    // The focus of the screen "На диске": its tick asks the meta of its row (mel_disk_focus_step). The panel of the
    // same tile asked again (the shell after clear_cache, mel_disk_panel_anew): the focus has not moved.
    $focus = mel_disk_mid_of($id);
    if ($focus === '' || $focus !== MelDisk::$focus)
        MelDisk::$focus_t = microtime(true);
    MelDisk::$focus = $focus;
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
        $t = mel_catv_tile($id, mel_tv_is_key(mel_catv_in($in, 'folder_key')), true);
    }
    // A tile of "На TorrServer" not known by the history.
    $ts_plain = $hash !== '' && !$t;
    $more_url = mel_catv_more_url($id);
    $more = $more_url !== '' ? mel_catv_all_list($more_url, false) : null;
    $lang = mel_catv_ui_lang();
    $sub = '';
    // Not known: 2C (mel_tsr_info), the picture of TorrServer; no history, no "Мой список".
    if ($ts_plain)
        list($name, $sub, $d) = mel_tsr_info($tsr, $lang);
    else if ($t)
    {
        $name = $t['name'];
        $sub = $t['englishTitle'];
        $d = mel_catv_c1($t, $lang, $tsr ? array('foot' => mel_tsr_line_text($tsr, $lang), 'foot_icon' => MEL_TSR_LINE_ICON)
            : array());
    }
    // "Show all" of the row "На диске" (mel_disk_all_url): the name of the row, no listing of it.
    else if ($more || mel_disk_all_url($id) !== '')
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
    // alone there. A tile of the row "На диске": of the card its tile has (mel_disk_badge).
    $disk = $t && $mid === '' ? mel_disk_mid_of($id) : '';
    $b = $t ? ($mid !== '' ? mel_cp_badge($mid, $t['type']) : ($disk !== '' ? mel_disk_badge($disk, $t) :
        mel_pg_tile_badge($t))) : null;
    $ml = $t && mel_ml_in($t, $mid) !== '' ? mel_tr($lang, 'ml_in') : '';
    $under = null;
    if ($b)
        $under = mel_catv_hist_row($b, $lang, $ml !== '' ? " · $ml" : '');
    else if ($ml !== '')
        $under = MelKit::text($ml, MEL_K_PX_SECONDARY, MEL_K_C_TEXT2, array('w' => MEL_K_CARD_TEXT_W));
    $places = mel_catv_c1_places('info', $name, $sub, $card['logo'], $d, $under ? array(array('m', $under)) : array());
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
