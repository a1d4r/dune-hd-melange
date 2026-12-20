<?php
// The public action "open" (public_actions of the manifest): a link
// plugin_launcher://{name=melange}{action_id=open}{to=<target>}{<field>=<value>}... opens a screen of Melange by ids.
// The shell gives the pairs to handle_user_input as they are (no URL decoding; no { or } in a value). The targets
// (mel_dl_targets): card - the own card, as ENTER on a tile (mel_oc_enter); streams - the list of streams of the card,
// as its "Watch" or ENTER on an episode (mel_oc_watch), nothing started, of source src if given (as "Смотреть из…");
// dune_card - the card of the Dune (file_movie); person - the page of a person (view_person.php); search - the search
// screen of the catalog (srch:<id>) with the text q if given, no dialog; tab - the catalog at a tab; row - "Show all"
// of a row of a tab by its number on the screen; coll - «Коллекция», of a type picked if given (as "Show all" of the
// row "На диске"); coll_fr - the screen of the franchise of a collection of TMDB, as ENTER on its tile; pick -
// «Что посмотреть»; folders -
// the tab "Подборки" of the catalog; folder - the screen of a folder of it by its id (fold), as ENTER on its tile; group -
// the grid of a group of it by its id (grp), as ENTER on its tile "Show all". A value
// off its pattern, a field the target does not take, one it lacks: a line of the log, no screen. Each call: a line of
// the log with the target and the ids. The same card of the ids for "Continue" of the native with a copy on the disk to
// choose (mel_lib_win_card, playback_lib.php), and for "Melange" of "Play..." of the card of the Dune (mel_sup_card,
// the supplier aicard).
// Needs main.php, catalog.php, catalog_card.php, card_meta.php, view_card.php, view_card_series.php, view_card_lib.php
// (mel_oc_lib_pick; mel_oc_lib, mel_oc_lib_shown of mel_lib_win_card), view_catalog.php, view_catalog_all.php
// (mel_catv_all_open), view_person.php, continue.php (mel_cp_items), view_ts.php
// (MEL_TSL_URL, mel_tsl_on), ts_row.php
// (mel_tsr_tiles), disk_row.php (mel_disk_titles), view_coll.php (mel_cv_open, MEL_CV_URL), view_coll_fr.php
// (mel_cv_fr_of_tmdb, mel_cv_fr_open, mel_cv_fr_title), collection.php (mel_coll_fr_view), view_pick.php (mel_pk_open),
// source_profiles.php; view_search.php (mel_srch_open), view_folders.php (mel_fv_fold_act, mel_fv_group_act) by its
// require_once in the handler: main.php does not load them.
// PHP 5.3.6, firmware API only. Types in the PHPDoc: phpstan-types.neon of the repository.

// The targets: fn - the handler of the link; id - the fields of an id it takes, exactly one of them given (none: no
// id); need - the other fields it needs; may - those it takes if given; se - a series (type) needs s and e too (a
// movie takes none). Any other field of a link given: wrong. A new target: one more line here and its handler.
/**
 * @return array<string, array{fn: callable-string, id: list<string>, need: list<string>, may: list<string>, se: bool}>
 */
function mel_dl_targets()
{
    return array(
        'card' => array('fn' => 'mel_dl_card', 'id' => array('imdb', 'tmdb'), 'need' => array('type'), 'may' => array(), 'se' => false),
        'streams' => array('fn' => 'mel_dl_streams', 'id' => array('imdb', 'tmdb'), 'need' => array('type'),
            'may' => array('src'), 'se' => true),
        'dune_card' => array('fn' => 'mel_dl_dune_card', 'id' => array('imdb'), 'need' => array(), 'may' => array('type'), 'se' => false),
        'person' => array('fn' => 'mel_dl_person', 'id' => array('tmdb'), 'need' => array(), 'may' => array(), 'se' => false),
        'search' => array('fn' => 'mel_dl_search', 'id' => array(), 'need' => array(), 'may' => array('q'), 'se' => false),
        'tab' => array('fn' => 'mel_dl_tab', 'id' => array(), 'need' => array('tab'), 'may' => array(), 'se' => false),
        'row' => array('fn' => 'mel_dl_row', 'id' => array(), 'need' => array('tab', 'n'), 'may' => array(), 'se' => false),
        'mylist' => array('fn' => 'mel_dl_mylist', 'id' => array(), 'need' => array(), 'may' => array(), 'se' => false),
        'continue' => array('fn' => 'mel_dl_continue', 'id' => array(), 'need' => array(), 'may' => array(), 'se' => false),
        'coll' => array('fn' => 'mel_dl_coll', 'id' => array(), 'need' => array(), 'may' => array('type'), 'se' => false),
        'coll_fr' => array('fn' => 'mel_dl_coll_fr', 'id' => array('tmdb'), 'need' => array(), 'may' => array(), 'se' => false),
        'pick' => array('fn' => 'mel_dl_pick', 'id' => array(), 'need' => array(), 'may' => array(), 'se' => false),
        'folders' => array('fn' => 'mel_dl_folders', 'id' => array(), 'need' => array(), 'may' => array(), 'se' => false),
        'folder' => array('fn' => 'mel_dl_folder', 'id' => array(), 'need' => array('fold'), 'may' => array(), 'se' => false),
        'group' => array('fn' => 'mel_dl_group', 'id' => array(), 'need' => array('grp'), 'may' => array(), 'se' => false));
}

