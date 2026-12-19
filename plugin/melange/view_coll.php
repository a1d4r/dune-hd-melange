<?php
// The screen of the section "Коллекция" (layout B «Стена», knowledge of the data: collection.php): a GComps folder
// "coll" over the catalog, on the wide page of the UI kit - the title, the row of buttons «Подобрать», the order,
// «Наугад» with the counter at its right (the titles shown; « · медиатека обновляется» after it while the library is
// indexed), under that row the files of no card when there are some, the wall of posters (MelKit::poster)
// MEL_K_WALL_COLS a row.
// The way in: an icon on the strip of the catalog after "На TorrServer" and its item of POP UP, only when the collection
// has a title (mel_cv_on: of the index in memory, no read); "Show all" of the row "На диске" (of a tab: that type picked,
// mel_cv_open).
// The wall - its rows, tiles, the ring and the steps on it (G1): view_coll_wall.php. Right of the wall the column of
// the marks of the order (MelKit::marks: the letters by title, else the scale of the order; mel_cv_mark_label): → from
// the last column (and the last tile) onto the mark of the tile in focus, ↑/↓ (P+/P- by 5) along the marks, ENTER - the
// wall to the first title of the mark, ← too when the mark is another than the one of the tile, else back to that tile,
// the wall as it was (no jump on each ↑/↓: a new window costs 0.25-0.6 s of posters on the Dune). ENTER on a
// tile: the own card of its pair, of a title of no IMDb and no TMDB the card of the Dune (mel_disk_enter); on the order -
// the menu of the orders (the side panel of the kit, mel_cv_sort_menu: the wall from its start in the order chosen); on
// «Наугад» - the card of a title of the wall not watched (mel_coll_random); on «Подобрать» - its panel
// (view_coll_pick.php: the filter, the wall behind it anew on each check); on a franchise - its screen
// (view_coll_fr.php: "coll_fr:<c_id>", the same wall of its parts, the state of this screen with fr set). POP UP: on
// a tile of a pair the items of a title of the catalog (mel_catv_tile_menu), then those of the screen - «Сортировка ›»,
// «Наугад», «Франшизы по частям» / «Франшизы одной плиткой» where the franchises fold (mel_cv_menu, mel_cv_fold: kept
// across the opens, mel_coll_fold). RETURN: a search on - it off; from the wall not at its start - the wall to its
// start, the focus on «Подобрать»; else back to the catalog.
// A filter on: after «Наугад» in the row of the buttons a chip of each field on (a small outline button, MelKit::button
// line, size sm, on the middle of the row: «Фантастика», «IMDb от 7»), as many as fit before the counter, the rest one
// chip «+N» (mel_cv_chips); ENTER on a chip - the panel «Подобрать» on the options of its field, on «+N» - on the
// fields. No title of the filter: in the middle of the place of the wall «Ничего не нашлось» and «Сбросить фильтр»
// (mel_cv_nothing; in focus when the focus was on the wall, mel_cv_fit; ENTER - the wall of no filter, the focus on its
// first tile); POP UP «Подобрать» and «Сбросить фильтр» too (mel_cv_menu). Whether a view is filtered: mel_cv_filtered.
// The search (spec §8, owner 04.12.2026): the dialog of the shell with the keyboard of the Dune (mel_cv_search_ask, the
// last query in it) by SEARCH, POP UP «Поиск по коллекции» and the round button of the magnifier last in the row after
// the chips; OK - the wall of what it finds in the collection (mel_cv_search, with the filter as it is), the chip «Поиск:
// ин» first of the chips (ENTER - the dialog again), «N из M», no column of the marks; an empty query, «Сбросить
// фильтр» and RETURN (first) take it off, «Сбросить» of the panel «Подобрать» does not. The screen of a franchise has
// none: no magnifier, no chip, no q (ENTER on a franchise found opens it of no search), SEARCH there that of the catalog.
// The state of the screen is its sel_state (MelCvState: the filter, the order, the search, the id of the tile in focus -
// mel_coll_item_id, its place only a hint, the zone of the focus and its mark in the column), the view of the data taken
// once a request (mel_coll_view).
// Needs view_coll_wall.php, collection.php, kit.php, view_catalog.php (mel_catv_lang, mel_catv_open_act,
// mel_catv_invalidate, mel_catv_tile_menu, mel_catv_menu_join), view_coll_pick.php (mel_cv_pick_open, mel_cv_pick,
// mel_cv_of_line, mel_cv_chip_label), view_my_list.php (mel_mlv_is_screen), main.php (mel_screen_key_acts), view_coll_fr.php (the screen of a
// franchise), disk_row.php
// (mel_disk_enter, MEL_DISK_RID), catalog_card.php (MEL_CARD_DELAY), view_gcomps.php
// (mel_gc_plural), kit_ovl.php (mel_ovl_slot, mel_ovl_drop), kit_panel.php (mel_kp_open), catalog.php (mel_cat_query),
// playback.php (mel_replace_act), main.php. PHP 5.3.6, firmware API only. Types in the PHPDoc: phpstan-types.neon of the repository.

define('MEL_CV_URL', 'coll');
// The icon of the strip and of its item of POP UP: Lucide hard-drive in the grey of the icons of the strip, 64x64, the
// glyph 48x48 at 8, 8 (the N of coll<N> goes up when it changes: the shell keeps a picture by its URL).
define('MEL_CV_ICON', 'plugin_file://img/coll1_logo.png');
// num_steps of a change_gcomps.
define('MEL_CV_STEPS', 5);

class MelCv
{
    // By the address of a screen of the collection open (its keys tell it: from), the sel_state it was sent last
    // (mel_cv_sent) and the rev of the data (MelColl::$rev) it was built of: a key of another state (a php_server
    // started anew) or of other data - the screen built anew. Closed by RETURN - gone; those here are invalidated after
    // the player (mel_catv_mains_urls). given: of a view, the sel_state the shell gave it (the state before mel_cv_fit;
    // null none, and after a change_gcomps) - the shell built anew (r25) sends it with its keys, not the one fitted.
    // fold: the franchises folded or not (mel_coll_fold) it was built with - of another screen switched since, old.
    /** @var array<string, array{st: string, rev: int, given: string|null, fold: bool}> */
    public static $shown = array();
    // By the address of a screen, the sel_state its tick put it anew in (of a franchise, mel_cv_fr_load; of the
    // collection: a search typed while the data changed, mel_cv_input; its open of a type, mel_cv_open): the view anew
    // (plugin_replace_path, an open give none) takes it once.
    /** @var array<string, string> */
    public static $load = array();
    // The last search of the collection (mel_cv_search: not ''), the field of its dialog starts with it when no search is
    // on; till php_server starts again.
    /** @var string */
    public static $last_q = '';
}

// The collection has a title to show (mel_lib_titles: of the index in memory, of the pairs; no read of folder_movies).
/**
 * @return bool
 */
function mel_cv_on()
{
    return count(mel_lib_titles()) > 0;
}

// The open of the screen from screen $from: over it, in place of a screen of Fav (as mel_mlv_open). $type ('movie',
// 'series'; "Show all" of the row "На диске" of a tab, mel_disk_all_act): the screen with that type picked as in
// «Подобрать» (its chip), the state of its view (MelCv::$load: an open gives no sel_state); '' - as it is (the key
// unset: the open owns it, of no view between two opens).
/**
 * @param string $from
 * @param string $type
 * @return MelAction
 */
function mel_cv_open($from, $type = '')
{
    $replace = mel_mlv_is_screen($from);
    $bit = mel_coll_opt_bit('type', $type);
    if ($bit)
        MelCv::$load[MEL_CV_URL] = json_encode(array_merge(mel_cv_state0(), array('f' => array('type' => $bit))));
    else
        unset(MelCv::$load[MEL_CV_URL]);
    mel_log('collection screen: open' . ($replace ? ' in place' : '') . ($bit ? " of $type" : ''));
    $caption = mel_tr(mel_catv_lang(), 'coll_title');
    return $replace ? mel_replace_act(MEL_CV_URL, $caption) : mel_catv_open_act(MEL_CV_URL, $caption);
}

// The state of a new screen: no filter, by title, the focus on the first tile; fr - of the screen of a franchise, its
// key ("c:<c_id>"), '' the collection.
/**
 * @return MelCvState
 */
function mel_cv_state0()
{
    return array('f' => array(), 's' => 'title', 'q' => '', 'id' => '', 'at' => 0, 'z' => 'wall', 'b' => 0, 'c' => 0,
        'top' => 0, 'base' => 0, 'mi' => 0, 'fr' => '');
}

// The state of sel_state $raw (JSON of mel_cv_state0), null for none or another; an order not of mel_coll_sorts - the
// order of a new screen.
/**
 * @param mixed $raw
 * @return MelCvState|null
 */
function mel_cv_parse($raw)
{
    $j = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
    if (!is_array($j))
        return null;
    $j += array('fr' => '');
    $st = mel_cv_state0();
    foreach ($st as $k => $v)
    {
        if (!isset($j[$k]) || gettype($j[$k]) !== gettype($v))
            return null;
    }
    $f = array();
    foreach ($j['f'] as $k => $m)
    {
        if (is_string($k) && is_int($m))
            $f[$k] = $m;
    }
    if (!in_array($j['z'], array('wall', 'btn', 'marks', 'nothing'), true))
        return null;
    $s = in_array($j['s'], mel_coll_sorts(), true) ? strval($j['s']) : $st['s'];
    return array('f' => $f, 's' => $s, 'q' => strval($j['q']), 'id' => strval($j['id']),
        'at' => max(0, intval($j['at'])), 'z' => strval($j['z']), 'b' => max(0, intval($j['b'])),
        'c' => max(0, min(MEL_K_WALL_COLS - 1, intval($j['c']))), 'top' => max(0, intval($j['top'])),
        'base' => max(0, intval($j['base'])), 'mi' => max(0, intval($j['mi'])), 'fr' => strval($j['fr']));
}

