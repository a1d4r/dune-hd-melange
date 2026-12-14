<?php
// The panels of the screen "Что посмотреть" (view_pick.php): «Подобрать» and «Сортировка», the side panels of the kit
// over the screen (mel_kp_open), and their inputs. «Подобрать»: the fields Тип, Жанр, Годы, Рейтинг, Страна, each its
// value and its list - Тип, Рейтинг one option (one + back: ENTER checks it and goes back to the fields), Жанр, Годы and
// Страна checks (a note under the list; of Годы only of several, the span they make: mel_pk_y_note); each change calls
// the screen (live: pick_live) - the choice in the draft of the screen (MelPk::$draft, no request), the values of the
// fields anew (mel_kp_renew); the wall, the title and the chips behind it as they were. RETURN on the fields closes it
// (pick_shut), «Сбросить» (pick_panel_reset) closes it with the conditions off: a new pick through mel_pk_apply (the
// same filter as the wall: nothing). The choice of a panel left open (another screen, out of the plugin) is lost: the
// screen built anew drops it. «Сортировка»: the orders, the one of now marked; another one (pick_sort) - a new pick. Needs view_pick.php (MelPk, mel_pk_acts, mel_pk_apply,
// mel_pk_label), view_coll.php (mel_cv_change_act), pick.php, kit_panel.php (mel_kp_open, mel_kp_renew), kit.php,
// main.php. PHP 5.3.6, firmware API only. Types in the PHPDoc: phpstan-types.neon of the repository.

// The fields of the panel «Подобрать» of the filter $ps in their order: each the key of its label, of the line «Любой»
// ('' none: the type is always one of its list), its options (the genres of the type of the address of $ps).
/**
 * @param MelPickState $ps
 * @return array<string, array{string, string, list<int|string>}>
 */
function mel_pk_fields($ps)
{
    $o = mel_pick_opts();
    return array('type' => array('pick_f_type', '', array_keys(mel_pick_types())),
        'g' => array('coll_f_genre', 'coll_any_genre', mel_pick_genres(mel_pick_addr($ps['type']))),
        'y' => array('coll_f_years', 'coll_any_years', $o['y']),
        'r' => array('pick_f_r', 'coll_any_rate', $o['r']),
        'c' => array('pick_f_c', 'pick_any_c', $o['c']));
}

// The note under the list «Годы» of the years $ys checked in language $lang, $what the type in words («фильмы»): of
// several the one span they make (mel_pick_y_up, as the blob) - pick_note_y: from the first year of a decade to the
// last of another ({a}, {b}; with a decade not checked between: pick_note_y_gap); _before: from «Раньше 1940», before
// the decade after the last ({c}); _from: to «этот год», «последние 3» or «5 лет», from {a} to now (their start by the
// year of now, UTC as on the server); _all: from «Раньше 1940» to them. '' one or none.
/**
 * @param list<string> $ys
 * @param string $what
 * @param string $lang
 * @return string
 */
function mel_pk_y_note($ys, $what, $lang)
{
    $y = mel_pick_y_up($ys);
    $n = count($y);
    if ($n < 2)
        return '';
    $back = array('1' => 0, '3' => 2, '5' => 4);
    $a = $y[0];
    $b = $y[$n - 1];
    $from = isset($back[$a]) ? intval(gmdate('Y')) - $back[$a] : intval(substr($a, 0, 4));
    $to = intval(substr($b, 0, 4)) + 9;
    if (isset($back[$b]))
        $k = $a === 'old' ? 'all' : 'from';
    elseif ($a === 'old')
        $k = 'before';
    else
    {
        $o = mel_pick_opts();
        $up = array_reverse($o['y']);
        $k = array_search($b, $up, true) - array_search($a, $up, true) + 1 > $n ? 'gap' : '';
    }
    return str_replace(array('{t}', '{a}', '{b}', '{c}'), array($what, strval($from), strval($to), strval($to + 1)),
        mel_tr($lang, 'pick_note_y' . ($k !== '' ? "_$k" : '')));
}