// The fields of $in of a link (the others not read) -> array(why it is wrong: "<field>" (off its pattern), "<field>:
// none" (lacking), "<field>: not taken" (by the target), '' for none; the fields, '' for one not given). No value
// logged. q, the text of a search if given: 1-MEL_CAT_QUERY_MAX characters of UTF-8, no control ones, not blank. src,
// a source: the id or the name of a profile (mel_dl_src), of UTF-8, no control characters, room for spaces at the ends;
// empty -
// not given. tmdb of coll_fr, a collection: no leading 0 (mel_cv_fr_of_tmdb; "010" - another franchise, none). fold,
// the id of a folder, and grp, of a group: the grammar of the id of a folder and a group of the file (mel_fold_id).
/**
 * @param stdClass $in
 * @return array{string, MelDlLink}
 */
function mel_dl_parse($in)
{
    $id = '/^[a-z0-9][a-z0-9-]{0,39}$/D';
    $re = array('to' => '/^[a-z_]{1,20}$/D', 'type' => '/^(movie|series)$/D', 'imdb' => '/^tt[0-9]{1,10}$/D',
        'tmdb' => '/^[0-9]{1,9}$/D', 's' => '/^[0-9]{1,9}$/D', 'e' => '/^[0-9]{1,9}$/D', 'tab' => '/^(movie|series)$/D',
        'n' => '/^[1-9][0-9]{0,8}$/D', 'fold' => $id, 'grp' => $id,
        'q' => '/^[^\x00-\x1F\x7F\x{0085}\x{2028}\x{2029}]{1,' . MEL_CAT_QUERY_MAX . '}$/uD',
        'src' => '/^[^\x00-\x1F\x7F\x{0085}\x{2028}\x{2029}]{0,' . 2 * MEL_PROFILE_NAME_MAX . '}$/uD');
    $q = array_fill_keys(array_keys($re), '');
    foreach ($re as $k => $p)
    {
        if (!isset($in->$k))
            continue;
        $v = $in->$k;
        if (!is_string($v) || !preg_match($p, $v) || ($k === 'q' && mel_cat_query($v) === ''))
            return array($k, $q);
        $q[$k] = $v;
    }
    $all = mel_dl_targets();
    if (!isset($all[$q['to']]))
        return array($q['to'] === '' ? 'to: none' : 'to', $q);
    $t = $all[$q['to']];
    $need = array_merge($t['need'], $t['se'] && $q['type'] === 'series' ? array('s', 'e') : array());
    $take = array_merge(array('to'), $t['id'], $need, $t['may']);
    foreach ($q as $k => $v)
    {
        if ($v !== '' && !in_array($k, $take, true))
            return array("$k: not taken", $q);
    }
    $ids = 0;
    foreach ($t['id'] as $k)
        $ids += $q[$k] !== '' ? 1 : 0;
    if ($t['id'] && $ids !== 1)
        return array($ids ? 'id: ' . implode(' and ', $t['id']) : 'id: none', $q);
    foreach ($need as $k)
    {
        if ($q[$k] === '')
            return array("$k: none", $q);
    }
    if ($q['to'] === 'coll_fr' && $q['tmdb'][0] === '0')
        return array('tmdb', $q);
    return array('', $q);
}

// handle_user_input of control open: the screen of the target of the link, null for a wrong link (logged). The
// line of the log: the target and its fields, the text of a search not (as the search logs none).
/**
 * @param stdClass $in
 * @return MelAction|null
 */
