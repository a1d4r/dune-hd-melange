<?php
// The row of the buttons and the chips of the screen "Коллекция" (view_coll.php): «Подобрать», its order, «Наугад»,
// the chips of the filter and of the search (mel_cv_chips: chip:search - the search, chip:<field>, more), the round button of
// the magnifier last, the counter at the right (mel_cv_count_line), the row as the group coll_btns (mel_cv_head_row)
// and the widths of its buttons. Needs view_coll.php (mel_cv_filtered), view_coll_wall.php (mel_cv_kids),
// view_coll_pick.php (mel_cv_of_line, mel_cv_chip_label), collection.php (mel_coll_busy), kit.php, view_gcomps.php
// (mel_gc_plural), main.php. PHP 5.3.6, firmware API only. Types in the PHPDoc: phpstan-types.neon of the repository.

// The buttons of the row of the screen of state $st of view $v in language $lang, in their order: id (what ENTER on it
// asks, $do of mel_cv_step), label, icon, line (an outline button: a chip) - «Подобрать», the order of $st («По
// рейтингу»), «Наугад», then the chips (mel_cv_chips: chip:search - the search, chip:<field>, more), last search - the round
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

// The chips of view $v in language $lang: first the one of the search when it is on (chip:search: «Поиск: ин» of the query $q as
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
function mel_cv_chips($v, $fixed, $lang, $q)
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
        $b = array('id' => 'chip:search', 'label' => mel_cv_q_label('x', $lang), 'icon' => '', 'line' => true);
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
