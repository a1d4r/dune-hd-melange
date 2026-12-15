<?php
// The window «Трейлеры» over the own card (W2 of the design of the trailers, the window of the kit MelKit::pick): MENU on
// the button «Трейлер» and the item «Трейлеры» of «Действия» ask the list of the resolver (trailer/list/<movie|series>/
// <id>) in an input of their own (card_trailers, "Please wait" after MEL_CARD_DELAY, as ENTER on the button), then the
// window of its clips over the card, one line a clip: the plate of its quality, «<language> · <name>», at the right its
// season «S1» and «<source> · <bit rate>». ENTER on a line: the clip as the button plays one (card_trailer of its url,
// mel_ct_play), RETURN: the close, the card as it was. The list is not kept: asked at every open.
// Needs card_trailer.php (MEL_CT_BASE, MEL_CT_CONNECT, MEL_CT_TOTAL, mel_ct_url, mel_ct_has, mel_ct_url_ok, mel_ct_none,
// mel_ct_down), view_card.php (mel_oc_scr_of, mel_oc_menu_open), kit_win.php (MelKit::pick), kit_ovl.php, catalog_card.php
// (MEL_CARD_DELAY), view_catalog.php (mel_catv_in, mel_catv_ui_lang), parse.php (mel_clean, mel_one_line), main.php
// (mel_http_get, mel_input, mel_log, mel_tr).
// PHP 5.3.6, firmware API only. Types in the PHPDoc (MelCtItem, MelCtWin): phpstan-types.neon of the repository.

// The prefix of the ids of the window: ct_dim, ct_win, ct_list, ct_rows, ct_r<i> (a line), ct_thumb, ct_foot.
define('MEL_CT_WIN', 'ct');
// The lines shown; more scroll with the cursor, the scroll bar and «N из M» under them.
define('MEL_CT_WIN_VIS', 10);
// A longer reply of the list is not read (29 clips are ~6 KB).
define('MEL_CT_LIST_MAX', 262144);
// The clips of a list taken at most, the first ones (the most of the corpus: 29).
define('MEL_CT_LIST_N', 100);
// A bandwidth of a clip taken under it, bit/s (an int of a 32-bit PHP; 1 Gbit/s is none of a trailer).
define('MEL_CT_BW_MAX', 1e9);

// The address of the list of the clips of card $c (trailer/list/<type>/<id>, mel_ct_url); '' none.
/**
 * @param MelOcCard $c
 * @return string
 */
function mel_ct_list_url($c)
{
    $url = mel_ct_url($c);
    return $url === '' ? '' : MEL_CT_BASE . 'list/' . substr($url, strlen(MEL_CT_BASE));
}

// The reply $body of the list -> its clips in its order (items[0]: the one the button plays), the first MEL_CT_LIST_N;
// null: not a reply of the list (no JSON, no items[]). A clip is taken only with its url at the resolver (MEL_CT_BASE,
// mel_ct_url_ok); an unknown value of a field (null too) is none of it: lang dub, ru, sub, orig, else ''; source kp, rt,
// else ''; quality 4K, FHD, HD, SD - the id of its plate b2 (k_glyph_4k, 1080p, 720p, 576p), else ''; season a number,
// else null; bandwidth a number over 0 and under MEL_CT_BW_MAX (bit/s), else null; name one line (mel_one_line), ''
// - «Трейлер».
/**
 * @param string $body
 * @param string $lang
 * @return list<MelCtItem>|null
 */
function mel_ct_list_parse($body, $lang)
{
    $j = json_decode($body, true);
    if (!is_array($j) || !isset($j['items']) || !is_array($j['items']))
        return null;
    $q = array('4K' => '4k', 'FHD' => '1080p', 'HD' => '720p', 'SD' => '576p');
    $out = array();
    foreach ($j['items'] as $it)
    {
        if (count($out) >= MEL_CT_LIST_N)
            break;
        $url = is_array($it) && isset($it['url']) && is_string($it['url']) ? $it['url'] : '';
        if (strpos($url, MEL_CT_BASE) !== 0 || !mel_ct_url_ok($url))
            continue;
        $v = $it + array('lang' => null, 'name' => null, 'season' => null, 'source' => null, 'quality' => null,
            'bandwidth' => null);
        $name = is_string($v['name']) ? mel_clean(mel_one_line($v['name'])) : '';
        $bw = $v['bandwidth'];
        $out[] = array(
            'lang' => in_array($v['lang'], array('dub', 'ru', 'sub', 'orig'), true) ? $v['lang'] : '',
            'name' => $name !== '' ? $name : mel_tr($lang, 'card_trailer'),
            'season' => is_int($v['season']) && $v['season'] >= 0 && $v['season'] < 1000 ? $v['season'] : null,
            'source' => in_array($v['source'], array('kp', 'rt'), true) ? $v['source'] : '',
            'quality' => is_string($v['quality']) && isset($q[$v['quality']]) ? $q[$v['quality']] : '',
            'bw' => (is_int($bw) || is_float($bw)) && $bw > 0 && $bw < MEL_CT_BW_MAX ? intval($bw) : null,
            'url' => $url);
    }
    return $out;
}

