<?php
// The files of the plugin in data_dir and tmp_dir: their signatures, the files of one word, settings.json read (logged)
// and written, the token of the settings page (web_token), the leftovers of the writes, the QR pictures, the sort of
// the lists (list_sort) and the main Debrid (debrid_main). Required by main.php after cgi/aio_conf.php. PHP 5.3.6,
// the firmware API only in the bodies of the functions.

// '' when the shell gave no data_dir_path (SDK: an STB without storage).
function mel_data_dir()
{
    return isset(DuneSystem::$properties['data_dir_path']) ? strval(DuneSystem::$properties['data_dir_path']) : '';
}

// 'ino:mtime:size' of the file $name of data_dir, '' when there is none. A new file renamed
// over it has a new inode even within the same second.
/**
 * @param string $name
 * @return string
 */
function mel_file_sig($name)
{
    $f = mel_data_dir() . '/' . $name;
    clearstatcache();
    $s = mel_data_dir() !== '' && is_file($f) ? stat($f) : false;
    return $s === false ? '' : $s['ino'] . ':' . $s['mtime'] . ':' . $s['size'];
}

// mel_file_sig of settings.json: the page renames a new file over it.
function mel_settings_sig()
{
    return mel_file_sig(MEL_SETTINGS_FILE);
}

// One word kept in data_dir/$name (MEL_TRIM): '' when there is no file or no data_dir.
/**
 * @param string $name
 * @return string
 */
function mel_data_word($name)
{
    $f = mel_data_dir() . '/' . $name;
    return mel_data_dir() !== '' && is_file($f) ?
        trim((string) @file_get_contents($f, false, null, 0, 16), MEL_TRIM) : '';
}

// The word $word kept in data_dir/$name atomically (mel_write_file); false - not kept (the caller logs it).
/**
 * @param string $name
 * @param string $word
 * @return bool
 */
function mel_data_put($name, $word)
{
    return mel_data_dir() !== '' && mel_write_file(mel_data_dir() . '/' . $name, $word);
}

// mel_settings_read of data_dir; why settings.json was not read goes to the
// log when it or the file changes (it is read at every operation of the plugin, mel_settings_load).
/**
 * @return MelSettings
 */
function mel_settings_read_logged()
{
    $s = mel_settings_read(mel_data_dir(), $why);
    $key = $why !== '' ? $why . ' ' . mel_settings_sig() : '';
    if ($key !== Mel::$settings_why_key && $why !== '')
        mel_log("settings: settings.json $why");
    Mel::$settings_why_key = $key;
    // Once per file: the migration of a file of before v2 with the profiles full (spec v2 §4 p. 2).
    $lost = $s['mig_lost'] ? implode(', ', $s['mig_lost']) . ' ' . mel_settings_sig() : '';
    if ($lost !== '' && $lost !== Mel::$settings_lost_key)
        mel_log('settings: of before v2, ' . MEL_PROFILES_MAX . ' profiles already: no profile of ' . implode(', ', $s['mig_lost']));
    Mel::$settings_lost_key = $lost;
    mel_token_fix(strpos($why, 'not readable') === 0);
    return $s;
}

// The token in web_token, the file only read: '' when there is none, it is a symlink, not readable or not valid.
/**
 * @return string
 */
function mel_token_read()
{
    $f = mel_data_dir() . '/' . MEL_TOKEN_FILE;
    clearstatcache();
    if (mel_data_dir() === '' || is_link($f) || !is_file($f) || !is_readable($f))
        return '';
    $t = trim((string) file_get_contents($f, false, null, 0, 64));
    return mel_token_ok($t) ? $t : '';
}

// The token in web_token, the file written anew with it: a new file is of
// php_server, and the page gives settings.json to the owner of web_token (a
// restored backup - chown -R, chmod -R 777 - may have given the old one to
// another uid). '' when there is none or it is not valid: nothing written.
// $ok: rewritten.
/**
 * @param bool|null $ok
 * @param-out bool $ok
 * @return string
 */
function mel_token_rewrite(&$ok = null)
{
    $ok = false;
    $f = mel_data_dir() . '/' . MEL_TOKEN_FILE;
    $t = mel_token_read();
    if ($t === '')
        return '';
    $ok = mel_write_file($f, $t);
    if (!$ok)
        mel_log('setup: web_token not rewritten');
    return $t;
}

// web_token of another uid (with posix) or settings.json not readable
// ($unread): web_token rewritten, so that the next save of the page - by a
// bookmark too, with no QR shown - gives settings.json to php_server. Once
// per file of web_token, done or not; a token it cannot read or not valid -
// one line; none, a symlink or not a file - nothing.
/**
 * @param bool $unread
 * @return void
 */
