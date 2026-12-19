<?php
// The page of a person as a view_gcomps screen "person:<tmdb>", 1920x1080 on the dark (stage 9 К4в, c7b Q1 "Портрет и
// полки"), on the kit: ENTER on a person of the row "В ролях" opens it. The head stands (a page of the kit): the photo
// (the address of the cell of the row: in the cache of the shell already; none - the initials), the name, the
// profession white and the dates grey, the place, the biography in BIO_LINES lines. Under it in a window the shelves
// "Фильмы · N" and "Сериалы · N" (a shelf with no works not there; the strips of view_card_rows_kit.php, under a poster
// its title, the year - of a series with its episodes - and the role); DOWN the next shelf, the one after it peeking
// under the window; DOWN from the last: the whole biography (when the head does not hold it) in paragraphs, the titles
// of its sections white, page by page, the head gone; UP back. ENTER on a work: its own card (mel_card_enter); Back:
// the card the person came from, at the same person (its sel_state).
// The screen draws at once of what the row knew (the name, the photo, the profession) and, till the person comes,
// stubs under "Фильмы и сериалы"; its timer asks the server (mel_cm_person: MelCmMore keeps 3), then the screen anew. No
// reply in time (later): asked again by the timer, MEL_PP_TRIES times in all, then ENTER asks again; none: "no data".
// The place of the focus: in MelPp and in sel_state.
// Needs view_card.php, view_card_kit.php, view_card_rows_kit.php, card_more.php, view_catalog.php, kit.php, main.php.
// PHP 5.3.6, firmware API only. Types in the PHPDoc: phpstan-types.neon of the repository.

// Persons kept in memory (what the row knew, the place, the tries), the oldest opened goes.
define('MEL_PP_KEEP', 16);
// Asks of the person a screen makes by its timer before ENTER is needed; the first at once (the
// screen is drawn by then), the next ones RETRY_MS later.
define('MEL_PP_TRIES', 2);
define('MEL_PP_TICK_MS', 100);
define('MEL_PP_RETRY_MS', 2000);
// The biography in the head: BIO_LINES lines at most. At its stop: PAGE_LINES lines a page at most (a gap between
// paragraphs half of one), BIO2_MAX in all (the last with "…").
define('MEL_PP_BIO_LINES', 6);
define('MEL_PP_PAGE_LINES', 22);
define('MEL_PP_BIO2_MAX', 200);

class MelPp
{
    // tmdb => what the row knew (name, photo, job: the profession in the language of the screen),
    // lang (of play_action), ui, pos (the place, mel_pp_pos), err ('' none yet, later, none),
    // tries of the timer and drawn: the works of the screen drawn last (mel_pp_work_key, in order;
    // null: none drawn). Memory of php_server only.
    /** @var array<string, MelPpEntry> */
    public static $people = array();
}

// ENTER on person $p of the row (an id of TMDB) with the profession $job the row shows: kept, its
// screen opened with the focus on the first work; no network here.
/**
 * @param MelCardCredit $p
 * @param string $job
 * @param string $lang
 * @param string $ui
 * @return MelAction
 */
function mel_pp_open($p, $job, $lang, $ui)
{
    mel_pp_keep($p['tmdb'], array('name' => $p['name'], 'photo' => $p['photo'], 'job' => $job, 'lang' => $lang, 'ui' => $ui,
        'pos' => array('z' => 'w', 'p' => 0, 'k' => 0, 'r' => array()), 'err' => '', 'tries' => 0, 'drawn' => null));
    mel_log("card: person tmdb:{$p['tmdb']} opened");
    return array(
        GuiAction::handler_string_id => PLUGIN_OPEN_FOLDER_ACTION_ID,
        GuiAction::plugin_name => MEL_PLUGIN,
        GuiAction::data => array(
            PluginOpenFolderActionData::media_url => "person:{$p['tmdb']}",
            PluginOpenFolderActionData::caption => $p['name']));
}

/**
 * @param string $tmdb
 * @param MelPpEntry $e
 * @return void
 */
function mel_pp_keep($tmdb, $e)
{
    unset(MelPp::$people[$tmdb]);
    MelPp::$people[$tmdb] = $e;
    while (count(MelPp::$people) > MEL_PP_KEEP)
    {
        reset(MelPp::$people);
        unset(MelPp::$people[key(MelPp::$people)]);
    }
}

// Person $tmdb in memory changed to $e, in its place of the order.
/**
 * @param string $tmdb
 * @param MelPpEntry $e
 * @return void
 */
function mel_pp_put($tmdb, $e)
{
    MelPp::$people[$tmdb] = $e;
}

// The person of "person:<tmdb>" in memory; none (php_server restarted): known by the id alone.
/**
 * @param string $tmdb
 * @return MelPpEntry
 */
function mel_pp_entry($tmdb)
{
    if (isset(MelPp::$people[$tmdb]))
        return MelPp::$people[$tmdb];
    $ui = mel_catv_ui_lang();
    $e = array('name' => '', 'photo' => '', 'job' => '', 'lang' => mel_catv_lang(), 'ui' => $ui,
        'pos' => array('z' => 'w', 'p' => 0, 'k' => 0, 'r' => array()), 'err' => '', 'tries' => 0, 'drawn' => null);
    mel_pp_keep($tmdb, $e);
    return $e;
}

// --- Texts.

// The profession of the server (knownFor) in the language of the screen; another as it is.
/**
 * @param string $kf
 * @param string $ui
 * @return string
 */
function mel_pp_job($kf, $ui)
{
    $k = 'person_job_' . strtolower($kf);
    return in_array($kf, array('Actor', 'Director', 'Writer', 'Producer', 'Creator'), true) ? mel_tr($ui, $k) : $kf;
}

// The profession on the page of person $p ($e in memory, null: what the row knew): of the server, else of the row.
/**
 * @param MelPpEntry $e
 * @param MelCmPerson|null $p
 * @return string
 */
function mel_pp_job_of($e, $p)
{
    $kf = $p ? $p['known_for'] : '';
    return $kf !== '' ? mel_pp_job($kf, $e['ui']) : $e['job'];
}

