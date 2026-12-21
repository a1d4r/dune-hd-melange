<?php
// The AIOStreams config of the settings page (0.35.0): the template
// (aio_template.json, next to this file) and the fields melange owns in a
// config. The rest of a config (manual edits of the user in the web
// settings of AIOStreams) is never touched. Configs are objects
// (json_decode without assoc): an empty {} stays {}, never [] (Zod of the
// server refuses [] for a record such as credentials). Plain PHP 5.3, no
// firmware API, no request of its own: mel_conf_create sends by the function
// of its caller. Shared by the page (cgi/lib/aio_sync.php) and the plugin
// (streams_fetch.php: the migrations; setup_quick.php: the quick setup).

// instanceIds of the JacRed presets of the templates (mel_conf_patch puts
// the chosen JacRed in that of a template): Torznab of AIOStreams (Debrid;
// P2P on the servers of mel_conf_p2p_torznab), Magnetio (P2P elsewhere,
// preset custom).
define('MEL_CONF_PRESET', 'melange');
define('MEL_CONF_MAGNETIO', 'magnetio');
define('MEL_CONF_TEMPLATE', 'aio_template.json');
// The fields of the template P2P over those of aio_template.json.
define('MEL_CONF_TEMPLATE_P2P', 'aio_template_p2p.json');
// Magnetio: its server; the releases it gives, the best seeded (its default: 10).
define('MEL_CONF_MAGNETIO_URL', 'https://magnetio.peterdsp.dev');
define('MEL_CONF_MAGNETIO_LIMIT', 100);
// Comet: its server in the configs on the servers other than MEL_AIO_SERVER_MELANGE (mel_conf_template);
// on that one the template has none, the server gives its own (COMET_URL there), as with Torz.
define('MEL_CONF_COMET_URL', 'https://cometfortheweebs.midnightignite.me');

// A reply of /api/v1/user: 1 MB at most; 20 s a request (POST and PUT took
// about a second). The page and the quick setup of the plugin.
define('MEL_CONF_API_MAX', 1048576);
define('MEL_CONF_API_TIMEOUT', 20);

// The headers of a request to the API of AIOStreams with the body $json (null:
// none) and Basic auth of $auth (array(uuid, password), null none): JSON
// back, no "Expect: 100-continue". The page and the plugin send the same.
/**
 * @param string|null $json
 * @param array{string, string}|null $auth
 * @return list<string>
 */
function mel_conf_api_headers($json, $auth)
{
    $h = array('Accept: application/json', 'Expect:');
    if ($json !== null)
        $h[] = 'Content-Type: application/json';
    if ($auth)
        $h[] = 'Authorization: Basic ' . base64_encode("$auth[0]:$auth[1]");
    return $h;
}

// The address of a request $method to /api/v1/user at $url (that address as
// the caller has it). GET with raw: the config itself, without the parent
// config the server merges in - a PUT of what came back would bake it in; the
// web settings of AIOStreams ask so too.
/**
 * @param string $url
 * @param string $method
 * @return string
 */
function mel_conf_user_url($url, $method)
{
    return $url . ($method === 'GET' ? '?raw=true' : '');
}

// userData of a reply of GET /api/v1/user (as mel_conf_ok takes it) -> the
// config there; null: a failure or no config in it.
/**
 * @param array{int, int, mixed} $r
 * @return object|null
 */
function mel_conf_user_data($r)
{
    return mel_conf_ok($r) && isset($r[2]->data) && is_object($r[2]->data) && isset($r[2]->data->userData) &&
        is_object($r[2]->data->userData) ? $r[2]->data->userData : null;
}

// PHP on Dune is 32-bit and json_decode of 5.3 clamps big integers to
// 2147483647: numbers of 10+ digits (sizes in bytes of the filters) pass
// as strings with this mark ("\u0001big:" in JSON) and come back as they were.
function mel_conf_big_in($m)
{
    return $m[0][0] === '"' ? $m[0] : '"\\u0001big:' . $m[0] . '"';
}

// PCRE of PHP 5.3 has no JIT: a string with ~20 000 escapes overflows the
// stack (SIGSEGV) at the default recursion limit. With this one preg gives
// up (null) long before: such a reply is "not JSON".
define('MEL_CONF_PCRE_DEPTH', 3000);

