<?php
// The page of a person as a view_gcomps screen "person:<tmdb>:<screen>" (mel_pp_url), 1920x1080 on the dark (stage 9 К4в, c7b Q1 "Портрет и
// полки"), on the kit: ENTER on a person of the row "В ролях" opens it. The head stands (a page of the kit): the photo
// (the address of the cell of the row: in the cache of the shell already; none - the initials), the name, the start
// of the biography in BIO_LINES lines, the pairs of the profession, the dates and the place at the right. Under it in a window the shelves
// "Фильмы · N" and "Сериалы · N" (a shelf with no works not there; the strips of view_card_rows_kit.php, under a poster
// its title and the year - of a series with its episodes). It opens on the head, no cell in focus; DOWN the first work
// of the first shelf, the head of the person gone: over the shelf the head of the work in focus and its background, as
// over a row of posters of the own card (mel_oc_ri_page, mel_oc_tile_bg; owner 19.12.2026), following the focus; DOWN on
// the next shelf; UP back, from the first shelf to the head; DOWN from the last: nothing. ENTER on a work: its own card (mel_card_enter); Back: the card the person
// came from, at the same person (its sel_state). INFO (owner 19.12.2026): on the first screen the window of the biography
// in its paragraphs with the titles of its sections (none: nothing), on a work the window of its full description, as
// on a row of posters of the own card (view_card_text.php); the window in the overlay of the screen (mel_pp_scr).
// The screen draws at once of what the row knew (the name, the photo, the profession) and, till the person comes,
// stubs under "Фильмы и сериалы"; its timer asks the server (mel_cm_person: MelCmMore keeps 3), then the screen anew. No
// reply in time (later): asked again by the timer, MEL_PP_TRIES times in all, then ENTER asks again; none: "no data".
// The works come light (meta/person) with the first page of the movies in full metas; the next pages (aiom.person,
// mel_cm_person_more) are asked by the timer of the screen alone, one a tick (mel_pp_due, mel_pp_more), never by a key:
// the cells of the shelf and the head of the work in focus anew in place, the focus where it was.
// The place of the focus: in MelPp and in sel_state. Each screen of a person has its number, in its address (d of the
// place), and its works drawn by it in memory: the same person twice in the stack - two addresses (the shell draws two
// screens of one media_url alike), the works, the place and the overlay of each screen apart.
// Needs view_card.php, view_card_kit.php, view_card_rows_kit.php, card_more.php, view_catalog.php, links.php
// (mel_pg_tile_cards), kit.php, main.php.
// PHP 5.3.6, firmware API only. Types in the PHPDoc: phpstan-types.neon of the repository.

// Persons kept in memory (what the row knew, the place, the tries), the oldest opened goes.
define('MEL_PP_KEEP', 16);
// Asks of the person a screen makes by its timer before ENTER is needed; the first at once (the
// screen is drawn by then), the next ones RETRY_MS later.
define('MEL_PP_TRIES', 2);
define('MEL_PP_TICK_MS', 100);
define('MEL_PP_RETRY_MS', 2000);
// The biography in the head: BIO_LINES lines at most (the name and they as high as the photo).
define('MEL_PP_BIO_LINES', 8);
// The screens of a person whose works drawn are kept, the oldest drawn goes (its keys then go by the works the filter shows).
define('MEL_PP_SCREENS', 4);
// Addresses of screens remembered (MelPp::$seen); the oldest goes.
define('MEL_PP_SEEN', 100);

class MelPp
{
    // tmdb => what the row knew (name, photo, job: the profession in the language of the screen),
    // lang (of play_action), ui, pos (the place, mel_pp_parse), err ('' none yet, later, none),
    // tries of the timer and drawn: of each screen (d of its place) the works it drew last, in order, each with its print
    // (mel_pp_work_key => mel_pp_print; a screen not there: none drawn). Memory of php_server only.
    /** @var array<string, MelPpEntry> */
    public static $people = array();
    // The number of the screen of a person opened last (mel_pp_open), 0 none yet.
    /** @var int */
    public static $d = 0;
    // The addresses of the screens drawn or asked by a key since php_server started, address => tmdb, MEL_PP_SEEN at most:
    // those that may be in the stack of the shell (mel_pp_posters_anew).
    /** @var array<string, string> */
    public static $seen = array();
}

// The address of screen $d of person $tmdb: "person:<tmdb>:<d>"; of no number (0) "person:<tmdb>", as a link (to=person)
// opens it.
/**
 * @param string $tmdb
 * @param int $d
 * @return string
 */
function mel_pp_url($tmdb, $d)
{
    return "person:$tmdb" . ($d > 0 ? ":$d" : '');
}

// Address $url of a screen of person $tmdb noted, the last of them (MelPp::$seen).
/**
 * @param string $url
 * @param string $tmdb
 * @return void
 */
function mel_pp_note($url, $tmdb)
{
    unset(MelPp::$seen[$url]);
    MelPp::$seen[$url] = $tmdb;
    if (count(MelPp::$seen) > MEL_PP_SEEN)
        array_shift(MelPp::$seen);
}

// ENTER on person $p of the row (an id of TMDB) with the profession $job the row shows: kept, its
// screen opened on the head (no cell in focus), a new number of the screen (the works drawn by the screens of the person
// in the stack kept): after the one before, not under time() - a number the screens in the stack have stays theirs when
// the memory is gone (php_server restarted, the person gone of MEL_PP_KEEP); no network here.
/**
 * @param MelCardCredit $p
 * @param string $job
 * @param string $lang
 * @param string $ui
 * @return MelAction
 */