// Whether view $v shows less than all: a filter on (its chips) or a search (its q). The one place it is told (the counter
// «N из M», «Ничего не нашлось», «Сбросить фильтр»).
/**
 * @param MelCollView $v
 * @return bool
 */
function mel_cv_filtered($v)
{
    return $v['chips'] || $v['q'] !== '';
}

// The button in focus in the row of the ids $ids, it at place $b of the row before of the ids $was: the one of the same
// id, gone - the nearest left of it there is; no $was - place $b, at most the last (mel_cv_fit, mel_pk_busy).
/**
 * @param int $b
 * @param list<string> $was
 * @param list<string> $ids
 * @return int
 */
function mel_cv_btn_keep($b, $was, $ids)
{
    for ($i = min($b, count($was) - 1); $i >= 0; $i--)
    {
        $k = array_search($was[$i], $ids, true);
        if (is_int($k))
            return $k;
    }
    return max(0, min($b, count($ids) - 1));
}

// State $st fitted to view $v in language $lang - the one place of the focus of a view anew (get_folder_view, the order,
// a check of the panel, the reset: the same state and view, the same focus). The button: of the row $was the focus was
// on (the ids of mel_cv_btns of the view before) the one of the same id, gone - the nearest left of it there is (a chip
// of a field off, «+N» when all fit now); no $was - its place, at most the last. The mark one of the column; the place
// of the tile of its id (mel_coll_item_at, its place a hint; gone - that place), its id anew; the top kept when the row
// of the focus is on the screen with it, else that row first; the base the top. No tile: the focus on the buttons stays
// there; from the wall (the column, «Сбросить фильтр») of a filtered view (mel_cv_filtered) onto «Сбросить фильтр»
// (nothing), else onto the buttons; no button (a franchise) - the wall, empty. A tile and the
// focus on «Сбросить фильтр»: onto the wall.
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param string $lang
 * @param list<string> $was
 * @return MelCvState
 */
function mel_cv_fit($v, $st, $lang, $was = array())
{
    $ids = array();
    foreach (mel_cv_btns($v, $st, $lang) as $b)
        $ids[] = $b['id'];
    $st['b'] = mel_cv_btn_keep($st['b'], $was, $ids);
    // No button (the screen of a franchise): the focus on the wall.
    $st['z'] = !$ids && $st['z'] === 'btn' ? 'wall' : $st['z'];
    $st['mi'] = max(0, min($st['mi'], count($v['marks']) - 1));
    $at = mel_coll_item_at($v, $st['id'], $st['at']);
    if ($at < 0)
        return array_merge($st, array('id' => '', 'at' => 0, 'z' => !mel_cv_filtered($v) ? ($ids ? 'btn' : 'wall') :
            ($st['z'] === 'btn' && $ids ? 'btn' : 'nothing'), 'top' => 0, 'base' => 0));
    $st['z'] = $st['z'] === 'nothing' ? 'wall' : $st['z'];
    $st['at'] = $at;
    $st['id'] = mel_coll_item_id($v, $v['items'][$at]);
    $row = intval($at / MEL_K_WALL_COLS);
    if ($st['top'] > mel_cv_max_top($v, $st) || $row < $st['top'] || $row >= $st['top'] + mel_cv_vis($st))
        $st['top'] = min($row, mel_cv_max_top($v, $st));
    $st['base'] = $st['top'];
    return $st;
}

// The buttons of the row of the screen of state $st of view $v in language $lang, in their order: id (what ENTER on it
// asks, $do of mel_cv_step), label, icon, line (an outline button: a chip) - «Подобрать», the order of $st («По
// рейтингу»), «Наугад», then the chips (mel_cv_chips: q - the search, chip:<field>, more), last search - the round
// button of the magnifier (owner 04.12.2026: the chips take the room it leaves). Of them the drawing, the widths, their
// count and ENTER. The screen of a franchise: none (owner 14.12.2026).
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param string $lang
 * @return list<MelCvBtn>
 */
function mel_cv_btns($v, $st, $lang)
{
    if ($st['fr'] !== '')
        return array();
    $head = array(
        array('id' => 'pick', 'label' => mel_tr($lang, 'coll_pick'), 'icon' => 'k_icon_sliders-horizontal', 'line' => false),
        array('id' => 'sort', 'label' => mel_tr($lang, 'coll_sort_' . $st['s']), 'icon' => 'k_icon_arrow-up-down',
            'line' => false),
        array('id' => 'random', 'label' => mel_tr($lang, 'coll_random'), 'icon' => 'k_icon_shuffle', 'line' => false));
    $tail = array(array('id' => 'search', 'label' => '', 'icon' => 'k_icon_search', 'line' => false));
    return array_merge($head, mel_cv_chips($v, array_merge($head, $tail), $lang, $st['q']), $tail);
}

// Button $b of mel_cv_btns drawn in state $state ('' - a chip in its outline); a chip the small button (size sm, owner
// 04.12.2026: lower than the buttons, on the middle of their row); of no label (the magnifier) the round button of the kit.
/**
 * @param MelCvBtn $b
 * @param string $state
 * @return MelKitItem
 */
function mel_cv_btn_item($b, $state = '')
{
    return MelKit::button($b['label'], $b['icon'], $state === '' && $b['line'] ? 'line' : $state,
        $b['line'] ? array('size' => 'sm') : array());
}

// How wide button $b of mel_cv_btns is drawn (one geometry in all its states).
/**
 * @param MelCvBtn $b
 * @return int
 */
function mel_cv_btn_w($b)
{
    $it = mel_cv_btn_item($b);
    return $it['x1'] - $it['x0'];
}

// The chip «+N» of $n chips not shown.
/**
 * @param int $n
 * @param string $lang
 * @return MelCvBtn
 */
function mel_cv_more($n, $lang)
{
    return array('id' => 'more', 'label' => str_replace('{n}', strval($n), mel_tr($lang, 'coll_more')), 'icon' => '',
        'line' => true);
}

// The chips of view $v in language $lang: first the one of the search when it is on (q: «Поиск: ин» of the query $q as
// typed, mel_cv_q_label), then those of the filter (its fields on, in their order - mel_coll_view chips - but «Просмотр»
// last, as B3: «Фантастика · 2010-е · IMDb от 7 · Не смотрел»), those that fit in the row of the buttons with the
// buttons $fixed and the counter whole (mel_cv_count_line), MEL_K_GAP_S between each two and around the spring before
// the counter; the rest of the filter one chip «+N» last (it fits with those before it). The chip of the search never
// goes into «+N»: its query is cut to the room the row leaves it with «+N» of all the chips of the filter (review of
// stage 7); less than ~3 letters of it there (3 sizes of the font of the chip; a shorter query whole) - no «+N» either,
// the filter told by the counter «N из M» alone (short review of stage 7).
/**
 * @param MelCollView $v
 * @param list<MelCvBtn> $fixed
 * @param string $lang
 * @param string $q
 * @return list<MelCvBtn>
 */
function mel_cv_chips($v, $fixed, $lang, $q = '')
{
    $l = MelKit::wall_list();
    $room = $l['w'] - MelKit::w(mel_cv_count_line($v, $lang), MEL_K_PX_SECONDARY) - (count($fixed) + 1) * MEL_K_GAP_S;
    foreach ($fixed as $b)
        $room -= mel_cv_btn_w($b);
    $chips = $last = array();
    foreach ($v['chips'] as $c)
    {
        if ($c[0] === 'seen')
            $last[] = $c;
        else
            $chips[] = $c;
    }
    $bs = array();
    foreach (array_merge($chips, $last) as $c)
        $bs[] = array('id' => 'chip:' . $c[0], 'label' => mel_cv_chip_label($c[0], $c[1], $lang), 'icon' => '', 'line' => true);
    $n = count($bs);
    $q_chip = array();
    if ($v['q'] !== '')
    {
        // The room of the query: that of the row less «+N» of all, the chip of a query 'x' with the width of 'x' back.
        $b = array('id' => 'q', 'label' => mel_cv_q_label('x', $lang), 'icon' => '', 'line' => true);
        $w = $room - MEL_K_GAP_S - mel_cv_btn_w($b) + MelKit::w('x', MEL_K_PX_BTN_SM);
        $more = $n ? mel_cv_btn_w(mel_cv_more($n, $lang)) + MEL_K_GAP_S : 0;
        if ($w - $more >= min(3 * MEL_K_PX_BTN_SM, MelKit::w(trim($q), MEL_K_PX_BTN_SM)))
            $w -= $more;
        else
            $bs = array();
        // Its first letter at least, the counter cut then (mel_cv_head_row).
        $b['label'] = mel_cv_q_label($q, $lang,
            max($w, MelKit::w(mb_substr(trim($q), 0, 1, 'UTF-8') . "\xE2\x80\xA6", MEL_K_PX_BTN_SM)));
        $room -= mel_cv_btn_w($b) + MEL_K_GAP_S;
        $q_chip[] = $b;
    }
    return array_merge($q_chip, mel_cv_fit_more($bs, $room, $lang));
}

// The chips $bs that fit in $room (each with MEL_K_GAP_S after it), the rest one chip «+N» last (it fits with those
// before it): of the row of «Коллекция» (mel_cv_chips) and of «Что посмотреть» (mel_pk_btns).
/**
 * @param list<MelCvBtn> $bs
 * @param int|float $room
 * @param string $lang
 * @return list<MelCvBtn>
 */