// JSON text -> objects and arrays (null when not JSON); big numbers marked.
function mel_conf_decode($s)
{
    $old = ini_get('pcre.recursion_limit');
    ini_set('pcre.recursion_limit', MEL_CONF_PCRE_DEPTH);
    $t = preg_replace_callback('/"[^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+"|' .
        '(?<![0-9.eE+\-])-?[0-9]{10,}(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?/', 'mel_conf_big_in', (string) $s);
    ini_set('pcre.recursion_limit', $old);
    return is_string($t) ? json_decode($t) : null;
}

// A value of mel_conf_decode -> JSON text, the big numbers back as numbers.
function mel_conf_encode($v)
{
    return preg_replace('/"\\\\u0001big:(-?[0-9][0-9.eE+\-]*)"/', '$1', json_encode($v));
}

// AIOStreams servers whose JacRed in the template P2P is Torznab of
// AIOStreams, not Magnetio: the fork of melange there makes P2P rows of
// Torznab with no Debrid service (elsewhere the server refuses it: 400).
// The servers of the fork of melange: Torznab in P2P and the tier softMatching
// (mel_conf_template, mel_conf_step_tier). A server added here: the configs
// past the schema 4 do not get the tier - a new step of the migration is needed.
function mel_conf_p2p_torznab()
{
    return array(MEL_AIO_SERVER_MELANGE);
}

// The AIOStreams server $base has Torznab for P2P (one of mel_conf_p2p_torznab).
function mel_conf_has_torznab($base)
{
    return in_array($base, mel_conf_p2p_torznab(), true);
}

// The tier "Не подтверждены" turned on in the config $c, in place: softMatching.enabled
// true. The fork of melange there (mel_conf_p2p_torznab) leaves in, with a mark, the releases its
// checks of the title (the year, the title, the date) removed; elsewhere the field is not sent.
/**
 * @param object $c
 * @return void
 */
function mel_conf_soft_on($c)
{
    mel_conf_obj($c, 'softMatching')->enabled = true;
}

// The template $id (a key of mel_aio_tpls of common.php: the file with only
// its presets, in its order; the title and year matched for its JacRed
// only; one of P2P (aio_tpl_p2p): the fields of MEL_CONF_TEMPLATE_P2P over,
// those of an object into it) for the AIOStreams server $base ('' - none: P2P with Magnetio;
// one of mel_conf_p2p_torznab: P2P with Torznab in the place of Magnetio; the tier
// "Не подтверждены" on, mel_conf_soft_on, in either mode; Comet with MEL_CONF_COMET_URL but on
// MEL_AIO_SERVER_MELANGE) as an object, null when unreadable or no such template. No $base on
// purpose: the template with Magnetio whatever the server (the patch of a
// P2P config made with Magnetio, mel_cgi_aio_sync; mel_conf_tpl_of). Such a
// template has no softMatching: good as the source of a preset only ($tpl_patch
// of mel_cgi_aio_sync), not as a config of the server.
function mel_conf_template($id = 'addons', $base = '')
{
    $tpls = mel_aio_tpls();
    $torznab = mel_conf_has_torznab($base);
    $j = mel_conf_decode(@file_get_contents(dirname(__FILE__) . '/' . MEL_CONF_TEMPLATE));
    if (!is_object($j) || !is_string($id) || !array_key_exists($id, $tpls) || !isset($j->presets) || !is_array($j->presets))
        return null;
    $keep = array();
    foreach ($tpls[$id] as $want)
    {
        $x = mel_conf_find($j->presets, 'instanceId', $torznab && $want === MEL_CONF_MAGNETIO ? MEL_CONF_PRESET : $want);
        if ($x)
            $keep[] = $x;
    }
    $j->presets = $keep;
    foreach (array('titleMatching', 'yearMatching') as $k)
        mel_conf_obj($j, $k)->addons = array(mel_conf_jacred_id($j));
    if ($torznab)
        mel_conf_soft_on($j);
    $x = mel_conf_find($j->presets, 'instanceId', 'comet');
    if ($x && $base !== MEL_AIO_SERVER_MELANGE)
        mel_conf_obj($x, 'options')->url = MEL_CONF_COMET_URL;
    if (mel_tpl_p2p($id))
    {
        $o = mel_conf_decode(@file_get_contents(dirname(__FILE__) . '/' . MEL_CONF_TEMPLATE_P2P));
        if (!is_object($o))
            return null;
        foreach (get_object_vars($o) as $k => $x)
        {
            if (is_object($x) && isset($j->$k) && is_object($j->$k))
            {
                foreach (get_object_vars($x) as $kk => $xx)
                    $j->$k->$kk = $xx;
            }
            else
                $j->$k = $x;
        }
    }
    return $j;
}