function mel_dl_open($in)
{
    list($bad, $q) = mel_dl_parse($in);
    if ($bad !== '')
    {
        mel_log("open: bad $bad");
        return null;
    }
    $tag = array($q['to']);
    foreach (array('type' => '', 'imdb' => '', 'tmdb' => 'tmdb:', 'tab' => '', 'n' => '#', 'fold' => '', 'grp' => '') as $k => $pre)
    {
        if ($q[$k] !== '')
            $tag[] = $pre . $q[$k];
    }
    mel_log('open: ' . implode(' ', $tag) . ($q['s'] !== '' ? " S{$q['s']}E{$q['e']}" : ''));
    $all = mel_dl_targets();
    return call_user_func($all[$q['to']]['fn'], $q);
}

// The id of the own card (mel_cm_id) of a title of $x (a link, MelDlLink; a movie of play_action, MelMovie, of a TMDB
// only with one): its IMDb, else "tmdb:<its TMDB>"; '' of neither.
/**
 * @param array{imdb: string, tmdb?: string} $x
 * @return string
 */
function mel_dl_id($x)
{
    if ($x['imdb'] !== '')
        return $x['imdb'];
    return isset($x['tmdb']) && $x['tmdb'] !== '' ? 'tmdb:' . $x['tmdb'] : '';
}

// The own card of type $type of id $id (mel_dl_id: of a link, of "Continue", of the supplier aicard), kept under the key
// of a new screen (mel_oc_new_key: another screen of the title may be under this one, its record and its address stay
// its own): made of the meta (mel_oc_of_meta: its tile, the card of the Dune $dune when known, else by it), as ENTER on
// a tile makes it (mel_oc_enter). No meta: of the card of the title in memory if there is one (mel_oc_title: its tile,
// meta and rows of posters - not to lose its name; the place of a card just opened), else, bare, the card of the ids,
// no name, as of a tile whose meta failed. $opt: bare (true; false - no card of the ids), err ('': asked; else the meta
// failed so just now, mel_sup_card: no reply in time - not asked again, as failed). Logged, $tag first.
// -> array(the key of the screen, the card); a string - why none: the id off its form (no tile of it, or of no id), of
// not bare no meta and none in memory.
/**
 * @param string $type
 * @param string $id
 * @param string $tag
 * @param string $dune
 * @param array{bare?: bool, err?: string} $opt
 * @return array{string, MelOcCard}|string
 */
function mel_dl_card_of($type, $id, $tag = 'open', $dune = '', $opt = array())
{
    $bare = isset($opt['bare']) ? $opt['bare'] : true;
    $err = isset($opt['err']) ? $opt['err'] : '';
    $tile = $id !== '' ? mel_oc_id_tile($type, $id) : null;
    if (!$tile || mel_cm_id($tile) === '')
        return 'an id off its form';
    $base = $type . ':' . mel_cm_id($tile);
    $key = mel_oc_new_key($base);
    $r = $err === '' ? mel_oc_of_meta($key, $tile, $dune) : null;
    $card = $r ? $r['card'] : null;
    $err = $r ? $r['err'] : $err;
    $old = $card ? null : mel_oc_title($base);
    $was = $old !== null;
    if ($old)
    {
        $card = mel_oc_make($old['tile'], $old['meta'], $old['dune'], $old['lang'], $old['posters']);
        mel_oc_keep($key, $card);
    }
    if (!$card && !$bare)
        return "meta failed: $err, none in memory";
    if (!$card)
        $card = mel_oc_build($key, $tile, null, mel_card_id($tile), mel_catv_lang());
    mel_log("$tag: own $key: card " . ($card['dune'] !== '' ? $card['dune'] : 'none') . ', meta ' .
        ($err !== '' ? "failed ($err)" . ($was ? ', the card in memory' : '') : 'ok') . ', imdb ' .
        ($card['imdb'] !== '' ? $card['imdb'] : 'none'));
    return array($key, $card);
}

// to=card: the own card screen "card:<key>" (its rows of posters asked by its timer, as after ENTER on a tile).
/**
 * @param MelDlLink $q
 * @return MelAction|null
 */
function mel_dl_card($q)
{
    $kc = mel_dl_card_of($q['type'], mel_dl_id($q));
    if (!is_array($kc))
        return null;
    list($key, $card) = $kc;
    return mel_dl_card_open($key, $card);
}