function mel_cv_fit_more($bs, $room, $lang)
{
    $n = count($bs);
    $out = array();
    foreach ($bs as $i => $b)
    {
        $room -= mel_cv_btn_w($b) + MEL_K_GAP_S;
        if ($room - ($i < $n - 1 ? mel_cv_btn_w(mel_cv_more($n - $i - 1, $lang)) + MEL_K_GAP_S : 0) < 0)
            break;
        $out[] = $b;
    }
    if (count($out) < $n)
        $out[] = mel_cv_more($n - count($out), $lang);
    return $out;
}

// The label of the chip of the search $q (as typed): «Поиск: ин», the query cut with "…" to MEL_K_WALL_CHIP_TEXT_W in
// the text of a chip, as those of the filter (mel_cv_chip_label), and to $w (the room of the row, mel_cv_chips).
/**
 * @param string $q
 * @param string $lang
 * @param int $w
 * @return string
 */
function mel_cv_q_label($q, $lang, $w = MEL_K_WALL_CHIP_TEXT_W)
{
    return str_replace('{q}', MelKit::cut(trim($q), MEL_K_PX_BTN_SM, '', max(0, min($w, MEL_K_WALL_CHIP_TEXT_W))),
        mel_tr($lang, 'coll_chip_search'));
}

// The buttons of mel_cv_btns of view $v drawn, the one of $st['b'] in focus when the focus is on them; «Наугад» of an
// empty wall off (the same geometry).
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param string $lang
 * @return list<MelKitItem>
 */
function mel_cv_buttons($v, $st, $lang)
{
    $out = array();
    foreach (mel_cv_btns($v, $st, $lang) as $i => $b)
        $out[] = mel_cv_btn_item($b, $st['z'] === 'btn' && $st['b'] === $i ? 'focus' :
            (!$v['items'] && $b['id'] === 'random' ? 'off' : ''));
    return $out;
}

// The counter of view $v in language $lang: "831 фильм и сериал" (the titles shown, a franchise of the wall its parts;
// with a filter "46 из 831", mel_cv_of_line), " · медиатека обновляется" after it while the library is indexed (owner
// 04.12.2026).
/**
 * @param MelCollView $v
 * @param string $lang
 * @return string
 */
function mel_cv_count_line($v, $lang)
{
    $count = mel_cv_filtered($v) ? mel_cv_of_line($v, $lang) :
        str_replace('{n}', strval($v['n']), mel_gc_plural($lang, $v['n'], 'coll_count'));
    return mel_coll_busy() ? $count . " \xC2\xB7 " . mel_tr($lang, 'coll_updating') : $count;
}

// The row of the buttons as wide as the wall (the buttons and the chips of mel_cv_buttons), the counter at its right
// (mel_cv_count_line) - the group coll_btns of the collection. The counter is cut with "…" to what is left of the row
// past the buttons.
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param string $lang
 * @return MelKitItem
 */
function mel_cv_head_row($v, $st, $lang)
{
    $count = mel_cv_count_line($v, $lang);
    $l = MelKit::wall_list();
    $buttons = mel_cv_buttons($v, $st, $lang);
    // The gaps s of the row: between the buttons, the spring and the counter.
    $room = $l['w'] - (count($buttons) + 1) * MEL_K_GAP_S;
    foreach ($buttons as $b)
        $room -= $b['x1'] - $b['x0'];
    $items = array_merge($buttons, array(MelKit::spring(),
        MelKit::text($count, MEL_K_PX_SECONDARY, MEL_K_C_TEXT2, array('w' => $room))));
    return MelKit::group('coll_btns', MelKit::row($items, 's', 'coll buttons', array('w' => $l['w'])));
}

// The children of the group coll_btns of state $st of view $v (a change of it): of the collection mel_cv_head_row (the
// screen of a franchise has no buttons and no input of the collection redraws them).
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param string $lang
 * @return list<MelGcComp>
 */
function mel_cv_head_kids($v, $st, $lang)
{
    return mel_cv_kids(mel_cv_head_row($v, $st, $lang));
}

// The line of the files of no card under the row of the buttons, whole, in the grey of a caption (owner 04.12.2026:
// "12 файлов не опознаны — привяжите их в «Моей коллекции» Дюны"); none of them - null, no line.
/**
 * @param string $lang
 * @return MelKitItem|null
 */
function mel_cv_unknown_line($lang)
{
    $n = mel_coll_unknown();
    if ($n <= 0)
        return null;
    return MelKit::text(str_replace('{n}', strval($n), mel_gc_plural($lang, $n, 'coll_unknown')), MEL_K_PX_CAPTION,
        MEL_K_C_TEXT3, array('id' => 'coll_unknown'));
}

// The label of mark $m of the column (mel_coll_marks: its id) of order $sort in language $lang: by date a month
// ("2026-12") its short name (coll_months: «дек»), a year as it is, the oldest years "<2004" as it is (owner 04.12.2026,
// as «<6», «<1:30»); by year the decade («2010-е»); any other (a letter, "8.5", "<6", "3:00+", "—") as it is. The one
// place the labels are made.
/**
 * @param string $m
 * @param string $sort
 * @param string $lang
 * @return string
 */
function mel_cv_mark_label($m, $sort, $lang)
{
    if ($sort === 'date' && preg_match('/^[0-9]{4}-([0-9]{2})$/D', $m, $x))
    {
        $mon = explode(',', mel_tr($lang, 'coll_months'));
        return $mon[max(1, min(12, intval($x[1]))) - 1];
    }
    if ($sort === 'year' && preg_match('/^[0-9]{4}$/D', $m))
        return str_replace('{y}', $m, mel_tr($lang, 'coll_decade'));
    return $m;
}

// The mark of the column of view $v the item at place $at is under: the last one whose first item is not past it; no
// mark -1.
/**
 * @param MelCollView $v
 * @param int $at
 * @return int
 */
function mel_cv_mark_of($v, $at)
{
    $k = -1;
    foreach ($v['marks'] as $i => $m)
    {
        if ($m[1] > $at)
            break;
        $k = $i;
    }
    return $k;
}

// The marks of the column of view $v in state $st shown so: array(the mark of the tile in focus - white; the mark in
// focus - on its plate), -1 none.
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @return array{int, int}
 */
function mel_cv_marks_on($v, $st)
{
    return array($st['z'] !== 'btn' && $v['items'] ? mel_cv_mark_of($v, $st['at']) : -1, $st['z'] === 'marks' ? $st['mi'] : -1);
}

// The rows of the head of the screen of state $st, in their order: of a franchise the panel of the part alone
// (mel_cv_fr_head_blocks); of the collection the title, the row of the buttons (mel_cv_head_row) and, when there are
// files of no card, their line (mel_cv_unknown_line). The key of the height of the wall (mel_cv_wall_h) and what
// mel_cv_head_blocks draws: a new row is added here and drawn there, the height follows the key.
/**
 * @param MelCvState $st
 * @return list<string>
 */
function mel_cv_head_rows($st)
{
    if ($st['fr'] !== '')
        return array('franchise');
    return mel_coll_unknown() > 0 ? array('title', 'buttons', 'unknown') : array('title', 'buttons');
}

// The blocks of the head of the screen of state $st of view $v and their gaps, the last the one before the wall: the
// title «Коллекция», -m- the row of the buttons, -xs- the line of the files of no card when there are some (the wall
// lower by it), -l-, by the rows of mel_cv_head_rows; of the screen of a franchise mel_cv_fr_head_blocks (from the
// line content, the panel of the part over the wall, no button).
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param string $lang
 * @return array{list<MelKitItem>, list<string>}
 */
function mel_cv_head_blocks($v, $st, $lang)
{
    if ($st['fr'] !== '')
        return mel_cv_fr_head_blocks($v, $st, $lang);
    $blocks = $gaps = array();
    foreach (mel_cv_head_rows($st) as $row)
    {
        if ($row === 'title')
        {
            $blocks[] = MelKit::text(mel_tr($lang, 'coll_title'), MEL_K_PX_PAGE_TITLE, MEL_K_C_TEXT1);
            continue;
        }
        if ($row === 'buttons')
        {
            $gaps[] = count($blocks) === 1 ? 'm' : 'xs';
            $blocks[] = mel_cv_head_row($v, $st, $lang);
            continue;
        }
        $unknown = mel_cv_unknown_line($lang);
        if ($unknown !== null)
        {
            $gaps[] = count($blocks) === 1 ? 'm' : 'xs';
            $blocks[] = $unknown;
        }
    }
    $gaps[] = 'l';
    return array($blocks, $gaps);
}

// How high the wall is on the screen of state $st of view $v: from its top to the line bottom of the page
// (MelKit::room_below of the head, once a key - a key does not build the head for it; the key is its rows,
// mel_cv_head_rows, so a new row gives the wall its height) - the column of the marks, the place of no title. Of a
// franchise its head from the line content (the panel of one height, mel_cv_fr_info_h), once.
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param string $lang
 * @return int
 */
function mel_cv_wall_h($v, $st, $lang)
{
    static $h = array();
    $k = implode(',', mel_cv_head_rows($st));
    if (!isset($h[$k]))
    {
        list($blocks, $gaps) = mel_cv_head_blocks($v, $st, $lang);
        $h[$k] = MelKit::room_below('wide', $blocks, $gaps) -
            (MelKit::grid_line('wide', mel_cv_head_line($st)) - MelKit::grid_line('wide', 'top'));
    }
    return $h[$k];
}