// The panel «Подобрать» of screen $url of the choice $d (the draft) in language $lang (tag pick_pick: mel_kp_renew
// renews only it): the fields (mel_pk_fields), each its value - the labels of the options on in the order of the list
// (the years from the earliest, as the chip), else «любой» of the field (en «Any», with a capital) - and its list with
// live pick_live of the field, the cursor on its first option on (A3); «Сбросить» with act pick_panel_reset; RETURN on
// the fields - pick_shut.
/**
 * @param string $url
 * @param MelPickState $d
 * @param string $lang
 * @return MelKpDesc
 */
function mel_pk_desc($url, $d, $lang)
{
    $what = mb_strtolower(mel_tr($lang, 'pick_type_' . $d['type']), 'UTF-8');
    $items = array();
    foreach (mel_pk_fields($d) as $f => $x)
    {
        $label = mel_tr($lang, $x[0]);
        $any = $x[1] !== '' ? mel_tr($lang, $x[1]) : '';
        $on = array_map('strval', is_array($d[$f]) ? $d[$f] : array($d[$f]));
        $opts = $names = $ids = array();
        foreach ($x[2] as $id)
        {
            $id = strval($id);
            $name = $f === 'type' ? mel_tr($lang, "pick_type_$id") : mel_pk_label($f, $id, $lang);
            $opts[] = array('id' => $id, 'label' => $name, 'on' => in_array($id, $on, true));
            if (in_array($id, $on, true))
            {
                $names[] = $name;
                $ids[] = $id;
            }
        }
        $menu = array('title' => $label, 'all' => $any, 'items' => $opts,
            'live' => mel_input('pick_live', array('from' => $url, 'f' => $f)));
        if ($ids)
            $menu['cur'] = $ids[0];
        if ($f === 'g' || $f === 'c')
            $menu['note'] = str_replace('{t}', $what, mel_tr($lang, "pick_note_$f"));
        elseif ($f === 'y')
        {
            $menu['note'] = mel_pk_y_note($d['y'], $what, $lang);
            $names = array_reverse($names);
        }
        else
            $menu += array('one' => true, 'back' => true);
        if ($lang === 'ru')
            $any = mb_strtolower($any, 'UTF-8');
        $items[] = array('id' => "f_$f", 'label' => $label,
            'value' => MelKit::panel_value($label, $names ? implode(', ', $names) : $any),
            'menu' => $menu);
    }
    $reset = array('id' => 'reset', 'label' => mel_tr($lang, 'coll_reset'), 'icon' => 'k_icon_rotate-ccw',
        'act' => mel_input('pick_panel_reset', array('from' => $url)));
    return array('title' => mel_tr($lang, 'coll_pick'), 'tag' => 'pick_pick', 'groups' => array($items, array($reset)),
        'shut' => mel_input('pick_shut', array('from' => $url)));
}

// The panel $id of screen $url of sel_state $json, the filter $ps: «Подобрать» (pick; the filter of the wall its draft,
// MelPk::$draft; $f a field: the cursor on it, $open its list over the panel at once) or «Сортировка» (sort: the orders,
// the one of $ps marked, the cursor on it; another one pick_sort after the close), the side panel of the kit over the
// screen (mel_kp_open; the timer of the screen while a page is on its way in its record: off under the panel, back at
// the close).
/**
 * @param string $url
 * @param string $json
 * @param MelPickState $ps
 * @param string $lang
 * @param string $id
 * @param string $f
 * @param bool $open
 * @return MelAction|null
 */
function mel_pk_panel($url, $json, $ps, $lang, $id, $f = '', $open = true)
{
    if ($id === 'pick')
    {
        MelPk::$draft[$url] = $ps;
        $d = mel_pk_desc($url, $ps, $lang);
        if ($f !== '')
            $d += array('cur' => "f_$f", 'open' => $open);
    }
    else
    {
        $items = array();
        $o = mel_pick_opts();
        foreach ($o['s'] as $s)
            $items[] = array('id' => "sort_$s", 'label' => mel_tr($lang, $s === 'rate' ? 'coll_sort_rate' : "pick_sort_$s"),
                'picked' => $s === $ps['s'], 'act' => mel_input('pick_sort', array('from' => $url, 's' => $s)));
        $d = array('title' => mel_tr($lang, 'sort_menu'), 'tag' => 'pick_sort', 'cur' => "sort_{$ps['s']}",
            'groups' => array($items));
    }
    mel_log("pick screen: the panel $id" . ($f !== '' ? " on $f" : ''));
    return mel_kp_open(array('owner' => $url, 'map' => mel_pk_acts($url), 'timer' => mel_pk_timer($url, mel_pk_rid($ps)),
        'sel' => $json), $d);
}