// "Continue" of the native (play_action, C7: of a movie mel_lib_resume, of an episode mel_lib_resume_ep) with the copies
// $left to choose from (2+, pick of mel_lib_start; of episode $s, $e of a series, $e >= 1): the own card of the title and
// the window W2 of them over it (owner 1 (б), spec §8.3). The card by the id of the title - the IMDb of $mv, else its
// TMDB (tmdb, mel_lib_resume and mel_lib_resume_ep put it) - as a link to=card makes it (mel_dl_card_of: of the meta,
// else of the one in memory, else of the ids; a screen of its own key, lw_auto of it alone - a card of the title under
// the card of the Dune keeps its record); only a card that has copies of the title (of the episode) itself
// (mel_oc_lib, mel_oc_lib_shown: no meta, the card of the ids, a series numbered otherwise - none, its screen would have
// no window). The window its first tick opens (lw_auto, mel_oc_tick: mode first, only of the copies its screen shows),
// the reply - plugin_open_folder "card:<key>" (mel_dl_card_open). The choice - card_lib_copy of the card (from the place
// of mel_lib_place), RETURN - the card stays. No such card (no id of the title, an id off its form, a card with none of
// the copies): null (the caller plays the first there) - no screen then, so no key of one taken and no card kept: the
// copies looked for first by the card of the title with no screen (mel_oc_no_screen, fresh: of the meta the screen
// would be made of, not of a card in memory of an older one), the card of the screen made only when it has them.
/**
 * @param MelMovie $mv
 * @param list<MelLibCopy> $left
 * @param int $s
 * @param int $e
 * @return MelAction|null
 */
function mel_lib_win_card($mv, $left, $s, $e)
{
    $id = mel_dl_id($mv);
    $tag = 'library: ' . count($left) . ' copies' . ($e >= 1 ? " of S{$s}E{$e}" : '') . ' to choose';
    if ($id === '')
    {
        mel_log("$tag, no own card (no IMDb, no TMDB)");
        return null;
    }
    $type = $mv['series'] ? 'series' : 'movie';
    $tile = mel_oc_id_tile($type, $id);
    if (!$tile || mel_cm_id($tile) === '')
    {
        mel_log("$tag, no own card (" . ($mv['imdb'] !== '' ? 'IMDb' : 'TMDB') . ' off its form)');
        return null;
    }
    list($card) = mel_oc_no_screen($tile, mel_catv_lang(), '', true);
    if (!mel_oc_lib_shown(mel_oc_lib($card), $s, $e))
    {
        mel_log("$tag, the own card $type:" . mel_cm_id($tile) . ' has none of them: no own card');
        return null;
    }
    $kc = mel_dl_card_of($type, $id);
    if (!is_array($kc))
        return null;
    list($key, $card) = $kc;
    $card['lw_auto'] = array('copies' => $left, 's' => $e >= 1 ? $s : -1, 'e' => $e >= 1 ? $e : -1);
    MelOc::$cards[$key] = $card;
    mel_log("$tag -> the own card $key, the window of them by its first tick");
    return mel_dl_card_open($key, $card);
}

// play_action of the supplier aicard, "Melange" of "Play..." of the card of the Dune (control card,
// bin/movie_suppliers_update.sh): the own card of the title over the card of the Dune, as ENTER on its tile; RETURN -
// back to the card of the Dune. The title as mel_play_action knows it (mel_movie): its IMDb, else its TMDB (of a series
// its tmdbtv_id, mel_dl_id); the card of its meta, the card of the Dune of movie_str, else of the one in memory
// (mel_dl_card_of: as a link to=card makes it, but none of the ids alone), logged with the supplier first; a screen of
// its own key - the own card the card of the Dune was opened from ("Dune card" of MENU) keeps its record, its place and
// its address under them. A series
// with a season of the shell (the screens of a season and of an episode of the card of the Dune; its numbers as they
// come): the focus on that episode in the row; a season with no episode (-1, 0 or less: logged so) - the episode of it
// the card offers; one the meta has not - the place of a card opened from the catalog (mel_oc_pos). No card to open - no movie_str, no IMDb
// and no TMDB, an id off its form, no meta and none in memory: the play_action of "Melange - watch" as it is
// (mel_play_action: the list, else its message; no screen of an error of its own). Started by the shell with no window
// (mel_sup_direct): that play_action too, logged so. A series of a card of the Dune by its pair (mel_sup_pair; owner
// 17.12.2026: the TMDB of the Dune, not an IMDb the parts of an anthology share): its own card by_dune
// (mel_oc_enter_key, a key of its card of the Dune); not found on the server - the window of it, OK closes, the card
// of the Dune under it (mel_oc_pair_ask); its meta failed - as above, of no reply in time (timeout, net: the limit of
// handle_user_input, review 18.12.2026, R3) not asked again - the card in memory or that play_action.
/**
 * @param stdClass $in
 * @return MelAction
 */