function mel_token_fix($unread)
{
    $f = mel_data_dir() . '/' . MEL_TOKEN_FILE;
    clearstatcache();
    if (mel_data_dir() === '' || is_link($f) || !is_file($f))
        return;
    $uid = fileowner($f);
    $sig = fileinode($f) . ':' . $uid;
    if ($sig === Mel::$token_tried || (!$unread && (!function_exists('posix_geteuid') || $uid === posix_geteuid())))
        return;
    $t = mel_token_rewrite($ok);
    clearstatcache();
    if ($t === '' && !is_link($f) && is_file($f))
        mel_log('setup: web_token ' . (is_readable($f) ? 'not valid' : 'not readable ' . mel_settings_owner($f)));
    Mel::$token_tried = is_file($f) ? fileinode($f) . ':' . fileowner($f) : $sig;
    if ($ok)
        mel_log('setup: web_token rewritten, owner uid ' . $uid . ' -> ' . fileowner($f));
}

// Writes $data to $path atomically, $mode (0600; 0644: a file the shell reads): a fresh file next
// to it, then rename. $path a folder: false, no rename (its warning).
function mel_write_file($path, $data, $mode = 0600)
{
    // A name, not a secret: fopen 'x' fails rather than reuse an existing file.
    $tmp = $path . '.' . substr(md5(uniqid(mt_rand(), true)), 0, 8) . '.tmp';
    $fp = is_dir(dirname($path)) && !is_dir($path) ? fopen($tmp, 'x') : false;
    if (!$fp)
        return false;
    $ok = chmod($tmp, $mode) && fwrite($fp, $data) === strlen($data);
    $ok = fclose($fp) && $ok && rename($tmp, $path);
    if (!$ok && is_file($tmp))
        unlink($tmp);
    return $ok;
}

// Leftovers of mel_write_file in data_dir, a write cut short by a killed php_server ("<file>.<8 hex>.tmp"): removed
// once at its start. Other files and folders stay. -> how many went.
/**
 * @return int
 */
function mel_tmp_clean()
{
    $dir = mel_data_dir();
    $n = 0;
    if ($dir === '' || !is_dir($dir))
        return $n;
    $names = scandir($dir);
    foreach (is_array($names) ? $names : array() as $name)
    {
        if (!preg_match('/^.+?\.[0-9a-f]{8}\.tmp$/D', $name))
            continue;
        $f = "$dir/$name";
        clearstatcache();
        if (is_file($f) && !is_link($f) && unlink($f))
            $n++;
    }
    return $n;
}

// Side in px of a QR picture made by MelQrPng (square, IHDR width), 0 if
// there is none or it is not ours.
/**
 * @param string $png
 * @return int
 */
function mel_qr_png_side($png)
{
    clearstatcache();
    $h = is_file($png) && !is_link($png) && is_readable($png) ? file_get_contents($png, false, null, 0, 24) : '';
    if (strlen($h) !== 24 || substr($h, 0, 16) !== "\x89PNG\r\n\x1a\n\x00\x00\x00\x0dIHDR")
        return 0;
    $wh = unpack('Nw/Nh', substr($h, 16, 8));
    return $wh['w'] === $wh['h'] && $wh['w'] > 0 && $wh['w'] <= 2000 ? $wh['w'] : 0;
}

// The QR picture of $text (MelQrPng::make with $scale, $max_side, $mask, the quiet zone $quiet modules) in
// tmp_dir, "<$group><$list><md5 of $text>.png": the shell caches pictures by
// path, so another text gets another name. Made once, then taken from there.
// The other <$group>*.png go, but those of the same $list ('' keeps none).
// The log, as "$tag: QR ...", has no $text. array(path, side px); null when
// it cannot be made or written.
/**
 * @param string $group
 * @param string $list
 * @param string $text
 * @param int $scale
 * @param int $max_side
 * @param int $mask
 * @param string $tag
 * @param int $quiet
 * @return array{string, int}|null
 */
