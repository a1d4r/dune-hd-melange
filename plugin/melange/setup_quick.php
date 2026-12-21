<?php
// "Quick setup: torrents" (0.51.0) of the settings screen (mel_setup_press of view_setup.php) and of the window
// "No config" of play_action (card=1, mel_setup_input): the config of AIOStreams of the mode "Торренты" on the
// server of Melange, its profile in settings.json, the reply when done. Required by main.php after view_setup.php
// (mel_setup_now, mel_setup_rand_hex). PHP 5.3.6, firmware API only; types (MelSettings, MelConf):
// phpstan-types.neon.

// The config of AIOStreams the quick setup makes (mel_conf_create; its request:
// mel_user_req of http_client.php): shared with the settings page. Plain PHP, no firmware API.
require_once dirname(__FILE__) . '/cgi/aio_conf.php';

// The quick setup failed by the reply $r of mel_conf_create (null: no
// template in the plugin) -> its error; the message of the server is shown
// (its URLs to their hosts: mel_short_urls), logged only through
// mel_reply_for_log ("..." after a cut one).
/**
 * @param array{int, int, mixed}|null $r
 * @return array<string, mixed>
 */
function mel_quick_fail($r)
{
    if (!$r)
        return mel_error('err_quick_server', 'no template in the plugin');
    list($e, $code, $j) = $r;
    list($ec, $msg) = mel_conf_err($j);
    if ($ec !== '')
        mel_log("setup: quick: $ec");
    if ($e)
        return mel_error('err_quick_net', $e > 0 ? "curl $e" : '');
    if ($code === 429)
        return mel_error('err_quick_limit');
    // Logged as it came: a secret with a leading "%" whole for the mask.
    $say = mel_no_tr_key($msg);
    if ($say === '')
        return mel_error('err_quick_server', "HTTP $code");
    mel_log('error: err_quick_server (' . mel_reply_for_log($msg, 'mel_mask', '...') . ')');
    return mel_error('err_quick_server', mel_short_urls($say), false, false);
}

// The mode "Торренты" on the server of Melange, as the page saves it (the
// answer "Торренты" of "Где брать фильмы", the server of the list), the
// template of P2P by default (not that of the main source); the rest of $s as
// it is (the JacRed of the top - of the main source; the Debrid keys,
// no_torrents - in this mode only kept).
/**
 * @param MelSettings $s
 * @return MelSettings
 */
function mel_quick_settings($s)
{
    $d = mel_settings_parse(array());
    $s['aio_tpl_p2p'] = $d['aio_tpl_p2p'];
    $s['source'] = 'made';
    $s['aio_server'] = MEL_AIO_SERVER_MELANGE;
    $s['aio_mode'] = MEL_MODE_P2P;
    return $s;
}

// The profile of the quick setup in the settings $s (v2, spec §2.10): Торренты on the server of Melange - its index,
// -1 none.
/**
 * @param MelSettings $s
 * @return int
 */
function mel_quick_profile($s)
{
    foreach ($s['profiles'] as $i => $p)
    {
        if (isset($p['base']) && $p['base'] === MEL_AIO_SERVER_MELANGE && $p['mode'] === MEL_MODE_P2P)
            return $i;
    }
    return -1;
}

// The settings $s with the config $conf of the quick setup in its profile (mel_quick_profile; v2, spec §2.10): one
// without a config gets it; none - a new one at the end of those of releases, named by its kind
// (mel_profile_word, mel_profile_free_name), of the settings of mel_quick_settings (the template of P2P, the JacRed,
// the keys of the top). It is the main one when there is none or the main one is not ready. -> array(the settings,
// '') or array(null, the key of the error: src_full - the profiles full).
/**
 * @param MelSettings $s
 * @param MelConf $conf
 * @return array{0: MelSettings|null, 1: string}
 */
function mel_quick_put($s, $conf)
{
    $k = mel_quick_profile($s);
    if ($k >= 0 && !$s['profiles'][$k]['conf'])
        $s['profiles'][$k]['conf'] = $conf;
    if ($k < 0)
    {
        $q = mel_quick_settings($s);
        $p = mel_profile_ok(array('name' => mel_profile_free_name($s, mel_profile_word('p2p')),
            'base' => MEL_AIO_SERVER_MELANGE, 'mode' => MEL_MODE_P2P, 'tpl' => $q['aio_tpl_p2p'], 'jacred' => $s['jacred'],
            'jacred_own_url' => $s['jacred_own_url'], 'jacred_own_key' => $s['jacred_own_key'], 'conf' => $conf), $s);
        if (!$p || count($s['profiles']) >= MEL_PROFILES_MAX)
            return array(null, 'src_full');
        $p['id'] = mel_profile_new_id($s, $p['name']);
        list($s, $k) = mel_profile_add($s, $p);
    }
    $m = mel_profile_main($s);
    if ($m < 0 || !mel_profile_ready($s['profiles'][$m]))
        $s['src_main'] = $s['profiles'][$k]['id'];
    return array($s, '');
}

// "Quick setup: torrents" (0.51.0) of the settings screen ($p['u']: its media_url;
// $raw: the sel_state of the shell) and of the window "No config" of play_action ($p['card'],
// $p['lang']: the language of the card). TorrServer is asked first
// (mel_ts_alive): none is no stop, the catalog and search work without it -
// said after (TorrServe Silo there: said so). The config of its profile (mel_quick_profile; none - the one of
// the cell of the server of Melange in P2P no other profile has; none - made by
// mel_conf_create with the settings of mel_quick_settings). settings.json is
// written only after it, read again just before (as the page), the profile in
// it (mel_quick_put); a failure, a file not read too, writes nothing. Then
// mel_quick_done. On the settings screen a source ready in the settings read again (saved on the page while the
// server answered) - nothing written, the screen brought to them, as before the request (mel_setup_press); the
// window of a card adds its profile all the same.
/**
 * @param array<string, string> $p
 * @param mixed $raw
 * @return array<string, mixed>|null
 */