function mel_pp_open($p, $job, $lang, $ui)
{
    $was = isset(MelPp::$people[$p['tmdb']]) ? MelPp::$people[$p['tmdb']] : null;
    $drawn = $was ? $was['drawn'] : array();
    $d = MelPp::$d = max(MelPp::$d + 1, time());
    mel_pp_keep($p['tmdb'], array('name' => $p['name'], 'photo' => $p['photo'], 'job' => $job, 'lang' => $lang, 'ui' => $ui,
        'pos' => array('z' => 'head', 'k' => 0, 'r' => array(), 'd' => $d), 'err' => '', 'tries' => 0, 'drawn' => $drawn));
    mel_log("card: person tmdb:{$p['tmdb']} opened");
    return array(
        GuiAction::handler_string_id => PLUGIN_OPEN_FOLDER_ACTION_ID,
        GuiAction::plugin_name => MEL_PLUGIN,
        GuiAction::data => array(
            PluginOpenFolderActionData::media_url => mel_pp_url($p['tmdb'], $d),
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

// Person $tmdb in memory; none (php_server restarted): known by the id alone.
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
        'pos' => array('z' => 'head', 'k' => 0, 'r' => array(), 'd' => 0), 'err' => '', 'tries' => 0, 'drawn' => array());
    mel_pp_keep($tmdb, $e);
    return $e;
}

// The keys of the works drawn by the screen of place $pos of person $e (mel_pp_work_key, in order), null: none
// (php_server restarted, the screen gone of MEL_PP_SCREENS).
/**
 * @param MelPpEntry $e
 * @param MelPpPos $pos
 * @return list<string>|null
 */
function mel_pp_drawn_of($e, $pos)
{
    return isset($e['drawn'][$pos['d']]) ? array_map('strval', array_keys($e['drawn'][$pos['d']])) : null;
}

// The prints of the works drawn by the screen of place $pos of person $e (mel_pp_work_key => mel_pp_print; none drawn:
// none).
/**
 * @param MelPpEntry $e
 * @param MelPpPos $pos
 * @return array<string, int>
 */
function mel_pp_prints_of($e, $pos)
{
    return isset($e['drawn'][$pos['d']]) ? $e['drawn'][$pos['d']] : array();
}

// The print of work $w: another when anything of it changed (a page brought its tile full).
/**
 * @param MelCmWork $w
 * @return int
 */
function mel_pp_print($w)
{
    return crc32(serialize($w));
}

// Person $e with works $works drawn by its screen $d (null: none drawn), the newest drawn; MEL_PP_SCREENS kept.
/**
 * @param MelPpEntry $e
 * @param int $d
 * @param list<MelCmWork>|null $works
 * @return MelPpEntry
 */
function mel_pp_drawn_put($e, $d, $works)
{
    unset($e['drawn'][$d]);
    if ($works !== null)
    {
        $e['drawn'][$d] = array();
        foreach ($works as $w)
            $e['drawn'][$d][mel_pp_work_key($w)] = mel_pp_print($w);
    }
    while (count($e['drawn']) > MEL_PP_SCREENS)
    {
        reset($e['drawn']);
        unset($e['drawn'][key($e['drawn'])]);
    }
    return $e;
}

// Person $e with works $works drawn anew in place by its screen $d (their cells, the head of the one in focus): their prints
// as now among those it drew (its works and their order kept; none drawn: none).
/**
 * @param MelPpEntry $e
 * @param int $d
 * @param list<MelCmWork> $works
 * @return MelPpEntry
 */
function mel_pp_drawn_mark($e, $d, $works)
{
    foreach ($works as $w)
    {
        $wk = mel_pp_work_key($w);
        if (isset($e['drawn'][$d][$wk]))
            $e['drawn'][$d][$wk] = mel_pp_print($w);
    }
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

// The pairs of the head of person $p ($e in memory; null: what the row knew - the profession alone) in a column $pw
// wide (mel_oc_pairs): the profession, the dates (mel_pp_facts) under "the birth", died: "the years of life" - wider
// than the column, in two lines by its dates ("19 августа 1969 —" over "28 октября 2023") -, the place.
/**
 * @param MelPpEntry $e
 * @param MelCmPerson|null $p
 * @param int $pw
 * @return list<array{string, string|list<string>}>
 */
function mel_pp_pair_rows($e, $p, $pw)
{
    $job = array('person_pair_job', mel_pp_job_of($e, $p));
    if (!$p)
        return array($job);
    $life = mel_pp_facts($p, $e['ui']);
    $d = " \xE2\x80\x94 ";
    if ($p['died'] !== '' && strpos($life, $d) !== false && MelKit::w($life, MEL_K_PX_SECONDARY) > $pw)
    {
        list($a, $z) = explode($d, $life, 2);
        $life = array($a . rtrim($d), $z);
    }
    return array($job, array($p['died'] !== '' ? 'person_pair_life' : 'person_pair_born', $life),
        array('person_pair_place', $p['place']));
}

// The text of the biography of person $p on its first screen: its paragraphs before the first section (with a title,
// mel_cm_bio_pars) joined as its line (mel_cm_bio_line); the first with a title - the whole line. -> array(the text,
// whether the window of INFO has more than it: a section after it with a text).
/**
 * @param MelCmPerson $p
 * @return array{string, bool}
 */
function mel_pp_lead($p)
{
    $lead = array();
    foreach ($p['pars'] as $x)
    {
        if ($x[0] !== '')
            break;
        $lead[] = $x[1];
    }
    if (!$lead)
        return array($p['bio'], false);
    $more = false;
    foreach (array_slice($p['pars'], count($lead)) as $x)
        $more = $more || $x[1] !== '';
    return array(mel_cm_bio_line(implode("\n", $lead)), $more);
}

// Whether INFO on the first screen of person $p opens the window of its biography (mel_pp_bio; its text measured apart
// from the trace of the screen).
/**
 * @param MelCmPerson $p
 * @return bool
 */
function mel_pp_bio_win($p)
{
    list(, $win) = MelKit::untraced('mel_pp_bio', array($p, mel_pp_lead($p)));
    return $win;
}

// The options of the text of the head of a page of a person (the biography or the state of the screen): MEL_K_CARD_TEXT_W
// wide, MEL_K_STEP_CARD_DESC a line, MEL_PP_BIO_LINES lines at most.
/**
 * @return array<string, mixed>
 */
function mel_pp_bio_o()
{
    return array('w' => MEL_K_CARD_TEXT_W, 'ls' => MEL_K_STEP_CARD_DESC - MEL_K_PX_CARD_DESC, 'lines' => MEL_PP_BIO_LINES);
}

// The biography of person $p on its first screen (its text and more of it $lead, mel_pp_lead; MEL_K_PX_CARD_DESC, text 2,
// mel_pp_bio_o) and its window of INFO, by one rule: the window when the biography has a text not on the first screen (a
// section with a text after the paragraphs there, or the text there cut), the icon info after the text then; a biography
// of titles alone, or whole on the first screen: neither. -> array(its item, whether INFO opens the window).
/**
 * @param MelCmPerson $p
 * @param array{string, bool} $lead
 * @return array{MelKitItem, bool}
 */
function mel_pp_bio($p, $lead)
{
    list($s, $more) = $lead;
    $text = false;
    foreach ($p['pars'] as $x)
        $text = $text || $x[1] !== '';
    $o = mel_pp_bio_o();
    if ($text)
        $o += array('full' => array('k_icon_info', MEL_K_ICON_DESC_MORE, MEL_K_C_TEXT3), 'more' => $more);
    $it = MelKit::text($s, MEL_K_PX_CARD_DESC, MEL_K_C_TEXT2, $o);
    return array($it, $text && ($more || !empty($it['cut'])));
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

// The dates of a person, the value of their pair (mel_pp_pair_rows): "7 марта 1956 (70 лет)" (mel_pp_born); died: "19
// августа 1969 — 28 октября 2023" (no age); died, born unknown: "… — 28 октября 2023" (a date alone reads as the
// birth); what is not known left out. The place is a pair of its own.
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

// The year under the title of work $w of a person, c7b Y1: of a series "2008 · 62 серии".
/**
 * @param MelCmWork $w
 * @param string $ui
 * @return string
 */
function mel_pp_work_year($w, $ui)
{
    $year = $w['tile']['year'];
    if ($w['eps'] > 0)
        $year = ($year !== '' ? "$year · " : '') . $w['eps'] . ' ' . mel_gc_plural($ui, $w['eps'], 'card_eps');
    return $year;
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
// label; one map for the shelves (mel_pp_shelves), the place (mel_pp_parse) and the order of the works (mel_pp_person).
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
// ENTER asks again; none), its shelves and their strips (mel_oc_row_strip of posters; the stubs whole to the right
// edge), the height of the head and the page of the shelves in its window (mel_pp_scroll).
/**
 * @param MelPpEntry $e
 * @param MelCmPerson|null $p
 * @return MelPpLayout
 */
function mel_pp_layout($e, $p)
{
    $st = $p ? 'ok' : ($e['err'] === 'none' ? 'none' : ($e['err'] === 'later' && $e['tries'] >= MEL_PP_TRIES ? 'failed' : 'wait'));
    $shelves = mel_pp_shelves($p, $st);
    $strips = array();
    foreach ($shelves as $sh)
    {
        $s = mel_oc_row_strip($sh['id'], count($sh['ix']), 0, 'poster');
        $strips[$sh['id']] = $sh['id'] === 'w' ? array_merge($s, array('n' => $s['vis'] + 1)) : $s;
    }
    $l = array('state' => $st, 'shelves' => $shelves, 'strips' => $strips, 'hh' => 0, 'gaps' => array(),
        'scroll' => array('h' => 1080, 'stops' => array(0), 'tops' => array(0), 'clips' => array(0)));
    /** @var MelKitItem $hd */
    $hd = MelKit::untraced('mel_pp_head', array($e, $p, $l));
    $l['hh'] = $hd['bottom'] - $hd['top'];
    $stack = mel_oc_stack(array_values($l['strips']));
    $l['gaps'] = $stack['gaps'];
    $l['scroll'] = mel_pp_scroll($l, $stack);
    return $l;
}

// The page of the shelves of layout $l in its window (MelKitScroll): the shelves one under the other ($stack of
// mel_oc_stack) under a blank as high as the head, l under it (mel_pp_shelf_page). The stops: the first screen (the head
// of the person over the window, no cell in focus) - the window from the top of the head of the first shelf, its bottom
// under the head of the next (it peeks), or l under the strip of the last; then a stop for each shelf as a row of
// posters of the own card (mel_oc_stops: the head of the work in focus over the window, owner 19.12.2026). The page
// as high as the bottom of the window at any stop.
/**
 * @param MelPpLayout $l
 * @param MelOcStack $stack
 * @return MelKitScroll
 */
function mel_pp_scroll($l, $stack)
{
    list($hh) = mel_oc_row_hd_h();
    $off = $l['hh'] + MEL_K_GAP_L;
    $at = $stack['at'];
    $ids = array_keys($at);
    $y0 = $ids ? $at[$ids[0]]['y'] : MelKit::grid_line('wide', 'top');
    $end = isset($ids[1]) ? $at[$ids[1]]['y'] + $hh : ($ids ? $at[$ids[0]]['sy'] + $l['strips'][$ids[0]]['ch'] +
        MEL_K_GAP_L : $y0);
    $sc = mel_oc_stops($stack, $off);
    $sc['tops'][0] = $y0 + $off;
    $sc['clips'][0] = $end + $off;
    // The page as low as the bottom of the window at each stop (the strip of the last shelf whole under the line bottom).
    foreach ($sc['stops'] as $i => $stop)
        $sc['h'] = max($sc['h'], $stop + $sc['clips'][$i]);
    return $sc;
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

// sel_state -> the place, not yet fitted to a layout (mel_pp_fit): z "head" the first screen (no cell in focus), "w" the
// shelves, k the work (an index of the works drawn; kept in both), r the work last in focus on each shelf left (the id
// of the shelf => the work: the form of r of the card, the value a work k, not a cell of the strip), o the cell at the
// left slot of each shelf as drawn (by its id; mel_pp_offs), d the number of the screen, $d of its address (its works
// drawn, mel_pp_drawn_of). r and o in sel_state too: the same person twice in the stack - the memory is one - keeps each
// its own (back to the screen under, the shell shows it as left, no get_folder_view). A field missing or of a wrong type:
// that of the last place, of r and o each shelf alone (mel_oc_place; the key after get_folder_view may bring the
// sel_state of before it); the last place of another screen of the person: the first screen.
/**
 * @param MelPpEntry $e
 * @param int $d
 * @param mixed $raw
 * @return MelPpPos
 */
function mel_pp_parse($e, $d, $raw)
{
    $j = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($j))
        $j = array();
    $last = $e['pos']['d'] === $d ? $e['pos'] : array('z' => 'head', 'k' => 0, 'r' => array());
    $z = isset($j['z']) && is_string($j['z']) ? $j['z'] : $last['z'];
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
    return array('z' => $z, 'k' => $k, 'r' => $r, 'o' => $o, 'd' => $d);
}

// Place $pos fitted to layout $l: z not "w" or a screen with no shelves - "head"; the work clamped (mel_pp_clamp).
/**
 * @param MelPpPos $pos
 * @param MelPpLayout $l
 * @return MelPpPos
 */
function mel_pp_fit($pos, $l)
{
    if ($pos['z'] !== 'w' || !$l['shelves'])
        $pos['z'] = 'head';
    $n = 0;
    foreach ($l['shelves'] as $sh)
        $n += count($sh['ix']);
    return mel_pp_clamp($pos, $n);
}

// Place $pos with its work k in $n works (no works yet - the person asked again: the work kept for when they come), not
// under 0.
/**
 * @param MelPpPos $pos
 * @param int $n
 * @return MelPpPos
 */
function mel_pp_clamp($pos, $n)
{
    if ($n > 0)
        $pos['k'] = min($n - 1, $pos['k']);
    $pos['k'] = max(0, $pos['k']);
    return $pos;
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
    return strval(json_encode(array('z' => $pos['z'], 'k' => $pos['k'], 'r' => (object) $r, 'o' => (object) $o)));
}

// Shelf $s of layout $l at place $pos: its cell in focus (the work of the place on it; another shelf: the one last in
// focus there, else the first), whether the focus is on it - the shelf of the work, none on the first screen - and the
// cell at its left slot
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
    return array('i' => $i, 'on' => $pos['z'] === 'w' && $cur && $ix,
        'off' => MelKit::strip_off($l['strips'][$id], $i, $prev));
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

// The stop of the window of layout $l at place $pos (mel_pp_scroll): the first screen 0 (no works yet too: the place
// kept for when they come), the shelf of the work after it.
/**
 * @param MelPpLayout $l
 * @param MelPpPos $pos
 * @return int
 */
function mel_pp_stop($l, $pos)
{
    return $pos['z'] === 'w' && $l['state'] === 'ok' ? mel_pp_shelf_of($l, $pos['k']) + 1 : 0;
}

// --- The screen.

// The head of the page of person $p ($e in memory; null: what the row knew) of layout $l: the photo (MelKit::portrait
// MEL_K_POSTER_W x MEL_K_POSTER_H, the initials MEL_K_DISPLAY_INITIALS) -l- from its top the column of the name
// (MEL_K_PX_PAGE_TITLE, text 1, one line) -m- the biography (mel_pp_lead: MEL_K_PX_CARD_DESC, text 2,
// MEL_K_STEP_CARD_DESC a line, MEL_K_CARD_TEXT_W wide, BIO_LINES lines at most; the icon info after it with more in
// the window of INFO, or cut) or the state of the screen (wait, later, failed, none), till column 10 less l -l- from
// its top the pairs (mel_pp_pair_rows) from column 10 to the right margin (owner 19.12.2026); neither biography nor
// state: the pairs under the name -m-, in its column. What is not known not there.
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
    $col = 10;
    list(, $till) = MelKit::till('wide', $col, 'l');
    $tw = $till - MEL_K_POSTER_W - MEL_K_GAP_L;
    list(, $pw) = MelKit::span('wide', $col, MEL_K_GRID_COLS - $col + 1);
    $ok = $l['state'] === 'ok';
    if ($ok)
        list($s) = $lead = mel_pp_lead($p);
    else
        $s = mel_tr($ui, $l['state'] === 'wait' && $e['err'] === 'later' ? 'person_later' : "person_{$l['state']}");
    $title = MelKit::text(mel_clean($name), MEL_K_PX_PAGE_TITLE, MEL_K_C_TEXT1, array('w' => $tw));
    $items = array(MelKit::hang(MelKit::portrait('pp_photo', $photo, $name, MEL_K_POSTER_W, MEL_K_POSTER_H,
        MEL_K_DISPLAY_INITIALS)));
    if ($s === '')
    {
        $pairs = mel_oc_pairs($ui, mel_pp_pair_rows($e, $p, $tw), $tw);
        $items[] = MelKit::hang($pairs ? MelKit::stack(array($title, $pairs), 'm', 'pp text') : $title);
        return MelKit::row($items, 'l', 'pp head');
    }
    if ($ok)
        list($bio) = mel_pp_bio($p, $lead);
    else
        $bio = MelKit::text($s, MEL_K_PX_CARD_DESC, MEL_K_C_TEXT2, mel_pp_bio_o());
    $items[] = MelKit::hang(MelKit::cell(MelKit::stack(array($title, $bio), 'm', 'pp text'), $tw));
    if (($pairs = mel_oc_pairs($ui, mel_pp_pair_rows($e, $p, $pw), $pw)) !== null)
        $items[] = MelKit::hang($pairs);
    return MelKit::row($items, 'l', 'pp head');
}

// The page of the head (a page of the kit, its place "head" from the line top).
/**
 * @param MelPpEntry $e
 * @param MelCmPerson|null $p
 * @param MelPpLayout $l
 * @return MelKitItem
 */
function mel_pp_head_page($e, $p, $l)
{
    return MelKit::page('wide', 'pp', array(), array(array('id' => 'head', 'cols' => array(1, 12),
        'blocks' => array(mel_pp_head($e, $p, $l)))));
}

// The cells $lo..$hi of shelf $sh of person $p ($e in memory): the poster of a work (mel_oc_poster_cell: its title
// lit on cell $k with the focus on the shelf, $on; the year of mel_pp_work_year), a stub of the shell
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
        $out[$i] = mel_oc_poster_cell($w['tile'], $on && $i === $k, array('year' => mel_pp_work_year($w, $e['ui'])));
    }
    return $out;
}

// The head of shelf $si of person $p of layout $l, the group <id>hd of one height (mel_oc_row_hd_h): its title, its count
// grey after it, on the shelf in focus ($on) with a shelf under it the hint of what DOWN shows, the series.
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
    $hint = $on && isset($l['shelves'][$si + 1]) ? 'person_more_series' : '';
    return MelKit::group("{$sh['id']}hd", MelKit::row_head(mel_tr($e['ui'], $sh['key']), $hint !== '' ? mel_tr($e['ui'], $hint) :
        '', $w, $p ? strval(count($sh['ix'])) : ''), array('w' => $w, 'h' => $hh));
}