// instanceId of the JacRed preset of a template: Magnetio if it has one,
// else Torznab of AIOStreams.
function mel_conf_jacred_id($tpl)
{
    return mel_conf_find($tpl->presets, 'instanceId', MEL_CONF_MAGNETIO) ? MEL_CONF_MAGNETIO : MEL_CONF_PRESET;
}

// The manifest of Magnetio searching the Torznab endpoint $url with the key
// $key ('' none) of JacRed. Its config is "k=v|k=v" in one path segment.
function mel_conf_magnetio($url, $key)
{
    return MEL_CONF_MAGNETIO_URL . '/' . rawurlencode("providers=torznab|torznabUrl=$url" .
        ($key !== '' ? "|torznabKey=$key" : '') . '|limit=' . MEL_CONF_MAGNETIO_LIMIT) . '/manifest.json';
}

// instanceIds of the presets of a config, sorted; null when not a list of
// presets each with a string instanceId.
function mel_conf_preset_ids($c)
{
    if (!is_object($c) || !isset($c->presets) || !is_array($c->presets))
        return null;
    $ids = array();
    foreach ($c->presets as $x)
    {
        if (!is_object($x) || !isset($x->instanceId) || !is_string($x->instanceId))
            return null;
        $ids[] = $x->instanceId;
    }
    sort($ids, SORT_STRING);
    return $ids;
}

// The template of a config as it is on the server (0.40.0; before
// mel_conf_patch, which brings back a removed JacRed preset) in the cell of
// the mode $mode (mel_aio_modes): its set of presets is exactly that of a
// template of that mode -> its id, else 'custom' (one of the other mode
// too: p2p_jacred with Torznab is jacred there). Enabled or not, the order:
// not looked at. P2P: with Magnetio or Torznab, whatever the server (made
// with Magnetio before the server got Torznab: still its template).
function mel_conf_tpl_of($c, $mode)
{
    $ids = mel_conf_preset_ids($c);
    foreach (array_keys(mel_aio_tpls()) as $id)
    {
        if (mel_tpl_p2p($id) !== ($mode === MEL_MODE_P2P))
            continue;
        foreach (array_merge(array(''), mel_conf_p2p_torznab()) as $base)
        {
            if ($ids !== null && $ids === mel_conf_preset_ids(mel_conf_template($id, $base)))
                return $id;
        }
    }
    return 'custom';
}

// Torznab endpoint of a JacRed base (no trailing slash).
function mel_conf_torznab($base)
{
    return "$base/api/v2.0/indexers/all/results/torznab/api";
}

function mel_conf_copy($o)
{
    return json_decode(json_encode($o));
}

// $o->$k as an object, made one if it is not.
function mel_conf_obj($o, $k)
{
    if (!isset($o->$k) || !is_object($o->$k))
        $o->$k = new stdClass();
    return $o->$k;
}

// The item of the list $list with $field === $id, or null.
function mel_conf_find($list, $field, $id)
{
    foreach ($list as $x)
    {
        if (is_object($x) && isset($x->$field) && $x->$field === $id)
            return $x;
    }
    return null;
}

// A non-empty string at $o->$k.
function mel_conf_str($o, $k)
{
    return isset($o->$k) && is_string($o->$k) && $o->$k !== '';
}

// The config has a service turned on with a credential (ours or set by hand
// in the web settings): without one the server refuses it (Torznab).
function mel_conf_has_debrid($c)
{
    foreach (isset($c->services) && is_array($c->services) ? $c->services : array() as $svc)
    {
        if (!is_object($svc) || !isset($svc->enabled) || $svc->enabled !== true || !isset($svc->credentials) ||
            !is_object($svc->credentials))
            continue;
        foreach (get_object_vars($svc->credentials) as $v)
        {
            if (is_string($v) && $v !== '')
                return true;
        }
    }
    return false;
}