// The list of the clips of card $c asked (mel_ct_list_parse) -> array(state, clips): ok - the clips, one at least;
// none - no clip (404, an empty list); fail - no reply of the list (the network, a timeout, another code, not a list).
// One log line.
/**
 * @param MelOcCard $c
 * @return array{string, list<MelCtItem>}
 */
function mel_ct_list_ask($c)
{
    $tag = 'card: trailers ' . $c['tile']['type'] . ' ' . mel_cm_id($c['tile']);
    $url = mel_ct_list_url($c);
    if (!mel_ct_has($c))
    {
        mel_log("$tag: none, no trailer");
        return array('none', array());
    }
    $err = '';
    $t = microtime(true);
    list($code, $body) = mel_http_get($url, $err, MEL_CT_CONNECT, MEL_CT_TOTAL, MEL_CT_LIST_MAX);
    $ms = intval(round((microtime(true) - $t) * 1000));
    if ($err !== '')
    {
        mel_log("$tag: fail $err, $ms ms");
        return array('fail', array());
    }
    if ($code === 404)
    {
        mel_log("$tag: 404 $ms ms");
        return array('none', array());
    }
    $items = $code === 200 ? mel_ct_list_parse($body, $c['ui']) : null;
    if ($items === null)
    {
        mel_log("$tag: fail $code" . ($code === 200 ? ', not a list' : '') . ", $ms ms");
        return array('fail', array());
    }
    mel_log("$tag: " . count($items) . " clips, $ms ms");
    return array($items ? 'ok' : 'none', $items);
}

// The input that asks the list of card $key and opens the window (card_trailers): from btn (MENU on the button
// «Трейлер») or menu (the item of «Действия»); "Please wait" of the shell after MEL_CARD_DELAY, as ENTER on the button.
/**
 * @param string $key
 * @param 'btn'|'menu' $from
 * @return MelAction
 */
function mel_ct_win_ask($key, $from)
{
    return mel_input('card_trailers', array('c' => $key, 'from' => $from), MEL_CARD_DELAY);
}

// The item «Трейлеры» of «Действия» of card $c ($key), after «Смотреть из»: whenever the card has the button «Трейлер»
// (mel_ct_has), whatever the place of the focus and the number of the clips (not asked before).
/**
 * @param string $key
 * @param MelOcCard $c
 * @return list<MelKpItem>
 */
function mel_ct_win_items($key, $c)
{
    if (!mel_ct_has($c))
        return array();
    return array(array('id' => 'trailers', 'label' => mel_tr($c['ui'], 'ct_menu'), 'icon' => 'k_icon_film',
        'act' => mel_ct_win_ask($key, 'menu')));
}

// card_trailers of card $c ($key) at place $pos of layout $l, from $from (mel_ct_win_ask): the list asked
// (mel_ct_list_ask); clips - the window of them over the screen of the card (by its record at that place,
// mel_oc_scr_of), the cursor on the first. No clip: of MENU on the button «Действия» as MENU gave them before
// (mel_oc_menu_open); of the item none - «Трейлер не нашёлся» (mel_ct_none), fail - «Сервер не отвечает» (mel_ct_down).
/**
 * @param string $key
 * @param MelOcCard $c
 * @param MelOcNav $l
 * @param MelOcPos $pos
 * @param string $from
 * @return MelAction|null
 */