// The draft $d with field $f the options $ids (kp_on of the kit, decoded; those of its list alone) through
// mel_pick_norm: the type - its genres by the table of its type of the address, the rating - one or none, the genres,
// the years or the countries - those on. null: a field not of the panel, a type not of the list.
/**
 * @param MelPickState $d
 * @param string $f
 * @param mixed $ids
 * @return MelPickState|null
 */
function mel_pk_draft_set($d, $f, $ids)
{
    $fields = mel_pk_fields($d);
    if (!isset($fields[$f]))
        return null;
    $first = is_array($ids) && $ids ? reset($ids) : '';
    $dropped = '';
    $n = mel_pick_norm(array_merge($d, array($f => $f === 'type' || $f === 'r' ? $first : $ids)), $dropped);
    return $f !== 'type' || $n['type'] === $first ? $n : null;
}

// The inputs of the panels of screen $url of state $p (mel_pk_parse; its sel_state $json; the filter of
// now $ps): pick_live - a change of field $in->f of «Подобрать» ($in->kp_on): the draft so, the values of the fields
// anew (mel_kp_renew), no request; pick_shut - the panel closed: its draft (none: $ps); pick_panel_reset - the
// draft with no condition, the type and the order kept; pick_sort - the order $in->s (not of mel_pick_opts: nothing),
// the focus on its button (by its id). The last three through mel_pk_apply (the same filter as the wall: nothing), the draft gone.
/**
 * @param string $url
 * @param array{MelCvState, string, string} $p
 * @param string $json
 * @param MelPickState $ps
 * @param stdClass $in
 * @param string $control
 * @param string $lang
 * @return MelAction|null
 */
function mel_pk_panel_input($url, $p, $json, $ps, $in, $control, $lang)
{
    $d = isset(MelPk::$draft[$url]) ? MelPk::$draft[$url] : null;
    if ($control === 'pick_live')
    {
        $f = isset($in->f) && is_string($in->f) ? $in->f : '';
        $n = $d !== null ? mel_pk_draft_set($d, $f, isset($in->kp_on) && is_string($in->kp_on) ?
            json_decode($in->kp_on, true) : null) : null;
        if ($n === null)
        {
            mel_log("pick screen: the panel: $f" . ($d === null ? ', no panel' : ' not known'));
            return null;
        }
        MelPk::$draft[$url] = $n;
        $ch = mel_kp_renew($url, mel_pk_desc($url, $n, $lang), $json);
        mel_log("pick screen: the panel: $f, " . mel_pick_blob($n));
        return $ch !== null ? mel_cv_change_act($ch, $json) : null;
    }
    unset(MelPk::$draft[$url]);
    if ($control === 'pick_shut')
        return mel_pk_apply($url, $p, $d !== null ? $d : $ps, array(), $lang, 'the panel closed');
    if ($control === 'pick_panel_reset')
        return mel_pk_apply($url, $p, mel_pick_reset($d !== null ? $d : $ps), array(), $lang, 'the panel reset');
    if ($control === 'pick_sort')
    {
        $s = isset($in->s) && is_string($in->s) ? $in->s : '';
        $o = mel_pick_opts();
        if (!in_array($s, $o['s'], true))
            return null;
        // The focus on the button of the order: its place in the row of now, mel_pk_busy finds it by id in the new one.
        $b = mel_cv_btn_keep(0, array('sort'), mel_pk_btn_ids($ps, $lang));
        return mel_pk_apply($url, $p, array_merge($ps, array('s' => $s)), array('z' => 'btn', 'b' => $b), $lang,
            "order {$ps['s']} -> $s");
    }
    return null;
}