// The pairs of the biography of person $p ($e in memory) at its stop, c7 person_bio (mel_oc_pairs_body): the profession,
// the dates of the head (mel_pp_facts) under "the birth", died: "the years of life", the place.
/**
 * @param MelPpEntry $e
 * @param MelCmPerson $p
 * @return list<array{string, string}>
 */
function mel_pp_pair_rows($e, $p)
{
    $life = array($p['died'] !== '' ? 'person_pair_life' : 'person_pair_born', mel_pp_facts($p, $e['ui']));
    return array(array('person_pair_job', mel_pp_job_of($e, $p)), $life, array('person_pair_place', $p['place']));
}

// The full years from "Y-m-d" $born to $today ("Y-m-d"); -1 for a wrong date.
/**
 * @param string $born
 * @param string $today
 * @return int
 */
function mel_pp_age($born, $today)
{
    if (!preg_match('/^([0-9]{4})-([0-9]{2}-[0-9]{2})$/D', $born, $b) || !preg_match('/^([0-9]{4})-([0-9]{2}-[0-9]{2})$/D', $today, $t))
        return -1;
    $n = intval($t[1]) - intval($b[1]) - ($t[2] < $b[2] ? 1 : 0);
    return $n >= 0 ? $n : -1;
}

// A date of a person (mel_cm_person_date): "7 марта 1956", the day unknown "март 1956", the year
// alone "1956"; '' for none.
/**
 * @param string $d
 * @param string $ui
 * @return string
 */
function mel_pp_day($d, $ui)
{
    if (preg_match('/^([0-9]{4})-([0-9]{2})$/D', $d, $x))
    {
        $months = explode(',', mel_tr($ui, 'person_months'));
        return (isset($months[intval($x[2]) - 1]) ? $months[intval($x[2]) - 1] : $x[2]) . " $x[1]";
    }
    return preg_match('/^[0-9]{4}$/D', $d) ? $d : mel_oc_day($d, $ui);
}

// The birth of a person (mel_pp_day): "7 марта 1956 (70 лет)"; died or a date in part: no age; '' unknown.
/**
 * @param MelCmPerson $p
 * @param string $ui
 * @return string
 */
function mel_pp_born($p, $ui)
{
    if (($b = mel_pp_day($p['born'], $ui)) === '')
        return '';
    $age = $p['died'] === '' ? mel_pp_age($p['born'], gmdate('Y-m-d')) : -1;
    return $b . ($age >= 0 ? ' ' . str_replace(array('{n}', '{y}'), array(strval($age), mel_gc_plural($ui, $age,
        'person_years')), mel_tr($ui, 'person_age')) : '');
}

// The dates of a person, grey after the profession: "7 марта 1956 (70 лет)" (mel_pp_born); died: "19 августа 1969 — 28
// октября 2023" (no age); died, born unknown: "… — 28 октября 2023" (a date alone reads as the birth); what is not
// known left out. The place is a line of its own.
/**
 * @param MelCmPerson $p
 * @param string $ui
 * @return string
 */
function mel_pp_facts($p, $ui)
{
    $parts = array();
    $d = mel_pp_day($p['died'], $ui);
    if (($b = mel_pp_born($p, $ui)) !== '')
        $parts[] = $b;
    else if ($d !== '')
        $parts[] = "\xE2\x80\xA6";
    if ($d !== '')
        $parts[] = $d;
    return implode(' — ', $parts);
}

// The lines under the title of work $w of a person of profession $kf (knownFor), c7b Y1: array(the year - of a series
// "2008 · 62 серии" -, the role with no brackets: "(voice)", "(uncredited)", "(voice (uncredited))", one cut by the
// server, a closing one with no pair out; none of it, or the profession itself (a director's "Director"): '').
/**
 * @param MelCmWork $w
 * @param string $kf
 * @param string $ui
 * @return array{string, string}
 */
function mel_pp_work_lines($w, $kf, $ui)
{
    $year = $w['tile']['year'];
    if ($w['eps'] > 0)
        $year = ($year !== '' ? "$year · " : '') . $w['eps'] . ' ' . mel_gc_plural($ui, $w['eps'], 'card_eps');
    // Brackets inside brackets: the inner ones first, till none is left.
    $role = mel_clean($w['role']);
    do
    {
        $was = $role;
        $role = preg_replace('~\s*\([^()]*(\)|$)~', '', $role);
    } while ($role !== $was);
    // A closing one left with no pair: "Bob)", "Bob) Li", ")(".
    $role = trim(preg_replace('~\s*\)\s*~', ' ', $role), " ,;/");
    if (preg_replace('~[\s,;/]~', '', $role) === '' || ($kf !== '' && strcasecmp($role, $kf) === 0))
        $role = '';
    return array($year, $role);
}

// --- The layout.

// The id of the shelf of work $w: "t" a series, "m" a movie (mel_pp_shelf_keys).
/**
 * @param MelCmWork $w
 * @return string
 */
function mel_pp_shelf_id($w)
{
    return $w['tile']['type'] === 'series' ? 't' : 'm';
}

// The shelves of works in their order, the movies "m", then the series "t": the id of the shelf => the key of its
// label; one map for the shelves (mel_pp_shelves), the place (mel_pp_pos) and the order of the works (mel_pp_person).
/**
 * @return array<string, string>
 */
function mel_pp_shelf_keys()
{
    static $keys = array('m' => 'person_movies', 't' => 'person_series');
    return $keys;
}

// The shelves of person $p in state $st (mel_pp_shelf_keys), each the indexes of its works in $p['works'] (one with
// none not there); no person yet, asked: one shelf "w" of stubs, "Фильмы и сериалы" with no count.
/**
 * @param MelCmPerson|null $p
 * @param string $st
 * @return list<MelPpShelf>
 */
function mel_pp_shelves($p, $st)
{
    if (!$p)
        return $st === 'wait' ? array(array('id' => 'w', 'key' => 'person_works', 'ix' => array())) : array();
    $by = array_fill_keys(array_keys(mel_pp_shelf_keys()), array());
    foreach ($p['works'] as $i => $w)
        $by[mel_pp_shelf_id($w)][] = $i;
    $out = array();
    foreach (mel_pp_shelf_keys() as $id => $key)
    {
        if ($by[$id])
            $out[] = array('id' => $id, 'key' => $key, 'ix' => $by[$id]);
    }
    return $out;
}