function mel_ct_win_open($key, $c, $l, $pos, $from)
{
    list($res, $items) = mel_ct_list_ask($c);
    if ($res !== 'ok' && $from === 'btn')
        return mel_oc_menu_open($key, $c, $l, $pos);
    if ($res !== 'ok')
        return $res === 'fail' ? mel_ct_down($c) : mel_ct_none($c);
    $col = mel_ct_win_col($items);
    $cw = array('items' => $items, 'at' => 0, 'top' => 0, 'ui' => $c['ui'], 'facts' => mel_clean($c['tile']['name']),
        'col' => $col, 'w' => mel_ct_win_w($items, $col, $c['ui']));
    return mel_ovl_open(mel_oc_scr_of($key, $c, $l, $pos), array('ct' => $cw), mel_ovl_pick_map('ct_key', $key),
        mel_ct_win_defs($cw));
}

// The list of the window of state $cw (MelKit::pick_list): its width, a line MEL_K_STEP_PANEL high, as the lines of a
// side panel.
/**
 * @param MelCtWin $cw
 * @return MelKitList
 */
function mel_ct_win_list($cw)
{
    return MelKit::pick_list($cw['w'], MEL_K_STEP_PANEL);
}

// The width of the window of clips $items, their column of plates $col wide (mel_ct_win_col), in language $lang
// (MelKit::pick_w): the widest of their lines whole (mel_ct_win_parts with no room: the name not cut).
/**
 * @param list<MelCtItem> $items
 * @param int $col
 * @param string $lang
 * @return int
 */
function mel_ct_win_w($items, $col, $lang)
{
    $fit = 0;
    foreach ($items as $it)
    {
        $p = mel_ct_win_parts($it, $col, $lang, false, 0);
        $fit = max($fit, -MelKit::room(0, array_merge($p['left'], $p['right']), array_merge(mel_ct_win_gaps($p),
            array(0))));
    }
    return MelKit::pick_w($fit);
}

// The width of the column of the plates of quality of clips $items: the widest of their plates (b2_w); 0 none has one.
/**
 * @param list<MelCtItem> $items
 * @return int
 */
function mel_ct_win_col($items)
{
    $w = 0;
    foreach ($items as $it)
    {
        if ($it['quality'] !== '')
            $w = max($w, MelKit::b2_w($it['quality']));
    }
    return $w;
}

// The parts of the line of clip $it in language $lang, the column of plates $col wide (0: none), on the focus $on:
//   left, lgap   the plate of its quality b2 (none: an empty place as wide; no column: none) -m- its language
//                (MEL_K_PX_ROW, text 1; none: no text) -a space- «· <name>» (text 2; no language: the name, -m- after
//                the plate), the name cut with «…» to $room when $room > 0, its tail « №N» kept;
//   right, rgap  its season «S1» (MEL_K_PX_ROW, text 2) -m- «<source> · <bit rate>» (MEL_K_PX_SECONDARY, text 3:
//                «Кинопоиск · 8,8 Мбит/с»), either left out when unknown.
// On the focus every text on_accent.
/**
 * @param MelCtItem $it
 * @param int $col
 * @param string $lang
 * @param bool $on
 * @param int $room
 * @return array{left: list<MelKitItem>, lgap: list<int|string>, right: list<MelKitItem>, rgap: list<int|string>}
 */
function mel_ct_win_parts($it, $col, $lang, $on, $room)
{
    $left = array();
    $lgap = array();
    if ($col > 0)
    {
        $left[] = $it['quality'] !== '' ? MelKit::b2($it['quality'], $col) : MelKit::image('', $col, MEL_K_PLATE_H);
        $lgap[] = 'm';
    }
    $name = $it['name'];
    if ($it['lang'] !== '')
    {
        $left[] = MelKit::text(mel_tr($lang, 'ct_lang_' . $it['lang']), MEL_K_PX_ROW, $on ? MEL_K_C_ON_ACCENT :
            MEL_K_C_TEXT1);
        $lgap[] = MelKit::w(' ', MEL_K_PX_ROW);
        $name = "\xC2\xB7 $name";
    }
    $o = $room > 0 ? array('w' => $room) : array();
    if ($room > 0 && preg_match('/^(.+)( №[0-9]+)$/Du', $name, $m) && MelKit::w($name, MEL_K_PX_ROW) > $room)
        $name = MelKit::cut($m[1], MEL_K_PX_ROW, '', $room - MelKit::w($m[2], MEL_K_PX_ROW)) . $m[2];
    $left[] = MelKit::text($name, MEL_K_PX_ROW, $on ? MEL_K_C_ON_ACCENT : MEL_K_C_TEXT2, $o);
    $right = array();
    if ($it['season'] !== null)
        $right[] = MelKit::text('S' . $it['season'], MEL_K_PX_ROW, $on ? MEL_K_C_ON_ACCENT : MEL_K_C_TEXT2);
    $src = implode(" \xC2\xB7 ", array_filter(array($it['source'] !== '' ? mel_tr($lang, 'ct_src_' . $it['source']) : '',
        $it['bw'] !== null ? mel_ct_mbps($it['bw'], $lang) : ''), 'strlen'));
    if ($src !== '')
        $right[] = MelKit::text($src, MEL_K_PX_SECONDARY, $on ? MEL_K_C_ON_ACCENT : MEL_K_C_TEXT3);
    return array('left' => $left, 'lgap' => $lgap, 'right' => $right, 'rgap' => count($right) > 1 ? array('m') : array());
}