// The line of the grid the place head of the page of state $st begins at (mel_cv_window): of a franchise "content", under
// the place title of its part (mel_cv_fr_pane), else "top" (as a place of no line).
/**
 * @param MelCvState $st
 * @return string
 */
function mel_cv_head_line($st)
{
    return $st['fr'] !== '' ? 'content' : 'top';
}

// The column of the marks of view $v in state $st (MelKit::marks, the panel coll_marks): the labels of the marks
// (mel_cv_mark_label), as high as the wall on the screen (mel_cv_wall_h).
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param string $lang
 * @return MelGcComp
 */
function mel_cv_marks($v, $st, $lang)
{
    $labels = array();
    foreach ($v['marks'] as $m)
        $labels[] = mel_cv_mark_label($m[0], $v['sort'], $lang);
    list($hi, $on) = mel_cv_marks_on($v, $st);
    return MelKit::marks('coll_marks', $labels, mel_cv_wall_h($v, $st, $lang), $hi, $on);
}

// The place of the wall of view $v in state $st when the filter left no title (MelKit::wall_note coll_nothing over the
// wall on the screen, mel_cv_wall_h; empty of a title shown): «Ничего не нашлось» and under it «Сбросить фильтр» (in
// focus: nothing), in its middle across and down (owner 04.12.2026). The screen of a franchise of no tile (its parts
// gone, none of the server): «Нет фильмов франшизы на диске» alone there (review of stage 6), RETURN back.
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param string $lang
 * @return MelGcComp
 */
function mel_cv_nothing($v, $st, $lang)
{
    $blocks = array();
    if (!$v['items'] && $st['fr'] !== '')
        $blocks = array(MelKit::text(mel_tr($lang, 'coll_fr_none'), MEL_K_PX_ROW, MEL_K_C_TEXT2));
    elseif (!$v['items'] && mel_cv_filtered($v))
        $blocks = array(MelKit::text(mel_tr($lang, 'coll_nothing'), MEL_K_PX_ROW, MEL_K_C_TEXT2),
            MelKit::button(mel_tr($lang, 'coll_reset_filter'), 'k_icon_rotate-ccw', $st['z'] === 'nothing' ? 'focus' : ''));
    return MelKit::wall_note('coll_nothing', $blocks, mel_cv_wall_h($v, $st, $lang));
}

// The window of the screen of state $st of view $v: on the wide page (MelKit::page) from the left margin the blocks of
// the head (mel_cv_head_blocks), the wall (MelKit::wall_box of mel_cv_vis + 1 rows: the panel of the rows, the ring, the
// place of no title of the filter (mel_cv_nothing), the column of the marks right of it, mel_cv_marks - none on the
// screen of a franchise; there the head from the line content, over it the place title of the panel of the part and
// its card the background, mel_cv_fr_pane); an empty
// collection: the title and «В медиатеке Дюны пока нет фильмов» in the middle, no buttons. Last, the slot of an overlay
// (mel_ovl_slot: the menu of the orders).
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param string $lang
 * @return array<string, mixed>
 */
function mel_cv_window($v, $st, $lang)
{
    $title = MelKit::text(mel_tr($lang, 'coll_title'), MEL_K_PX_PAGE_TITLE, MEL_K_C_TEXT1);
    $back = null;
    if (!$v['total'])
        $places = array(array('id' => 'head', 'cols' => array(1, 12), 'blocks' => array($title)),
            array('id' => 'empty', 'cols' => array(1, 12), 'align' => 'center', 'line' => 'content',
                'blocks' => array(MelKit::text(mel_tr($lang, 'coll_empty'), MEL_K_PX_ROW, MEL_K_C_TEXT2))));
    else
    {
        $fr = $st['fr'] !== '';
        if ($fr)
        {
            list($place, $info, $bg) = mel_cv_fr_pane($v, mel_cv_fr_at($v, $st), $lang);
            $back = MelKit::page_cut_bg('fr_bg', 'wide', 'row', $bg);
            list($blocks, $gaps) = mel_cv_fr_head_blocks($v, $st, $lang, $info);
        }
        else
            list($blocks, $gaps) = mel_cv_head_blocks($v, $st, $lang);
        $blocks[] = MelKit::wall_box(mel_cv_vis($st) + 1, array(
            mel_gc_panel('rows', mel_cv_rows_geom($st), mel_cv_rows($v, $st, $lang)),
            mel_gc_panel('ring', mel_cv_ring_geom($st), mel_cv_ring_kids($v, $st)), mel_cv_nothing($v, $st, $lang)),
            $fr ? null : mel_cv_marks($v, $st, $lang));
        $places = array(array('id' => 'head', 'cols' => array(1, 12), 'line' => mel_cv_head_line($st), 'gap' => $gaps,
            'blocks' => $blocks));
        if ($fr)
            array_unshift($places, $place);
    }
    $page = MelKit::page('wide', 'coll', $back !== null ? $back : array(), $places);
    $defs = $page['defs'];
    $defs[] = mel_ovl_slot();
    return array(
        GCompWindowDef::background_color => 'rgb(0,0,0)',
        GCompWindowDef::background_url => null,
        GCompWindowDef::async_loading_background => false,
        GCompWindowDef::comp_defs => $defs,
        GCompWindowDef::ui_state => null,
        GCompWindowDef::not_loaded_background_url => null,
        GCompWindowDef::playback_bg_alpha => -1,
        GCompWindowDef::background_fit_def => null,
        GCompWindowDef::small_state_text => null,
        GCompWindowDef::opaque_background => true);
}

// The keys of screen $url: the arrows, P+/P-, ENTER, RETURN, POP UP, each with the address of its screen (from); ENTER
// (a card) "Подождите" after MEL_CARD_DELAY, as ENTER on a tile of the catalog; the search key the search of the
// collection (coll_search_open, not that of the catalog), on the screen of a franchise that of the catalog (as before
// stage 7). Then Fav 1 and Fav 2 (mel_screen_key_acts): a change_behaviour of these actions keeps them (the close of the
// menu of the orders).
/**
 * @param string $url
 * @return array<string, MelAction>
 */
function mel_cv_acts($url)
{
    $acts = array();
    foreach (array(GUI_EVENT_KEY_UP => 'up', GUI_EVENT_KEY_DOWN => 'down', GUI_EVENT_KEY_LEFT => 'left',
        GUI_EVENT_KEY_RIGHT => 'right', GUI_EVENT_KEY_P_PLUS => 'pgup', GUI_EVENT_KEY_P_MINUS => 'pgdn',
        GUI_EVENT_KEY_ENTER => 'enter', GUI_EVENT_KEY_RETURN => 'return') as $ev => $k)
        $acts[$ev] = mel_input('coll_key', array('k' => $k, 'from' => $url),
            $k === 'enter' ? MEL_CARD_DELAY : MEL_DELAY_INPUT);
    $acts[GUI_EVENT_KEY_POPUP_MENU] = mel_input('coll_menu', array('from' => $url));
    if (mel_cv_fr_key($url) === '')
        $acts[GUI_EVENT_KEY_SEARCH] = mel_input('coll_search_open', array('from' => $url));
    return $acts + mel_screen_key_acts($url);
}

// The state $st sent to screen $url (a view, a change_gcomps): its JSON, kept as the one of that screen
// (MelCv::$shown); $given - of a view, the sel_state the shell gave it.
/**
 * @param string $url
 * @param MelCvState $st
 * @param string|null $given
 * @return string
 */
function mel_cv_sent($url, $st, $given = null)
{
    $json = json_encode($st);
    MelCv::$shown[$url] = array('st' => $json, 'rev' => MelColl::$rev, 'given' => $given, 'fold' => mel_coll_fold());
    return $json;
}

// The view of the data of state $st: the one call of mel_coll_view of a request; of the screen of a franchise its view
// (mel_cv_fr_view).
/**
 * @param MelCvState $st
 * @return MelCollView
 */
function mel_cv_view($st)
{
    if ($st['fr'] !== '')
        return mel_cv_fr_view($st['fr']);
    return mel_coll_view($st['f'], $st['s'], $st['q']);
}

// get_folder_view of screen $url ("coll", "coll_fr:<c_id>"): the state of its sel_state $sel_state (back from a card:
// the same tile, the same filter; none - the one its tick left, MelCv::$load, else a new screen: of a franchise the
// focus on the tile of the first part by year not watched, mel_coll_fr_next; all watched - the first tile) fitted to
// the data now (mel_cv_fit); an overlay of the screen before gone (mel_ovl_drop). A
// franchise: the timer of the movies of its server (view_coll_fr.php). A line of the log: the counts, the components, the time and the memory, no title.
/**
 * @param string $url
 * @param mixed $sel_state
 * @return array<string, mixed>
 */