// The screen of person $tmdb ($e in memory, $p the person or null): its state (ok; wait - asked by the timer; failed -
// ENTER asks again; none), its shelves and their strips (mel_oc_row_strip; the stubs whole to the right edge), the
// pages of the biography at its stop (none: no stop), the height of the head and the page of the shelves in its window
// (mel_pp_scroll).
/**
 * @param MelPpEntry $e
 * @param MelCmPerson|null $p
 * @return MelPpLayout
 */
function mel_pp_layout($e, $p)
{
    $st = $p ? 'ok' : ($e['err'] === 'none' ? 'none' : ($e['err'] === 'later' && $e['tries'] >= MEL_PP_TRIES ? 'failed' : 'wait'));
    $bio = $p ? $p['bio'] : '';
    $more = $bio !== '' && count(MelKit::wrap($bio, MEL_K_PX_CARD_DESC, '', MEL_K_CARD_TEXT_W, MEL_PP_BIO_LINES + 1)) >
        MEL_PP_BIO_LINES;
    $shelves = mel_pp_shelves($p, $st);
    $strips = array();
    foreach ($shelves as $sh)
    {
        // The stubs of "w": posters; the works: a role under the year.
        $s = mel_oc_row_strip($sh['id'], count($sh['ix']), 0, $sh['id'] === 'w' ? 'poster' : 'work');
        $strips[$sh['id']] = $sh['id'] === 'w' ? array_merge($s, array('n' => $s['vis'] + 1)) : $s;
    }
    $l = array('state' => $st, 'shelves' => $shelves, 'strips' => $strips, 'pages' => $more ?
        mel_pp_bio_pages($p['pars']) : array(), 'pairs' => $more ? mel_pp_pair_rows($e, $p) : array(), 'hh' => 0,
        'gaps' => array(), 'scroll' => array('h' => 1080, 'stops' => array(0), 'tops' => array(0), 'clips' => array(0)));
    /** @var MelKitItem $hd */
    $hd = MelKit::untraced('mel_pp_head', array($e, $p, $l));
    $l['hh'] = $hd['bottom'] - $hd['top'];
    $stack = mel_oc_stack(array_values($l['strips']), $l['pages'] ? mel_pp_bio_group($l, 0, '', '') : null);
    $l['gaps'] = $stack['gaps'];
    $l['scroll'] = mel_pp_scroll($l, $stack);
    return $l;
}

// The page of the shelves of layout $l in its window (MelKitScroll): the shelves one under the other ($stack of
// mel_oc_stack) under a blank as high as the head, l under it (mel_pp_shelf_page), the biography l under the last. At the stop of
// shelf s the window from the top of the head of the first, the page up so the head of s is there; its bottom under
// the head of the next shelf (it peeks), or l under the strip of the last. At the stop of the biography (after the
// shelves) the window from the line top, its head l under it, the head of the page gone.
/**
 * @param MelPpLayout $l
 * @param MelOcStack $stack
 * @return MelKitScroll
 */
function mel_pp_scroll($l, $stack)
{
    list($hh) = mel_oc_row_hd_h();
    $top = MelKit::grid_line('wide', 'top');
    $off = $l['hh'] + MEL_K_GAP_L;
    $at = $stack['at'];
    $ab = $stack['about'];
    $ids = array_keys($at);
    $y0 = $ids ? $at[$ids[0]]['y'] : $top;
    $sc = array('h' => 1080, 'stops' => array(), 'tops' => array(), 'clips' => array());
    foreach ($ids ? $ids : array('') as $i => $id)
    {
        $stop = $id === '' ? 0 : $at[$id]['y'] - $y0;
        $end = $id === '' ? $y0 : (isset($ids[$i + 1]) ? $at[$ids[$i + 1]]['y'] + $hh : $at[$id]['sy'] +
            $l['strips'][$id]['ch'] + MEL_K_GAP_L);
        $sc['stops'][] = $stop;
        $sc['tops'][] = $y0 + $off;
        $sc['clips'][] = $end + $off - $stop;
    }
    if ($ab)
    {
        $sc['stops'][] = $ab['head'] + $off - $top - MEL_K_GAP_L;
        $sc['tops'][] = $top;
        $sc['clips'][] = MelKit::grid_line('wide', 'bottom');
    }
    $sc['h'] = max(1080, $sc['stops'][count($sc['stops']) - 1] + 1080);
    return $sc;
}

// The whole biography (paragraphs of mel_cm_bio_pars) by stops: each a list of its parts, array(a title, its lines)
// - a title white on a line of its own (none: ''), its lines MEL_K_CARD_TEXT_W wide (mel_pp_bio_group); half a line
// between the parts but the first of a page; a title goes to the next page with the first line of its text, a paragraph
// cut at the end of a page goes on at the top of the next with no title; BIO2_MAX lines in all at most (the last with
// "…").
/**
 * @param list<array{string, string}> $pars
 * @return list<list<array{string, list<string>}>>
 */
function mel_pp_bio_pages($pars)
{
    $cap = 2 * MEL_PP_PAGE_LINES;
    $left = MEL_PP_BIO2_MAX;
    $pages = array();
    $page = array();
    $u = 0;
    foreach ($pars as $par)
    {
        $title = $par[0];
        $t = $title !== '' ? 1 : 0;
        $rest = $par[1] !== '' ? MelKit::wrap($par[1], MEL_K_PX_CARD_DESC, '', MEL_K_CARD_TEXT_W, max(1, $left - $t)) : array();
        while (($title !== '' || $rest) && $left > 0)
        {
            $t = $title !== '' ? 1 : 0;
            $gap = $page ? 1 : 0;
            if ($page && $u + $gap + 2 * ($t + ($rest ? 1 : 0)) > $cap)
            {
                $pages[] = $page;
                $page = array();
                $u = $gap = 0;
            }
            $take = array_slice($rest, 0, max(0, min(intval(($cap - $u - $gap) / 2) - $t, $left - $t)));
            $page[] = array($title, $take);
            $u += $gap + 2 * ($t + count($take));
            $left -= $t + count($take);
            $rest = array_slice($rest, count($take));
            $title = '';
        }
    }
    if ($page)
        $pages[] = $page;
    return $pages;
}