function mel_setup_quick($p, $raw = null)
{
    $dir = mel_data_dir();
    if ($dir === '' || !is_dir($dir))
        return mel_error('err_setup_dir');
    // A file there not read (mel_settings_load logged why): not overwritten with the defaults.
    $s = mel_settings_read($dir, $why);
    if ($why !== '')
        return mel_error('err_quick_read');
    $ts = mel_ts_alive($silo);
    $k = mel_quick_profile($s);
    $conf = $k >= 0 ? $s['profiles'][$k]['conf'] : null;
    $cell = mel_settings_conf(mel_quick_settings($s));
    if (!$conf && $cell && !mel_profile_held($s, $cell))
        $conf = $cell;
    $made = !$conf;
    if ($conf)
        mel_log('setup: quick: a config of P2P there, no request');
    else
    {
        if ($k < 0 && count($s['profiles']) >= MEL_PROFILES_MAX)
        {
            mel_log('setup: quick: the profiles full, no request');
            return mel_error('src_full');
        }
        $pass = substr(mel_setup_rand_hex(), 0, 24);
        if ($pass === '')
        {
            mel_log('setup: quick: no source of random bytes');
            return mel_error('err_setup_write');
        }
        $t = microtime(true);
        list($conf, $r) = mel_conf_create(mel_quick_settings($s), null, $pass, 'mel_user_req');
        mel_log(sprintf('setup: quick: create: %s%s, %.2f s', !$r ? 'no template' : ($r[0] ? "curl $r[0]" : "HTTP $r[1]"),
            $conf ? ', made' : '', microtime(true) - $t));
        if (!$conf)
            return mel_quick_fail($r);
    }
    // Read again: the page may have saved while the server answered; a file
    // not read then is not overwritten with the defaults either.
    $s = mel_settings_read($dir, $why);
    if ($why !== '')
    {
        mel_log("setup: quick: settings.json $why, not written");
        return mel_error('err_quick_read');
    }
    $state = mel_sources_state($s);
    if (!isset($p['card']) && $state['ready'])
    {
        mel_log('setup: quick: a source is ready by now, nothing written');
        return mel_setup_now(isset($p['u']) ? $p['u'] : '', $raw);
    }
    list($s, $err) = mel_quick_put($s, $conf);
    if (!$s)
    {
        mel_log('setup: quick: the profiles full, not written');
        return mel_error($err);
    }
    if (!mel_settings_write($s))
    {
        mel_log('setup: quick: settings.json not written');
        return mel_error('err_quick_write');
    }
    // Made by the template now: no migration to run.
    if ($made && !mel_mig_mark($conf['uuid'], $s))
        mel_log('setup: quick: the migration mark not written');
    $k = mel_quick_profile($s);
    mel_log('setup: quick: saved' . ($ts ? '' : ($silo ? ', TorrServe Silo' : ', TorrServer does not answer')) .
        ', profile ' . mel_profile_tag($k, $s['profiles'][$k]) .
        ($s['profiles'][$k]['id'] === $s['src_main'] ? ', the main one' : ''));
    // The screen of the catalog under it is read by this operation too.
    mel_settings_load();
    return mel_quick_done($p, $ts, $silo, $raw);
}

// What the quick setup ($p, $raw of mel_setup_quick) shows when done; $ts:
// TorrServer answered; $silo: TorrServe Silo did (its text, ts_err_silo, in
// place of quick_no_ts). The window of a card: set up, play again (TorrServe
// first, if none). The settings screen: brought to the new settings at once (mel_setup_now: in place, on a first
// run the catalog); no TorrServer - a dialog first, in the language of the Dune, that after its close (setup_refresh).
/**
 * @param array<string, string> $p
 * @param bool $ts
 * @param bool $silo
 * @param mixed $raw
 * @return array<string, mixed>|null
 */
function mel_quick_done($p, $ts, $silo, $raw = null)
{
    $card = isset($p['card']);
    $lang = $card && isset($p['lang']) ? $p['lang'] : mel_catv_lang();
    $lines = $ts ? array() : mel_dialog_lines(mel_tr($lang, $silo ? 'ts_err_silo' : 'quick_no_ts'));
    if ($card)
        return mel_dialog(mel_tr($lang, 'quick_done'), array_merge($lines, mel_dialog_lines(mel_tr($lang, 'quick_again'))),
            array(mel_tr($lang, 'close') => mel_close_and(null)));
    $url = isset($p['u']) ? $p['u'] : '';
    if ($ts)
        return mel_setup_now($url, $raw);
    // Close or Back of the dialog of ours over the settings screen (mel_dlg_of: set up, with a warning): the screen
    // brought to the new settings after its close. The window of the shell (the dialog of ours not opened): its Close
    // the same, after its Back the next tick of the screen does it.
    $title = mel_tr($lang, 'quick_done');
    $after = mel_input('setup_refresh', array('u' => $url));
    $close = mel_tr($lang, 'close');
    return mel_msg_say(mel_dialog($title, $lines, array($close => mel_close_and($after))), $title,
        mel_tr($lang, $silo ? 'ts_err_silo' : 'quick_no_ts'), $close, 'warn', $after);
}