function mel_cv_folder_view($url, $sel_state)
{
    $t = microtime(true);
    $given = is_string($sel_state) ? $sel_state : null;
    mel_ovl_drop($url);
    $fr = mel_cv_fr_key($url);
    // Opened from nothing (no sel_state, no state of its tick; left before not by RETURN, Home say): the movies of the
    // server kept of the screen before let go, asked anew (review of stage 6).
    if ($sel_state === null && !isset(MelCv::$load[$url]))
        unset(MelCvFr::$srv[$url]);
    if ($sel_state === null && isset(MelCv::$load[$url]))
        $sel_state = MelCv::$load[$url];
    unset(MelCv::$load[$url]);
    $st = mel_cv_parse($sel_state);
    $new = $st === null || $st['fr'] !== $fr;
    if ($new)
        $st = array_merge(mel_cv_state0(), array('fr' => $fr));
    $acts = mel_cv_acts($url);
    $timer = null;
    // A franchise: the movies of the server it was built with, else asked now on r24 (no timer), from r25 by the timer
    // when not in memory.
    if ($fr !== '' && mel_cv_fr_hold($url, $fr, mel_fw_r() < MEL_FW_TIMER_R) === null)
    {
        $acts[GUI_EVENT_TIMER] = mel_input('coll_load', array('from' => $url));
        $timer = array(GuiTimerDef::delay_ms => MEL_OC_TICK_MS);
    }
    $v = mel_cv_view($st);
    $i = $new && $fr !== '' ? mel_coll_fr_next($v, $fr) : -1;
    if ($i >= 0)
        $st['id'] = mel_coll_item_id($v, $i);
    $lang = mel_catv_lang();
    $st = mel_cv_fit($v, $st, $lang);
    $win = mel_cv_window($v, $st, $lang);
    $json = mel_cv_sent($url, $st, $given);
    mel_log(sprintf('collection screen: %s%d of %d titles, %d tiles, %d comps, at %d top %d, %.0f ms, %.1f MB',
        $fr !== '' ? 'franchise' . ($timer ? ' (the server by the timer)' : '') . ': ' : '', $v['n'], $v['total'],
        count($v['items']), mel_cv_count($win[GCompWindowDef::comp_defs]), $st['at'], $st['top'],
        (microtime(true) - $t) * 1000, memory_get_usage() / 1048576));
    return array(
        PluginFolderView::multiple_views_supported => false,
        PluginFolderView::archive => null,
        PluginFolderView::folder_type => null,
        PluginFolderView::view_kind => PLUGIN_FOLDER_VIEW_GCOMPS,
        PluginFolderView::data => array(
            PluginGCompsFolderView::window_def => $win,
            PluginGCompsFolderView::sel_state => $json,
            PluginGCompsFolderView::actions => $acts,
            PluginGCompsFolderView::timer => $timer));
}

// The components of $defs, those in panels too.
/**
 * @param list<MelGcComp> $defs
 * @return int
 */
function mel_cv_count($defs)
{
    $n = 0;
    foreach ($defs as $d)
    {
        $n++;
        if ($d[GComponentDef::kind] === GCOMPONENT_PANEL)
            $n += mel_cv_count($d[GComponentDef::specific_def][GCompPanelDef::children]);
    }
    return $n;
}

// The button of the row $bs (mel_cv_btns, the chips too, their gap s; mel_pk_btns of «Что посмотреть») over column $col
// of the wall: the one nearest to the middle of its poster.
/**
 * @param list<MelCvBtn> $bs
 * @param int $col
 * @return int
 */
function mel_cv_btn_over($bs, $col)
{
    $mid = $col * (MEL_K_WALL_POSTER_W + MEL_K_WALL_GAP) + MEL_K_WALL_POSTER_W / 2;
    $x = 0;
    $best = 1e9;
    $out = 0;
    foreach ($bs as $i => $b)
    {
        $w = mel_cv_btn_w($b);
        if (abs($x + $w / 2 - $mid) < $best)
            list($best, $out) = array(abs($x + $w / 2 - $mid), $i);
        $x += $w + MEL_K_GAP_S;
    }
    return $out;
}

// State $st of view $v after key $k, the zones of the screen over their steps: the new state and what the key asks
// beyond it in $do - enter (ENTER on a tile), the id of a button (ENTER on it, mel_cv_btns: a chip chip:<field>, more),
// jump (ENTER or ← on a mark), reset (ENTER on «Сбросить фильтр»), unsearch (RETURN with a search on: the search off
// first, then RETURN as it is), close (RETURN back to the catalog), '' nothing more.
// The buttons: ←/→ along them (the chips too), ↓ to the wall (no title of the filter: to «Сбросить фильтр», whose ↑ is
// back to them); the wall:
// mel_cv_wall_step, its edge up - to the button over the column, right - to the mark of the tile in the column; the
// column: ↑/↓ a mark, P+/P- 5 (at the first and the last: as it is), ENTER - the wall to the first item of the mark, the
// focus on it, the top that row (the probe: no jump on ↑/↓); ← the same on another mark than that of the tile in focus
// (the tile the column was entered from), on that one - back onto the tile, the wall as it was (spec (б), lead 04.12).
// No marks (a search on, the screen of a franchise): → off the last column nothing. The screen of a franchise: RETURN
// back (close) from anywhere, ↑ off the top row nothing (no button).
/**
 * @param MelCollView $v
 * @param MelCvState $st
 * @param string $k
 * @param string $lang
 * @param string|null $do
 * @param-out string $do
 * @return MelCvState
 */
function mel_cv_step($v, $st, $k, $lang, &$do = null)
{
    $do = '';
    $n = count($v['items']);
    // An empty collection: no buttons on the screen, no wall - RETURN back, the other keys nothing.
    if (!$v['total'])
    {
        $do = $k === 'return' ? 'close' : '';
        return $st;
    }
    if ($k === 'return' && $v['q'] !== '')
    {
        $do = 'unsearch';
        return $st;
    }
    if ($k === 'return')
    {
        if ($st['z'] === 'btn' || $st['top'] === 0 || !$n || $st['fr'] !== '')
        {
            $do = 'close';
            return $st;
        }
        return array_merge($st, array('z' => 'btn', 'b' => 0, 'c' => 0, 'at' => 0, 'top' => 0,
            'id' => mel_coll_item_id($v, $v['items'][0])));
    }
    if ($st['z'] === 'nothing')
    {
        $do = $k === 'enter' ? 'reset' : '';
        $st['z'] = $k === 'up' ? 'btn' : 'nothing';
        return $st;
    }
    if ($st['z'] === 'btn')
    {
        $btns = mel_cv_btns($v, $st, $lang);
        if ($k === 'enter')
            $do = $btns[$st['b']]['id'];
        elseif ($k === 'left' || $k === 'right')
            $st['b'] = max(0, min(count($btns) - 1, $st['b'] + ($k === 'left' ? -1 : 1)));
        elseif ($k === 'down' && $n)
        {
            $st['z'] = 'wall';
            $st['at'] = min($st['top'] * MEL_K_WALL_COLS + $st['c'], $n - 1);
        }
        elseif ($k === 'down' && mel_cv_filtered($v))
            $st['z'] = 'nothing';
        $st['id'] = $n ? mel_coll_item_id($v, $v['items'][$st['at']]) : '';
        return $st;
    }
    if ($st['z'] === 'marks')
    {
        $d = array('up' => -1, 'down' => 1, 'pgup' => -5, 'pgdn' => 5);
        if (isset($d[$k]))
            $st['mi'] = max(0, min(count($v['marks']) - 1, $st['mi'] + $d[$k]));
        // ← on the mark of the tile (in and straight back): onto that tile, the wall as it was (lead 04.12.2026).
        elseif ($k === 'left' && $st['mi'] === mel_cv_mark_of($v, $st['at']))
            $st['z'] = 'wall';
        elseif (($k === 'enter' || $k === 'left') && isset($v['marks'][$st['mi']]))
        {
            $at = $v['marks'][$st['mi']][1];
            $do = 'jump';
            $st = array_merge($st, array('z' => 'wall', 'at' => $at, 'c' => $at % MEL_K_WALL_COLS,
                'top' => min(intval($at / MEL_K_WALL_COLS), mel_cv_max_top($v, $st)), 'id' => mel_coll_item_id($v, $v['items'][$at])));
        }
        return $st;
    }
    // The wall of no tile (a franchise of no part left, no button): nothing.
    if (!$n)
        return $st;
    if ($k === 'enter')
    {
        $do = 'enter';
        return $st;
    }
    $w = mel_cv_wall_step($v, $st, $k);
    // No column of the marks right (a search, a franchise); a franchise: no button over the wall.
    if (($w === 'right' && !$v['marks']) || ($st['fr'] !== '' && $w === 'up'))
        return $st;
    if ($w === 'up')
    {
        $col = $st['at'] % MEL_K_WALL_COLS;
        return array_merge($st, array('z' => 'btn', 'b' => mel_cv_btn_over(mel_cv_btns($v, $st, $lang), $col), 'c' => $col));
    }
    // The edge right: onto the mark of the tile in the column.
    if (is_string($w))
        return array_merge($st, array('z' => 'marks', 'mi' => max(0, mel_cv_mark_of($v, $st['at']))));
    return array_merge($st, $w, array('id' => mel_coll_item_id($v, $v['items'][$w['at']])));
}

// The changes of the head from the screen of state $S to that of $N of view $v: the row of the buttons anew when the
// focus came onto them, left them or moved along them, or the order changed (the label of its button).
/**
 * @param MelCollView $v
 * @param MelCvState $S
 * @param MelCvState $N
 * @param string $lang
 * @return list<MelGcChange>
 */
function mel_cv_head_changes($v, $S, $N, $lang)
{
    if (($S['z'] === 'btn') === ($N['z'] === 'btn') && $S['b'] === $N['b'] && $S['s'] === $N['s'])
        return array();
    return array(mel_gc_change('coll_btns', null, GCOMP_TRANSITION_NONE, mel_cv_head_kids($v, $N, $lang)));
}

// The changes of the column of the marks from the screen of state $S to that of $N of view $v: its children anew when
// the mark of the tile in focus or the mark in focus changed (mel_cv_marks_on).
/**
 * @param MelCollView $v
 * @param MelCvState $S
 * @param MelCvState $N
 * @param string $lang
 * @return list<MelGcChange>
 */
function mel_cv_marks_changes($v, $S, $N, $lang)
{
    if (!$v['items'] || $N['fr'] !== '' || mel_cv_marks_on($v, $S) === mel_cv_marks_on($v, $N))
        return array();
    $m = mel_cv_marks($v, $N, $lang);
    return array(mel_gc_change('coll_marks', null, GCOMP_TRANSITION_NONE, $m[GComponentDef::specific_def][GCompPanelDef::children]));
}