// The services of Debrid of melange in a config: the key of mel_conf_params => the id of the service.
function mel_conf_svcs()
{
    return array('rd' => 'realdebrid', 'tb' => 'torbox');
}

// The key of the service $k (rd, tb: mel_conf_svcs) in the config $c as mel_conf_patch puts it: its apiKey, the
// service turned on; '' none.
function mel_conf_svc_key($c, $k)
{
    $svcs = mel_conf_svcs();
    $svc = isset($c->services) && is_array($c->services) ? mel_conf_find($c->services, 'id', $svcs[$k]) : null;
    return $svc && isset($svc->enabled) && $svc->enabled === true && isset($svc->credentials->apiKey) &&
        is_string($svc->credentials->apiKey) ? $svc->credentials->apiKey : '';
}

// The JacRed preset $pr of the instanceId $jid gets the chosen JacRed $p (jr_url, jr_key): Torznab its api, Magnetio
// its manifest.
function mel_conf_jacred_put($pr, $jid, $p)
{
    if ($jid === MEL_CONF_MAGNETIO)
        mel_conf_obj($pr, 'options')->manifestUrl = mel_conf_magnetio($p['jr_url'], $p['jr_key']);
    else
    {
        $api = mel_conf_obj(mel_conf_obj($pr, 'options'), 'api');
        $api->url = $p['jr_url'];
        if ($p['jr_key'] !== '')
            $api->apiKey = $p['jr_key'];
        else
            unset($api->apiKey);
    }
}

// Our fields of the config $c (the template or userData of GET), changed in
// place; $tpl: the template (its JacRed preset, back from it). $p: rd, tb - the
// keys ('' none); jr_url, jr_key - the Torznab endpoint and key ('' none) of
// the chosen JacRed, put in the JacRed preset of $tpl (Torznab: its api;
// Magnetio: its manifest) and, in P2P, in the other JacRed preset present too;
// tmdb_key - the key to send ('' none); tmdb_server - the
// server has TMDB of its own; tmdb_prev - TMDB at the last change (null:
// a new config); set - of rd, tb, tmdb those melange put in the config; p2p -
// the mode P2P. A
// key of melange is put (and marked); none -> the field is cleared only if
// melange put it, else left as the user set it in the web settings.
// -> array(whether the config has TMDB now, set now).
function mel_conf_patch($c, $tpl, $p)
{
    $set = array();
    if (!isset($c->services) || !is_array($c->services))
        $c->services = array();
    foreach (mel_conf_svcs() as $k => $id)
    {
        $key = $p[$k];
        $svc = mel_conf_find($c->services, 'id', $id);
        if ($key !== '')
        {
            if (!$svc)
                $c->services[] = $svc = (object) array('id' => $id);
            $svc->enabled = true;
            mel_conf_obj($svc, 'credentials')->apiKey = $key;
            $set[] = $k;
        }
        elseif ($svc && in_array($k, $p['set'], true))
        {
            $svc->enabled = false;
            $svc->credentials = new stdClass();
        }
    }
    if (!isset($c->presets) || !is_array($c->presets))
        $c->presets = array();
    $jid = mel_conf_jacred_id($tpl);
    $pr = mel_conf_find($c->presets, 'instanceId', $jid);
    if (!$pr)
    {
        // Deleted in the web settings: back from the template, with its id
        // in the matching (the server dropped it from there).
        $c->presets[] = $pr = mel_conf_copy(mel_conf_find($tpl->presets, 'instanceId', $jid));
        foreach (array('titleMatching', 'yearMatching') as $k)
        {
            $m = mel_conf_obj($c, $k);
            if (!isset($m->addons) || !is_array($m->addons))
                $m->addons = array();
            if (!in_array($jid, $m->addons, true))
                $m->addons[] = $jid;
        }
    }
    mel_conf_jacred_put($pr, $jid, $p);
    // P2P: a config edited by hand may have both JacRed presets (Magnetio and Torznab) - both get the chosen one.
    if (!empty($p['p2p']))
    {
        foreach (array(MEL_CONF_MAGNETIO, MEL_CONF_PRESET) as $id)
        {
            $x = $id !== $jid ? mel_conf_find($c->presets, 'instanceId', $id) : null;
            if ($x)
                mel_conf_jacred_put($x, $id, $p);
        }
    }
    if ($p['tmdb_key'] !== '')
    {
        $c->tmdbApiKey = $p['tmdb_key'];
        $set[] = 'tmdb';
    }
    elseif (in_array('tmdb', $p['set'], true))
        unset($c->tmdbApiKey);
    // As the server checks it: a key or a token in the config (ours or by
    // hand), or its own.
    $now = $p['tmdb_server'] || mel_conf_str($c, 'tmdbApiKey') || mel_conf_str($c, 'tmdbAccessToken');
    // Matching without TMDB: 400. Turned on once when TMDB comes.
    if (!$now || $p['tmdb_prev'] === false)
    {
        mel_conf_obj($c, 'titleMatching')->enabled = $now;
        mel_conf_obj($c, 'yearMatching')->enabled = $now;
    }
    return array($now, $set);
}