function mel_sup_card($in)
{
    $mv = mel_movie($in);
    $id = $mv ? mel_dl_id($mv) : '';
    $type = $mv && $mv['series'] ? 'series' : 'movie';
    $s = $mv && $mv['series'] ? mel_int($in, 'season', -1) : -1;
    $e = $s >= 1 ? max(0, mel_int($in, 'episode', -1)) : 0;
    $tag = "card: supplier: $type " . ($id !== '' ? $id : 'of no id') .
        ($s >= 1 ? ($e >= 1 ? " S{$s}E{$e}" : " S$s, no episode") : '');
    if (mel_sup_direct($in))
    {
        mel_log("$tag: started with no window (play_default_directly) -> the play_action of the list");
        return mel_play_action($in);
    }
    $p = $mv ? mel_sup_pair($mv) : null;
    if ($p && mel_oc_pair_none($p['why']))
    {
        mel_log("$tag: not found on the server ({$p['why']}) -> the window, the card of the Dune under it");
        return mel_oc_pair_ask($mv['dune_id'], false);
    }
    if ($p && $p['why'] === '')
    {
        $key = mel_oc_enter_key($p['tile'], mel_catv_lang(), $mv['dune_id'], $p['g'], true);
        $card = MelOc::$cards[$key];
        mel_log("$tag: own $key by the pair of the card of the Dune");
    }
    else
    {
        if (!$mv || $id === '')
            $kc = !$mv ? 'no movie_str' : 'no IMDb, no TMDB';
        else
            $kc = mel_dl_card_of($type, $id, $tag, $mv['dune_id'],
                array('bare' => false, 'err' => $p && $p['late'] ? $p['why'] : ''));
        if (!is_array($kc))
        {
            mel_log("$tag: no own card ($kc) -> the play_action of the list");
            return mel_play_action($in);
        }
        list($key, $card) = $kc;
    }
    if ($s >= 1)
    {
        $card['pos'] = mel_oc_pos_ep($card['pos'], $s, $e);
        MelOc::$cards[$key] = $card;
    }
    return mel_dl_card_open($key, $card);
}

// The series of supplier input $mv by the pair of its card of the Dune (mel_oc_pair_meta). The ids of movie_str the
// pair has not (its TMDB, its IMDb) to the pair first (mel_pg_link_put: not an IMDb the pair dropped, imdb_no), so the
// retry of the card and a restart of php_server take them too (mel_oc_retry, mel_oc_get: by the pair alone). -> null:
// not a series, no card of the Dune, no id; else as mel_oc_pair_meta.
/**
 * @param MelMovie $mv
 * @return array{tile: MelCatTile, g: array{err: string, meta: MelCardMeta|null}, why: string, late: bool}|null
 */
function mel_sup_pair($mv)
{
    $dune = $mv['dune_id'];
    if (!$mv['series'] || $dune === '')
        return null;
    $links = mel_pg_links();
    $l = isset($links[$dune]) ? $links[$dune] : array();
    unset($links);
    $add = array();
    if (!isset($l['tmdbtv']) && isset($mv['tmdb']) && $mv['tmdb'] !== '')
        $add['tmdbtv'] = $mv['tmdb'];
    if (!isset($l['imdb']) && $mv['imdb'] !== '')
        $add['imdb'] = $mv['imdb'];
    $ids = $add;
    if (isset($ids['tmdbtv']))
        $ids['tmdbtv'] = "tmdb:{$ids['tmdbtv']}";
    if ($add && mel_pg_link_put($dune, $add + array('type' => 'series')))
        mel_log("progress: the pair of $dune: " . implode(', ', $ids) . ' of movie_str');
    $links = mel_pg_links();
    $l = isset($links[$dune]) ? $links[$dune] : array();
    unset($links);
    $id = isset($l['tmdbtv']) ? 'tmdb:' . $l['tmdbtv'] : (isset($l['imdb']) ? $l['imdb'] : '');
    $t = $id !== '' ? mel_oc_id_tile('series', $id) : null;
    return $t ? mel_oc_pair_meta($t, $dune) : null;
}

// Whether the shell started the supplier with no window of "Play...": r25 plays the first item of it so (PLAY on a
// movie of "My collection" or in the mode "Continue", movies/movie_helper.php:534-556) and says so in callback_action
// of the params - JSON (lib/media_url.php:83) of the action of movies/movie_screen.php:397-406, the field
// play_default_directly in its params (lib/user_input_handler_registry.php:26-53): 1 then (a number or a string of
// it), 0 for an item chosen in the window. No callback_action (r24), not JSON, not an object, no such field: false.
/**
 * @param stdClass $in
 * @return bool
 */