// The page of the shelves of person $p of layout $l at place $pos, in the frame that moves (mel_pp_scroll): a blank as
// high as the head -l- each shelf - its head (mel_pp_shelf_head) -s- its strip (MelKit::strip: the cells of its
// window round the cell in focus, the ring round it with the focus on it) l apart: the gaps of the stack of the layout
// (mel_oc_stack).
/**
 * @param MelPpEntry $e
 * @param MelCmPerson|null $p
 * @param MelPpLayout $l
 * @param MelPpPos $pos
 * @return MelKitItem
 */
function mel_pp_shelf_page($e, $p, $l, $pos)
{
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
    // The blank l over the gaps of the stack (mel_pp_scroll lays it out by them).
    return MelKit::page('wide', 'ps', array(), array(array('id' => 'shelves', 'cols' => array(1, 12), 'gap' => $l['gaps'] ?
        array_merge(array('l'), $l['gaps']) : 'l', 'blocks' => $blocks)), 'scroll');
}

// The tile of the work in focus at place $pos of person $p, whose head and background are over its shelf (the own card
// of a row of posters, mel_oc_ri_page, mel_oc_tile_bg): null on the first screen and with no person.
/**
 * @param MelCmPerson|null $p
 * @param MelPpPos $pos
 * @return MelCatTile|null
 */