// The changes from the screen of state $S to that of $N of view $v: those of the wall (mel_cv_wall_changes: $N['base']
// set, $info), of the column of the marks, of the head, of «Сбросить фильтр» when the focus came onto it or left it, of
// the panel of the part of a franchise (mel_cv_fr_changes).
/**
 * @param MelCollView $v
 * @param MelCvState $S
 * @param MelCvState $N
 * @param string $lang
 * @param string|null $info
 * @param-out string $info
 * @return list<MelGcChange>
 */
function mel_cv_changes($v, $S, &$N, $lang, &$info = null)
{
    $ch = mel_cv_wall_changes($v, $S, $N, $lang, $info);
    if (($S['z'] === 'nothing') !== ($N['z'] === 'nothing'))
        $ch[] = mel_cv_nothing_change($v, $N, $lang);
    return array_merge($ch, mel_cv_marks_changes($v, $S, $N, $lang), mel_cv_head_changes($v, $S, $N, $lang),
        mel_cv_fr_changes($v, $S, $N, $lang));
}

// The change of the place of no title of the filter to that of state $N of view $v (mel_cv_nothing).
/**
 * @param MelCollView $v
 * @param MelCvState $N
 * @param string $lang
 * @return MelGcChange
 */
function mel_cv_nothing_change($v, $N, $lang)
{
    $p = mel_cv_nothing($v, $N, $lang);
    return mel_gc_change('coll_nothing', null, GCOMP_TRANSITION_NONE, $p[GComponentDef::specific_def][GCompPanelDef::children]);
}

// The changes of the screen to that of state $N of view $v of other items (another order, filter): the window of the
// wall anew at the base of its top, no animation ($N['base'] set), the ring, the column of the marks, the row of the
// buttons always (its counter, labels and chips are of the items too, not of the focus alone as mel_cv_head_changes),
// the place of no title of the filter; of a franchise its panel too (mel_cv_fr_changes, all).
/**
 * @param MelCollView $v
 * @param MelCvState $N
 * @param string $lang
 * @return list<MelGcChange>
 */
function mel_cv_anew_changes($v, &$N, $lang)
{
    $N['base'] = $N['top'];
    $on = mel_cv_on_tile($v, $N) >= 0;
    $m = mel_cv_marks($v, $N, $lang);
    $ch = array(mel_gc_change('rows', mel_cv_rows_geom($N), GCOMP_TRANSITION_NONE, mel_cv_rows($v, $N, $lang)),
        mel_gc_change('ring', $on ? mel_cv_ring_geom($N) : null, GCOMP_TRANSITION_NONE, mel_cv_ring_kids($v, $N)),
        mel_gc_change('coll_marks', null, GCOMP_TRANSITION_NONE, $m[GComponentDef::specific_def][GCompPanelDef::children]),
        mel_gc_change('coll_btns', null, GCOMP_TRANSITION_NONE, mel_cv_head_kids($v, $N, $lang)),
        mel_cv_nothing_change($v, $N, $lang));
    return array_merge($ch, mel_cv_fr_changes($v, $N, $N, $lang, true));
}

// State $S with $patch (another filter, order) - the wall from its start, the focus as mel_cv_fit has it: on the
// buttons it stays there (the same button by its id: the row of $S given to it), else on the first tile of the wall
// (none: on «Сбросить фильтр»); the changes of the screen to it (mel_cv_anew_changes). -> array(the state, its view,
// the changes).
/**
 * @param MelCvState $S
 * @param array<string, mixed> $patch
 * @param string $lang
 * @return array{MelCvState, MelCollView, list<MelGcChange>}
 */
function mel_cv_anew($S, $patch, $lang)
{
    list($N, $v) = mel_cv_anew_st($S, $patch, $lang);
    return array($N, $v, mel_cv_anew_changes($v, $N, $lang));
}

// The state of mel_cv_anew alone, and its view. -> array(the state, its view).
/**
 * @param MelCvState $S
 * @param array<string, mixed> $patch
 * @param string $lang
 * @return array{MelCvState, MelCollView}
 */
function mel_cv_anew_st($S, $patch, $lang)
{
    // The row of $S by the ids of its buttons; its view is the one of the request (mel_cv_input took it already).
    $was = array();
    if ($S['z'] === 'btn')
    {
        foreach (mel_cv_btns(mel_cv_view($S), $S, $lang) as $b)
            $was[] = $b['id'];
    }
    /** @var MelCvState $N */
    $N = array_merge($S, array('id' => '', 'at' => 0, 'top' => 0, 'mi' => 0, 'z' => $S['z'] === 'btn' ? 'btn' : 'wall'),
        $patch);
    $v = mel_cv_view($N);
    return array(mel_cv_fit($v, $N, $lang, $was), $v);
}

// The change_gcomps of changes $ch to the state of JSON $json (mel_cv_sent), then $post (null none).
/**
 * @param list<MelGcChange> $ch
 * @param string $json
 * @param MelAction|null $post
 * @return MelAction
 */
function mel_cv_change_act($ch, $json, $post = null)
{
    $a = array(GuiAction::handler_string_id => CHANGE_GCOMPS_ACTION_ID, GuiAction::data => array(
        ChangeGCompsActionData::change_defs => $ch,
        ChangeGCompsActionData::num_steps => MEL_CV_STEPS,
        ChangeGCompsActionData::sel_state => $json));
    if ($post !== null)
        $a[GuiAction::data][ChangeGCompsActionData::post_action] = $post;
    return $a;
}

// RETURN back from screen $url: closed, no longer open (MelCv::$shown: not invalidated after the player); of a
// franchise the movies of the server it kept and the state its tick left let go (MelCvFr: opened again - anew).
/**
 * @param string $url
 * @return MelAction
 */
function mel_cv_close($url)
{
    unset(MelCv::$shown[$url], MelCvFr::$srv[$url], MelCv::$load[$url]);
    return array(GuiAction::handler_string_id => CLOSE_AND_RUN_ACTION_ID,
        GuiAction::data => array(CloseAndRunActionData::post_action => null));
}

// The menu of the orders of screen $url in state $st (sel_state $json) in language $lang: the side panel of the kit
// (mel_kp_open) over the screen, its record (MelOvlScreen: the keys of the screen, no timer), one choice - the orders
// of mel_coll_sorts, the one of $st picked and the cursor on it; an item coll_sort with its order (after the close).
/**
 * @param string $url
 * @param MelCvState $st
 * @param string $json
 * @param string $lang
 * @return MelAction|null
 */
function mel_cv_sort_menu($url, $st, $json, $lang)
{
    $items = array();
    foreach (mel_coll_sorts() as $s)
        $items[] = array('id' => "sort_$s", 'label' => mel_tr($lang, "coll_sort_$s"), 'picked' => $s === $st['s'],
            'act' => mel_input('coll_sort', array('from' => $url, 's' => $s)));
    return mel_kp_open(array('owner' => $url, 'map' => mel_cv_acts($url), 'timer' => null, 'sel' => $json),
        array('title' => mel_tr($lang, 'sort_menu'), 'cur' => "sort_{$st['s']}", 'groups' => array($items)));
}

// Order $s chosen in the menu of screen $url of state $S: the wall from its start in that order (the focus of mel_cv_anew:
// on the buttons it stays there, of an empty wall too), the label of the button, the column its scale - one
// change_gcomps (mel_cv_anew_changes); the order it has, not one of mel_coll_sorts or the screen of a franchise (no
// buttons, no column there): nothing.
/**
 * @param string $url
 * @param MelCvState $S
 * @param string $s
 * @param string $lang
 * @return MelAction|null
 */
function mel_cv_sort($url, $S, $s, $lang)
{
    if ($S['fr'] !== '' || $s === $S['s'] || !in_array($s, mel_coll_sorts(), true))
        return null;
    list($N, $v, $ch) = mel_cv_anew($S, array('s' => $s), $lang);
    mel_log("collection screen: order {$S['s']} -> $s, " . count($v['marks']) . ' marks');
    return mel_cv_change_act($ch, mel_cv_sent($url, $N));
}

// «Сбросить фильтр» (ENTER on it, POP UP) on screen $url of state $S: the wall of no filter and no search from its start
// (the focus on the buttons stays there, else on its first tile; mel_cv_anew); a view not filtered (mel_cv_filtered;
// the view of $S is the one of the request) - nothing.
/**
 * @param string $url
 * @param MelCvState $S
 * @param string $lang
 * @return MelAction|null
 */
function mel_cv_reset($url, $S, $lang)
{
    if (!mel_cv_filtered(mel_cv_view($S)))
        return null;
    list($N, $v, $ch) = mel_cv_anew($S, array('f' => array(), 'q' => ''), $lang);
    mel_log("collection screen: the filter reset, {$v['n']} titles");
    return mel_cv_change_act($ch, mel_cv_sent($url, $N));
}

// «Франшизы по частям» / «Франшизы одной плиткой» (POP UP) on screen $url of state $S of view $v: the franchises by
// parts when they were folded, else folded (mel_coll_fold_set: kept in data_dir), the wall anew as by a new order
// (mel_cv_anew_changes) but the focus on the same title (mel_cv_fit: by its id; on the buttons it stays there, from the
// column onto the wall): of the tile of a franchise by parts its first part by year shown, of a part folded the tile of
// its franchise. Where the franchises do not fold (mel_coll_foldable), the screen of a franchise - nothing.
/**
 * @param string $url
 * @param MelCvState $S
 * @param MelCollView $v
 * @param string $lang
 * @return MelAction|null
 */
