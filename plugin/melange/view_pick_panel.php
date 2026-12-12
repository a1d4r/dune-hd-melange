<?php
// The panels of the screen "Что посмотреть" (view_pick.php): «Подобрать» and «Сортировка», the side panels of the kit
// over the screen (mel_kp_open), and their inputs pick_shut (the panel «Подобрать» closed by RETURN) and pick_sort (the
// order $in->s): a new pick through mel_pk_apply. No field yet (stage 5). Needs view_pick.php (MelPk, mel_pk_acts,
// mel_pk_apply), pick.php, kit_panel.php (mel_kp_open), main.php. PHP 5.3.6, firmware API only. Types in the PHPDoc:
// phpstan-types.neon of the repository.

// The panel $id of screen $url of sel_state $json, the filter $ps: «Подобрать» (pick; the filter of the wall its draft,
// MelPk::$draft; RETURN closes it with pick_shut) or «Сортировка» (sort), the side panel of the kit over the screen
// (mel_kp_open). No field yet (stage 5).
/**
 * @param string $url
 * @param string $json
 * @param MelPickState $ps
 * @param string $lang
 * @param string $id
 * @return MelAction|null
 */
function mel_pk_panel($url, $json, $ps, $lang, $id)
{
    $d = array('title' => mel_tr($lang, $id === 'sort' ? 'sort_menu' : 'coll_pick'), 'tag' => "pick_$id", 'groups' => array());
    if ($id === 'pick')
    {
        MelPk::$draft[$url] = $ps;
        $d['shut'] = mel_input('pick_shut', array('from' => $url));
    }
    return mel_kp_open(array('owner' => $url, 'map' => mel_pk_acts($url), 'timer' => null, 'sel' => $json), $d);
}

// pick_shut or pick_sort ($control) of screen $url of state $S (its state $p, mel_pk_parse; the filter of now $ps): the
// panel «Подобрать» closed - its draft (MelPk::$draft; none: $ps); the order $in->s (not of mel_pick_opts: nothing) -
// the filter with it, the focus on its button; through mel_pk_apply (the same filter: nothing).
/**
 * @param string $url
 * @param MelCvState $S
 * @param array{MelCvState, string, string} $p
 * @param MelPickState $ps
 * @param stdClass $in
 * @param string $control
 * @param string $lang
 * @return MelAction|null
 */
function mel_pk_panel_input($url, $S, $p, $ps, $in, $control, $lang)
{
    if ($control === 'pick_shut')
    {
        $d = isset(MelPk::$draft[$url]) ? MelPk::$draft[$url] : $ps;
        unset(MelPk::$draft[$url]);
        return mel_pk_apply($url, $S, $p, $d, array(), $lang, 'the panel closed');
    }
    if ($control === 'pick_sort')
    {
        $s = isset($in->s) && is_string($in->s) ? $in->s : '';
        $o = mel_pick_opts();
        if (!in_array($s, $o['s'], true))
            return null;
        return mel_pk_apply($url, $S, $p, array_merge($ps, array('s' => $s)), array('z' => 'btn', 'b' => 1), $lang,
            "order {$ps['s']} -> $s");
    }
    return null;
}