function mel_qr_file($group, $list, $text, $scale, $max_side, $mask, $tag, $quiet = 4)
{
    $tmp = mel_tmp_dir();
    if ($tmp === '' || !function_exists(Mel::$zlib) || (!is_dir($tmp) && !mkdir($tmp, 0755, true)))
        return null;
    $png = "$tmp/$group$list" . md5($text) . '.png';
    foreach ((array) glob("$tmp/$group*.png") as $old)
    {
        if (is_string($old) && $old !== $png && ($list === '' || strpos(basename($old), $group . $list) !== 0))
            unlink($old);
    }
    $side = mel_qr_png_side($png);
    if ($side > 0)
    {
        mel_log("$tag: QR from tmp_dir");
        return array($png, $side);
    }
    require_once dirname(__FILE__) . '/qrpng.php';
    $t = microtime(true);
    $qr = MelQrPng::make($text, $scale, $quiet, $max_side, $mask);
    if (!mel_write_file($png, $qr['png']))
    {
        mel_log("$tag: QR not written to tmp_dir");
        return null;
    }
    mel_log(sprintf('%s: QR v%d, %d px, %d ms', $tag, $qr['version'], $qr['size'], (microtime(true) - $t) * 1000));
    return array($png, $qr['size']);
}

// settings.json of the settings $s (mel_settings_read) as the page writes
// it (mel_settings_json: whole, saved_at $at - null now), by php_server: a fresh file of
// its uid, 0600, renamed over (mel_write_file). The page reads it as root and
// gives a file it writes to the owner of web_token, php_server too. -> success.
/**
 * @param MelSettings $s
 * @param int|false|null $at
 * @return bool
 */
function mel_settings_write($s, $at = null)
{
    $dir = mel_data_dir();
    $json = mel_settings_json(mel_settings_raw_keep($dir, $s), $at);
    if ($json === '' || $dir === '' || !mel_write_file($dir . '/' . MEL_SETTINGS_FILE, $json))
        return false;
    // The file of the operation is this one now: another pair of its profiles (mel_op_use) takes it.
    Mel::$file = $s;
    return true;
}

// settings.json of $s written by the plugin, not the page (mel_settings_write): saved_at as in the file (none stays none:
// the page asks where the films come from until it saves once, cgi/lib/home.php), $s[$key] in memory too (Mel::$settings:
// the operation goes on with it); $seen: the file seen by this operation (MelTv::$sig of tv_tab.php), no flag of it at
// the next one (mel_tv_settings_seen) - the caller sets it or needs none. -> success.
/**
 * @param MelSettings $s
 * @param 'topmenu'|'cat_rows'|'cat_strip' $key
 * @param bool $seen
 * @return bool
 */
function mel_settings_put($s, $key, $seen)
{
    $f = mel_data_dir() . '/' . MEL_SETTINGS_FILE;
    clearstatcache();
    $j = mel_data_dir() !== '' && is_file($f) ? json_decode(strval(file_get_contents($f, false, null, 0, MEL_SETTINGS_MAX)), true) : null;
    if (!mel_settings_write($s, is_array($j) && isset($j['saved_at']) && is_int($j['saved_at']) ? $j['saved_at'] : false))
        return false;
    // By name: the keys are of other types.
    if ($key === 'topmenu')
        Mel::$settings['topmenu'] = $s['topmenu'];
    elseif ($key === 'cat_strip')
        Mel::$settings['cat_strip'] = $s['cat_strip'];
    else
        Mel::$settings['cat_rows'] = $s['cat_rows'];
    if ($seen)
        MelTv::$sig = mel_settings_sig();
    return true;
}

// The sort of the lists, chosen by a colour key of the list (mel_gc_sort):
// data_dir/list_sort, not settings.json (the page writes that one), "<key>"
// or "<key>_rev" (reversed; 0.48.0 before the direction: the key only). None
// or not a key of mel_sort_keys: 'aio', the order of AIOStreams.
/**
 * @return array{string, bool} the key, reversed
 */
function mel_sort_read()
{
    $k = mel_data_word(MEL_SORT_FILE);
    $rev = substr($k, -4) === '_rev';
    if ($rev)
        $k = substr($k, 0, -4);
    return in_array($k, mel_sort_keys(), true) ? array($k, $rev) : array('aio', false);
}

/**
 * @param string $k
 * @param bool $rev
 * @return bool
 */
function mel_sort_write($k, $rev)
{
    return mel_data_put(MEL_SORT_FILE, $rev ? "{$k}_rev" : $k);
}

// data_dir/debrid_main (mel_debrid_main_read) of service $svc, by MENU of a list
// (mel_gc_main); the page writes it too: the last write counts.
/**
 * @param string $svc
 * @return bool
 */
function mel_debrid_main_write($svc)
{
    return mel_data_dir() !== '' && mel_write_file(mel_data_dir() . '/' . MEL_DEBRID_MAIN_FILE, $svc);
}