// --- The place of the focus.

// The shelf of work $k (an index of the works) of layout $l; none of them: 0.
/**
 * @param MelPpLayout $l
 * @param int $k
 * @return int
 */
function mel_pp_shelf_of($l, $k)
{
    foreach ($l['shelves'] as $s => $sh)
    {
        if (in_array($k, $sh['ix'], true))
            return $s;
    }
    return 0;
}

// sel_state -> the place: z "w" the shelves, "bio" the whole biography at stop p (1..), k the work (an index of the
// works drawn; kept in both), r the work last in focus on each shelf left (the id of the shelf => the work: the form
// of r of the card, the value a work k, not a cell of the strip), o the cell at the left slot of each shelf as drawn
// (by its id; mel_pp_offs). r and o in sel_state too: the same person twice in the stack - the memory is one - keeps
// each its own (back to the screen under, the shell shows it as left, no get_folder_view). A field missing or of a wrong
// type: that of the last place, of r and o each shelf alone (mel_oc_place; the key after get_folder_view may bring the
// sel_state of before it); out of the screen: clamped (no works yet: kept), a stop the screen has not: the shelves.
/**
 * @param MelPpEntry $e
 * @param MelPpLayout $l
 * @param mixed $raw
 * @return MelPpPos
 */
function mel_pp_pos($e, $l, $raw)
{
    $j = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($j))
        $j = array();
    $last = $e['pos'];
    $z = isset($j['z']) && is_string($j['z']) ? $j['z'] : $last['z'];
    $p = isset($j['p']) && is_int($j['p']) ? $j['p'] : $last['p'];
    $k = isset($j['k']) && is_int($j['k']) ? $j['k'] : $last['k'];
    $src = isset($j['r']) && is_array($j['r']) ? $j['r'] : array();
    $so = isset($j['o']) && is_array($j['o']) ? $j['o'] : array();
    $r = array();
    $o = array();
    // The shelves of works (mel_pp_shelf_keys).
    foreach (array_keys(mel_pp_shelf_keys()) as $id)
    {
        $ri = isset($src[$id]) && is_int($src[$id]) ? $src[$id] : (isset($last['r'][$id]) ? $last['r'][$id] : null);
        if ($ri !== null)
            $r[$id] = $ri;
        $oi = isset($so[$id]) && is_int($so[$id]) ? $so[$id] : (isset($last['o'][$id]) ? $last['o'][$id] : null);
        if ($oi !== null)
            $o[$id] = $oi;
    }
    if ($z !== 'bio' || !$l['pages'])
        $z = 'w';
    $n = 0;
    foreach ($l['shelves'] as $sh)
        $n += count($sh['ix']);
    // No works yet (the person asked again): the work kept for when they come.
    if ($n > 0)
        $k = min($n - 1, $k);
    return array('z' => $z, 'p' => $z === 'bio' ? max(1, min(count($l['pages']), $p)) : 0, 'k' => max(0, $k),
        'r' => $r, 'o' => $o);
}

/**
 * @param MelPpPos $pos
 * @return string
 */
function mel_pp_state($pos)
{
    $r = $pos['r'];
    $o = isset($pos['o']) ? $pos['o'] : array();
    // By the shelves: one place, one string; an object even with none, as the card has it.
    ksort($r);
    ksort($o);
    return strval(json_encode(array('z' => $pos['z'], 'p' => $pos['p'], 'k' => $pos['k'], 'r' => (object) $r,
        'o' => (object) $o)));
}

// Shelf $s of layout $l at place $pos: its cell in focus (the work of the place on it; another shelf: the one last in
// focus there, else the first), whether the focus is on it - the shelf of the work, at the stop of the biography too
// (the window has it out of sight there: no change of the ring on the way) - and the cell at its left slot
// (MelKit::strip_off of the cell in focus and the one there before, o of the place; none: the shelf as shown anew).
/**
 * @param MelPpLayout $l
 * @param MelPpPos $pos
 * @param int $s
 * @return array{i: int, on: bool, off: int}
 */
function mel_pp_strip_at($l, $pos, $s)
{
    $ix = $l['shelves'][$s]['ix'];
    $cur = mel_pp_shelf_of($l, $pos['k']) === $s;
    $id = $l['shelves'][$s]['id'];
    $k = $cur ? $pos['k'] : (isset($pos['r'][$id]) ? $pos['r'][$id] : -1);
    $i = array_search($k, $ix, true);
    $i = $i === false ? 0 : (int) $i;
    $prev = isset($pos['o'][$id]) ? $pos['o'][$id] : null;
    return array('i' => $i, 'on' => $cur && $ix, 'off' => MelKit::strip_off($l['strips'][$id], $i, $prev));
}

// Place $pos of layout $l as drawn: o, the cell at the left slot of each shelf (mel_pp_strip_at: MelKit::strip_off of
// its cell in focus from the one there before, o of the place). A step: o of the place before is in the place after it
// (a shelf stays while its ring is a cell off the edges of the window, a shelf the focus is not on stays as it is).
/**
 * @param MelPpLayout $l
 * @param MelPpPos $pos
 * @return MelPpPos
 */
function mel_pp_offs($l, $pos)
{
    $o = array();
    foreach ($l['shelves'] as $si => $sh)
    {
        $at = mel_pp_strip_at($l, $pos, $si);
        $o[$sh['id']] = $at['off'];
    }
    $pos['o'] = $o;
    return $pos;
}

// The stop of the window of layout $l at place $pos (mel_pp_scroll): the shelf of the work, the biography after them.
/**
 * @param MelPpLayout $l
 * @param MelPpPos $pos
 * @return int
 */
function mel_pp_stop($l, $pos)
{
    return $pos['z'] === 'bio' ? count($l['scroll']['stops']) - 1 : mel_pp_shelf_of($l, $pos['k']);
}

// --- The screen.