function mel_pp_tile($p, $pos)
{
    return $pos['z'] === 'w' && $p && isset($p['works'][$pos['k']]) ? $p['works'][$pos['k']]['tile'] : null;
}

// What the first screen alone shows at place $pos, the children of the panel "first" over the window: the head of
// the person (mel_pp_head_page) with no work in focus (mel_pp_tile: the first screen, the person not here yet), none
// on the shelves.
/**
 * @param MelPpEntry $e
 * @param MelCmPerson|null $p
 * @param MelPpLayout $l
 * @param MelPpPos $pos
 * @return list<MelGcComp>
 */
function mel_pp_first($e, $p, $l, $pos)
{
    if (mel_pp_tile($p, $pos) !== null)
        return array();
    $hd = mel_pp_head_page($e, $p, $l);
    return $hd['defs'];
}

// The screen of person $p at place $pos, as the own card at a row of posters (mel_oc_window): the background of the
// work in focus under all (the panel "bg", mel_oc_tile_bg; none on the first screen), the shelves in their window,
// the head of the person over it on the first screen ("first", mel_pp_first), the head of the work in focus over the
// window (mel_oc_ri_page, its places empty on the first screen), the slot of the overlay last (mel_ovl_slot).
/**
 * @param MelPpEntry $e
 * @param MelCmPerson|null $p
 * @param MelPpLayout $l
 * @param MelPpPos $pos
 * @return array<string, mixed>
 */