function mel_sup_direct($in)
{
    $cb = isset($in->callback_action) && is_string($in->callback_action) ? json_decode($in->callback_action, true) : null;
    $p = is_array($cb) && isset($cb['params']) && is_array($cb['params']) ? $cb['params'] : array();
    $v = isset($p['play_default_directly']) ? $p['play_default_directly'] : null;
    return is_scalar($v) && intval($v) !== 0;
}

// The screen "card:<key>" of own card $card of key $key (to=card, mel_lib_win_card): mel_oc_open_act, its caption the
// name of the tile, none - of the plugin.
/**
 * @param string $key
 * @param MelOcCard $card
 * @return MelAction
 */
function mel_dl_card_open($key, $card)
{
    return mel_oc_open_act($key, $card['tile']['name'] !== '' ? $card['tile']['name'] : '%tr%plugin_caption');
}

// The profile of src of a link, trimmed as the page trims a name (mel_profile_name): of the id if it is one
// (mel_profile_id_ok) of a profile there, else of the name: the same, else the same of no case and ё as е (two such:
// the first) -> array(its id, '' none; why none: 'no such source', 'not ready' (mel_profile_ready), '' for one).
/**
 * @param string $src
 * @return array{string, string}
 */
function mel_dl_src($src)
{
    $s = Mel::$file;
    if (!$s)
        return array('', 'no such source');
    $name = mel_profile_name($src);
    $k = mel_profile_id_ok($name) ? mel_profile_index($s, $name) : -1;
    if ($k < 0)
        $k = mel_profile_find($s, $name);
    $low = mb_strtolower(str_replace(array('ё', 'Ё'), 'е', $name), 'UTF-8');
    foreach ($k < 0 && $name !== '' ? $s['profiles'] : array() as $i => $p)
    {
        if (mb_strtolower(str_replace(array('ё', 'Ё'), 'е', $p['name']), 'UTF-8') === $low)
        {
            $k = $i;
            break;
        }
    }
    if ($k < 0)
        return array('', 'no such source');
    if (!mel_profile_ready($s['profiles'][$k]))
        return array('', 'not ready');
    return array($s['profiles'][$k]['id'], '');
}

// to=streams: the list of the card of the link, as "Watch" of the card opens it (a movie) or ENTER on episode e of
// season s of the meta (a series, mel_oc_ep_watch: one not out yet - its message; the episode offered - by H and the
// files on the disk, mel_oc_lib_pick, as the screen of the card); not in the meta, or no meta:
// asked as s, e. Only the list: play_action gets no selected_control_id, so no resume starts a player (mel_resume).
// No screen of the card opens: the card of the title with no screen (mel_oc_no_screen: that in memory with its meta,
// else made of the meta, else of the ids), no key of a screen taken, nothing kept; an id off its form: null.
// src given: the list from that profile (mel_dl_src), as "Смотреть из…" of the card (mel_oc_watch_from): nothing
// remembered, the record and the main one not used; no such profile or not ready: null, logged, nothing asked.
/**
 * @param MelDlLink $q
 * @return MelAction|null
 */
function mel_dl_streams($q)
{
    $src = '';
    if ($q['src'] !== '')
    {
        list($src, $why) = mel_dl_src($q['src']);
        if ($why !== '')
        {
            mel_log("open: bad src: $why");
            return null;
        }
    }
    $id = mel_dl_id($q);
    $tile = $id !== '' ? mel_oc_id_tile($q['type'], $id) : null;
    if (!$tile || mel_cm_id($tile) === '')
        return null;
    list($c, $kept, $err) = mel_oc_no_screen($tile, mel_catv_lang());
    mel_log("open: own {$q['type']}:" . mel_cm_id($tile) . ': the list, the card ' . ($kept ? 'in memory' :
        'made, meta ' . ($err !== '' ? "failed ($err)" : 'ok')) . ', of the Dune ' . ($c['dune'] !== '' ? $c['dune'] : 'none'));
    if ($q['type'] !== 'series')
        return mel_oc_watch($c, -1, -1, null, $src);
    $s = intval($q['s']);
    $e = intval($q['e']);
    $x = mel_oc_ep($c, $s, $e);
    if (!$x)
        return mel_oc_watch($c, $s, $e, null, $src);
    list($ep) = mel_oc_lib_pick($c);
    return mel_oc_ep_watch($c, $x, $ep, $src);
}