// The head of the page of person $p ($e in memory; null: what the row knew) of layout $l: the photo (MelKit::portrait
// MEL_K_POSTER_W x MEL_K_POSTER_H, the initials MEL_K_DISPLAY_INITIALS) -l- from its top the column of the name
// (MEL_K_PX_PAGE_TITLE, text 1, one line) -s- the profession (text 1) -xs- its dates (text 2), MEL_K_PX_SECONDARY -xs-
// the place (text 2) -m- the biography (MEL_K_PX_CARD_DESC, text 2, MEL_K_STEP_CARD_DESC a line, MEL_K_CARD_TEXT_W
// wide, BIO_LINES lines at most) or the state of the screen (wait, later, failed, none) - what is not known not there.
/**
 * @param MelPpEntry $e
 * @param MelCmPerson|null $p
 * @param MelPpLayout $l
 * @return MelKitItem
 */
function mel_pp_head($e, $p, $l)
{
    $ui = $e['ui'];
    $name = $p ? $p['name'] : $e['name'];
    $photo = $e['photo'] !== '' ? $e['photo'] : ($p ? $p['photo'] : '');
    $job = mel_pp_job_of($e, $p);
    $dates = $p ? mel_pp_facts($p, $ui) : '';
    $px = MEL_K_PX_SECONDARY;
    list(, $w) = MelKit::span('wide', 1, 12);
    $tw = $w - MEL_K_POSTER_W - MEL_K_GAP_L;
    $col = array(MelKit::text(mel_clean($name), MEL_K_PX_PAGE_TITLE, MEL_K_C_TEXT1, array('w' => $tw)));
    $gaps = array();
    $facts = array();
    $left = $tw;
    if ($job !== '')
    {
        $facts[] = $t = MelKit::text($job, $px, MEL_K_C_TEXT1, array('w' => $tw));
        $left -= $t['x1'] - $t['x0'] + MEL_K_GAP_XS;
    }
    if ($dates !== '' && $left > 0)
        $facts[] = MelKit::text(($job !== '' ? "\xC2\xB7 " : '') . $dates, $px, MEL_K_C_TEXT2, array('w' => $left));
    if ($facts)
    {
        $col[] = MelKit::row($facts, 'xs', 'pp facts');
        $gaps[] = 's';
    }
    if ($p && $p['place'] !== '')
    {
        $col[] = MelKit::text($p['place'], $px, MEL_K_C_TEXT2, array('w' => $tw));
        $gaps[] = $facts ? 'xs' : 's';
    }
    $o = array('w' => MEL_K_CARD_TEXT_W, 'ls' => MEL_K_STEP_CARD_DESC - MEL_K_PX_CARD_DESC);
    $s = $l['state'] === 'ok' ? $p['bio'] : mel_tr($ui, $l['state'] === 'wait' && $e['err'] === 'later' ? 'person_later' :
        "person_{$l['state']}");
    if ($s !== '')
    {
        $col[] = MelKit::text($s, MEL_K_PX_CARD_DESC, MEL_K_C_TEXT2, $o + array('lines' => MEL_PP_BIO_LINES));
        $gaps[] = 'm';
    }
    return MelKit::row(array(MelKit::hang(MelKit::portrait('pp_photo', $photo, $name, MEL_K_POSTER_W, MEL_K_POSTER_H,
        MEL_K_DISPLAY_INITIALS)), MelKit::hang(MelKit::stack($col, $gaps ? $gaps : 's', 'pp text'))), 'l', 'pp head');
}

// The page of the head at place $pos (a page of the kit, its place "head" from the line top): the head, none at the
// stop of the biography.
/**
 * @param MelPpEntry $e
 * @param MelCmPerson|null $p
 * @param MelPpLayout $l
 * @param MelPpPos $pos
 * @return MelKitItem
 */
function mel_pp_head_page($e, $p, $l, $pos)
{
    return MelKit::page('wide', 'pp', array(), array(array('id' => 'head', 'cols' => array(1, 12),
        'blocks' => $pos['z'] === 'bio' ? array() : array(mel_pp_head($e, $p, $l)))));
}

// The cells $lo..$hi of shelf $sh of person $p ($e in memory): the poster of a work (mel_oc_poster_cell: its title
// lit on cell $k with the focus on the shelf, $on; the year and the role of mel_pp_work_lines), a stub of the shell
// while the person is asked.
/**
 * @param MelPpEntry $e
 * @param MelCmPerson|null $p
 * @param MelPpShelf $sh
 * @param int $lo
 * @param int $hi
 * @param int $k
 * @param bool $on
 * @return array<int, MelKitItem>
 */
function mel_pp_cells($e, $p, $sh, $lo, $hi, $k, $on)
{
    $out = array();
    for ($i = $lo; $i <= $hi; $i++)
    {
        if (!$p || !isset($sh['ix'][$i]))
        {
            $out[$i] = MelKit::poster_cell(array('img' => MEL_OC_STUB_IMG));
            continue;
        }
        $w = $p['works'][$sh['ix'][$i]];
        list($year, $role) = mel_pp_work_lines($w, $p['known_for'], $e['ui']);
        $out[$i] = mel_oc_poster_cell($w['tile'], $on && $i === $k, array('year' => $year, 'role' => $role));
    }
    return $out;
}

// The biography at its stop p of layout $l ("Биография · <name>", MelKit::row_head of the columns 1-12, -m- from one
// top (hang) the column of the text - its parts s apart, each its title text 1 -xs- its lines text 2,
// MEL_K_PX_CARD_DESC, MEL_K_STEP_CARD_DESC a line, MEL_K_CARD_TEXT_W wide as mel_pp_bio_pages wraps them, -m- the
// arrow of another page when there is one - and from column 8 the pairs of the layout (mel_oc_pairs_body, as "About"
// of the card: the same on every page), m from the column of the text to column 8), the group "bio" of one height (the
// line top l down to the line bottom) whatever it shows; p 0: empty.
/**
 * @param MelPpLayout $l
 * @param int $p
 * @param string $ui
 * @param string $name
 * @return MelKitItem
 */