// Bit rate $bw (bit/s) in Mbit/s, one decimal: «8,8 Мбит/с», «8.8 Mbps».
/**
 * @param int $bw
 * @param string $lang
 * @return string
 */
function mel_ct_mbps($bw, $lang)
{
    return number_format($bw / 1e6, 1, $lang === 'ru' ? ',' : '.', '') . ' ' . mel_tr($lang, 'rate_mbps');
}

// Line $i of window $cw, a line of MelKit::pick (pick_line, one line) of its list $l: the parts of its clip
// (mel_ct_win_parts) in a row as wide as the text of a line - the left ones from its start, the right ones at its end
// (a spring between, m at least); the name cut to what the rest leaves (a window at MEL_K_PICK_W_MAX); the focus - the
// plate of the line.
/**
 * @param MelCtWin $cw
 * @param int $i
 * @param MelKitList $l
 * @return MelKitItem
 */
function mel_ct_win_line($cw, $i, $l)
{
    $it = $cw['items'][$i];
    $on = $i === $cw['at'];
    $col = $cw['col'];
    $tw = MelKit::pick_text_w($l);
    $p = mel_ct_win_parts($it, $col, $cw['ui'], $on, 0);
    $gaps = mel_ct_win_gaps($p);
    // The room of the name, the last of the left: the line less the other parts and every gap (the one before it too).
    $name = array_pop($p['left']);
    $rest = MelKit::room($tw, array_merge($p['left'], $p['right']), $gaps ? $gaps : 0);
    if ($name['x1'] - $name['x0'] > $rest)
        $p = mel_ct_win_parts($it, $col, $cw['ui'], $on, max(1, $rest));
    else
        $p['left'][] = $name;
    return MelKit::pick_line(MelKit::row(array_merge($p['left'], array(MelKit::spring()), $p['right']), $gaps ? $gaps : 0,
        'ct line', array('w' => $tw)), null, $on, 0, $l);
}

// The gaps of the parts $p of a line (mel_ct_win_parts), one per pair of them in order: those of the left, m between the
// left and the right (the least the spring leaves), those of the right.
/**
 * @param array{left: list<MelKitItem>, lgap: list<int|string>, right: list<MelKitItem>, rgap: list<int|string>} $p
 * @return list<int|string>
 */
function mel_ct_win_gaps($p)
{
    return array_merge($p['lgap'], $p['right'] ? array('m') : array(), $p['rgap']);
}

// The components of window $cw, the children of the slot of the overlay: the shade ct_dim and the window ct_win of
// MelKit::pick - the title ct_win_title, the title of the card under it, the lines of the clips from line top,
// MEL_CT_WIN_VIS of them shown; more - the scroll bar and «N из M» of the line of the cursor under them.
/**
 * @param MelCtWin $cw
 * @return list<MelGcComp>
 */
function mel_ct_win_defs($cw)
{
    $w = mel_ct_win_box($cw);
    return $w['defs'];
}

// The window of state $cw (mel_ct_win_defs).
/**
 * @param MelCtWin $cw
 * @return MelKitItem
 */
function mel_ct_win_box($cw)
{
    $l = mel_ct_win_list($cw);
    $lines = array();
    foreach (array_keys($cw['items']) as $i)
        $lines[] = mel_ct_win_line($cw, $i, $l);
    return MelKit::pick(array('id' => MEL_CT_WIN, 'dim' => 'dim_strong', 'title' => mel_tr($cw['ui'], 'ct_win_title'),
        'facts' => $cw['facts'], 'lines' => $lines, 'top' => $cw['top'], 'vis' => MEL_CT_WIN_VIS, 'list' => $l,
        'bar' => true, 'foot' => mel_ct_win_foot($cw)));
}