// to=dune_card: the card of the Dune of the IMDb of the link (mel_card_id; the type, if given, picks of two cards),
// opened by file_movie as "Dune card" of the own card does (mel_card_open); none: null, logged. No local card made.
/**
 * @param MelDlLink $q
 * @return MelAction|null
 */
function mel_dl_dune_card($q)
{
    $tile = mel_oc_id_tile($q['type'], $q['imdb']);
    if (!$tile)
        return null;
    $c = mel_card_id($tile);
    if ($c['id'] === '')
    {
        mel_log("open: dune_card {$q['imdb']}: no card of the Dune" . ($c['none'] ? '' : ' (not asked or failed)'));
        return null;
    }
    return mel_card_open($c['id']);
}

// to=person: the page "person:<tmdb>" (view_person.php knows a person by the id alone; what the row knew of it,
// if it was opened before: mel_pp_entry).
/**
 * @param MelDlLink $q
 * @return MelAction
 */
function mel_dl_person($q)
{
    $p = mel_pp_entry($q['tmdb']);
    return array(
        GuiAction::handler_string_id => PLUGIN_OPEN_FOLDER_ACTION_ID,
        GuiAction::plugin_name => MEL_PLUGIN,
        GuiAction::data => array(
            PluginOpenFolderActionData::media_url => "person:{$q['tmdb']}",
            PluginOpenFolderActionData::caption => $p['name'] !== '' ? $p['name'] : '%tr%plugin_caption'));
}

// to=search: the search screen "srch:<id>" of the catalog (view_search.php, mel_srch_open) with the text q if given:
// the search starts at once (mel_srch_launch: the cache, the background job or synchronously with no background);
// without q the empty screen.
/**
 * @param MelDlLink $q
 * @return MelAction
 */
function mel_dl_search($q)
{
    require_once dirname(__FILE__) . '/view_search.php';
    return mel_srch_open($q['q']);
}

// to=tab: the main screen of the catalog at tab $q['tab'], the focus on the tab (as a switch of the tab).
/**
 * @param MelDlLink $q
 * @return MelAction
 */
function mel_dl_tab($q)
{
    return mel_catv_open_act(mel_catv_main_url($q['tab']), '%tr%plugin_caption');
}

// to=mylist, to=continue: the screens "Мой список" and "Продолжить" (view_my_list.php), as Fav 2 and Fav 1 open them.
/**
 * @param MelDlLink $q
 * @return MelAction|null
 */
function mel_dl_mylist($q)
{
    return mel_mlv_open('list', '');
}

/**
 * @param MelDlLink $q
 * @return MelAction|null
 */
function mel_dl_continue($q)
{
    return mel_mlv_open('continue', '');
}

// to=coll: «Коллекция» (mel_cv_open), as its part of the strip opens it; type given - with that type picked, as "Show
// all" of the row "На диске" of a tab.
/**
 * @param MelDlLink $q
 * @return MelAction
 */
function mel_dl_coll($q)
{
    return mel_cv_open('', $q['type']);
}

// to=coll_fr: the screen of the franchise of the collection of TMDB tmdb (mel_cv_fr_of_tmdb), as ENTER on its tile of
// «Коллекция» opens it (mel_cv_fr_open): the caption its name when the collection has it (mel_coll_fr_view on the disk
// alone), else of the plugin. None on the disk - the movies of the franchise of the server; none of them
// either - the screen says so (coll_fr_none).
/**
 * @param MelDlLink $q
 * @return MelAction
 */
function mel_dl_coll_fr($q)
{
    $c = mel_cv_fr_of_tmdb($q['tmdb']);
    return mel_cv_fr_open($c, mel_cv_fr_title(mel_coll_fr_view($c), $c));
}

// to=pick: «Что посмотреть» (mel_pk_open), as its part of the strip opens it (the first way in - the panel «Подобрать»).
/**
 * @param MelDlLink $q
 * @return MelAction
 */
function mel_dl_pick($q)
{
    return mel_pk_open('');
}

// to=folders: the tab "Подборки" (MEL_CATV_FOLDERS), as its part of the strip opens it from the tab "TV"
// (mel_catv_strip_enter): the caption of the plugin.
/**
 * @param MelDlLink $q
 * @return MelAction
 */
function mel_dl_folders($q)
{
    return mel_catv_open_act(MEL_CATV_FOLDERS, '%tr%plugin_caption');
}

// to=folder: the screen of folder fold (MEL_CATV_FOLD<id>), as ENTER on its tile of the tab opens it (mel_fv_fold_act: of
// the copy of the file of the folders, any age). The file not asked: not in the copy, or no copy - the tab "Подборки"
// (to=folders; it asks the file itself, once), logged.
/**
 * @param MelDlLink $q
 * @return MelAction
 */