function mel_pp_bio_group($l, $p, $ui, $name)
{
    list(, $w) = MelKit::span('wide', 1, 12);
    $h = MelKit::grid_line('wide', 'bottom') - MelKit::grid_line('wide', 'top') - MEL_K_GAP_L;
    if (!isset($l['pages'][$p - 1]))
        return MelKit::group('bio', MelKit::cell(null, $w), array('w' => $w, 'h' => $h));
    $px = MEL_K_PX_CARD_DESC;
    $o = array('w' => MEL_K_CARD_TEXT_W, 'ls' => MEL_K_STEP_CARD_DESC - $px);
    $parts = array();
    foreach ($l['pages'][$p - 1] as $c)
    {
        $b = array();
        if ($c[0] !== '')
            $b[] = MelKit::text($c[0], $px, MEL_K_C_TEXT1, $o);
        if ($c[1])
            $b[] = MelKit::text($c[1], $px, MEL_K_C_TEXT2, $o);
        if ($b)
            $parts[] = count($b) > 1 ? MelKit::stack($b, 'xs', 'bio part') : $b[0];
    }
    $text = array(MelKit::stack($parts, 's', 'bio text'));
    if (isset($l['pages'][$p]))
        $text[] = MelKit::cell(MelKit::icon('k_icon_chevron-down', MEL_K_ICON_ROW_HINT, MEL_K_C_TEXT2), MEL_K_CARD_TEXT_W);
    $body = mel_oc_pairs_body($ui, MelKit::stack($text, 'm', 'bio column'), $l['pairs']);
    return MelKit::group('bio', MelKit::stack(array(MelKit::row_head(mel_tr($ui, 'person_bio'), '', $w, $name), $body),
        'm', 'bio'), array('w' => $w, 'h' => $h));
}

// The head of shelf $si of person $p of layout $l, the group <id>hd of one height (mel_oc_row_hd_h): its title, its count
// grey after it, on the shelf in focus ($on) the hint of what DOWN shows - the series and the biography, the series, the
// whole biography (none: no hint).
/**
 * @param MelPpEntry $e
 * @param MelCmPerson|null $p
 * @param MelPpLayout $l
 * @param int $si
 * @param bool $on
 * @return MelKitItem
 */
function mel_pp_shelf_head($e, $p, $l, $si, $on)
{
    list(, $w) = MelKit::span('wide', 1, 12);
    list($hh) = mel_oc_row_hd_h();
    $sh = $l['shelves'][$si];
    $hint = !$on ? '' : (isset($l['shelves'][$si + 1]) ? ($l['pages'] ? 'person_more_series_bio' : 'person_more_series') :
        ($l['pages'] ? 'person_bio_more' : ''));
    return MelKit::group("{$sh['id']}hd", MelKit::row_head(mel_tr($e['ui'], $sh['key']), $hint !== '' ? mel_tr($e['ui'], $hint) :
        '', $w, $p ? strval(count($sh['ix'])) : ''), array('w' => $w, 'h' => $hh));
}

// The page of the shelves of person $p of layout $l at place $pos, in the frame that moves (mel_pp_scroll): a blank as
// high as the head -l- each shelf - its head (mel_pp_shelf_head) -s- its strip (MelKit::strip: the cells of its
// window round the cell in focus, the ring round it with the focus on it) l apart -, the biography l under them (its
// page at its stop): the gaps of the stack of the layout (mel_oc_stack).
/**
 * @param MelPpEntry $e
 * @param MelCmPerson|null $p
 * @param MelPpLayout $l
 * @param MelPpPos $pos
 * @return MelKitItem
 */
function mel_pp_shelf_page($e, $p, $l, $pos)
{
    $ui = $e['ui'];
    list(, $w) = MelKit::span('wide', 1, 12);
    $blocks = array(MelKit::image('', $w, $l['hh']));
    if ($p)
        mel_lib_tile_start();
    foreach ($l['shelves'] as $si => $sh)
    {
        $s = $l['strips'][$sh['id']];
        $at = mel_pp_strip_at($l, $pos, $si);
        $blocks[] = mel_pp_shelf_head($e, $p, $l, $si, $at['on']);
        list($lo, $hi) = mel_oc_win($s, $at['off']);
        $blocks[] = MelKit::strip($s, mel_pp_cells($e, $p, $sh, $lo, $hi, $at['i'], $at['on']), $at['i'], $at['on'],
            $at['off']);
    }
    if ($l['pages'])
        $blocks[] = mel_pp_bio_group($l, $pos['z'] === 'bio' ? $pos['p'] : 0, $ui, $p ? $p['name'] : $e['name']);
    // The blank l over the gaps of the stack (mel_pp_scroll lays it out by them).
    return MelKit::page('wide', 'ps', array(), array(array('id' => 'shelves', 'cols' => array(1, 12), 'gap' => $l['gaps'] ?
        array_merge(array('l'), $l['gaps']) : 'l', 'blocks' => $blocks)), 'scroll');
}

/**
 * @param MelPpEntry $e
 * @param MelCmPerson|null $p
 * @param MelPpLayout $l
 * @param MelPpPos $pos
 * @return array<string, mixed>
 */
function mel_pp_window($e, $p, $l, $pos)
{
    $pg = mel_pp_shelf_page($e, $p, $l, $pos);
    $hd = mel_pp_head_page($e, $p, $l, $pos);
    return array(
        GCompWindowDef::background_color => 'rgb(0,0,0)',
        GCompWindowDef::background_url => null,
        GCompWindowDef::async_loading_background => true,
        GCompWindowDef::comp_defs => array_merge(array(MelKit::scroll($l['scroll'], mel_pp_stop($l, $pos), $pg['defs'])),
            $hd['defs']),
        GCompWindowDef::ui_state => null,
        GCompWindowDef::not_loaded_background_url => null,
        GCompWindowDef::playback_bg_alpha => -1,
        GCompWindowDef::background_fit_def => array(
            ImageFitDef::base_halign_ratio => 0.5,
            ImageFitDef::base_valign_ratio => 0.5),
        GCompWindowDef::small_state_text => null,
        GCompWindowDef::opaque_background => false);
}

// The id of TMDB of "person:<tmdb>", '' for a wrong one.
/**
 * @param string $media_url
 * @return string
 */
function mel_pp_id($media_url)
{
    return preg_match('/^person:([1-9][0-9]{0,9})$/D', $media_url, $m) ? $m[1] : '';
}

// Work $w among the works of a person: its type and id (a movie and a series may share an id of TMDB).
/**
 * @param MelCmWork $w
 * @return string
 */
function mel_pp_work_key($w)
{
    return $w['tile']['type'] . ':' . mel_cm_id($w['tile']);
}

