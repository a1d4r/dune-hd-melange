<?php
// The panel «Подобрать» of the screen of the section "Коллекция" (view_coll.php): the side panel of the kit over the
// screen (mel_kp_open) - its title, «46 из 831» under it, a line a field of the filter (mel_coll_fields) with its value,
// «Сбросить» last. ENTER on a field: its options in the place of the panel, a check list with the count of each - the
// titles shown with it and the other fields as they are (mel_coll_view, one pass); a field of one option (one) one or
// none checked; the genres by their count, those of none in grey; «Любой» (none checked) first. Each check calls the
// screen (live of the kit: coll_pick of mel_cv_input, the state the one sent last, MelCv::$shown): the filter in its
// sel_state, the wall behind the panel anew (mel_cv_anew_changes: the counter of the row of the buttons «N из M» too)
// and the panel anew (mel_kp_renew: the counts, the values, «N из M») in one change_gcomps. RETURN in the options back
// to the fields, on the fields the close (kit_panel.php). Needs view_coll.php, collection.php, kit_panel.php,
// view_catalog.php (mel_catv_runtime). PHP 5.3.6, firmware API only. Types in the PHPDoc: phpstan-types.neon.

// The name of genre $g of the records (mel_lib_genres: its key; other) in language $lang - the one place it is made:
// coll_genre_<key>, the names of the shell (genre_<key> of shell_ext, so they match its filter); another key «Другое».
/**
 * @param string $g
 * @param string $lang
 * @return string
 */
function mel_cv_genre_label($g, $lang)
{
    return mel_tr($lang, 'coll_genre_' . (in_array($g, mel_lib_genres(), true) ? $g : 'other'));
}

// The label of option $o of field $f of the filter (mel_coll_fields) in language $lang: «Не смотрел», a genre
// (mel_cv_genre_label), «2010-е», «Раньше», «от 7», «до 1 ч 30 мин», «4K», «Сериалы».
/**
 * @param string $f
 * @param string $o
 * @param string $lang
 * @return string
 */
function mel_cv_opt_label($f, $o, $lang)
{
    static $q = array('4k' => '4K', 'dv' => 'Dolby Vision', 'hdr10' => 'HDR10', 'atmos' => 'Atmos');
    if ($f === 'genre')
        return mel_cv_genre_label($o, $lang);
    if ($f === 'years')
        return $o === 'old' ? mel_tr($lang, 'coll_years_old') : str_replace('{y}', $o, mel_tr($lang, 'coll_decade'));
    if ($f === 'rate')
        return str_replace('{n}', $o, mel_tr($lang, 'coll_rate_from'));
    if ($f === 'dur')
        return str_replace('{t}', mel_catv_runtime($o . 'min', $lang), mel_tr($lang, 'coll_dur_upto'));
    if ($f === 'q')
        return isset($q[$o]) ? $q[$o] : $o;
    return mel_tr($lang, "coll_{$f}_$o");
}

// The label of the chip of field $f of the filter with its options $on (ids) in language $lang: the labels of the
// options (mel_cv_opt_label) by ", ", of the rating «IMDb от 7», of the years before the oldest decade «до 1980-х»; cut
// with "…" to MEL_K_WALL_CHIP_TEXT_W in the text of a chip (MEL_K_PX_BTN_SM; two genres go whole).
/**
 * @param string $f
 * @param list<string> $on
 * @param string $lang
 * @return string
 */
function mel_cv_chip_label($f, $on, $lang)
{
    $fields = mel_coll_fields();
    $l = array();
    foreach ($on as $o)
        $l[] = $f === 'years' && $o === 'old' ? str_replace('{y}', $fields['years']['opts'][count($fields['years']['opts']) - 2],
            mel_tr($lang, 'coll_chip_old')) : mel_cv_opt_label($f, $o, $lang);
    $s = implode(', ', $l);
    if ($f === 'rate')
        $s = str_replace('{v}', $s, mel_tr($lang, 'coll_chip_rate'));
    return MelKit::cut($s, MEL_K_PX_BTN_SM, '', MEL_K_WALL_CHIP_TEXT_W);
}