// --- Migrations (0.60.0): a change of the template applied once to a config
// made before it - by the plugin before the streams of the config are asked
// (mel_conf_migrate) and by "Сохранить" (mel_cgi_aio_sync, before
// mel_conf_patch). The schema a config is at: data_dir/aio_conf_mig, not
// settings.json (a write there moves saved_at; an import would bring old marks).
define('MEL_CONF_SCHEMA', 5);
define('MEL_CONF_MIG_FILE', 'aio_conf_mig');

// The migrations by the schema each brings a config to: the names of the steps,
// mel_conf_step_<name> - a function of userData of GET, changed in place, and the
// server of the config (as mel_conf_template takes it) -> it changed. Each looks at
// the value itself, so a second run changes nothing.
// The plugin (mel_conf_migrate) does not update conf['tpl'] of settings.json: a step
// that changes the set of presets gets its tpl only at "Сохранить". A released step
// is never removed or renumbered: the marks in data_dir/aio_conf_mig refer to its number.
/**
 * @return array<int, string>
 */
function mel_conf_migrations()
{
    return array(1 => 'dedup', 2 => 'both', 3 => 'library', 4 => 'tier', 5 => 'comet');
}

// 1 (0.56.0): a copy of a cached file per service (one service: the same as
// single_result) - the old value of the template; after it single_result is
// one set by hand.
/**
 * @param object $u
 * @return bool
 */
function mel_conf_step_dedup($u)
{
    if (!isset($u->deduplicator) || !is_object($u->deduplicator) || !isset($u->deduplicator->cached) ||
        $u->deduplicator->cached !== 'single_result')
        return false;
    $u->deduplicator->cached = 'per_service';
    return true;
}

// A preset of the template $x with instanceId $id, type $type, its options an object -> its options; else null.
/**
 * @param mixed $x
 * @param string $id
 * @param string $type
 * @return object|null
 */
function mel_conf_preset_opts($x, $id, $type)
{
    return is_object($x) && isset($x->instanceId, $x->type, $x->options) && $x->instanceId === $id &&
        $x->type === $type && is_object($x->options) ? $x->options : null;
}

// 2 (0.60.0): Torznab of JacRed (the preset melange) searches by the titles and
// by IMDb (both) - query was the old value of the template; another one (auto,
// both) is left as it is. Magnetio and the other presets: not touched.
/**
 * @param object $u
 * @return bool
 */
function mel_conf_step_both($u)
{
    $ch = false;
    foreach (isset($u->presets) && is_array($u->presets) ? $u->presets : array() as $x)
    {
        $o = mel_conf_preset_opts($x, MEL_CONF_PRESET, 'torznab');
        if ($o !== null && isset($o->searchMode) && $o->searchMode === 'query')
        {
            $o->searchMode = 'both';
            $ch = true;
        }
    }
    return $ch;
}

// 3 (0.65.1): no key library (in the library of the Debrid service) desc in the
// global sorting - the old template had it over cached, so a release a failed try
// had added to the service rose to the top of the next lists. Only that value of
// the template: library asc or in another list of sortCriteria is one set by hand.
// A library desc in global set by hand is not told from the template's and goes as
// well - accepted, as with query in the step 2.
/**
 * @param object $u
 * @return bool
 */