// The person of TMDB $tmdb from memory only (mel_cm_more_get), or null. Its works: for the view ($e null) those the
// filter shows now (mel_cm_person_shown: hidden, the age), in the order of the shelves (mel_pp_shelf_keys); for
// the keys of screen $e those it drew ($e['drawn']), so a change of the filter on the phone since (the screen is not
// drawn anew by it) leaves LEFT, RIGHT and ENTER on the works drawn. None drawn (php_server restarted): those the
// filter shows.
/**
 * @param string $tmdb
 * @param MelPpEntry|null $e
 * @return MelCmPerson|null
 */
function mel_pp_person($tmdb, $e = null)
{
    /** @var MelCmPerson|null $p */
    $p = mel_cm_more_get('person', "tmdb:$tmdb");
    if (!$p)
        return null;
    if ($e === null || $e['drawn'] === null)
    {
        // In the order of the shelves (mel_pp_shelf_keys): the first work is that of the first shelf.
        $p = mel_cm_person_shown($p);
        $by = array_fill_keys(array_keys(mel_pp_shelf_keys()), array());
        foreach ($p['works'] as $w)
            $by[mel_pp_shelf_id($w)][] = $w;
        $p['works'] = array();
        foreach ($by as $ws)
            $p['works'] = array_merge($p['works'], $ws);
        return $p;
    }
    $by = array();
    foreach ($p['works'] as $w)
        $by[mel_pp_work_key($w)] = $w;
    $works = array();
    foreach ($e['drawn'] as $k)
    {
        if (isset($by[$k]))
            $works[] = $by[$k];
    }
    $p['works'] = $works;
    return $p;
}

// get_folder_view of "person:<tmdb>": the person from memory only (mel_pp_person); none there, as
// it is asked: the timer (person_load of mel_pp_input).
/**
 * @param string $media_url
 * @param mixed $sel_state
 * @return array<string, mixed>
 */
function mel_pp_folder_view($media_url, $sel_state)
{
    $tmdb = mel_pp_id($media_url);
    if ($tmdb === '')
        return mel_lines_view(array(mel_expired_item()));
    $e = mel_pp_entry($tmdb);
    $p = mel_pp_person($tmdb);
    $l = mel_pp_layout($e, $p);
    $pos = mel_pp_offs($l, mel_pp_pos($e, $l, $sel_state));
    $e['pos'] = $pos;
    $e['drawn'] = $p ? array_map('mel_pp_work_key', $p['works']) : null;
    mel_pp_put($tmdb, $e);
    mel_log("card: person tmdb:$tmdb: screen, {$l['state']}, " . ($p ? count($p['works']) : 0) .
        " works, at {$pos['z']} {$pos['p']}, work {$pos['k']}");
    $k = array('t' => $tmdb);
    $acts = array(
        GUI_EVENT_KEY_LEFT => mel_input('person_move', $k + array('d' => 'left')),
        GUI_EVENT_KEY_RIGHT => mel_input('person_move', $k + array('d' => 'right')),
        GUI_EVENT_KEY_UP => mel_input('person_move', $k + array('d' => 'up')),
        GUI_EVENT_KEY_DOWN => mel_input('person_move', $k + array('d' => 'down')),
        GUI_EVENT_KEY_ENTER => mel_input('person_enter', $k),
        GUI_EVENT_KEY_POPUP_MENU => mel_input('person_menu', $k)) + mel_egg_acts();
    $timer = null;
    if ($l['state'] === 'wait')
    {
        $acts[GUI_EVENT_TIMER] = mel_input('person_load', $k);
        $timer = array(GuiTimerDef::delay_ms => $e['tries'] > 0 ? MEL_PP_RETRY_MS : MEL_PP_TICK_MS);
    }
    return array(
        PluginFolderView::multiple_views_supported => false,
        PluginFolderView::archive => null,
        PluginFolderView::folder_type => null,
        PluginFolderView::view_kind => PLUGIN_FOLDER_VIEW_GCOMPS,
        PluginFolderView::data => array(
            PluginGCompsFolderView::window_def => mel_pp_window($e, $p, $l, $pos),
            PluginGCompsFolderView::sel_state => mel_pp_state($pos),
            PluginGCompsFolderView::actions => $acts,
            PluginGCompsFolderView::timer => $timer));
}

// --- Keys.

// The place after key $d from $pos: LEFT and RIGHT along the shelf of the work, DOWN to the next shelf (its work last in
// focus, else the first; the one left in r), from the last to the whole biography and on by its stops, UP back; $pos
// itself at an edge.
/**
 * @param MelPpLayout $l
 * @param MelPpPos $pos
 * @param string $d
 * @return MelPpPos
 */
function mel_pp_next($l, $pos, $d)
{
    $n = $pos;
    $s = mel_pp_shelf_of($l, $pos['k']);
    $to = $d === 'down' ? $s + 1 : $s - 1;
    if ($pos['z'] === 'w' && ($d === 'left' || $d === 'right') && $l['shelves'] && $l['shelves'][$s]['ix'])
    {
        $ix = $l['shelves'][$s]['ix'];
        $i = mel_pp_strip_at($l, $pos, $s);
        $i = $i['i'] + ($d === 'left' ? -1 : 1);
        if (isset($ix[$i]))
            $n['k'] = $ix[$i];
    }
    else if ($pos['z'] === 'w' && ($d === 'down' || $d === 'up') && $to >= 0 && isset($l['shelves'][$to]) &&
        $l['shelves'][$s]['ix'])
    {
        $n['r'][$l['shelves'][$s]['id']] = $pos['k'];
        $at = mel_pp_strip_at($l, $n, $to);
        $n['k'] = $l['shelves'][$to]['ix'][$at['i']];
    }
    else if ($d === 'down' && $l['pages'])
        $n = array_merge($pos, array('z' => 'bio', 'p' => min(count($l['pages']), $pos['p'] + 1)));
    else if ($d === 'up' && $pos['z'] === 'bio')
        $n = array_merge($pos, $pos['p'] > 1 ? array('p' => $pos['p'] - 1) : array('z' => 'w', 'p' => 0));
    return $n;
}