function mel_cv_fold($url, $S, $v, $lang)
{
    if ($S['fr'] !== '' || !mel_coll_foldable($v['sort'], $v['chips'], $v['q']))
        return null;
    $on = !mel_coll_fold();
    if (!mel_coll_fold_set($on))
        mel_log('collection screen: the fold not kept in data_dir');
    $nv = mel_cv_view($S);
    $ids = array();
    foreach ($nv['items'] as $it)
        $ids[mel_coll_item_id($nv, $it)] = true;
    $id = $S['id'];
    if ($on)
    {
        // Folded now: of a part, the tile of its franchise when the new wall has it.
        foreach ($v['recs'] as $r)
        {
            if ($r['mid'] !== $id)
                continue;
            if ($r['c_id'] !== '' && isset($ids['c:' . $r['c_id']]))
                $id = 'c:' . $r['c_id'];
            break;
        }
    }
    elseif (isset($v['fr'][$id]))
    {
        // By parts now: of the tile of a franchise, its first part by year the new wall shows.
        foreach ($v['fr'][$id]['parts'] as $i)
        {
            if (isset($ids[$v['recs'][$i]['mid']]))
            {
                $id = $v['recs'][$i]['mid'];
                break;
            }
        }
    }
    /** @var MelCvState $N */
    $N = array_merge($S, array('id' => $id, 'mi' => 0, 'z' => $S['z'] === 'btn' ? 'btn' : 'wall'));
    $N = mel_cv_fit($nv, $N, $lang);
    mel_log(sprintf('collection screen: the franchises %s, %d tiles', $on ? 'folded' : 'by parts', count($nv['items'])));
    return mel_cv_change_act(mel_cv_anew_changes($nv, $N, $lang), mel_cv_sent($url, $N));
}

// The dialog of the search of screen $url of state $S in language $lang (SEARCH, POP UP, ENTER on the magnifier or on
// the chip of the search): the field of the keyboard of the Dune with the search on (as typed), none on - the last one
// (MelCv::$last_q); its apply closes it and goes on as coll_search with the field coll_q (as mel_catv_search_ask).
/**
 * @param string $url
 * @param MelCvState $S
 * @param string $lang
 * @return MelAction
 */
function mel_cv_search_ask($url, $S, $lang)
{
    mel_log('collection screen: the dialog of the search');
    return mel_dialog_act(mel_tr($lang, 'coll_search'), array(
        mel_ctl('coll_q', GUI_CONTROL_TEXT_FIELD, array(
            GuiTextFieldDef::initial_value => $S['q'] !== '' ? $S['q'] : MelCv::$last_q,
            GuiTextFieldDef::numeric => 0,
            GuiTextFieldDef::password => 0,
            GuiTextFieldDef::has_osk => 1,
            GuiTextFieldDef::always_active => 1,
            GuiTextFieldDef::width => 1400,
            GuiTextFieldDef::apply_action => mel_input('coll_search_apply', array('from' => $url)),
            GuiTextFieldDef::confirm_action => null), ''),
        mel_ctl('', GUI_CONTROL_VGAP, array(GuiVGapDef::vgap => 500))),
        array(ShowDialogActionData::preferred_width => 0));
}

// Query $raw as typed in the dialog of the search, as the search takes it: one line of MEL_CAT_QUERY_MAX characters at
// most (mel_cat_query, as the catalog); of no letter and no digit (mel_lib_norm '') - ''.
/**
 * @param string $raw
 * @return string
 */
function mel_cv_q($raw)
{
    $q = trim(mel_cat_query($raw));
    return mel_lib_norm($q) !== '' ? $q : '';
}

// The search $q (as typed, mel_cv_q) on screen $url of state $S: the wall of what it finds (mel_coll_view: by a start
// of a word of the names, those it starts first, the franchises one tile) with the filter as it is, from its start (the
// focus of mel_cv_anew: on the buttons it stays there, else on the first tile; none - «Ничего не нашлось»); a query of
// no letter and no digit (mel_lib_norm '') - the search off, as ''; the search $S has - nothing. A line of the log: on
// or off, the titles shown, no query.
/**
 * @param string $url
 * @param MelCvState $S
 * @param string $q
 * @param string $lang
 * @return MelAction|null
 */
function mel_cv_search($url, $S, $q, $lang)
{
    $q = mel_cv_q($q);
    if ($q === $S['q'])
        return null;
    list($N, $v, $ch) = mel_cv_anew($S, array('q' => $q), $lang);
    mel_log(sprintf('collection screen: the search %s, %d of %d titles', $q !== '' ? 'on' : 'off', $v['n'], $v['total']));
    return mel_cv_change_act($ch, mel_cv_sent($url, $N));
}

// «Наугад» on the wall of view $v: the card of a title of it not watched (mel_coll_random: the last ones not again, of
// a franchise a part), opened as ENTER on its tile (mel_disk_enter); an empty wall - nothing.
/**
 * @param MelCollView $v
 * @param string $lang
 * @return MelAction|null
 */
function mel_cv_random($v, $lang)
{
    $i = mel_coll_random($v);
    mel_log('collection screen: random' . ($i < 0 ? ': none' : ''));
    return $i < 0 ? null : mel_disk_enter($v['recs'][$i]['mid'], $lang, 'collection screen');
}

// POP UP of screen $url of state $st of view $v: on a tile of a title the items of a title of the catalog
// (mel_catv_tile_menu by its tile of the row "На диске", "disk:<movie_id>"; of no IMDb and no TMDB those of the row,
// mel_disk_no_ids, owner 12.12.2026; a pair none: none), a separator, then those of the screen - «Подобрать» (its
// panel), «Сортировка ›» (the menu of the orders), «Наугад» (not on an empty wall), «Поиск по коллекции» (its dialog),
// «Сбросить фильтр» (mel_cv_filtered: the search too), then where the franchises fold (mel_coll_foldable) and there is
// one - «Франшизы по частям» when they are folded, else «Франшизы одной плиткой» (mel_cv_fold); on a franchise, a
// title of no item of a title, the buttons and the chips, «Сбросить фильтр» of no title, the column: those of the
// screen alone.
// An empty collection (no buttons, no panel on the screen): none. The screen of a franchise: mel_cv_fr_menu.
/**
 * @param string $url
 * @param MelCvState $st
 * @param MelCollView $v
 * @param string $lang
 * @return MelAction|null
 */
function mel_cv_menu($url, $st, $v, $lang)
{
    if (!$v['total'])
    {
        mel_log('collection screen: POP UP of an empty collection, none');
        return null;
    }
    if ($st['fr'] !== '')
        return mel_cv_fr_menu($url, $st, $v, $lang);
    $at = mel_cv_on_tile($v, $st);
    $it = $at >= 0 ? $v['items'][$at] : null;
    $tile = is_int($it) ? mel_catv_tile_menu(MEL_DISK_RID . ':' . $v['recs'][$it]['mid'], $url, $lang) : array();
    $screen = array(array(GuiMenuItemDef::caption => mel_tr($lang, 'coll_pick'),
        GuiMenuItemDef::action => mel_input('coll_pick_open', array('from' => $url))),
        array(GuiMenuItemDef::caption => mel_tr($lang, 'coll_sort_menu'),
        GuiMenuItemDef::action => mel_input('coll_sort_open', array('from' => $url))));
    if ($v['items'])
        $screen[] = array(GuiMenuItemDef::caption => mel_tr($lang, 'coll_random'),
            GuiMenuItemDef::action => mel_input('coll_random', array('from' => $url), MEL_CARD_DELAY));
    $screen[] = array(GuiMenuItemDef::caption => mel_tr($lang, 'coll_search'),
        GuiMenuItemDef::action => mel_input('coll_search_open', array('from' => $url)));
    if (mel_cv_filtered($v))
        $screen[] = array(GuiMenuItemDef::caption => mel_tr($lang, 'coll_reset_filter'),
            GuiMenuItemDef::action => mel_input('coll_reset', array('from' => $url)));
    if ($v['fr'] && mel_coll_foldable($v['sort'], $v['chips'], $v['q']))
        $screen[] = array(GuiMenuItemDef::caption => mel_tr($lang, mel_coll_fold() ? 'coll_fold_parts' : 'coll_fold_one'),
            GuiMenuItemDef::action => mel_input('coll_fold', array('from' => $url)));
    mel_log(sprintf('collection screen: POP UP, %d items of the title', count($tile)));
    return array(GuiAction::handler_string_id => SHOW_POPUP_MENU_ACTION_ID,
        GuiAction::data => array(ShowPopupMenuActionData::menu_items => mel_catv_menu_join($tile, $screen)));
}

// Why the screen of an input is old: state $S (null none) of its sel_state $raw is not the one sent last to its screen,
// $sent (MelCv::$shown; null no screen kept), or the data or the fold of the franchises (mel_coll_fold: switched on
// another screen) changed since; null - the screen is current. For the log: the rev of the data (sent -> now), the
// fold (sent -> now), the fields of $S that differ, "<field> <of $S>/<sent>" (the numbers, the zone, the
// order; the filter, the search, the tile and the franchise by name alone: no title).
/**
 * @param array{st: string, rev: int, given: string|null, fold: bool}|null $sent
 * @param MelCvState|null $S
 * @param mixed $raw
 * @return string|null
 */