function mel_conf_step_library($u)
{
    if (!isset($u->sortCriteria) || !is_object($u->sortCriteria) || !isset($u->sortCriteria->global) ||
        !is_array($u->sortCriteria->global))
        return false;
    $l = $u->sortCriteria->global;
    $keep = array();
    foreach ($l as $x)
    {
        if (!is_object($x) || !isset($x->key, $x->direction) || $x->key !== 'library' || $x->direction !== 'desc')
            $keep[] = $x;
    }
    if (count($keep) === count($l))
        return false;
    $u->sortCriteria->global = $keep;
    return true;
}

// 4: the tier "Не подтверждены" on (mel_conf_soft_on), as in the template now, on a
// server of mel_conf_p2p_torznab only; P2P and Debrid alike. softMatching there already (enabled
// false too: turned off by hand; not an object) is not touched.
/**
 * @param object $u
 * @param array{base: string, mode: string} $ctx
 * @return bool
 */
function mel_conf_step_tier($u, $ctx)
{
    if (!mel_conf_has_torznab($ctx['base']) || (isset($u->softMatching) &&
        (!is_object($u->softMatching) || property_exists($u->softMatching, 'enabled'))))
        return false;
    mel_conf_soft_on($u);
    return true;
}

// 5: no address of Comet (instanceId comet) on MEL_AIO_SERVER_MELANGE only - the server gives its own
// (COMET_URL there), as with Torz. Only the old address of the template (a trailing slash or not); another
// one set by hand stays. Elsewhere the template keeps the address (mel_conf_template).
/**
 * @param object $u
 * @param array{base: string, mode: string} $ctx
 * @return bool
 */
function mel_conf_step_comet($u, $ctx)
{
    if ($ctx['base'] !== MEL_AIO_SERVER_MELANGE)
        return false;
    $ch = false;
    foreach (isset($u->presets) && is_array($u->presets) ? $u->presets : array() as $x)
    {
        $o = mel_conf_preset_opts($x, 'comet', 'comet');
        if ($o !== null && isset($o->url) && is_string($o->url) &&
            // The address of the template before this migration; frozen, not to follow MEL_CONF_COMET_URL.
            rtrim($o->url, '/') === 'https://cometfortheweebs.midnightignite.me')
        {
            unset($o->url);
            $ch = true;
        }
    }
    return $ch;
}

// The migrations after the schema $from applied to $u in place (a config of
// the server $ctx['base'] in the mode $ctx['mode']; one context for every step)
// -> the names of those that changed it (as mel_conf_migrations names them),
// none: $u as it was.
/**
 * @param object $u
 * @param int $from
 * @param array{base: string, mode: string} $ctx
 * @return list<string>
 */
function mel_conf_migrate_apply($u, $from, $ctx)
{
    $done = array();
    foreach (mel_conf_migrations() as $n => $name)
    {
        if ($n > $from && call_user_func('mel_conf_step_' . $name, $u, $ctx))
            $done[] = $name;
    }
    return $done;
}

// The key of the config $uuid in data_dir/aio_conf_mig: the uuid is never written there.
/**
 * @param string $uuid
 * @return string
 */
function mel_conf_mig_key($uuid)
{
    return substr(sha1($uuid), 0, 16);
}

// data_dir/aio_conf_mig of the directory $dir -> key (mel_conf_mig_key) =>
// schema; none or unreadable: array() (every config at 0).
/**
 * @param string $dir
 * @return array<int|string, int>
 */
function mel_conf_mig_read($dir)
{
    $f = "$dir/" . MEL_CONF_MIG_FILE;
    $j = $dir !== '' && is_file($f) ? json_decode((string) file_get_contents($f, false, null, 0, 65536), true) : null;
    $m = array();
    foreach (is_array($j) ? $j : array() as $k => $v)
    {
        if (preg_match('/^[0-9a-f]{16}\z/', (string) $k) && is_int($v) && $v >= 0)
            $m[$k] = $v;
    }
    return $m;
}

// The schema of the config $uuid by the marks $m (mel_conf_mig_read); 0: none
// (made before 0.60.0, or the mark lost: its migrations run, they change nothing twice).
/**
 * @param array<int|string, int> $m
 * @param string $uuid
 * @return int
 */
function mel_conf_mig_of($m, $uuid)
{
    $k = mel_conf_mig_key($uuid);
    return isset($m[$k]) ? $m[$k] : 0;
}

