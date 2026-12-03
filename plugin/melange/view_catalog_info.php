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
// alike, so nothing jumps on the way from one to the other (stage 9, round c6): title, the title with no logo $title
// (MelKit::title_display; '' none: the logo is in the background) and under it $sub (the English name, MEL_K_PX_SECONDARY,
// text 3, 2 lines at most; '' none), their bottom on the line logo of the grid, where the logo stands; c1, from the line
// content the block C1 of $d (MelKit::facts, the group {$id}_facts of one height) and -m- under it $under (the line of
// the history; null none: its place empty). The column of both: 6 columns from the first (MEL_K_CARD_TEXT_W).
/**
 * @param string $id
 * @param string $title
 * @param string $sub
 * @param array{ratings?: list<array{string, string, string}>, age?: string, facts?: list<string>, genres?: list<string>, countries?: list<string>, people_label?: string, people?: list<string>, desc?: string} $d
 * @param MelKitItem|null $under
 * @return list<array<string, mixed>>
 */
function mel_catv_c1_places($id, $title, $sub, $d, $under)
{
    $head = array();
    if ($title !== '')
        $head[] = MelKit::title_display($title);
    if ($sub !== '')
        $head[] = MelKit::text($sub, MEL_K_PX_SECONDARY, MEL_K_C_TEXT3, array('w' => MEL_K_CARD_TEXT_W, 'lines' => 2));
    $col = array(MelKit::facts("{$id}_facts", $d));
    if ($under !== null)
        $col[] = $under;
    return array(
        array('id' => 'title', 'cols' => array(1, 6), 'line' => 'logo',
            'gap' => MelKit::under($head ? $head[0] : null, 's'),
            'blocks' => $head),
        array('id' => 'c1', 'cols' => array(1, 6), 'line' => 'content', 'gap' => 'm', 'blocks' => $col));
}

// The info panel of the rows on the kit (stage 9, round c6): a wide page in info_r of the shell (MelKit::page with its
// corner: MEL_CATV_CARD_X, where the shell has it on a screen of a card background - at CARD_X itself, or at PANE_X moved
// by the strip of the row titles; MEL_CATV_PANE_Y), the places of mel_catv_c1_places: the title with no logo on the line
// logo (none when the background has the logo in its place, mel_catv_card), the English name of the tile under it when
// it is not the title (native_title of dunemdb_cache.php: of a title not in English, as those of the catalog are in any
// interface); the block C1 of the tile (mel_catv_c1) from the line content, of one height whatever the tile; -m- under it
// the line of the history of a card watched or begun (mel_catv_hist_row; a title of "Мой список" with " · В избранном"
// at its end, one not watched with these words alone), none - its place empty. Not a tile of a title:
// - a tile of "На TorrServer" not known by the history: its title, the line of the torrent and the rest of its name
//   (mel_tsr_info), the picture of TorrServer; a known one is the tile of its movie with the line of the torrent
//   (mel_tsr_line_text) in place of the cast (owner 26.11.2026: over the line of the history);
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
        list($name, $d) = mel_tsr_info($tsr, $lang);
    else if ($t)
    {
        $name = $t['name'];
        $sub = $t['englishTitle'] !== $name ? $t['englishTitle'] : '';
        $d = mel_catv_c1($t, $lang);
        if ($tsr)
            $d = array_merge($d, array('people_label' => '', 'people' => array(mel_tsr_line_text($tsr, $lang))));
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
    $logo = $card['logo'];
    $places = mel_catv_c1_places('info', $logo ? '' : $name, $logo ? '' : $sub, $d, $under);
    $page = MelKit::page('wide', 'info', array(), $places, array(MEL_CATV_CARD_X, MEL_CATV_PANE_Y));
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
