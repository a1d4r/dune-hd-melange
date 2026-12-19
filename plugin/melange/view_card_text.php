<?php
// The window of the full text T2 over the own card (round c7 text_T2_*, owner 04.12.2026: INFO opens it; H4 of round
// c7b: the item «Описание серии / сериала / фильма» of «Действия» when the text on the screen is cut): what it shows at
// a place of the card (mel_oc_text_on), the item (mel_oc_text_items), its open over the screen of the card
// (mel_oc_text_open), its keys (mel_oc_text_input). The window is MelKit::text_box in the overlay of the screen
// (kit_ovl.php), the shade of the record of the screen (dim_strong, mel_oc_scr_of). The page of a person opens it too
// (view_person.php: a poster by mel_oc_text_tile, the biography by pars; mel_oc_text_show with the record of its screen).
// Needs view_card.php (MelOc, mel_oc_scr_of), view_card_series.php (mel_oc_ep), view_card_series_kit.php
// (mel_oc_ep_title, mel_oc_ep_line, mel_oc_c1_block), view_card_rows_kit.php (mel_oc_desc, mel_oc_ri_tile,
// mel_oc_ri_c1), card_meta.php (mel_cm_ep_full), playback.php (mel_se), kit.php, kit_ovl.php,
// gcomps.php, main.php.
// PHP 5.3.6, firmware API only. Types in the PHPDoc: phpstan-types.neon of the repository.

// The prefix of the ids of the window: tw_dim, tw_win, tw_head, tw_facts, tw_text, tw_thumb, tw_b0.
define('MEL_OC_TW', 'tw');

// What the window of the full text shows at place $pos of card $c laid out as $l: of the episode in focus in the row its
// title (mel_oc_ep_title; none: the title of the card), the line of its head («S1 E3 · 11 февраля 2008 · 49 мин»:
// mel_se and mel_oc_ep_line, as mel_oc_ep_head) and its description (not out yet: none, as the head; as the meta keeps
// it - mel_oc_text_open asks for one cut there whole); of the poster in focus in a row of posters of "down" with its
// head (mel_oc_ri_tile, owner: the full text of what is in focus) its title, the line of facts of its head and the
// description of its tile; elsewhere of the title of the card its title, the line of facts of its block C1
// (MelKit::facts_text) and its description (mel_oc_desc, as C1 and "About"). kind: ep, series or movie (the label of
// the item; of a poster by its type); cut: the text of that place is cut on the screen - the head of the episode or the
// block C1 ends with "…" (their cut, MelKit::facts) at the buttons, the tabs and the row, the block C1 of the head of
// the poster in focus; elsewhere below them (the cast, "About") the first screen is not seen: false. poster: the id of
// the tile of that poster ('' elsewhere; the log of the window).
/**
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param MelOcPos $pos
 * @return array{kind: string, title: string, facts: string, text: string, cut: bool, poster: string}
 */
function mel_oc_text_on($c, $l, $pos)
{
    $p = mel_oc_ri_tile($c, $l, $pos);
    if ($p)
        return mel_oc_text_tile($p, $c['ui']);
    $ep = $pos['z'] === 'row' ? mel_oc_ep($c, $pos['s'], $pos['e']) : null;
    $head = in_array($pos['z'], array('btn', 'pill', 'row'), true) ? mel_oc_c1_block($c, $l, $pos) : null;
    $cut = $head !== null && !empty($head['cut']);
    if ($ep)
    {
        $when = mel_oc_ep_line($ep, null, $c['ui'], false);
        return array('kind' => 'ep', 'title' => $ep['title'] !== '' ? mel_oc_ep_title($c, $ep) : mel_clean($c['tile']['name']),
            'facts' => mel_se($ep['s'], $ep['e']) . ($when !== '' ? " · $when" : ''), 'text' => $ep['soon'] ? '' : $ep['desc'],
            'cut' => $cut, 'poster' => '');
    }
    return array('kind' => $c['tile']['type'] === 'series' ? 'series' : 'movie', 'title' => mel_clean($c['tile']['name']),
        'facts' => MelKit::facts_text($l['kit']['d']), 'text' => mel_oc_desc($c), 'cut' => $cut,
        'poster' => '');
}