// The text of data_dir/aio_conf_mig: the marks $m with the config $uuid at the
// schema $n; the marks of configs no longer in the settings $s (mel_settings_read:
// the cells, the profiles) left out.
/**
 * @param array<int|string, int> $m
 * @param string $uuid
 * @param int $n
 * @param MelSettings $s
 * @return string
 */
function mel_conf_mig_json($m, $uuid, $n, $s)
{
    $keep = array(mel_conf_mig_key($uuid) => true);
    foreach ($s['aio_confs'] as $cells)
    {
        foreach ($cells as $c)
            $keep[mel_conf_mig_key($c['uuid'])] = true;
    }
    foreach ($s['profiles'] as $p)
    {
        if (!empty($p['conf']))
            $keep[mel_conf_mig_key($p['conf']['uuid'])] = true;
    }
    $m[mel_conf_mig_key($uuid)] = $n;
    return json_encode(array_intersect_key($m, $keep));
}

// A reply of the API (as mel_conf_ok takes it) for the log: "HTTP 200" or
// "curl 28", the error code of AIOStreams after it, then its message in quotes
// (mel_reply_for_log; $mask: the mask of the secrets of the caller, a function
// name; null: none).
/**
 * @param array{int, int, mixed} $r
 * @param string|null $mask
 * @return string
 */
function mel_conf_mig_res($r, $mask)
{
    list($ec, $msg) = mel_conf_err($r[2]);
    if ($msg !== '')
        $msg = ' "' . mel_reply_for_log($msg, $mask) . '"';
    return ($r[0] ? "curl $r[0]" : "HTTP $r[1]") . ($ec !== '' ? " $ec" : '') . $msg;
}

// A failed request of the migrations -> 'stop' (not until a reboot): a 4xx but
// 429 - 401, 400 USER_INVALID_DETAILS of GET (the config gone there or its
// password changed: "Сохранить" deals with it), 400 USER_INVALID_CONFIG of PUT;
// else 'retry' (later): no connection, a timeout, 429, 5xx, a reply not of AIOStreams.
/**
 * @param array{int, int, mixed} $r
 * @return string
 */
function mel_conf_mig_class($r)
{
    return !$r[0] && $r[1] >= 400 && $r[1] < 500 && $r[1] !== 429 ? 'stop' : 'retry';
}

// The migrations of the config $conf (MelConf) of the server $base in the mode
// $mode, after the schema $from: GET ?raw=true by $req (the request of the
// caller, as mel_conf_create takes it), mel_conf_migrate_apply, PUT only when
// one of them changed the config (none of our other fields: the keys and
// JacRed go by "Сохранить"). A config of Debrid with no Debrid service there:
// no PUT (the server refuses it). -> array('done' (at MEL_CONF_SCHEMA now) |
// 'retry' | 'stop' (mel_conf_mig_class), the line for the log: no login or
// password; the message of the server only through mel_mask_reply and $mask
// (mel_conf_mig_res)).
/**
 * @param string $base
 * @param string $mode
 * @param MelConf $conf
 * @param int $from
 * @param string $req
 * @param string|null $mask
 * @return array{string, string}
 */
function mel_conf_migrate($base, $mode, $conf, $from, $req, $mask)
{
    $auth = array($conf['uuid'], $conf['pass']);
    $r = call_user_func($req, $base, 'GET', null, $auth);
    $u = mel_conf_user_data($r);
    $line = 'get ' . mel_conf_mig_res($r, $mask);
    if (!$u)
        return array(mel_conf_mig_class($r), $line);
    $done = mel_conf_migrate_apply($u, $from, array('base' => $base, 'mode' => $mode));
    if (!$done)
        return array('done', "$line, nothing to change");
    $line .= ', ' . implode(', ', $done);
    if ($mode !== MEL_MODE_P2P && !mel_conf_has_debrid($u))
        return array('stop', "$line, no Debrid service there, not put");
    $r = call_user_func($req, $base, 'PUT', mel_conf_encode((object) array('config' => $u)), $auth);
    return array(mel_conf_ok($r) ? 'done' : mel_conf_mig_class($r), "$line, put " . mel_conf_mig_res($r, $mask));
}