function mel_pp_window($e, $p, $l, $pos)
{
    $t = mel_pp_tile($p, $pos);
    $pg = mel_pp_shelf_page($e, $p, $l, $pos);
    $ri = mel_oc_ri_page($t, $e['ui']);
    $d = array_merge(array(
        mel_oc_layer('bg', mel_oc_tile_bg($t)),
        MelKit::scroll($l['scroll'], mel_pp_stop($l, $pos), $pg['defs']),
        mel_oc_layer('first', mel_pp_first($e, $p, $l, $pos))), $ri['defs'], array(mel_ovl_slot()));
    return array(
        GCompWindowDef::background_color => 'rgb(0,0,0)',
        GCompWindowDef::background_url => null,
        GCompWindowDef::async_loading_background => true,
        GCompWindowDef::comp_defs => $d,
        GCompWindowDef::ui_state => null,
        GCompWindowDef::not_loaded_background_url => null,
        GCompWindowDef::playback_bg_alpha => -1,
        GCompWindowDef::background_fit_def => array(
            ImageFitDef::base_halign_ratio => 0.5,
            ImageFitDef::base_valign_ratio => 0.5),
        GCompWindowDef::small_state_text => null,
        GCompWindowDef::opaque_background => false);
}

// The address of a screen (mel_pp_url) -> array(the id of TMDB, the number of the screen, 0 none); '' for a wrong one.
/**
 * @param string $media_url
 * @return array{string, int}
 */