// What the window of the full text shows of poster $t in interface $ui, as at its head over a row (mel_oc_ri_c1): its
// title, the line of facts of that head, the description of the tile ('' of a light one: the window with no text);
// cut: that head cuts its block C1 (MelKit::facts); poster: the id of the tile (the log of the window). Of the own card
// (mel_oc_text_on) and of the page of a person (view_person.php).
/**
 * @param MelCatTile $t
 * @param string $ui
 * @return array{kind: string, title: string, facts: string, text: string, cut: bool, poster: string}
 */
function mel_oc_text_tile($t, $ui)
{
    $d = mel_oc_ri_c1($t, $ui);
    $f = MelKit::facts('ri_facts', $d);
    return array('kind' => $t['type'] === 'series' ? 'series' : 'movie', 'title' => mel_clean($t['name']),
        'facts' => MelKit::facts_text($d), 'text' => $t['description'], 'cut' => !empty($f['cut']), 'poster' => $t['id']);
}

// The item of «Действия» of card $c ($key) by the text $t of its place (mel_oc_text_on; H4): «Описание серии» (of the
// episode in focus), «Описание сериала», «Описание фильма» with the icon info and the key INFO at its right - only when
// that text is cut; its act card_info, as INFO.
/**
 * @param string $key
 * @param MelOcCard $c
 * @param array{kind: string, title: string, facts: string, text: string, cut: bool, poster: string} $t
 * @return list<MelKpItem>
 */
function mel_oc_text_items($key, $c, $t)
{
    if (!$t['cut'])
        return array();
    return array(array('id' => 'text', 'label' => mel_tr($c['ui'], "card_text_{$t['kind']}"), 'icon' => 'k_icon_info',
        'key' => 'INFO', 'act' => mel_input('card_info', array('c' => $key))));
}

// card_info (INFO, the item of mel_oc_text_items) of card $c ($key) at place $pos of layout $l: the window of the full
// text of that place (mel_oc_text_on, cut or not; of an episode its description whole, mel_cm_ep_full: asked when the
// meta keeps it cut) over its screen, by the record of the screen at that place (mel_oc_scr_of: its map back, its
// timer, its shade), the first page.
/**
 * @param string $key
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param MelOcPos $pos
 * @return MelAction|null
 */
function mel_oc_text_open($key, $c, $l, $pos)
{
    $scr = mel_oc_scr_of($key, $c, $l, $pos);
    $t = mel_oc_text_on($c, $l, $pos);
    $ep = $t['kind'] === 'ep' ? mel_oc_ep($c, $pos['s'], $pos['e']) : null;
    if ($ep && !$ep['soon'])
        $t['text'] = mel_cm_ep_full($c['tile'], $ep);
    $tw = mel_oc_text_new($t['title'], $t['facts'], $t['text'], $c['ui'], isset($scr['dim']) ? $scr['dim'] : '');
    return mel_oc_text_show($scr, $tw, 'the full text of the ' . ($t['poster'] !== '' ?
        "poster {$t['poster']} ({$t['kind']})" : $t['kind']) . ($t['cut'] ? '' : ', not cut') . ', ' .
        mb_strlen($t['text'], 'UTF-8') . ' characters');
}

// The state of a window of the full text (MelOcText) of title $title, facts $facts, text $text in language $ui with the
// shade $dim, at its first page.
/**
 * @param string $title
 * @param string $facts
 * @param string $text
 * @param string $ui
 * @param string $dim
 * @return MelOcText
 */
function mel_oc_text_new($title, $facts, $text, $ui, $dim)
{
    return array('title' => $title, 'facts' => $facts, 'text' => $text, 'top' => 0, 'ui' => $ui, 'dim' => $dim);
}

// The start of a line of the log of the window of the full text over the screen of owner $owner: "card: person
// tmdb:<id>: " over the screen of a person (view_person.php), "card: own <key>: " over the own card.
/**
 * @param string $owner
 * @return string
 */