// «N из M» of window $cw, N the line of the cursor: only when its lines scroll (more than MEL_CT_WIN_VIS), else ''.
/**
 * @param MelCtWin $cw
 * @return string
 */
function mel_ct_win_foot($cw)
{
    $n = count($cw['items']);
    return $n > MEL_CT_WIN_VIS ? str_replace(array('{n}', '{m}'), array(strval($cw['at'] + 1), strval($n)),
        mel_tr($cw['ui'], 'ct_win_of')) : '';
}

// ct_key: a key of the open window of the trailers. A stale screen: close_and_run (mel_ovl_stale). A live one with no
// window (a key that came after the close, before its map was applied): none. Else mel_ct_win_key.
/**
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_ct_win_input($in)
{
    $a = mel_ovl_stale($in);
    if ($a)
        return $a;
    if (!mel_ovl_shown('ct'))
    {
        mel_log('card: the window of the trailers: a key after the close, none');
        return null;
    }
    return mel_ct_win_key(isset($in->k) && is_string($in->k) ? $in->k : '');
}

// Key $k of the open window of the trailers (MelOvl::$st['ct']) -> the reply, null for none:
//   up, down  the cursor a line, to the first and the last (no wrap); the lines scroll with it, MEL_CT_WIN_VIS shown: the
//             two lines redrawn by their children, when it scrolls ct_rows and the thumb moved, «N из M» anew;
//   enter     the close, then card_trailer of the card with the url of the clip (mel_ct_play: "Please wait" after
//             MEL_CARD_DELAY, vod_play of it, no history);
//   return    the close, nothing played.
/**
 * @param string $k
 * @return MelAction|null
 */
function mel_ct_win_key($k)
{
    $st = mel_ovl_st();
    if (!$st || !isset($st['ct']))
        return null;
    $cw = $st['ct'];
    $owner = $st['scr']['owner'];
    if ($k === 'return')
    {
        mel_log("card: own $owner: the window of the trailers closed, nothing played");
        return mel_ovl_close();
    }
    if ($k === 'enter')
    {
        mel_log("card: own $owner: the trailer at " . ($cw['at'] + 1) . ' of ' . count($cw['items']));
        return mel_ovl_close(mel_input('card_trailer', array('c' => $owner, 'u' => $cw['items'][$cw['at']]['url']),
            MEL_CARD_DELAY));
    }
    $n = count($cw['items']);
    $s = mel_ovl_pick_step($cw['at'], $cw['top'], $n, MEL_CT_WIN_VIS, $k);
    if ($s === null)
        return null;
    $was = $cw;
    list($cw['at'], $cw['top']) = $s;
    $st['ct'] = $cw;
    mel_ovl_set($st);
    $l = mel_ct_win_list($cw);
    $ch = array();
    foreach (array($was['at'], $cw['at']) as $i)
    {
        $ln = mel_ct_win_line($cw, $i, $l);
        $ch[] = mel_gc_change(MEL_CT_WIN . "_r$i", null, GCOMP_TRANSITION_NONE, $ln['defs']);
    }
    if ($n > MEL_CT_WIN_VIS)
    {
        if ($cw['top'] !== $was['top'])
        {
            $ch[] = mel_gc_change(MEL_CT_WIN . '_rows', MelKit::pick_scroll($n, $cw['top'], $l), GCOMP_TRANSITION_DEFAULT);
            $ch[] = mel_gc_change(MEL_CT_WIN . '_thumb', MelKit::pick_thumb($l, $n, MEL_CT_WIN_VIS, $cw['top']),
                GCOMP_TRANSITION_DEFAULT);
        }
        // «N из M» of the window with no line built: the children of its group are of its text alone.
        $ch[] = mel_gc_change(MEL_CT_WIN . '_foot', null, GCOMP_TRANSITION_NONE, MelKit::kids(MelKit::pick(array(
            'id' => MEL_CT_WIN, 'list' => $l, 'foot' => mel_ct_win_foot($cw))), MEL_CT_WIN . '_foot'));
    }
    return mel_ovl_change($ch, $st['scr']['sel']);
}