function mel_dl_folder($q)
{
    require_once dirname(__FILE__) . '/view_folders.php';
    $a = mel_fv_fold_act($q['fold']);
    if ($a)
        return $a;
    mel_log("open: folder {$q['fold']}: none, the tab");
    return mel_dl_folders($q);
}

// to=row: "Show all" (mel_catv_all_open) of row n of tab $q['tab'], counted as the main screen shows them: by the slots
// of the tab (mel_cat_tab_slots of the saved manifest: those turned off or hidden not there), the row "Continue" when it
// has tiles of the tab (mel_cp_items), "Мой список" when the list has titles of it - the screens of all of them of the
// tab (mel_mlv_open of ENTER on their title) -, "На диске" when the library has titles of it (mel_disk_titles) -
// «Коллекция» with the type of the tab picked (mel_cv_open, as its "Show all") -, "На
// TorrServer" when its copy has torrents and not «Без торрентов» (the section, as ENTER on its title), a row of the
// server when the screen shows it (mel_catv_shown_rows: on r24 those with tiles in memory, as the last opening of the
// tab got them). No saved manifest, no such row: null, logged.
/**
 * @param MelDlLink $q
 * @return MelAction|null
 */
function mel_dl_row($q)
{
    $copy = mel_cat_manifest_copy();
    if (!$copy['rows'])
    {
        mel_log('open: row: no saved manifest of the catalog');
        return null;
    }
    $n = intval($q['n']);
    // n is of the rows of the screen, not of the manifest: a row of Melange with tiles above a row of the catalog puts it
    // one further.
    $slots = mel_cat_tab_slots($copy['rows'], Mel::$settings['cat_rows'], $q['tab']);
    $on = array();
    foreach (mel_catv_shown_rows(mel_cat_slot_rows($slots), mel_catv_loading_flag()) as $r)
        $on[$r['key']] = true;
    $list = array();
    foreach ($slots as $s)
    {
        if (!is_string($s))
        {
            if (isset($on[$s['key']]))
                $list[] = $s;
        }
        else if ($s === '@continue' && mel_cp_items(array($q['tab']), 1))
            $list[] = 'continue';
        else if ($s === '@mylist' && mel_mlv_list_cells(array($q['tab']), 1))
            $list[] = 'list';
        else if ($s === '@disk' && mel_disk_titles($q['tab']))
            $list[] = MEL_CV_URL;
        else if ($s === '@torrserver' && mel_tsr_shown_tiles())
            $list[] = MEL_TSL_URL;
    }
    if (!isset($list[$n - 1]))
    {
        mel_log("open: row {$q['tab']} #$n: none, " . count($list) . ' rows on the tab');
        return null;
    }
    $s = $list[$n - 1];
    // "На TorrServer": the section, one of both tabs; its screen reads the list (mel_tsl_view).
    if ($s === MEL_TSL_URL)
    {
        mel_log("open: row {$q['tab']} #$n: " . MEL_TSL_URL);
        return mel_catv_open_act(MEL_TSL_URL, mel_tr(mel_catv_lang(), 'tsl_title'));
    }
    // "На диске": «Коллекция» of the type of the tab.
    if ($s === MEL_CV_URL)
    {
        mel_log("open: row {$q['tab']} #$n: " . MEL_CV_URL);
        return mel_cv_open('', $q['tab']);
    }
    if (is_string($s))
    {
        $kinds = mel_mlv_kinds();
        $url = $kinds[$s]['url'] . ':' . $q['tab'];
        mel_log("open: row {$q['tab']} #$n: $url");
        return mel_catv_open_act($url, mel_tr(mel_catv_lang(), $kinds[$s]['tr']));
    }
    $rid = mel_catv_rid($s);
    mel_log("open: row {$q['tab']} #$n: $rid");
    return mel_catv_all_open("cat_grid:$rid");
}

// to=group: the grid of group grp (MEL_CATV_FGRP<id>), as ENTER on its tile "Show all" of the tab opens it
// (mel_fv_group_act: of the copy of the file of the folders, any age). The file not asked: not in the copy, or no copy -
// the tab "Подборки" (to=folders), logged.
/**
 * @param MelDlLink $q
 * @return MelAction
 */
function mel_dl_group($q)
{
    require_once dirname(__FILE__) . '/view_folders.php';
    $a = mel_fv_group_act($q['grp']);
    if ($a)
        return $a;
    mel_log("open: group {$q['grp']}: none, the tab");
    return mel_dl_folders($q);
}