function mel_oc_text_who($owner)
{
    return strpos($owner, 'person:') === 0 ? 'card: person tmdb:' . substr($owner, 7) . ': ' : "card: own $owner: ";
}

// The window of the full text of state $tw (MelOcText, its first page) over the screen of record $scr (MelOvlScreen,
// its owner the keys of the window, mel_oc_text_map), logged $log after the owner (mel_oc_text_who; ", more than a
// page" after it when it is so).
/**
 * @param MelOvlScreen $scr
 * @param MelOcText $tw
 * @param string $log
 * @return MelAction|null
 */
function mel_oc_text_show($scr, $tw, $log)
{
    $w = mel_oc_text_box($tw);
    mel_log(mel_oc_text_who($scr['owner']) . $log . ($w['down'] > 0 ? ', more than a page' : ''));
    return mel_ovl_open($scr, array('tw' => $tw), mel_oc_text_map($scr['owner']), $w['it']['defs']);
}

// The window of state $tw (MelOcText) at its page (MelKit::text_box): the button «Закрыть» in focus; with pars its
// paragraphs instead of the text (the biography of a person, view_person.php).
/**
 * @param MelOcText $tw
 * @return array{it: MelKitItem, top: int, up: int, down: int}
 */
function mel_oc_text_box($tw)
{
    $v = array('id' => MEL_OC_TW, 'dim' => $tw['dim'], 'title' => $tw['title'], 'facts' => $tw['facts'],
        'text' => $tw['text'], 'top' => $tw['top'], 'buttons' => array(array('label' => mel_tr($tw['ui'], 'close'),
        'icon' => 'k_icon_x', 'state' => 'focus')));
    if (isset($tw['pars']))
        $v['pars'] = $tw['pars'];
    return MelKit::text_box($v);
}

// The action map of the open window of the full text of the screen of owner $owner: UP, DOWN, P+, P- turn the page;
// ENTER («Закрыть»), RETURN and INFO close it; the other keys none (the card under it does not move).
/**
 * @param string $owner
 * @return array<string, MelAction>
 */
function mel_oc_text_map($owner)
{
    $map = array();
    foreach (array(GUI_EVENT_KEY_UP => 'up', GUI_EVENT_KEY_DOWN => 'down', GUI_EVENT_KEY_P_PLUS => 'up',
        GUI_EVENT_KEY_P_MINUS => 'down', GUI_EVENT_KEY_ENTER => 'close', GUI_EVENT_KEY_RETURN => 'close',
        GUI_EVENT_KEY_INFO => 'close') as $ev => $k)
        $map[$ev] = mel_ovl_input('tw_key', $owner, array('k' => $k));
    return $map;
}

// tw_key: a key of the open window of the full text. A stale screen: close_and_run (mel_ovl_stale). A live one with no
// window (a key that came after the close, before its map was applied): none. Else: close - the close, the card as it
// was; up, down - the page before and after (none at the first and the last page; the text by the children of its
// group, mel_ovl_change); another: none.
/**
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_oc_text_input($in)
{
    $a = mel_ovl_stale($in);
    if ($a)
        return $a;
    $st = mel_ovl_st();
    if (!$st || !$st['open'] || !isset($st['tw']))
    {
        mel_log('card: the window of the full text: a key after the close, none');
        return null;
    }
    $k = isset($in->k) && is_string($in->k) ? $in->k : '';
    if ($k === 'close')
    {
        mel_log(mel_oc_text_who($st['scr']['owner']) . 'the window of the full text closed');
        return mel_ovl_close();
    }
    if ($k !== 'up' && $k !== 'down')
        return null;
    $tw = $st['tw'];
    $w = mel_oc_text_box($tw);
    if ($w[$k] === $w['top'])
        return null;
    $tw['top'] = $w[$k];
    $st['tw'] = $tw;
    mel_ovl_set($st);
    $w = mel_oc_text_box($tw);
    return mel_ovl_change(array(mel_gc_change(MEL_OC_TW . '_text', null, GCOMP_TRANSITION_NONE,
        MelKit::kids($w['it'], MEL_OC_TW . '_text'))), $st['scr']['sel']);
}