// What view $v shows of all in language $lang: «46 из 831» (n of total).
/**
 * @param MelCollView $v
 * @param string $lang
 * @return string
 */
function mel_cv_of_line($v, $lang)
{
    return str_replace(array('{n}', '{m}'), array(strval($v['n']), strval($v['total'])), mel_tr($lang, 'coll_count_of'));
}

// The options of field years of the collection of view $v with a title of it (all of it, whatever the filter: the lines
// do not come and go with the other fields) - the mask of their bits (mel_coll_fields).
/**
 * @param MelCollView $v
 * @return int
 */
function mel_cv_years_had($v)
{
    $p = mel_coll_prep($v['recs']);
    $m = 0;
    foreach ($p['ms'][intval(array_search('years', array_keys(mel_coll_fields()), true))] as $x)
        $m |= $x;
    return $m;
}

// The options of field $f of view $v as the check list of its submenu: each its label, its count (of dur «к 23:20 · 32»:
// the local time it ends, none when not read, mel_coll_until), checked by the filter of the view (its chips), in grey
// of a count 0; the genres by their count, the first first of equal ones; of the years none of a decade (or «Раньше»)
// of no title of the collection (mel_cv_years_had), unless checked.
/**
 * @param MelCollView $v
 * @param string $f
 * @param string $lang
 * @return list<MelKpCheck>
 */
function mel_cv_pick_opts($v, $f, $lang)
{
    $fields = mel_coll_fields();
    $on = array();
    foreach ($v['chips'] as $c)
    {
        if ($c[0] === $f)
            $on = array_flip($c[1]);
    }
    $out = $n = $at = array();
    $had = $f === 'years' ? mel_cv_years_had($v) : -1;
    foreach ($fields[$f]['opts'] as $i => $o)
    {
        if (!($had & (1 << $i)) && !isset($on[$o]))
            continue;
        $c = $v['counts'][$f][$i];
        $until = $f === 'dur' ? mel_coll_until(intval($o)) : '';
        $out[] = array('id' => $o, 'label' => mel_cv_opt_label($f, $o, $lang), 'on' => isset($on[$o]), 'dim' => !$c,
            'count' => $until !== '' ? str_replace('{t}', $until, mel_tr($lang, 'coll_dur_until')) . " \xC2\xB7 $c" :
            strval($c));
        $n[] = -$c;
        $at[] = $i;
    }
    if ($f === 'genre')
        array_multisort($n, SORT_NUMERIC, $at, SORT_NUMERIC, $out);
    return $out;
}

// The panel «Подобрать» of screen $url of view $v (its filter) in language $lang (MelKpDesc, tag coll_pick: mel_kp_renew
// renews only it): «N из M» under the title; the fields, each its value (the labels of the options on, else «любой» of
// the field) and its options as a submenu with live coll_pick of the field; «Сбросить» with live coll_pick of no field.
/**
 * @param string $url
 * @param MelCollView $v
 * @param string $lang
 * @return MelKpDesc
 */
function mel_cv_pick_desc($url, $v, $lang)
{
    $of = mel_cv_of_line($v, $lang);
    $chips = array();
    foreach ($v['chips'] as $c)
        $chips[$c[0]] = $c[1];
    $items = array();
    foreach (mel_coll_fields() as $f => $d)
    {
        $label = mel_tr($lang, "coll_f_$f");
        $any = mel_tr($lang, "coll_any_$f");
        $on = array();
        foreach (isset($chips[$f]) ? $chips[$f] : array() as $o)
            $on[] = mel_cv_opt_label($f, $o, $lang);
        $items[] = array('id' => "f_$f", 'label' => $label,
            'value' => MelKit::panel_value($label, $on ? implode(', ', $on) : mb_strtolower($any, 'UTF-8')),
            'menu' => array('title' => $label, 'sub' => $of, 'all' => $any, 'one' => $d['one'],
                'items' => mel_cv_pick_opts($v, $f, $lang),
                'live' => mel_input('coll_pick', array('from' => $url, 'f' => $f))));
    }
    $reset = array('id' => 'reset', 'label' => mel_tr($lang, 'coll_reset'), 'icon' => 'k_icon_rotate-ccw',
        'live' => mel_input('coll_pick', array('from' => $url, 'f' => '')));
    return array('title' => mel_tr($lang, 'coll_pick'), 'tag' => 'coll_pick', 'sub' => $of,
        'groups' => array($items, array($reset)));
}