// The changes from $old to $new, as the screen at $new draws them: of each shelf its strip (mel_oc_strip_step: the
// panel, the ring, the window of its cells, the titles of the cells of the old and the new focus), its head as the
// focus comes or goes (its hint); the window moved to
// the stop of $new; the head gone or back at the biography; its page there.
/**
 * @param MelPpEntry $e
 * @param MelCmPerson $p
 * @param MelPpLayout $l
 * @param MelPpPos $old
 * @param MelPpPos $new
 * @return list<MelGcChange>
 */
function mel_pp_changes($e, $p, $l, $old, $new)
{
    $ch = array();
    foreach ($l['shelves'] as $si => $sh)
    {
        $at = mel_pp_strip_at($l, $new, $si);
        $cells = function ($lo, $hi) use ($e, $p, $sh, $at) {
            return mel_pp_cells($e, $p, $sh, $lo, $hi, $at['i'], $at['on']);
        };
        $was = mel_pp_strip_at($l, $old, $si);
        $ch = array_merge($ch, mel_oc_strip_step($l['strips'][$sh['id']], $was, $at, $cells, true));
        if ($was['on'] !== $at['on'])
            $ch[] = mel_gc_change("{$sh['id']}hd", null, GCOMP_TRANSITION_NONE, MelKit::kids(mel_pp_shelf_head($e, $p, $l, $si,
                $at['on']), "{$sh['id']}hd"));
    }
    if (mel_pp_stop($l, $new) !== mel_pp_stop($l, $old))
    {
        list($view, $page) = MelKit::scroll_place($l['scroll'], mel_pp_stop($l, $new));
        $ch[] = mel_gc_change('view', $view, GCOMP_TRANSITION_DEFAULT);
        $ch[] = mel_gc_change('page', $page, GCOMP_TRANSITION_DEFAULT);
    }
    if (($new['z'] === 'bio') !== ($old['z'] === 'bio'))
    {
        $id = MelKit::place_id('pp', 'head');
        $ch[] = mel_gc_change($id, null, GCOMP_TRANSITION_NONE, MelKit::kids(mel_pp_head_page($e, $p, $l, $new), $id));
    }
    if ($new['p'] !== $old['p'])
        $ch[] = mel_gc_change('bio', null, GCOMP_TRANSITION_NONE, MelKit::kids(mel_pp_bio_group($l, $new['p'], $e['ui'],
            $p['name']), 'bio'));
    return $ch;
}

// person_menu (MENU of the page of a person): the popup menu of "Settings" alone.
/**
 * @param string $lang
 * @return MelAction
 */
function mel_pp_menu($lang)
{
    return array(
        GuiAction::handler_string_id => SHOW_POPUP_MENU_ACTION_ID,
        GuiAction::data => array(ShowPopupMenuActionData::menu_items => array(array(
            GuiMenuItemDef::caption => mel_tr($lang, 'setup_menu'),
            GuiMenuItemDef::icon_url => 'gui_skin://small_icons/setup.aai',
            GuiMenuItemDef::action => mel_setup_open_act()))));
}

// person_move (d), person_enter, person_load (the timer), person_menu of person t. ENTER on a work:
// its own card; on "did not load": asked again (the screen anew, its timer). The timer: the
// person asked (mel_cm_person, MEL_CAT_TOTAL at most), the screen anew with it or its failure. Any
// key while the person is asked, or gone from MelCmMore with its screen open (MEL_CM_TTL past, Back
// deeper than it keeps, the shell did not ask the view again): as the timer, the place of the
// screen kept.
/**
 * @param stdClass $in
 * @param string $control
 * @return MelAction|null
 */
function mel_pp_input($in, $control)
{
    $tmdb = mel_pp_id('person:' . mel_catv_in($in, 't'));
    if ($control === 'person_menu')
        return mel_pp_menu(mel_catv_ui_lang());
    if ($tmdb === '')
        return null;
    $e = mel_pp_entry($tmdb);
    $p = mel_pp_person($tmdb, $e);
    $l = mel_pp_layout($e, $p);
    $pos = mel_pp_pos($e, $l, isset($in->parent_sel_state) ? $in->parent_sel_state : null);
    $e['pos'] = $pos;
    mel_pp_put($tmdb, $e);
    if ($control === 'person_load' || $l['state'] === 'wait')
    {
        if (!$p)
        {
            $r = mel_cm_person($tmdb, MEL_CAT_TOTAL);
            $e['tries'] = $r['err'] !== '' ? $e['tries'] + 1 : 0;
            $e['err'] = $r['err'];
            mel_pp_put($tmdb, $e);
            mel_log("card: person tmdb:$tmdb: " . ($r['err'] !== '' ? "{$r['err']}, try {$e['tries']}" : 'got'));
        }
        return mel_replace_act("person:$tmdb", $e['name']);
    }
    if ($control === 'person_enter')
    {
        if ($l['state'] === 'failed')
        {
            $e['err'] = '';
            $e['tries'] = 0;
            mel_pp_put($tmdb, $e);
            return mel_replace_act("person:$tmdb", $e['name']);
        }
        if (!$p || $pos['z'] !== 'w' || !isset($p['works'][$pos['k']]))
            return null;
        $t = $p['works'][$pos['k']]['tile'];
        mel_log("card: person tmdb:$tmdb: ENTER on work {$pos['k']}, {$t['type']}:" . mel_cm_id($t));
        return mel_card_enter($t, $e['lang']);
    }
    if (!$p || $control !== 'person_move')
        return null;
    $new = mel_pp_next($l, $pos, mel_catv_in($in, 'd'));
    if ($new === $pos)
        return null;
    $new = mel_pp_offs($l, $new);
    $e['pos'] = $new;
    mel_pp_put($tmdb, $e);
    return array(
        GuiAction::handler_string_id => CHANGE_GCOMPS_ACTION_ID,
        GuiAction::data => array(
            ChangeGCompsActionData::change_defs => mel_pp_changes($e, $p, $l, $pos, $new),
            ChangeGCompsActionData::num_steps => $new['z'] === 'w' && $pos['z'] === 'w' &&
                mel_pp_shelf_of($l, $new['k']) === mel_pp_shelf_of($l, $pos['k']) ? MEL_OC_ROW_STEPS : MEL_GC_STEPS,
            ChangeGCompsActionData::sel_state => mel_pp_state($new)));
}