// The fields of mel_conf_patch from the settings $s (mel_settings_read of
// common.php) for the config of the chosen server (of the list or the own
// one) in the mode aio_mode; $conf: that config of aio_confs, null for a new
// one; $tmdbs: the server has TMDB of its own (null: as the list says;
// /status of the own server). The key of TMDB as mel_tmdb_sent(); the
// Debrid keys: none in the mode P2P; p2p: the mode P2P (both JacRed presets of
// a config get the chosen one).
function mel_conf_params($s, $conf, $tmdbs = null)
{
    $servers = mel_aio_servers();
    $base = mel_settings_base($s);
    $jr = mel_jacred_list($s);
    $p2p = $s['aio_mode'] === MEL_MODE_P2P;
    return array('rd' => $p2p ? '' : $s['rd_key'], 'tb' => $p2p ? '' : $s['tb_key'], 'jr_url' => mel_conf_torznab($jr[0]['base']),
        'jr_key' => $jr[0]['key'], 'tmdb_key' => mel_tmdb_sent($base, $s['tmdb_key']),
        'tmdb_server' => $tmdbs !== null ? $tmdbs : !empty($servers[$base]), 'tmdb_prev' => $conf ? $conf['tmdb'] : null,
        'set' => $conf ? $conf['set'] : array(), 'p2p' => $p2p);
}

// The error of a refused request of the API (the reply by mel_conf_decode) ->
// array(its code of AIOStreams or '', its message: control bytes gone,
// trimmed; '' when none or not UTF-8 - a lone surrogate of JSON). Logged
// only through mel_mask_reply.
function mel_conf_err($j)
{
    $e = is_object($j) && isset($j->error) && is_object($j->error) ? $j->error : null;
    $ec = $e && isset($e->code) && is_string($e->code) && preg_match('/^[A-Z0-9_]{1,40}\z/', $e->code) ? $e->code : '';
    $msg = $e && isset($e->message) && is_string($e->message) ? trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $e->message)) : '';
    return array($ec, preg_match('//u', $msg) ? $msg : '');
}

// A reply of the API - array(curl errno, HTTP code, mel_conf_decode of the
// body or null) - is a success of AIOStreams: 2xx, success true.
function mel_conf_ok($r)
{
    return !$r[0] && $r[1] >= 200 && $r[1] < 300 && is_object($r[2]) && isset($r[2]->success) && $r[2]->success === true;
}

// A new config by the settings $s (mel_settings_read) on their server
// (mel_settings_base) in their mode: the template mel_settings_tpl with our
// fields (mel_conf_params; $tmdbs as there), POST /api/v1/user with the
// password $pass (24 hex) by $req, the request of the caller: ($base,
// $method, $json, $auth) -> a reply as mel_conf_ok takes it (the page:
// mel_cgi_aio_req; the plugin: mel_user_req). Nothing written. -> array(the
// config for aio_confs[$base][aio_mode] (mel_aio_conf) or null, the reply;
// null: no template, no request).
function mel_conf_create($s, $tmdbs, $pass, $req)
{
    $base = mel_settings_base($s);
    $id = mel_settings_tpl($s);
    $tpl = mel_conf_template($id, $base);
    $c = mel_conf_template($id, $base);
    if (!$tpl || !$c)
        return array(null, null);
    list($tmdb, $set) = mel_conf_patch($c, $tpl, mel_conf_params($s, null, $tmdbs));
    $r = call_user_func($req, $base, 'POST', mel_conf_encode((object) array('config' => $c, 'password' => $pass)), null);
    $d = mel_conf_ok($r) && isset($r[2]->data) && is_object($r[2]->data) ? $r[2]->data : null;
    $uuid = $d && isset($d->uuid) && is_string($d->uuid) ? $d->uuid : '';
    $enc = $d && isset($d->encryptedPassword) && is_string($d->encryptedPassword) &&
        preg_match('/^[A-Za-z0-9._~%=+\-]{1,1500}\z/', $d->encryptedPassword) ? $d->encryptedPassword : '';
    $new = $enc !== '' ? mel_aio_conf($base, array('uuid' => $uuid, 'pass' => $pass,
        'manifest' => "$base/stremio/$uuid/$enc/manifest.json", 'tmdb' => $tmdb, 'set' => $set, 'tpl' => $id), $s['aio_mode']) : null;
    return array($new, $r);
}