function mel_pp_at($media_url)
{
    if (!preg_match('/^person:([1-9][0-9]{0,9})(?::([1-9][0-9]{0,9}))?$/D', $media_url, $m))
        return array('', 0);
    return array($m[1], isset($m[2]) ? intval($m[2]) : 0);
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

// The person of TMDB $tmdb from memory only (mel_cm_more_get), or null. Its works: for the view ($drawn null) those
// the filter shows now (mel_cm_person_shown: hidden, the age), in the order of the shelves (mel_pp_shelf_keys); for
// the keys of a screen those it drew ($drawn, mel_pp_drawn_of), so a change of the filter on the phone since (the
// screen is not drawn anew by it) leaves LEFT, RIGHT and ENTER on the works drawn. None drawn (php_server restarted):
// those the filter shows.
/**
 * @param string $tmdb
 * @param list<string>|null $drawn
 * @return MelCmPerson|null
 */
function mel_pp_person($tmdb, $drawn = null)
{
    /** @var MelCmPerson|null $p */
    $p = mel_cm_more_get('person', "tmdb:$tmdb");
    if (!$p)
        return null;
    if ($drawn === null)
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
    foreach ($drawn as $k)
    {
        if (isset($by[$k]))
            $works[] = $by[$k];
    }
    $p['works'] = $works;
    return $p;
}

// get_folder_view of the address of a screen (mel_pp_url): the person from memory only (mel_pp_person); none there, as
// it is asked: the timer (person_load of mel_pp_input); a page of the works due: the timer too (person_more).
/**
 * @param string $media_url
 * @param mixed $sel_state
 * @return array<string, mixed>
 */
function mel_pp_folder_view($media_url, $sel_state)
{
    list($tmdb, $d) = mel_pp_at($media_url);
    if ($tmdb === '')
        return mel_lines_view(array(mel_expired_item()));
    mel_pp_note($media_url, $tmdb);
    // The screen anew: the overlay of the one before is not its own.
    mel_ovl_drop($media_url);
    $e = mel_pp_entry($tmdb);
    $p = mel_pp_person($tmdb);
    $l = mel_pp_layout($e, $p);
    $drawn = $p ? array_map('mel_pp_work_key', $p['works']) : null;
    $pos = mel_pp_parse($e, $d, $sel_state);
    $was = mel_pp_drawn_of($e, $pos);
    // Other works than this screen drew last (the filter hides some now): the place on the same works (mel_pp_remap),
    // as it was clamped to the works drawn then.
    if ($drawn !== null && $was !== null && $drawn !== $was)
        $pos = mel_pp_remap(mel_pp_clamp($pos, count($was)), $was, $drawn);
    $pos = mel_pp_offs($l, mel_pp_fit($pos, $l));
    $e['pos'] = $pos;
    $e = mel_pp_drawn_put($e, $pos['d'], $p ? $p['works'] : null);
    mel_pp_put($tmdb, $e);
    mel_log("card: person tmdb:$tmdb: screen, {$l['state']}, " . ($p ? count($p['works']) : 0) .
        " works, at {$pos['z']}, work {$pos['k']}");
    list($acts, $timer) = mel_pp_acts($tmdb, $e, $p, $l, $pos);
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

// The addresses of the screens (MelPp::$seen: all that may be in the stack, the shell passes over a closed one) of the
// persons in memory (MelCmMore) with a work of the history ids $mids: the marks on its poster are of that history
// (mel_oc_poster_cell); invalidated, a screen draws at the place of its sel_state (mel_pp_folder_view). Such a person is
// kept MEL_CM_TTL more, one past it too: a film lasts longer, and with no person the page would draw stubs and ask the
// server again.
/**
 * @param list<string> $mids
 * @return list<string>
 */
function mel_pp_posters_anew($mids)
{
    $urls = array();
    foreach (isset(MelCmMore::$cache['person']) ? MelCmMore::$cache['person'] : array() as $key => $c)
    {
        /** @var MelCmPerson $p */
        $p = $c['v'];
        foreach ($p['works'] as $w)
        {
            if (array_intersect(mel_pg_tile_cards($w['tile']), $mids))
            {
                mel_cm_more_touch('person', $key);
                $urls = array_merge($urls, array_keys(MelPp::$seen, substr($key, strlen('tmdb:')), true));
                break;
            }
        }
    }
    return $urls;
}

// The keys of the screen of address $url (mel_pp_input): u the address, the owner of the overlay of the screen too
// (mel_pp_scr) - the gate of kit_ovl.php knows its keys by it.
/**
 * @param string $url
 * @return array<string, MelAction>
 */
function mel_pp_keys($url)
{
    $k = array('u' => $url);
    $acts = mel_egg_acts(array(
        GUI_EVENT_KEY_LEFT => mel_input('person_move', $k + array('d' => 'left')),
        GUI_EVENT_KEY_RIGHT => mel_input('person_move', $k + array('d' => 'right')),
        GUI_EVENT_KEY_UP => mel_input('person_move', $k + array('d' => 'up')),
        GUI_EVENT_KEY_DOWN => mel_input('person_move', $k + array('d' => 'down')),
        GUI_EVENT_KEY_ENTER => mel_input('person_enter', $k),
        GUI_EVENT_KEY_INFO => mel_input('person_info', $k),
        GUI_EVENT_KEY_POPUP_MENU => mel_input('person_menu', $k)));
    return $acts;
}

// The action map of the screen of person $tmdb ($e in memory, $p as drawn, layout $l, place $pos) and its timer (null
// none): the keys (mel_pp_keys) and the timer of person_load while the person is asked (the first try at once, the next
// RETRY_MS later), else of person_more when a page of the works is due (mel_pp_due).
/**
 * @param string $tmdb
 * @param MelPpEntry $e
 * @param MelCmPerson|null $p
 * @param MelPpLayout $l
 * @param MelPpPos $pos
 * @return array{array<string, MelAction>, array<string, int>|null}
 */
function mel_pp_acts($tmdb, $e, $p, $l, $pos)
{
    $url = mel_pp_url($tmdb, $pos['d']);
    $acts = mel_pp_keys($url);
    $tick = '';
    $timer = null;
    if ($l['state'] === 'wait')
    {
        $tick = 'person_load';
        $timer = array(GuiTimerDef::delay_ms => $e['tries'] > 0 ? MEL_PP_RETRY_MS : MEL_PP_TICK_MS);
    }
    else if (mel_pp_due($p, $l, $pos) !== null)
    {
        $tick = 'person_more';
        $timer = array(GuiTimerDef::delay_ms => MEL_PP_TICK_MS);
    }
    if ($tick !== '')
        $acts[GUI_EVENT_TIMER] = mel_input($tick, array('u' => $url));
    return array($acts, $timer);
}

// Place $pos in the works drawn $old (mel_pp_work_key, in order) as a place in works $new: the work in focus and the one
// last in focus on each shelf (r) the same work in $new; one not there (the filter hides it now) - the next of its shelf
// there, else the one before it; none of its shelf left: the index as it was (mel_pp_fit clamps it).
/**
 * @param MelPpPos $pos
 * @param list<string> $old
 * @param list<string> $new
 * @return MelPpPos
 */
function mel_pp_remap($pos, $old, $new)
{
    $at = array_flip($new);
    $map = function ($k) use ($old, $at) {
        if (!isset($old[$k]))
            return $k;
        $type = strval(strstr($old[$k], ':', true));
        foreach (array(1, -1) as $d)
        {
            for ($j = $k; isset($old[$j]) && strpos($old[$j], "$type:") === 0; $j += $d)
            {
                if (isset($at[$old[$j]]))
                    return $at[$old[$j]];
            }
        }
        return $k;
    };
    $pos['k'] = $map($pos['k']);
    foreach ($pos['r'] as $id => $k)
        $pos['r'][$id] = $map($k);
    return $pos;
}

// --- The pages of the works (aiom.person, card_more.php): asked by the timer of the screen alone.

// The page of the works of person $p (layout $l) the timer asks at place $pos (mel_cm_person_due): first of the shelf
// in focus by its work in focus, then of the others by the work there (mel_pp_strip_at: the one last in focus, else the
// first - place 0 of the series: their first page after that of the movies). -> array(type, place of the work) or null:
// none due (no person, a shelf of none).
/**
 * @param MelCmPerson|null $p
 * @param MelPpLayout $l
 * @param MelPpPos $pos
 * @return array{0: string, 1: int}|null
 */
function mel_pp_due($p, $l, $pos)
{
    if (!$p || $l['state'] !== 'ok' || !$l['shelves'])
        return null;
    $order = array_keys($l['shelves']);
    if ($pos['z'] === 'w')
        $order = array_unique(array_merge(array(mel_pp_shelf_of($l, $pos['k'])), $order));
    foreach ($order as $si)
    {
        $at = mel_pp_strip_at($l, $pos, $si);
        $ix = $l['shelves'][$si]['ix'];
        if (!isset($ix[$at['i']], $p['works'][$ix[$at['i']]]))
            continue;
        $w = $p['works'][$ix[$at['i']]];
        if (mel_cm_person_due($p, $w['tile']['type'], $w['place']))
            return array($w['tile']['type'], $w['place']);
    }
    return null;
}

// The timer again on the screen of person $tmdb ($e, $p, layout $l, place $pos) when one is due there (mel_pp_acts: the
// next page of the works): change_behaviour, the actions whole, the keys Fav and search with them - mel_screen_key_acts.
// -> null: none due.
/**
 * @param string $tmdb
 * @param MelPpEntry $e
 * @param MelCmPerson $p
 * @param MelPpLayout $l
 * @param MelPpPos $pos
 * @return MelAction|null
 */
function mel_pp_more_timer($tmdb, $e, $p, $l, $pos)
{
    list($acts, $timer) = mel_pp_acts($tmdb, $e, $p, $l, $pos);
    return $timer === null ? null : mel_ovl_behaviour($acts + mel_screen_key_acts(mel_pp_url($tmdb, $pos['d'])), $timer, null);
}

// person_more, the timer of the screen of person $tmdb ($e in memory, $p as drawn, layout $l, place $pos): the page due
// (mel_pp_due; none due, none) asked, MEL_CM_ROW_LIMIT s at most; then in place, the focus not moved: the cells of the
// windows of the shelves whose work is not as this screen drew it (mel_pp_prints_of: the page, or one the same person
// above in the stack brought; the work whole: the tiles full, the titles as they came, the episodes of the year; a work
// the filter hides now stays drawn - ENTER on it draws the screen anew), the head and the background of the work in
// focus so too; the works noted as drawn so. The count of the shelf and the works hidden at the next view. Another page
// due: the timer again (mel_pp_more_timer). -> null: the page failed, or none due and nothing to draw anew.
/**
 * @param string $tmdb
 * @param MelPpEntry $e
 * @param MelCmPerson $p
 * @param MelPpLayout $l
 * @param MelPpPos $pos
 * @return MelAction|null
 */
function mel_pp_more($tmdb, $e, $p, $l, $pos)
{
    $due = mel_pp_due($p, $l, $pos);
    if ($due !== null && !mel_cm_person_more($tmdb, $due[0], $due[1], MEL_CM_ROW_LIMIT))
        return null;
    if (!($np = mel_pp_person($tmdb, mel_pp_drawn_of($e, $pos))))
        return null;
    $l = mel_pp_layout($e, $np);
    // The works as this screen drew them (their prints; the same person above may have brought a page since): a cell of
    // a work drawn as it is now is not drawn anew.
    $old = mel_pp_prints_of($e, $pos);
    $ch = array();
    mel_lib_tile_start();
    foreach ($l['shelves'] as $si => $sh)
    {
        $s = $l['strips'][$sh['id']];
        $at = mel_pp_strip_at($l, $pos, $si);
        list($lo, $hi) = mel_oc_win($s, $at['off']);
        for ($i = $lo; $i <= $hi; $i++)
        {
            if (isset($sh['ix'][$i]))
            {
                $w = $np['works'][$sh['ix'][$i]];
                $wk = mel_pp_work_key($w);
                if (isset($old[$wk]) && $old[$wk] === mel_pp_print($w))
                    continue;
            }
            $id = MelKit::strip_cell_id($s, $i);
            $ch[] = mel_gc_change($id, null, GCOMP_TRANSITION_NONE, MelKit::kids(MelKit::strip_cells($s,
                mel_pp_cells($e, $np, $sh, $i, $i, $at['i'], $at['on'])), $id));
        }
    }
    $nt = mel_pp_tile($np, $pos);
    if ($nt !== null)
    {
        // The head as drawn: the work as this screen drew it - none changed; else from the tile before the page, the
        // same as now (the same person above brought it): anew.
        $w = $np['works'][$pos['k']];
        $wk = mel_pp_work_key($w);
        $ot = mel_pp_tile($p, $pos);
        if (isset($old[$wk]) && $old[$wk] === mel_pp_print($w))
            $ot = $nt;
        else if ($ot === $nt)
            $ot = null;
        $ch = array_merge($ch, mel_pp_work_changes($ot, $nt, $e['ui']));
    }
    if ($due === null && !$ch)
        return null;
    $e = mel_pp_drawn_put($e, $pos['d'], $np['works']);
    mel_pp_put($tmdb, $e);
    $d = array(
        ChangeGCompsActionData::change_defs => $ch,
        ChangeGCompsActionData::num_steps => MEL_GC_STEPS,
        ChangeGCompsActionData::sel_state => mel_pp_state($pos));
    $more = mel_pp_more_timer($tmdb, $e, $np, $l, $pos);
    if ($more !== null)
        $d[ChangeGCompsActionData::post_action] = $more;
    return array(GuiAction::handler_string_id => CHANGE_GCOMPS_ACTION_ID, GuiAction::data => $d);
}

// --- Keys.

// The place after key $d from $pos: on the first screen DOWN to the work of the first shelf (the one last in focus
// there, else the first); on the shelves LEFT and RIGHT along the shelf of the work, DOWN to the next shelf (its work
// last in focus, else the first; the one left in r), UP back, from the first to the first screen; $pos itself at an
// edge, DOWN from the last shelf too.
/**
 * @param MelPpLayout $l
 * @param MelPpPos $pos
 * @param string $d
 * @return MelPpPos
 */
function mel_pp_next($l, $pos, $d)
{
    $n = $pos;
    if ($pos['z'] === 'head')
    {
        if ($d === 'down' && $l['shelves'] && $l['shelves'][0]['ix'])
        {
            $at = mel_pp_strip_at($l, $pos, 0);
            $n['z'] = 'w';
            $n['k'] = $l['shelves'][0]['ix'][$at['i']];
        }
        return $n;
    }
    $s = mel_pp_shelf_of($l, $pos['k']);
    $to = $d === 'down' ? $s + 1 : $s - 1;
    if (!$l['shelves'] || !$l['shelves'][$s]['ix'])
        return $n;
    if ($d === 'left' || $d === 'right')
    {
        $ix = $l['shelves'][$s]['ix'];
        $i = mel_pp_strip_at($l, $pos, $s);
        $i = $i['i'] + ($d === 'left' ? -1 : 1);
        if (isset($ix[$i]))
            $n['k'] = $ix[$i];
    }
    else if (($d === 'down' || $d === 'up') && $to >= 0 && isset($l['shelves'][$to]))
    {
        $n['r'][$l['shelves'][$s]['id']] = $pos['k'];
        $at = mel_pp_strip_at($l, $n, $to);
        $n['k'] = $l['shelves'][$to]['ix'][$at['i']];
    }
    else if ($d === 'up')
        $n['z'] = 'head';
    return $n;
}

// The changes from $old to $new, as the screen at $new draws them: of each shelf its strip (mel_oc_strip_step: the
// panel, the ring, the window of its cells, the titles of the cells of the old and the new focus), its head as the
// focus comes or goes (its hint); the window moved to the stop of $new; with another work in focus its head
// (mel_oc_ri_changes) and its background (mel_oc_tile_bg), in the same call as the shelf moves; the head of the person
// off or on (mel_pp_first) as the work in focus goes or comes. -> array(the changes, the works whose cells they draw).
/**
 * @param MelPpEntry $e
 * @param MelCmPerson $p
 * @param MelPpLayout $l
 * @param MelPpPos $old
 * @param MelPpPos $new
 * @return array{list<MelGcChange>, list<MelCmWork>}
 */
function mel_pp_changes($e, $p, $l, $old, $new)
{
    $ch = array();
    $drawn = array();
    foreach ($l['shelves'] as $si => $sh)
    {
        $at = mel_pp_strip_at($l, $new, $si);
        $cells = function ($lo, $hi) use ($e, $p, $sh, $at, &$drawn) {
            for ($i = $lo; $i <= $hi; $i++)
            {
                if (isset($sh['ix'][$i]))
                    $drawn[] = $p['works'][$sh['ix'][$i]];
            }
            return mel_pp_cells($e, $p, $sh, $lo, $hi, $at['i'], $at['on']);
        };
        $was = mel_pp_strip_at($l, $old, $si);
        $ch = array_merge($ch, mel_oc_strip_step($l['strips'][$sh['id']], $was, $at, $cells, true));
        if ($was['on'] !== $at['on'])
            $ch[] = mel_gc_change("{$sh['id']}hd", null, GCOMP_TRANSITION_NONE, MelKit::kids(mel_pp_shelf_head($e, $p, $l, $si,
                $at['on']), "{$sh['id']}hd"));
    }
    $place = MelKit::scroll_place($l['scroll'], mel_pp_stop($l, $new));
    if ($place !== MelKit::scroll_place($l['scroll'], mel_pp_stop($l, $old)))
    {
        list($view, $page) = $place;
        $ch[] = mel_gc_change('view', $view, GCOMP_TRANSITION_DEFAULT);
        $ch[] = mel_gc_change('page', $page, GCOMP_TRANSITION_DEFAULT);
    }
    $ot = mel_pp_tile($p, $old);
    $nt = mel_pp_tile($p, $new);
    $ch = array_merge($ch, mel_pp_work_changes($ot, $nt, $e['ui']));
    if (($nt === null) !== ($ot === null))
        $ch[] = mel_gc_change('first', null, GCOMP_TRANSITION_NONE, mel_pp_first($e, $p, $l, $new));
    return array($ch, $drawn);
}

// The changes of the head of the work in focus from tile $ot to $nt (null: none, the first screen), language $ui: none
// for the same tile, else its head (mel_oc_ri_changes) and its background when another (mel_oc_tile_bg).
/**
 * @param MelCatTile|null $ot
 * @param MelCatTile|null $nt
 * @param string $ui
 * @return list<MelGcChange>
 */
function mel_pp_work_changes($ot, $nt, $ui)
{
    if ($nt === $ot)
        return array();
    $ch = mel_oc_ri_changes($nt, $ui);
    $bg = mel_oc_tile_bg($nt);
    if ($bg !== mel_oc_tile_bg($ot))
        $ch[] = mel_gc_change('bg', null, GCOMP_TRANSITION_NONE, $bg);
    return $ch;
}

// The record of the screen of person $tmdb ($e, $p, layout $l) at place $pos for its overlay (MelOvlScreen, kit_ovl.php):
// owner its media_url (u of its keys), its keys with the timer of a page of the works when one is due there (as
// mel_pp_more_timer), the shade dim_strong (as the own card, mel_oc_scr_of).
/**
 * @param string $tmdb
 * @param MelPpEntry $e
 * @param MelCmPerson $p
 * @param MelPpLayout $l
 * @param MelPpPos $pos
 * @return MelOvlScreen
 */
function mel_pp_scr($tmdb, $e, $p, $l, $pos)
{
    list($acts, $timer) = mel_pp_acts($tmdb, $e, $p, $l, $pos);
    $url = mel_pp_url($tmdb, $pos['d']);
    return array('owner' => $url, 'map' => $acts + mel_screen_key_acts($url), 'timer' => $timer,
        'sel' => mel_pp_state($pos), 'dim' => 'dim_strong');
}

// person_info (INFO) on the screen of person $tmdb ($e, $p as drawn, layout $l) at place $pos: on the first screen the
// window of the biography (its title the name alone, its paragraphs with the titles of the sections, MelKit::text_box
// with pars) when it has a text not there (mel_pp_bio_win; else null), on a work the window of its full description
// (mel_oc_text_tile: its title, the line of facts of its head, the description of its tile; no role); over the screen
// (mel_pp_scr), the first page. Its keys (mel_oc_text_map): tw_key of view_card_text.php.
/**
 * @param string $tmdb
 * @param MelPpEntry $e
 * @param MelCmPerson $p
 * @param MelPpLayout $l
 * @param MelPpPos $pos
 * @return MelAction|null
 */
function mel_pp_info($tmdb, $e, $p, $l, $pos)
{
    $t = mel_pp_tile($p, $pos);
    if ($t !== null)
    {
        $x = mel_oc_text_tile($t, $e['ui']);
        $tw = mel_oc_text_new($x['title'], $x['facts'], $x['text'], $e['ui'], 'dim_strong');
        $log = "work {$pos['k']}, poster {$x['poster']} ({$x['kind']}), " . mb_strlen($x['text'], 'UTF-8') . ' characters';
    }
    else if ($pos['z'] === 'head' && mel_pp_bio_win($p))
    {
        $tw = mel_oc_text_new(mel_clean($p['name']), '', '', $e['ui'], 'dim_strong');
        $tw['pars'] = $p['pars'];
        $log = 'the biography, ' . count($p['pars']) . ' paragraphs';
    }
    else
        return null;
    return mel_oc_text_show(mel_pp_scr($tmdb, $e, $p, $l, $pos), $tw, "card: person tmdb:$tmdb: ", "INFO, $log");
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

// person_move (d), person_enter, person_info (INFO, mel_pp_info), person_load and person_more (the timer), person_menu
// of the screen of address u. ENTER on a work: its own card; on one the filter hides now (a page brought its age, the settings
// changed): not it, the screen anew (the focus on the next work of its shelf, mel_pp_remap); on "did not load": asked
// again (the screen anew, its timer).
// A key after which a page of the works is due (mel_pp_due): the timer for it, no request in the key. person_load: the
// person asked (mel_cm_person, MEL_CAT_TOTAL at most), the screen anew with it or its failure; person_more: the page
// (mel_pp_more). Any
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
    $url = mel_catv_in($in, 'u');
    list($tmdb, $d) = mel_pp_at($url);
    if ($control === 'person_menu')
        return mel_pp_menu(mel_catv_ui_lang());
    if ($tmdb === '')
        return null;
    mel_pp_note($url, $tmdb);
    $e = mel_pp_entry($tmdb);
    $pos = mel_pp_parse($e, $d, isset($in->parent_sel_state) ? $in->parent_sel_state : null);
    $p = mel_pp_person($tmdb, mel_pp_drawn_of($e, $pos));
    $l = mel_pp_layout($e, $p);
    $pos = mel_pp_fit($pos, $l);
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
        return mel_replace_act($url, $e['name']);
    }
    if ($control === 'person_more')
        return $p ? mel_pp_more($tmdb, $e, $p, $l, $pos) : null;
    if ($control === 'person_info')
        return $p ? mel_pp_info($tmdb, $e, $p, $l, $pos) : null;
    if ($control === 'person_enter')
    {
        if ($l['state'] === 'failed')
        {
            $e['err'] = '';
            $e['tries'] = 0;
            mel_pp_put($tmdb, $e);
            return mel_replace_act($url, $e['name']);
        }
        if (!$p || $pos['z'] !== 'w' || !isset($p['works'][$pos['k']]))
            return null;
        $t = $p['works'][$pos['k']]['tile'];
        if (mel_ht_off(mel_ht_now(), $t))
        {
            mel_log("card: person tmdb:$tmdb: ENTER on work {$pos['k']}, {$t['type']}:" . mel_cm_id($t) .
                ', hidden by the filter now: the screen anew');
            return mel_replace_act($url, $e['name']);
        }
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
    // The cells drawn by the key of the works as they are in memory (the same person above may have brought a page since
    // the timer of this screen): noted, the timer does not draw them again.
    list($ch, $drawn) = mel_pp_changes($e, $p, $l, $pos, $new);
    $e = mel_pp_drawn_mark($e, $new['d'], $drawn);
    mel_pp_put($tmdb, $e);
    $d = array(
        ChangeGCompsActionData::change_defs => $ch,
        ChangeGCompsActionData::num_steps => $new['z'] === 'w' && $pos['z'] === 'w' &&
            mel_pp_shelf_of($l, $new['k']) === mel_pp_shelf_of($l, $pos['k']) ? MEL_OC_ROW_STEPS : MEL_GC_STEPS,
        ChangeGCompsActionData::sel_state => mel_pp_state($new));
    // A page due at the new place (the focus at skip+10, first on "Сериалы"): asked by the timer, not here.
    $more = mel_pp_more_timer($tmdb, $e, $p, $l, $new);
    if ($more !== null)
        $d[ChangeGCompsActionData::post_action] = $more;
    return array(GuiAction::handler_string_id => CHANGE_GCOMPS_ACTION_ID, GuiAction::data => $d);
}