function mel_cv_old_why($sent, $S, $raw)
{
    if (!$sent)
        return 'no screen kept';
    if ($S === null)
        return 'no state';
    $fold = mel_coll_fold();
    if ($sent['st'] === $raw && $sent['rev'] === MelColl::$rev && $sent['fold'] === $fold)
        return null;
    $why = array();
    if ($sent['rev'] !== MelColl::$rev)
        $why[] = "rev {$sent['rev']}->" . MelColl::$rev;
    if ($sent['fold'] !== $fold)
        $why[] = 'fold ' . ($sent['fold'] ? 'one' : 'parts') . '->' . ($fold ? 'one' : 'parts');
    $W = mel_cv_parse($sent['st']);
    $d = array();
    foreach ($S as $f => $x)
    {
        if ($W !== null && $W[$f] !== $x)
            $d[] = is_int($x) || $f === 'z' || $f === 's' ? "$f $x/{$W[$f]}" : $f;
    }
    if ($d)
        $why[] = 'the state vs sent: ' . implode(', ', $d);
    return $why ? implode('; ', $why) : 'the state';
}

// The input $control of screen $in->from: coll_key ($in->k) and coll_menu (POP UP) of its map, with parent_sel_state;
// coll_sort_open, coll_random, coll_pick_open, coll_reset, coll_fold, coll_search_open (items of POP UP; the last the
// search key too), coll_sort ($in->s, an item of the menu of the orders, after its close), coll_search ($in->coll_q,
// the field of the dialog of the search after its close; coll_search_apply closes it first), coll_pick (a check of the
// panel «Подобрать», live of the kit) and coll_load (the tick of the screen of a franchise, mel_cv_fr_load) with no
// sel_state of the shell - of the state sent last to that screen (MelCv::$shown). A state another than the one sent last to that screen (the sel_state
// its view was given: the one sent), or the data changed since: the screen built anew, the input not done (RETURN:
// back), a line of the log of why (mel_cv_old_why). Else the view taken once: a key - its step,
// its changes in one change_gcomps (ENTER on a tile its card, on a franchise its screen, on a movie of the server not on
// the disk its own card; on a button what it does, RETURN back - close_and_run);
// POP UP - mel_cv_menu; the menu of the orders, the order, «Наугад», «Подобрать» (of a chip on the options of its
// field) and a check of it (mel_cv_pick), «Сбросить фильтр» (mel_cv_reset), the franchises folded or not (mel_cv_fold),
// the dialog of the search (on the magnifier, the chip of the search; mel_cv_search_ask) and the search (mel_cv_search:
// RETURN with it on - off; an empty collection - none, as POP UP). The screen of a franchise has no search: the search key there is that of the catalog
// (mel_cv_acts), coll_search_open and coll_search nothing. The query of coll_search is kept (MelCv::$last_q) before
// the check of the screen; a screen old by the data alone is built anew with it (plugin_replace_path).
// A line of the log of a key: the key, the places, the changes, the time and the memory, no title.
/**
 * @param stdClass $in
 * @param string $control
 * @return MelAction|null
 */
function mel_cv_input($in, $control)
{
    $k = isset($in->k) && is_string($in->k) ? $in->k : '';
    $key = $control === 'coll_key';
    if (($key && !in_array($k, array('up', 'down', 'left', 'right', 'pgup', 'pgdn', 'enter', 'return'), true)) ||
        !in_array($control, array('coll_key', 'coll_menu', 'coll_sort_open', 'coll_sort', 'coll_random', 'coll_pick',
        'coll_pick_open', 'coll_reset', 'coll_fold', 'coll_load', 'coll_search_open', 'coll_search_apply', 'coll_search'),
        true))
        return null;
    $t = microtime(true);
    $url = isset($in->from) && is_string($in->from) && $in->from !== '' ? $in->from : MEL_CV_URL;
    if ($control === 'coll_search_apply')
        return mel_close_and(mel_input('coll_search', array('from' => $url)));
    // The query of the dialog kept before the check of the screen: not lost when the data changed while it was open.
    $q = $control === 'coll_search' && isset($in->coll_q) && is_string($in->coll_q) ? mel_cv_q($in->coll_q) : '';
    if ($q !== '')
        MelCv::$last_q = $q;
    $sent = isset(MelCv::$shown[$url]) ? MelCv::$shown[$url] : null;
    $own = $key || $control === 'coll_menu';
    $raw = $own ? (isset($in->parent_sel_state) ? $in->parent_sel_state : null) : ($sent ? $sent['st'] : null);
    // The sel_state the view of the screen was given, of the same data: the state is the one it sent, fitted (the shell
    // built anew keeps the one before, log of 07.12.2026); the key done of it, its change_gcomps the new state.
    if ($own && $sent && isset($sent['given']) && $raw === $sent['given'] && $sent['rev'] === MelColl::$rev)
        $raw = $sent['st'];
    $S = mel_cv_parse($raw);
    $v = mel_cv_view($S !== null ? $S : mel_cv_state0());
    $why = mel_cv_old_why($sent, $S, $raw);
    if ($why !== null)
    {
        if ($key && $k === 'return')
            return mel_cv_close($url);
        // A search of the collection (an empty query too: the search off): the screen anew with it at once (its focus
        // as mel_cv_anew: the same button by its id), of the state it took as its tick does (MelCv::$load;
        // plugin_replace_path gives no sel_state).
        if ($control === 'coll_search' && isset($in->coll_q) && is_string($in->coll_q) && $S !== null &&
            $S['fr'] === '' && $q !== $S['q'])
        {
            list($N) = mel_cv_anew_st($S, array('q' => $q), mel_catv_lang());
            MelCv::$load[$url] = json_encode($N);
            mel_log('collection screen: coll_search: the data changed, the screen anew with the search ' .
                ($q !== '' ? 'on' : 'off'));
            return mel_replace_act($url, mel_tr(mel_catv_lang(), 'coll_title'));
        }
        mel_log("collection screen: $control $k: the screen is old ($why), built anew");
        return mel_catv_invalidate($url);
    }
    $lang = mel_catv_lang();
    if ($control === 'coll_menu')
        return mel_cv_menu($url, $S, $v, $lang);
    if ($control === 'coll_load')
        return $S['fr'] !== '' ? mel_cv_fr_load($url, $S, strval($raw)) : null;
    if ($control === 'coll_sort_open')
        return mel_cv_sort_menu($url, $S, $raw, $lang);
    if ($control === 'coll_sort')
        return mel_cv_sort($url, $S, isset($in->s) && is_string($in->s) ? $in->s : '', $lang);
    if ($control === 'coll_random')
        return mel_cv_random($v, $lang);
    if ($control === 'coll_pick')
        return mel_cv_pick($url, $S, $v, $in, $lang);
    if ($control === 'coll_pick_open')
        return mel_cv_pick_open($url, $raw, $v, $lang);
    if ($control === 'coll_reset')
        return mel_cv_reset($url, $S, $lang);
    if ($control === 'coll_fold')
        return mel_cv_fold($url, $S, $v, $lang);
    if (($control === 'coll_search_open' || $control === 'coll_search') && $S['fr'] !== '')
    {
        mel_log("collection screen: franchise: $control, no search");
        return null;
    }
    if (($control === 'coll_search_open' || $control === 'coll_search') && !$v['total'])
    {
        mel_log("collection screen: $control of an empty collection, none");
        return null;
    }
    if ($control === 'coll_search_open')
        return mel_cv_search_ask($url, $S, $lang);
    if ($control === 'coll_search' && !(isset($in->coll_q) && is_string($in->coll_q)))
    {
        mel_log('collection screen: the search of no field, nothing');
        return null;
    }
    if ($control === 'coll_search')
        return mel_cv_search($url, $S, $in->coll_q, $lang);
    $N = mel_cv_step($v, $S, $k, $lang, $do);
    if ($do === 'close')
    {
        mel_log('collection screen: back to the catalog');
        return mel_cv_close($url);
    }
    if ($do === 'enter')
    {
        $it = $v['items'][$S['at']];
        if (is_string($it) && isset($v['srv'][$it]))
        {
            mel_log('collection screen: franchise: ENTER on a movie not on the disk, its own card');
            return mel_card_enter($v['srv'][$it], $lang);
        }
        if (is_string($it))
        {
            mel_log('collection screen: ENTER on a franchise, its screen');
            return mel_cv_fr_open($it, mel_cv_fr_title($v, $it));
        }
        return mel_disk_enter($v['recs'][$it]['mid'], $lang, 'collection screen');
    }
    if ($do === 'sort')
        return mel_cv_sort_menu($url, $S, $raw, $lang);
    if ($do === 'random')
        return mel_cv_random($v, $lang);
    if ($do === 'pick' || $do === 'more')
        return mel_cv_pick_open($url, $raw, $v, $lang);
    if (preg_match('/^chip:(.+)$/D', $do, $m))
        return mel_cv_pick_open($url, $raw, $v, $lang, $m[1]);
    if ($do === 'reset')
        return mel_cv_reset($url, $S, $lang);
    if ($do === 'search' || $do === 'q')
        return mel_cv_search_ask($url, $S, $lang);
    if ($do === 'unsearch')
        return mel_cv_search($url, $S, '', $lang);
    if ($do !== '' && $do !== 'jump')
    {
        mel_log("collection screen: ENTER on the button $do: not yet");
        return null;
    }
    $ch = mel_cv_changes($v, $S, $N, $lang, $info);
    $json = mel_cv_sent($url, $N);
    mel_log(sprintf('collection screen: key %s: at %d->%d top %d->%d%s%s, %d changes, %.1f ms, %.1f MB', $k, $S['at'],
        $N['at'], $S['top'], $N['top'], $do === 'jump' ? ', jump' : '', $info !== '' ? ", $info" : '', count($ch),
        (microtime(true) - $t) * 1000, memory_get_usage() / 1048576));
    return mel_cv_change_act($ch, $json);
}