// ENTER on «Подобрать» of screen $url of state $st (sel_state $json) of view $v: the panel over the screen, its record
// (MelOvlScreen: the keys of the screen, no timer); of a chip of field $f at once the options of that field over it
// (open: LEFT back to the fields on it).
/**
 * @param string $url
 * @param string $json
 * @param MelCollView $v
 * @param string $lang
 * @param string $f
 * @return MelAction|null
 */
function mel_cv_pick_open($url, $json, $v, $lang, $f = '')
{
    $d = mel_cv_pick_desc($url, $v, $lang);
    if ($f !== '')
        $d += array('cur' => "f_$f", 'open' => true);
    return mel_kp_open(array('owner' => $url, 'map' => mel_cv_acts($url), 'timer' => null, 'sel' => $json), $d);
}

// The filter of state $S with field $f its options $on (the ids, kp_on of the kit: JSON), '' - every field off
// («Сбросить»); none or every option of the field on - the field off, no key (as mel_coll_view has it: no chip); a
// field not of mel_coll_fields: null.
/**
 * @param array<string, int> $S
 * @param string $f
 * @param mixed $on
 * @return array<string, int>|null
 */
function mel_cv_pick_filter($S, $f, $on)
{
    if ($f === '')
        return array();
    $fields = mel_coll_fields();
    if (!isset($fields[$f]))
        return null;
    $ids = is_string($on) ? json_decode($on, true) : null;
    $bit = array_flip($fields[$f]['opts']);
    $m = $all = 0;
    foreach ($bit as $i)
        $all |= 1 << $i;
    foreach (is_array($ids) ? $ids : array() as $id)
        $m |= is_string($id) && isset($bit[$id]) ? 1 << $bit[$id] : 0;
    unset($S[$f]);
    if ($m !== 0 && $m !== $all)
        $S[$f] = $m;
    return $S;
}

// coll_pick: a check of field $in->f (its options $in->kp_on; '' - «Сбросить») in the panel of screen $url of state $S:
// the filter so, the wall from its start behind the panel (the focus of mel_cv_anew: opened from a button or a chip, on
// it again at the close - gone, the nearest left of it; from the wall on the first tile, none - on «Сбросить фильтр»),
// the row of the buttons, the column and the panel anew - one change_gcomps; the filter it has, a field not known:
// nothing. A line of the log: the field, the titles shown, the changes, the time, no title.
/**
 * @param string $url
 * @param MelCvState $S
 * @param stdClass $in
 * @param string $lang
 * @return MelAction|null
 */
function mel_cv_pick($url, $S, $in, $lang)
{
    $t = microtime(true);
    $f = isset($in->f) && is_string($in->f) ? $in->f : '';
    $flt = mel_cv_pick_filter($S['f'], $f, isset($in->kp_on) ? $in->kp_on : null);
    if ($flt === null || $flt === $S['f'])
        return null;
    list($N, $v, $ch) = mel_cv_anew($S, array('f' => $flt), $lang);
    $json = mel_cv_sent($url, $N);
    $p = mel_kp_renew($url, mel_cv_pick_desc($url, $v, $lang), $json);
    $ch = array_merge($ch, $p !== null ? $p : array());
    mel_log(sprintf('collection screen: pick %s: %d of %d, %d changes, %.1f ms', $f !== '' ? $f : 'reset', $v['n'],
        $v['total'], count($ch), (microtime(true) - $t) * 1000));
    return mel_cv_change_act($ch, $json);
}
