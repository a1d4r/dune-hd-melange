<?php
// AIOStreams reply -> rows of the list: accessors of decoded JSON, a stream
// -> row (mel_row), its badges, audio and tracks. Pure functions: no firmware
// API, no log, no state.
// Types in the PHPDoc (MelRow and others): phpstan-types.neon of the repository.

require_once dirname(__FILE__) . '/font_w.php';

// Characters of a joined list (trackers, languages) on a screen, before wrapping.
define('MEL_TEXT_MAX', 300);
// A bit rate above this (bit/s) is not believed.
define('MEL_RATE_MAX', 1e9);
// PCM is not in kingsizew/badges, its badge is our own: false drops it.
define('MEL_BADGE_PCM', true);
// streamData.sources (mel_addons): items looked at - and ids of each
// "cached" -, add-ons kept of them.
define('MEL_ADDONS_SCAN', 30);
define('MEL_ADDONS_MAX', 10);
// Bytes of streamData.infoUrl at most (mel_release_url): a longer one is left out.
define('MEL_RELEASE_URL_MAX', 2048);

/**
 * @param string $s
 * @param int $max
 * @return string
 */
function mel_cut($s, $max)
{
    $n = mb_strlen($s, 'UTF-8');
    if ($n <= $max)
        return $s;
    // Already cut with "..." (a tile read back from a cache, a space before the dots in an older one): the same, no space.
    if ($n <= $max + 3 && substr($s, -3) === '...')
        return rtrim(mb_substr($s, 0, $n - 3, 'UTF-8')) . '...';
    return rtrim(mb_substr($s, 0, $max, 'UTF-8')) . '...';
}

// $line, at most $max characters, its ellipsis included.
/**
 * @param string $line
 * @param int $max
 * @return string
 */
function mel_error_cut($line, $max)
{
    return mb_strlen($line, 'UTF-8') > $max ? rtrim(mb_substr($line, 0, $max - 1, 'UTF-8')) . '…' : $line;
}

// Characters of a line of a dialog 1100 px wide: the shell cuts a longer one
// in the middle (~65 fit, seen on the device 08.10.2026).
define('MEL_DIALOG_LINE', 60);
// Its width: the sum of the advances of font_w.php in thousandths of the font size, no MEL_GC_W_MARGIN (mel_dialog_fit
// adds mel_gc_glyph alone; mel_gc_w counts the same with the margin and cuts a title about 3 % earlier): 29405 fit,
// 29964 cut (device 08.10.2026).
define('MEL_DIALOG_LINE_W', 29000);
// The same of the label of a button 500 px wide of that dialog (mel_dialog): by the share of the widths, 500 of
// 1100, not seen on the device.
define('MEL_DIALOG_BTN_W', 13000);

// Characters of the start of $s (valid UTF-8) that fit a line of a dialog,
// $dots: with "..." after them. MEL_DIALOG_LINE at most, and their advances
// (mel_gc_glyph, no margin: it is in the limit) not over MEL_DIALOG_LINE_W:
// wide letters fill the line sooner (59 Cyrillic ones with quotes were cut,
// device 27.11.2026).
/**
 * @param string $s
 * @param bool $dots
 * @return int
 */
function mel_dialog_fit($s, $dots = false)
{
    $max = MEL_DIALOG_LINE - ($dots ? 3 : 0);
    $w = $dots ? 3 * mel_gc_glyph('.') : 0;
    foreach (preg_split('//u', mb_substr($s, 0, $max, 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY) as $i => $c)
    {
        $w += mel_gc_glyph($c);
        if ($w > MEL_DIALOG_LINE_W)
            return max(1, $i);
    }
    return $max;
}

// $s with no leading "%" or spaces: a text of a window that starts with "%" (an error detail, a name of an add-on) the
// shell may take for a key of its translations ("%tr%..."). "<" and "&" (markup of a label) wait for a test on the
// Dune.
/**
 * @param string $s
 * @return string
 */
function mel_no_tr_key($s)
{
    return ltrim($s, '% ');
}

// Text (an error detail) -> at most 3 lines of a dialog, wrapped at spaces;
// a word longer than a line is cut hard, text past 3 lines ends in "...".
// Each line through mel_no_tr_key (a label of its own).
/**
 * @param mixed $s
 * @return list<string>
 */
function mel_dialog_lines($s)
{
    $out = array();
    // Bad UTF-8 counts differently in mb_strrpos and mb_substr.
    $s = mel_no_tr_key(trim(preg_replace('/[ \t\r\n]+/', ' ', mel_utf8($s))));
    while ($s !== '')
    {
        $n = mb_strlen($s, 'UTF-8');
        $max = mel_dialog_fit($s);
        if ($n <= $max || count($out) === 2)
        {
            $out[] = $n <= $max ? $s : mel_cut($s, mel_dialog_fit($s, true));
            break;
        }
        $sp = mb_strrpos(mb_substr($s, 0, $max + 1, 'UTF-8'), ' ', 0, 'UTF-8');
        $cut = $sp > 0 ? $sp : $max;
        $out[] = rtrim(mb_substr($s, 0, $cut, 'UTF-8'));
        $s = mel_no_tr_key(mb_substr($s, $cut, $n, 'UTF-8'));
    }
    return $out;
}

// --- Small accessors for decoded JSON (arrays: json_decode(..., true)).

// json_decode of PHP 5.3 turns a lone surrogate ("\ud83d") into bytes that
// are not UTF-8, and json_encode then makes the whole string null.
/**
 * @param mixed $s
 * @return string
 */
function mel_utf8($s)
{
    return mb_convert_encoding(strval($s), 'UTF-8', 'UTF-8');
}

/**
 * @param mixed $a
 * @param int|string $k
 * @return string
 */
function mel_str($a, $k)
{
    return is_array($a) && isset($a[$k]) && is_scalar($a[$k]) && !is_bool($a[$k]) ? trim(mel_utf8($a[$k])) : '';
}

// http(s) picture with the shell's image cache flag (as vendor
// HD::enable_caching_for_image_url), or '' for no picture.
/**
 * @param string $url
 * @return string
 */
function mel_img($url)
{
    if (!preg_match('~^https?://[^\\s]+$~', $url))
        return '';
    if (strpos($url, 'dune_image_cache=1') !== false)
        return $url;
    return $url . (strpos($url, '?') === false ? '?' : '&') . 'dune_image_cache=1';
}

// One line of plain text for the screens: no line breaks or tabs; '|' as '/'
// (it split item_detailed_info of the list screen, removed in 0.12.0).
/**
 * @param mixed $s
 * @return string
 */
function mel_clean($s)
{
    return trim(str_replace('|', '/', preg_replace('/[\\r\\n\\t]+/', ' ', strval($s))));
}

// One line of any text: valid UTF-8, control characters and line breaks
// (U+0085, U+2028, U+2029 too) as spaces, trimmed. Each caller cuts it its way.
/**
 * @param mixed $s
 * @return string
 */
function mel_one_line($s)
{
    return trim(strval(preg_replace('/[\x00-\x1F\x7F\x{0085}\x{2028}\x{2029}]+/u', ' ', mel_utf8($s))));
}

// A positive finite number from a JSON value (sizes come quoted), else 0.
/**
 * @param mixed $v
 * @return float
 */
function mel_num($v)
{
    $f = is_numeric($v) ? (float) $v : 0.0;
    return $f > 0 && $f < 1e18 ? $f : 0.0;
}

/**
 * @param mixed $a
 * @param int|string $k
 * @return array<mixed>
 */
function mel_arr($a, $k)
{
    return is_array($a) && isset($a[$k]) && is_array($a[$k]) ? $a[$k] : array();
}

// The duration of the file of row $r, s (0: unknown): streamData.duration
// in ms (a second at least), else parsedFile.duration in s.
/**
 * @param MelRow $r
 * @return float
 */
function mel_row_duration($r)
{
    $sd = mel_arr(mel_arr($r, 'raw'), 'streamData');
    $ms = mel_num(mel_str($sd, 'duration'));
    return $ms >= 1000 ? $ms / 1000 : mel_num(mel_str(mel_arr($sd, 'parsedFile'), 'duration'));
}

/**
 * @param mixed $obj
 * @param string $k
 * @param int $def
 * @return int
 */
function mel_int($obj, $k, $def)
{
    return is_object($obj) && isset($obj->$k) && is_numeric($obj->$k) ? intval($obj->$k) : $def;
}

// Language of AIOStreams (parsedFile.languages) -> short code: ISO 639-1
// where there is one, UA as on Russian trackers; '' for Unknown.
/**
 * @param string $name
 * @return string
 */
function mel_lang_code($name)
{
    static $codes = array('English' => 'EN', 'Japanese' => 'JA', 'Chinese' => 'ZH',
        'Russian' => 'RU', 'Arabic' => 'AR', 'Portuguese' => 'PT', 'Portuguese (Brazil)' => 'PT-BR',
        'Spanish' => 'ES', 'French' => 'FR', 'German' => 'DE', 'Italian' => 'IT', 'Korean' => 'KO',
        'Hindi' => 'HI', 'Bengali' => 'BN', 'Punjabi' => 'PA', 'Marathi' => 'MR', 'Gujarati' => 'GU',
        'Tamil' => 'TA', 'Telugu' => 'TE', 'Kannada' => 'KN', 'Malayalam' => 'ML', 'Thai' => 'TH',
        'Vietnamese' => 'VI', 'Indonesian' => 'ID', 'Turkish' => 'TR', 'Hebrew' => 'HE',
        'Persian' => 'FA', 'Ukrainian' => 'UA', 'Greek' => 'EL', 'Lithuanian' => 'LT',
        'Latvian' => 'LV', 'Estonian' => 'ET', 'Polish' => 'PL', 'Czech' => 'CS', 'Slovak' => 'SK',
        'Hungarian' => 'HU', 'Romanian' => 'RO', 'Bulgarian' => 'BG', 'Serbian' => 'SR',
        'Croatian' => 'HR', 'Slovenian' => 'SL', 'Dutch' => 'NL', 'Danish' => 'DA', 'Finnish' => 'FI',
        'Swedish' => 'SV', 'Norwegian' => 'NO', 'Malay' => 'MS', 'Latino' => 'LAT',
        'Dual Audio' => 'DUAL', 'Dubbed' => 'DUB', 'Multi' => 'MULTI', 'Original' => 'ORIG',
        'Unknown' => '');
    if (isset($codes[$name]))
        return $codes[$name];
    // A name AIOStreams may add later: its first letters.
    return strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name), 0, 3));
}

// The codes of mel_lang_code() that are no language: MULTI, DUAL, DUB, ORIG, in the order of seniority
// (mel_gc_service_word takes the first of them in 'langs').
/**
 * @return array<string, true>
 */
function mel_lang_service()
{
    return array('MULTI' => true, 'DUAL' => true, 'DUB' => true, 'ORIG' => true);
}

// Audio badges: id => array(family, tier, audioTags it needs), the best of a
// family first (Smart Tier of Nuvio).
/**
 * @return array<string, array{string, int, list<string>}>
 */
function mel_audio_rules()
{
    return array(
        'dolby-atmos-truehd' => array('dolby', 1, array('Atmos', 'TrueHD')),
        'dolby-atmos-digital-plus' => array('dolby', 2, array('Atmos', 'DD+')),
        'dolby-atmos' => array('dolby', 2, array('Atmos')),
        'dolby-truehd' => array('dolby', 2, array('TrueHD')),
        'dolby-digital-plus' => array('dolby', 3, array('DD+')),
        'dolby-digital' => array('dolby', 4, array('DD')),
        'dts-x-hd-ma' => array('dts', 1, array('DTS:X', 'DTS-HD MA')),
        'dts-x-hd' => array('dts', 2, array('DTS:X', 'DTS-HD')),
        'dts-x' => array('dts', 2, array('DTS:X')),
        'dts-hd-ma' => array('dts', 2, array('DTS-HD MA')),
        'dts-hd' => array('dts', 3, array('DTS-HD')),
        'dts-es' => array('dts', 4, array('DTS-ES')),
        'dts' => array('dts', 4, array('DTS')),
        'flac' => array('lossless', 2, array('FLAC')),
        'pcm' => array('lossless', 2, array('PCM')),
        'opus' => array('other', 4, array('OPUS')),
        'aac' => array('other', 4, array('AAC')));
}

// parsedFile of AIOStreams -> badges of a release, for the screen. Ids are
// the file names of kingsizew/badges; the hierarchy is the Smart Tier of
// Nuvio, only AI stands apart. Tags come in
// any order: only presence counts. $res overrides parsedFile.resolution.
// $name: the names of the release (file, folder): AIOStreams gives BDRip(s), BRRip(s)
// and Blu-ray Rip as the quality BluRay, the name tells them (bdrip, the owner
// 19.11.2026).
// -> array('res' => id|'', 'src' => id|'', 'vis' => id|'', 'ai' => bool,
//    'audio' => array() or array(the best audio id), 'tags' => IMAX, editions, flags)
/**
 * @param array<mixed> $pf
 * @param string|null $res
 * @param string $name
 * @return MelBadges
 */
function mel_badges($pf, $res = null, $name = '')
{
    $set = array();
    foreach (array('visualTags', 'audioTags', 'editions') as $k)
    {
        $set[$k] = array();
        foreach (mel_arr($pf, $k) as $t)
        {
            if (is_string($t))
                $set[$k][$t] = true;
        }
    }
    $v = $set['visualTags'];
    $a = $set['audioTags'];

    $res = strtolower(is_null($res) ? mel_str($pf, 'resolution') : $res);
    $res = $res === '2160p' ? '4k' : ($res === '2k' ? '1440p' : $res);
    if (!in_array($res, array('4k', '1440p', '1080p', '720p', '576p', '480p', '360p', '240p', '144p'), true))
        $res = '';

    $srcs = array('BluRay REMUX' => 'remux', 'DVD REMUX' => 'remux', 'BluRay' => 'bluray',
        'WEB-DL' => 'web-dl', 'WEBRip' => 'webrip', 'HDRip' => 'hdrip', 'HC HD-Rip' => 'hc-hdrip',
        'DVDRip' => 'dvdrip', 'HDTV' => 'hdtv', 'CAM' => 'cam', 'TS' => 'ts', 'TC' => 'tc', 'SCR' => 'scr');
    $q = mel_str($pf, 'quality');
    $src = isset($srcs[$q]) ? $srcs[$q] : '';
    if ($src === 'bluray' && preg_match('/(?<![a-z0-9])(?:b[dr]|blu[ ._-]?ray)[ ._-]?rips?(?![a-z0-9])/i', $name))
        $src = 'bdrip';

    // Picture: one badge, DV with its HDR first, 10bit last; SDR has none.
    // HDR+DV, DV Only, HDR Only: service tags AIOStreams cuts before the reply.
    $dv = isset($v['DV']) || isset($v['HDR+DV']) || isset($v['DV Only']);
    $hdr = isset($v['HDR10+']) ? 'hdr10-plus' : (isset($v['HDR10']) ? 'hdr10' :
        (isset($v['HDR']) || isset($v['HDR+DV']) || isset($v['HDR Only']) ? 'hdr' : ''));
    if ($dv)
        $vis = 'dolby-vision' . ($hdr !== '' ? "-$hdr" : '');
    else if ($hdr !== '')
        $vis = $hdr;
    else
        $vis = isset($v['HLG']) ? 'hlg' : (isset($v['10bit']) ? '10bit' : '');

    // Audio: one badge, the lowest tier of all the rules that hold; on a tie
    // the first in the table (Dolby: Russian tracks are mostly Dolby).
    $audio = array();
    $tier = 99;
    foreach (mel_audio_rules() as $id => $r)
    {
        if ($r[1] < $tier && ($id !== 'pcm' || MEL_BADGE_PCM) &&
            count(array_intersect_key(array_flip($r[2]), $a)) === count($r[2]))
        {
            $audio = array($id);
            $tier = $r[1];
        }
    }

    $tags = array();
    if (isset($v['IMAX']) || isset($set['editions']['IMAX']))
        $tags[] = 'IMAX';
    // A stereo pair of halves (H-SBS, H-OU) or whole frames (SBS, OU) is 3D too (the owner 06.12.2026).
    if (isset($v['3D']) || isset($v['H-SBS']) || isset($v['H-OU']) || isset($v['SBS']) || isset($v['OU']))
        $tags[] = '3D';
    foreach (array_keys($set['editions']) as $e)
    {
        if ($e !== 'IMAX' && count($tags) < 8)
            $tags[] = mel_cut(mel_utf8($e), 40);
    }
    foreach (array('repack', 'proper', 'regraded', 'uncensored', 'unrated') as $f)
    {
        if (isset($pf[$f]) && $pf[$f] === true)
            $tags[] = strtoupper($f);
    }

    return array('res' => $res, 'src' => $src, 'vis' => $vis,
        'ai' => isset($v['AI']) || isset($v['Upscaled']) || !empty($pf['upscaled']),
        'audio' => $audio, 'tags' => $tags);
}

// The senior part of badge id $id of mel_badges, the plate b2 of a row of the list (the owner 18.11.2026): the
// picture «Vision» without its HDR (dolby-vision-hdr10 -> dolby-vision), the sound «Atmos» when it has it
// (dolby-atmos-truehd -> dolby-atmos), DTS:X so (dts-x-hd-ma -> dts-x), else the id itself (the codec).
/**
 * @param string $id
 * @return string
 */
function mel_badge_senior($id)
{
    foreach (array('dolby-vision', 'dolby-atmos', 'dts-x') as $p)
    {
        if (strpos($id, "$p-") === 0)
            return $p;
    }
    return $id;
}

// The word of the plate b2 of badge id $id (the senior part of an id of mel_badges, mel_badge_senior) as the viewer
// reads it on the plate, for a line of text about a row (the facts of the wait window of TorrServer, mel_gc_facts):
// every id with a glyph k_glyph_* of a row has one, the same in every language; «Dolby Vision» in full (the plate has
// the Dolby sign before «Vision»: the owner 27.11.2026). No such plate: ''.
/**
 * @param string $id
 * @return string
 */
function mel_badge_word($id)
{
    static $t = array('4k' => '4K', '1440p' => '2K', '1080p' => 'FHD', '720p' => 'HD', '576p' => 'SD', '480p' => 'SD',
        '360p' => 'SD', '240p' => 'SD', '144p' => 'SD',
        'remux' => 'Remux', 'bluray' => 'BluRay', 'bdrip' => 'BDRip', 'web-dl' => 'WebDL', 'webrip' => 'WebRip',
        'hdrip' => 'HDRip', 'hc-hdrip' => 'HCHDRip', 'dvdrip' => 'DVDRip', 'hdtv' => 'HDTV', 'cam' => 'CAM', 'ts' => 'TS',
        'tc' => 'TC', 'scr' => 'DVDScr',
        'dolby-vision' => 'Dolby Vision', 'hdr10-plus' => 'HDR10+', 'hdr10' => 'HDR10', 'hdr' => 'HDR', 'hlg' => 'HLG',
        '10bit' => '10bit',
        'dolby-atmos' => 'Atmos', 'dolby-truehd' => 'TrueHD', 'dolby-digital-plus' => 'Digital+',
        'dolby-digital' => 'Digital', 'dts-x' => 'DTS:X', 'dts-hd-ma' => 'DTS-HD', 'dts-hd' => 'DTS-HD',
        'dts-es' => 'DTS-ES', 'dts' => 'DTS', 'flac' => 'FLAC', 'pcm' => 'PCM', 'opus' => 'OPUS', 'aac' => 'AAC');
    return isset($t[$id]) ? $t[$id] : '';
}

// Badge id of mel_badges as text, for the card: "DV · HDR10", "TrueHD Atmos".
/**
 * @param string $id
 * @return string
 */
function mel_badge_text($id)
{
    static $t = array('dolby-vision-hdr10-plus' => 'DV · HDR10+', 'dolby-vision-hdr10' => 'DV · HDR10',
        'dolby-vision-hdr' => 'DV · HDR', 'dolby-vision' => 'DV', 'hdr10-plus' => 'HDR10+', 'hdr10' => 'HDR10',
        'hdr' => 'HDR', 'hlg' => 'HLG', '10bit' => '10bit',
        'dolby-atmos-truehd' => 'TrueHD Atmos', 'dolby-atmos-digital-plus' => 'DD+ Atmos',
        'dolby-atmos' => 'Atmos', 'dolby-truehd' => 'TrueHD', 'dolby-digital-plus' => 'DD+',
        'dolby-digital' => 'DD', 'dts-x-hd-ma' => 'DTS:X', 'dts-x-hd' => 'DTS:X', 'dts-x' => 'DTS:X',
        'dts-hd-ma' => 'DTS-HD MA', 'dts-hd' => 'DTS-HD', 'dts-es' => 'DTS-ES', 'dts' => 'DTS',
        'flac' => 'FLAC', 'pcm' => 'PCM', 'opus' => 'OPUS', 'aac' => 'AAC');
    return isset($t[$id]) ? $t[$id] : '';
}

// The quality of row $r in words for the field «Video» of the card and of INFO: BDRip when the source badge
// of mel_badges is bdrip (the same rule as the badge, the owner 19.11.2026), else the quality of AIOStreams.
/**
 * @param MelRow $r
 * @return string
 */
function mel_row_quality_text($r)
{
    return $r['badges']['src'] === 'bdrip' ? 'BDRip' : $r['quality'];
}

// All audio of a release in words for the card: codecs from the best down
// in the words of the badges ("TrueHD Atmos · DTS:X · DD+"), tags we do not
// know as they are, then every channel layout from the most ("7.1 / 5.1 / 2.0").
/**
 * @param array<mixed> $pf
 * @return string
 */
function mel_audio_text($pf)
{
    $left = array();
    foreach (mel_arr($pf, 'audioTags') as $t)
    {
        if (is_string($t) && trim($t) !== '' && $t !== 'Unknown')
            $left[trim(mel_utf8($t))] = true;
    }
    $codecs = array();
    $i = 0;
    foreach (mel_audio_rules() as $id => $r)
    {
        $i++;
        if (count(array_intersect_key(array_flip($r[2]), $left)) === count($r[2]))
        {
            // Tier first, the order of the table on a tie (ksort, not an unstable sort).
            $codecs[sprintf('%d%03d', $r[1], $i)] = mel_badge_text($id);
            $left = array_diff_key($left, array_flip($r[2]));
        }
    }
    ksort($codecs);
    $codecs = array_merge(array_values($codecs), array_keys($left));
    $ch = array();
    foreach (mel_arr($pf, 'audioChannels') as $c)
    {
        if (is_string($c) && preg_match('/^[0-9]\.[0-9]$/', $c))
            $ch[$c] = $c;
    }
    rsort($ch);
    if ($ch)
        $codecs[] = implode(' / ', $ch);
    return mel_cut(implode(' · ', $codecs), MEL_TEXT_MAX);
}

// A track title without the language the code already shows: "Russian Dub
// iTunes" -> "Dub iTunes", "Английский" -> "". Spaces collapsed.
/**
 * @param string $title
 * @param string $lang
 * @return string
 */
function mel_track_title($title, $lang)
{
    static $ru = array('Russian' => 'русский|русская|рус',
        'English' => 'английский|английская|англ',
        'Ukrainian' => 'украинский|украинская|український|українська|укр');
    $title = trim(preg_replace('/\s+/u', ' ', $title), ' /');
    // Full names and 3 letters (Rus, Eng, Ukr); never the 2-letter code:
    // "It Dub", "No Dub" are words.
    $names = array();
    if (preg_match('/^[A-Za-z]{3,}/', $lang, $m))
        $names = array(preg_quote($lang, '/'), substr($m[0], 0, 3));
    if (isset($ru[$lang]))
        $names[] = $ru[$lang];
    if (!$names)
        return $title;
    // A whole word: not "Russians", "Rus2", "Russian/English".
    return trim(preg_replace('/^(?:' . implode('|', $names) . ')(?![\p{L}\p{N}\/])[\s.,:;\-\x{2013}\x{2014}]*/iu',
        '', $title), ' /');
}

// Audio tracks of the media info (parsedFile.audioTracks, only with a probe),
// in file order: array('lang' => 'RU', 'codec' => 'TrueHD', 'ch' => '7.1',
// 'title' => 'Dub Jaskier'). At most 99 tracks.
/**
 * @param array<mixed> $pf
 * @return list<MelTrack>
 */
function mel_tracks($pf)
{
    $out = array();
    foreach (mel_arr($pf, 'audioTracks') as $t)
    {
        if (!is_array($t))
            continue;
        $lang = mel_str($t, 'lang');
        // tags has the format and Atmos or DTS:X, tag only the format: the words of
        // the card ("TrueHD Atmos", "DTS:X"), joined by spaces (the line splits by " · ").
        $codec = str_replace(' · ', ' ', mel_audio_text(array('audioTags' => mel_arr($t, 'tags'))));
        if ($codec === '')
            $codec = mel_str($t, 'tag') !== '' ? mel_str($t, 'tag') : strtoupper(mel_str($t, 'codec'));
        $ch = mel_str($t, 'channels');
        // "Dub_Bravo": one space; "|" and "/" -> " / ", they split studios
        // ("MVO | LostFilm | Кубик в Кубе"; after the language: "Russian/English" stays).
        $title = mel_track_title(mel_clean(str_replace('_', ' ', mel_str($t, 'title'))), $lang);
        $title = trim(preg_replace('~\s*/\s*~u', ' / ', $title), ' /');
        $code = $lang !== '' ? mel_lang_code($lang) : '';
        $out[] = array(
            'lang' => $code,
            'codec' => mel_cut($codec, 20),
            'ch' => preg_match('/^[0-9]\.[0-9]$/', $ch) ? $ch : '',
            'title' => mel_cut($title, 120));
        if (count($out) === 99)
            break;
    }
    return $out;
}

// Languages of a row: the unique codes of its audio tracks in track order when
// any track has one, else $langs (parsedFile.languages: JacRed's Torznab marks
// any Cyrillic title ru-RU and AIOStreams takes that over the title).
/**
 * @param list<MelTrack> $tracks
 * @param list<string> $langs
 * @return list<string>
 */
function mel_track_langs($tracks, $langs)
{
    $out = array();
    foreach ($tracks as $t)
    {
        if ($t['lang'] !== '')
            $out[$t['lang']] = $t['lang'];
    }
    return $out ? array_values($out) : $langs;
}

// Name of a debrid service by streamData.service.id, as SERVICE_DETAILS of
// AIOStreams (packages/core/src/utils/constants.ts). An unknown id is shown
// as it is when short and plain; else '' (no name).
/**
 * @param string $id
 * @return string
 */
function mel_service_name($id)
{
    $names = array('realdebrid' => 'Real-Debrid', 'alldebrid' => 'AllDebrid', 'premiumize' => 'Premiumize',
        'debridlink' => 'Debrid-Link', 'torbox' => 'TorBox', 'stremio_nntp' => 'Stremio NNTP', 'nzbdav' => 'NzbDAV',
        'aiostreams' => 'AIOStreams', 'altmount' => 'AltMount', 'offcloud' => 'Offcloud', 'putio' => 'put.io',
        'easynews' => 'Easynews', 'easydebrid' => 'EasyDebrid', 'debrider' => 'Debrider', 'pikpak' => 'PikPak',
        'seedr' => 'Seedr', 'stremthru_newz' => 'StremThru Newz', 'torrin' => 'Torrin');
    if (isset($names[$id]))
        return $names[$id];
    return preg_match('/^[A-Za-z0-9._-]{1,20}\z/', $id) ? $id : '';
}

// Tracker $tr of a row as JacRed names it: a name of the same tracker in another add-on (MediaFusion, Comet, Torrentio:
// "RuTracker.RU", "RuTor", "BitRu", "NoNaMe Club"), any case, -> that of JacRed (lower case); another as it is. Before
// the repeats of a row are merged, so "rutracker, RuTracker.RU" is one (mel_twin_trackers of the releases too).
// Decision of the owner 07.12.2026: a site not of JacRed under its spellings in the add-ons ("NyaaSi", "Nyaa.si",
// "ThePirateBay", "Ygg API", "knaben") -> as the site names itself; Torrent9 and Torr9 API are two trackers.
/**
 * @param string $tr
 * @return string
 */
function mel_tracker_name($tr)
{
    $jr = array('rutracker' => 'rutracker', 'rutracker.ru' => 'rutracker', 'rutor' => 'rutor', 'bitru' => 'bitru',
        'nnmclub' => 'nnmclub', 'noname club' => 'nnmclub', 'nyaa' => 'Nyaa', 'nyaa.si' => 'Nyaa', 'nyaasi' => 'Nyaa',
        'thepiratebay' => 'The Pirate Bay', 'the pirate bay' => 'The Pirate Bay', 'ygg api' => 'YGGTorrent',
        'yggtorrent' => 'YGGTorrent', 'knaben' => 'Knaben');
    $key = mb_strtolower($tr, 'UTF-8');
    return isset($jr[$key]) ? $jr[$key] : $tr;
}

// One playable stream -> row; null for errors, statistics, no http(s) URL
// unless an infoHash (a P2P stream: played through TorrServer).
// The row, as Mel::$state['rows'] keeps it (main.php, playback.php, jacred.php,
// view_gcomps.php, view_info.php, voices_parse.php read it by these keys):
//   url          the stream URL; memory of php_server only, never logged nor saved;
//                '' for a P2P stream (then hash is set)
//   hash         infoHash, 40 lower-case hex digits (streamData.torrent, else
//                the stream's own), or ''
//   cached       service.cached: true, false, or null when unknown (no service)
//   seeders      streamData.torrent.seeders: an int >= 0, else null (unknown);
//                the list shows it for a P2P row (url '')
//   age          streamData.age: hours since the release was added, a float >= 0,
//                else null (unknown); the sort by date (mel_rows_sort)
//   service      service name for "Cached in ..."; '' when unknown (mel_service_name)
//   resolution   parsedFile.resolution, else from the name ("2160p"), else of the video of JacRed
//                (mel_jacred); may be ''
//   badges       mel_badges(); JacRed fills the resolution and the audio when none
//   audio_full   audio of the card (mel_audio_text); JacRed fills it when ''
//   tracks       mel_tracks(); JacRed's take their place when they tell a language or a title
//                (mel_fill_tracks, tracks_jr)
//   subs         subtitle language codes, those of the subtitle lists of the names too (mel_row_voices); JacRed
//                fills them when none, with its tracks in place of those of the own tracks but for those of the names
//   group        release, at most 60 characters: parsedFile.releaseGroup (the
//                releaser) and the first ranked expression of AIOStreams
//                (streamData.rankedStreamExpressionsMatched: names of the
//                matched ranked expressions),
//                "rg · ranked" when they differ, the ranked one when they are
//                the same but for case; one of them when the other is empty;
//                neither: "от X" / "by X" of the folder, then of the file
//                (mel_release_by), else streamData.streamExpressionMatched.name
//   expr         name of the AIOStreams expression the stream matched, at most
//                60 characters: the first ranked one, else streamExpressionMatched
//                .name; the list shows it in place of the trackers
//   network      parsedFile.network: the platform of a WEB-DL, WEBRip or WEB-DLRip ("Netflix"; the parser of AIOStreams
//                calls a WEB-DLRip HDRip), at most 60 characters; '' of another quality (the parser takes
//                "Crunchyroll" anywhere in a name, also of a voice studio)
//   pack         a season pack: the folder size when it is bigger than the file, else 0.0
//   rate         bit rate, bit/s, 0.0 for none; rate_approx: the estimate of the
//                description (shown with "≈"); rate_src: its source, '' for none
//   quality      parsedFile.quality, capped: the screen wraps it (12 000 characters took seconds)
//   size         bytes, float: PHP on Dune is 32-bit, sizes over 2 GB do not fit an int
//   langs        language codes of the audio tracks, else of parsedFile.languages
//                (mel_track_langs) but those only of the subtitle lists of the names (mel_row_voices); JacRed
//                replaces them with its tracks
//   probed_langs language codes of parsedFile.probedAudioLanguages: of the audio the server read of
//                the file itself, at most 30 of a stream (a row of copies: those of each copy,
//                mel_row_merge); mel_row_langs confirms them in a row without the languages of
//                tracks. None on a server without the field
//   trackers     indexers, each the last segment of an "A|B|Tracker" chain, a tracker of JacRed by its name
//                there (mel_tracker_name); a repeat in another case dropped, the first spelling kept; none:
//                those of JacRed of its infoHash (mel_jacred)
//   addon        streamData.addon: the name of the AIOStreams add-on ("DMM Cast"), at most 60
//                characters; shown where there are no trackers
//   addons       add-ons that found the same release (mel_addons, of streamData.sources):
//                list of array('addon' => name, 'cached' => bool); empty for fewer than 2
//   release_url  streamData.infoUrl: the page of the release on its tracker
//                (mel_release_url; the Melange server sends it), '' for none
//   pf_seasons   seasons in the file, null when not parsed; pf_episodes: its
//                episodes (mel_has_ep)
//   names        array(folder, file); mel_row_voices replaces it by 'voices'
//                (mel_voices) and may shorten 'label'
//   voice_langs  the languages of the voices confirmed and guessed (mel_row_langs):
//                of a row of a list only (mel_list_state, mel_fill_tracks)
//   label        name of the release: the file of a movie, the folder of a season pack
//   raw          the stream as it came, for the details screen (INFO); memory of
//                php_server only, as the URL: never logged nor saved
//   ord          place among the rows of mel_fetch, from 0: those of the main list first, then
//                those of the tier, each in the order of the reply; every sort keeps it for equal
//                values (mel_rows_sort), mel_release_pick prefers a copy of the main list by it
//   copies, copy a file cached on several services, one row (mel_row_merge): its
//                copies (MelCopy) and the index of the one on top; none for one copy
//   releases, release  a file of several releases (other infoHashes), one row (mel_twin_fold): its releases
//                (MelRel) and the index of the one on top; trackers then of all of them. None for one release
//   tier_why     a row of the tier "Не подтверждены" (streamData.unconfirmed of the
//                fork of AIOStreams: a check of the title would have removed it); null:
//                of the main list. Its reason (mel_tier_why); mel_row_tier reads it
//   nm           of a movie, not the film (a trailer, a sample, an extra): the word of its file name that tells it
//                (mel_nm_word; none in $titles, those of the card), as the name has it; '' the film, any row of a
//                series. A row of copies or releases: only if each has one (mel_row_merge, mel_row_absorb,
//                mel_twin_row). A row of the tier keeps it, yet is of the tier. nm_known: false - a name of no video
//                extension (the name of the release, a file named without it, none), nm '': such a copy neither
//                takes nm off a row nor gives it (mel_row_keep_marks)
/**
 * @param array<mixed> $st
 * @param bool $series
 * @param list<string> $titles
 * @return MelRow|null
 */
function mel_row($st, $series, $titles = array())
{
    $url = mel_str($st, 'url');
    $sd = mel_arr($st, 'streamData');
    $tor = mel_arr($sd, 'torrent');
    $hash = mel_st_hash($st);
    if (!preg_match('~^https?://~', $url))
    {
        // P2P (AIOStreams: no url, infoHash and fileIdx): TorrServer plays it.
        if ($url !== '' || $hash === '')
            return null;
    }
    $type = mel_str($sd, 'type');
    // An http stream to the bare root of a site, no path nor query (Comet's
    // "Scraping in progress" row): nothing to play there.
    $u = $type === 'http' ? parse_url($url) : false;
    if ($type === 'error' || $type === 'statistic' ||
        (is_array($u) && (!isset($u['path']) || $u['path'] === '/') && !isset($u['query'])))
        return null;
    $pf = mel_arr($sd, 'parsedFile');
    $svc = mel_arr($sd, 'service');
    $name = mel_str($st, 'name');   // "[TB⚡] JacRed 2160p"

    // Only a bool service.cached counts, not the emoji of the name; no
    // service (P2P, HTTP add-ons): unknown.
    $cached = isset($svc['cached']) && is_bool($svc['cached']) ? $svc['cached'] : null;
    $res = mel_str($pf, 'resolution');
    if ($res === '' && preg_match('/\\b([0-9]{3,4}p|4k)\\b/i', $name, $m))
        $res = $m[1];
    $size = mel_st_size($st);
    $tracks = mel_tracks($pf);
    $langs = array();
    foreach (mel_arr($pf, 'languages') as $l)
    {
        $c = is_string($l) ? mel_lang_code($l) : '';
        if ($c !== '')
            $langs[$c] = $c;
    }
    // Languages of the audio the server read of the file itself (parsedFile.probedAudioLanguages, the names of
    // 'languages'; none on a server without the field).
    $probed = array();
    foreach (mel_arr($pf, 'probedAudioLanguages') as $l)
    {
        $c = is_string($l) ? mel_lang_code($l) : '';
        if ($c !== '' && count($probed) < 30)
            $probed[$c] = $c;
    }
    // Subtitle languages: parsedFile.subtitles, else the languages of the tracks.
    $subs = array();
    $names = mel_arr($pf, 'subtitles');
    if (!$names)
    {
        foreach (mel_arr($pf, 'subtitleTracks') as $t)
            $names[] = mel_str($t, 'lang');
    }
    foreach ($names as $l)
    {
        $c = is_string($l) ? mel_lang_code($l) : '';
        if ($c !== '' && count($subs) < 30)
            $subs[$c] = $c;
    }
    $pack = mel_num(mel_str($sd, 'folderSize'));
    // Bit rate, bit/s: the probe's; else size / duration (ms, at least a
    // second); else the estimate in the description ("67 Mbps", not "7,4"),
    // shown with "≈". A value over MEL_RATE_MAX falls to the next source.
    $rate = mel_num(mel_str($pf, 'bitrate'));
    $approx = false;
    $rate_src = 'parsedFile.bitrate';
    if ($rate > MEL_RATE_MAX)
        $rate = 0.0;
    $dur = mel_num(mel_str($sd, 'duration'));
    if ($rate == 0 && $dur >= 1000 && mel_num($size) > 0 && mel_num($size) * 8 / ($dur / 1000) <= MEL_RATE_MAX)
    {
        $rate = mel_num($size) * 8 / ($dur / 1000);
        $rate_src = 'size/duration';
    }
    if ($rate == 0 && preg_match('/(?<![0-9.,])([0-9]+(?:\.[0-9]+)?)\s*Mbps/', mel_str($st, 'description'), $m) &&
        mel_num($m[1]) * 1e6 <= MEL_RATE_MAX)
    {
        $rate = mel_num($m[1]) * 1e6;
        $approx = true;
        $rate_src = 'description';
    }
    // An add-on that asks other add-ons prefixes their tracker with its name
    // ("Addon|Other|Tracker"): the last non-empty segment is the tracker.
    $trackers = array();
    $seen = array();
    foreach (explode(',', mel_str($sd, 'indexer')) as $tr)
    {
        $seg = array_filter(array_map('trim', explode('|', $tr)), 'strlen');
        $tr = $seg ? mel_tracker_name(strval(end($seg))) : '';
        $key = mb_strtolower($tr, 'UTF-8');
        if ($tr === '' || isset($seen[$key]))
            continue;
        $seen[$key] = true;
        $trackers[] = $tr;
    }
    // A movie file name tells the release best; a season pack - its folder, a file of no name of a disc too (the owner
    // 06.12.2026: "00000.m2ts" of a BDMV, "VTS_01_1.VOB" of a DVD, any case).
    $file = mel_st_file($st);
    $folder = mel_str($sd, 'folderName');
    $label = $series || preg_match('/^(?:\d+\.m2ts|VTS_\d\d_\d\.vob)$/iD', $file) ? ($folder !== '' ? $folder : $file) :
        ($file !== '' ? $file : $folder);
    $group = mel_str($pf, 'releaseGroup');
    $ranked = mel_arr($sd, 'rankedStreamExpressionsMatched');
    $ranked = isset($ranked[0]) && is_string($ranked[0]) ? trim(mel_utf8($ranked[0])) : '';
    if ($ranked !== '')
        $group = $group === '' || strcasecmp($group, $ranked) == 0 ? $ranked : $group . ' · ' . $ranked;
    if ($group === '')
        $group = mel_release_by($folder);
    if ($group === '')
        $group = mel_release_by(preg_replace('/\\.[A-Za-z0-9]{2,4}$/', '', $file));
    $expr = mel_arr($sd, 'streamExpressionMatched');
    $expr = isset($expr['name']) && is_string($expr['name']) ? trim(mel_utf8($expr['name'])) : '';
    if ($group === '')
        $group = $expr;
    // A number, or a string of plain decimal digits: not "0x1A", " 5", "1e3".
    $age = isset($sd['age']) ? $sd['age'] : null;
    $age = is_int($age) || is_float($age) || (is_string($age) && preg_match('/^\d+(\.\d+)?$/D', $age)) ?
        (float) $age : -1.0;
    $why = mel_tier_why($sd);
    return array(
        'url' => $url,
        'hash' => $hash,
        'cached' => $cached,
        'seeders' => isset($tor['seeders']) && is_int($tor['seeders']) && $tor['seeders'] >= 0 ? $tor['seeders'] : null,
        'age' => $age >= 0 && $age < 1e9 ? $age : null,
        'service' => mel_service_name(mel_str($svc, 'id')),
        'resolution' => $res,
        'badges' => mel_badges($pf, $res, $file . ' ' . $folder),
        'audio_full' => mel_audio_text($pf),
        'tracks' => $tracks,
        'subs' => array_values($subs),
        'group' => mel_cut($group, 60),
        'expr' => mel_cut($ranked !== '' ? $ranked : $expr, 60),
        'network' => in_array(mel_str($pf, 'quality'), array('WEB-DL', 'WEBRip'), true) ||
            (mel_str($pf, 'quality') === 'HDRip' && preg_match('/web[ .\-_]?dl[ .\-_]?rip/i', "$file $folder")) ?
            mel_cut(mel_str($pf, 'network'), 60) : '',
        'pack' => $series && $pack > mel_num($size) * 1.05 ? $pack : 0.0,
        'rate' => $rate,
        'rate_approx' => $approx,
        'rate_src' => $rate > 0 ? $rate_src : '',
        'quality' => mel_cut(mel_str($pf, 'quality'), MEL_TEXT_MAX),
        'size' => mel_num($size),
        'langs' => mel_track_langs($tracks, array_values($langs)),
        'probed_langs' => array_values($probed),
        'trackers' => $trackers,
        'addon' => mel_cut(mel_str($sd, 'addon'), 60),
        'addons' => mel_addons(mel_arr($sd, 'sources'), mel_str($svc, 'id'), mel_str($sd, 'addon')),
        'release_url' => mel_release_url(isset($sd['infoUrl']) ? $sd['infoUrl'] : null),
        'pf_seasons' => isset($pf['seasons']) && is_array($pf['seasons']) && $pf['seasons'] ?
            mel_ints($pf['seasons']) : null,
        'pf_episodes' => mel_ints(mel_arr($pf, 'episodes')),
        'names' => array($folder, $file),
        'label' => $label !== '' ? $label : mel_plain_name($name),
        'raw' => $st,
        'ord' => 0,
        'tier_why' => $why,
        // Of a file only: a name of no video extension is that of the release (JacRed, Comet, StremThru Torz).
        'nm' => $series || !mel_ts_video($file) ? '' : mel_nm_word($file, $titles),
        'nm_known' => $series || mel_ts_video($file));
}

// The words of a file that is not the film (the owner 11.12.2026), a regular expression of each word: its spellings in
// one (trailer / трейлер / трэйлер / TLR, teaser / тизер), the English with a plural "s", the Russian with the endings
// of the cases, the words of two with one separator. "й" either way: as one letter or decomposed, "и" and U+0306 (NFD,
// names of macOS; no Normalizer in the PHP of the Dune); no word has "ё".
/**
 * @return array<string, string>
 */
function mel_nm_dict()
{
    $ru = '(?:ами|ам|ах|ов|ом|а|у|е|ы)?';
    return array('trailer' => "trailers?|тр[еэ](?:й|и\x{0306})лер$ru|tlr", 'teaser' => "teasers?|тизер$ru",
        'sample' => 'samples?', 'preview' => 'previews?', 'featurette' => 'featurettes?', 'making' => 'making[ ._-]of',
        'deleted' => 'deleted[ ._-]scenes', 'qa' => 'q(?:&|and|[ ._-](?:&|and)[ ._-])a');
}

// The first word of mel_nm_dict in file name $file, whole (no letter nor digit on either side), any case, as the name
// has it; a word of which any spelling is a whole word of one of $titles (of the card) never counts. '' none.
/**
 * @param string $file
 * @param list<string> $titles
 * @return string
 */
function mel_nm_word($file, $titles)
{
    $dict = mel_nm_dict();
    $whole = '/(?<![\p{L}\p{N}])(?:%s)(?![\p{L}\p{N}])/iu';
    // Most names have none: one match of all the words.
    if ($file === '' || !preg_match_all(sprintf($whole, implode('|', $dict)), $file, $m))
        return '';
    foreach ($m[0] as $hit)
    {
        foreach ($dict as $re)
        {
            if (!preg_match('/^(?:' . $re . ')$/iuD', $hit))
                continue;
            foreach ($titles as $t)
            {
                if (preg_match(sprintf($whole, $re), $t))
                    continue 3;
            }
            return $hit;
        }
    }
    return '';
}

// The years of streamData.unconfirmed believed: of four digits (the screen has room for them).
define('MEL_TIER_YEAR_MIN', 1000);
define('MEL_TIER_YEAR_MAX', 9999);

// Characters of a title of a part of streamData.unconfirmed kept (mel_tier_why): a longer one is cut with "…".
define('MEL_TIER_PART_MAX', 100);

// The mark of the tier of streamData $sd of a stream (the fork of AIOStreams: "unconfirmed": {"reason":
// "year", "releaseYear": 2006, "titleYear": 2011[, "titleYearEnd": 2013]}; {"reason": "part", "partTitles":
// {"ru": "…", "en": "…"}}) -> array(code: the reason, data: the fields of its code - of reason part ru, en: the
// titles of the other part, one line of at most MEL_TIER_PART_MAX characters, '' when not a string, nothing visible
// or of another code, both kept, the language of the screen is not known here; of reason year and of any other
// code ry, ty, te: the year of the release, of the title, the end of the years of the title - an int of four
// digits, else null; the dates of reason date are not kept). null: no mark - none, or not an object with a string
// reason (true, a string, {}): a row of the main list, as of a server without the tier.
/**
 * @param array<mixed> $sd
 * @return MelTierWhy|null
 */
function mel_tier_why($sd)
{
    $u = isset($sd['unconfirmed']) ? $sd['unconfirmed'] : null;
    if (!is_array($u) || !isset($u['reason']) || !is_string($u['reason']))
        return null;
    // A code of a later server is shown by the general text (mel_tier_text): only its letters kept.
    $c = preg_match('/^[a-z_]{1,40}\z/', $u['reason']) ? $u['reason'] : '';
    $d = array();
    if ($c === 'part')
    {
        $p = isset($u['partTitles']) && is_array($u['partTitles']) ? $u['partTitles'] : array();
        foreach (array('ru', 'en') as $l)
        {
            // Invisible characters at the ends go too (mel_addon_name): of only those no title.
            $t = isset($p[$l]) && is_string($p[$l]) ? mel_addon_name(mel_clean(mel_one_line($p[$l]))) : '';
            $d[$l] = mel_error_cut($t, MEL_TIER_PART_MAX);
        }
    }
    else
    {
        foreach (array('ry' => 'releaseYear', 'ty' => 'titleYear', 'te' => 'titleYearEnd') as $k => $f)
            $d[$k] = isset($u[$f]) && is_int($u[$f]) && $u[$f] >= MEL_TIER_YEAR_MIN && $u[$f] <= MEL_TIER_YEAR_MAX ?
                $u[$f] : null;
    }
    return array('code' => $c, 'data' => $d);
}

// streamData.infoUrl $v (the Melange server: <comments> of Torznab) as it
// came, '' unless an http(s) URL (any case) of at most MEL_RELEASE_URL_MAX bytes
// (a cut one is broken), of printable ASCII only, with a host and no user
// part. Other servers check none of it; it is never logged.
/**
 * @param mixed $v
 * @return string
 */
function mel_release_url($v)
{
    if (!is_string($v) || strlen($v) > MEL_RELEASE_URL_MAX || preg_match('/[^\x21-\x7E]/', $v) ||
        !preg_match('~^https?://([^/?#]*)~i', $v, $m))
        return '';
    return preg_match('/^(?:[A-Za-z0-9._-]+|\[[0-9A-Fa-f:.]+\])(?::[0-9]{1,5})?$/D', $m[1]) ? $v : '';
}

// A P2P row (url '', hash set): TorrServer plays it.
/**
 * @param MelRow $r
 * @return bool
 */
function mel_is_p2p($r)
{
    return $r['url'] === '';
}

// A row of the tier "Не подтверждены": its reason is there (mel_tier_why), null - of the main list.
/**
 * @param MelRow $r
 * @return bool
 */
function mel_row_tier($r)
{
    return $r['tier_why'] !== null;
}

// infoHash of stream $st of a reply (of streamData.torrent, else its own:
// P2P), lower case; '' none or not 40 hex digits.
/**
 * @param array<mixed> $st
 * @return string
 */
function mel_st_hash($st)
{
    $tor = mel_arr(mel_arr($st, 'streamData'), 'torrent');
    $hash = strtolower(mel_str($tor, 'infoHash') !== '' ? mel_str($tor, 'infoHash') : mel_str($st, 'infoHash'));
    return preg_match('/^[0-9a-f]{40}$/D', $hash) ? $hash : '';
}

// The file name of stream $st (streamData, else behaviorHints), '' none.
/**
 * @param array<mixed> $st
 * @return string
 */
function mel_st_file($st)
{
    $sd = mel_arr($st, 'streamData');
    return mel_str($sd, 'filename') !== '' ? mel_str($sd, 'filename') : mel_str(mel_arr($st, 'behaviorHints'), 'filename');
}

// The size of the file of stream $st as it came (streamData, else behaviorHints.videoSize), '' none.
/**
 * @param array<mixed> $st
 * @return string
 */
function mel_st_size($st)
{
    $sd = mel_arr($st, 'streamData');
    return mel_str($sd, 'size') !== '' ? mel_str($sd, 'size') : mel_str(mel_arr($st, 'behaviorHints'), 'videoSize');
}

// The key of a release in the rest of a uid (mel_vod_link) and in wh_release: its infoHash, or the key of
// mel_nf_key of a row of none. A piece of a regular expression, no group of its own.
define('MEL_REL_RE', '[0-9a-f]{40}|nf-[0-9a-f]{12}');

// $t is a key of MEL_REL_RE.
/**
 * @param mixed $t
 * @return bool
 */
function mel_rel_key_ok($t)
{
    return is_string($t) && preg_match('/^(?:' . MEL_REL_RE . ')$/D', $t) === 1;
}

// Key $t of a release (MEL_REL_RE) is that of mel_nf_key, of a row with no infoHash: Debrid only, no way through
// TorrServer; several files of its release may come as rows of one key (mel_row_takes_bar).
/**
 * @param string $t
 * @return bool
 */
function mel_rel_nf($t)
{
    return strncmp($t, 'nf-', 3) === 0;
}

// The key of stream $st of a reply with no infoHash, "nf-<12 hex>": of the name of its release and the size. The name:
// of a pack its folder (streamData.folderName; there the size is of the whole release: one key for all its episodes,
// as an infoHash), else that of the file - one release comes with its name as the folder of one episode and as the
// file, no folder, of another: one key. No size: the name of the file alone (a folder with no size is not taken:
// several releases share one). The names as mel_str gives them (trimmed, in UTF-8), the size in bytes. '' no name.
/**
 * @param array<mixed> $st
 * @return string
 */
function mel_nf_key($st)
{
    $size = mel_num(mel_st_size($st));
    $size = $size > 0 ? sprintf('%.0f', $size) : '';
    $folder = mel_str(mel_arr($st, 'streamData'), 'folderName');
    $name = $folder !== '' && $size !== '' ? $folder : mel_st_file($st);
    return $name !== '' ? 'nf-' . substr(md5($name . "\x00" . $size), 0, 12) : '';
}

// The extensions of a video file (mel_ts_video, mel_merge_base; segments.php too: a known extension other
// than Matroska skips the head read), a piece of a regular expression.
define('MEL_VIDEO_EXT', 'mkv|mp4|m4v|avi|mov|wmv|ts|m2ts|mts|mpg|mpeg|vob|webm|flv|divx');

// Path $path names a video file, by its extension (files of TorrServer, mel_merge_key).
/**
 * @param string $path
 * @return bool
 */
function mel_ts_video($path)
{
    return preg_match('/\.(' . MEL_VIDEO_EXT . ')$/iD', $path) === 1;
}

// --- One row of a file cached on several Debrid services (0.56.0).
// The dedup of AIOStreams (cached: per_service) leaves a copy of the release
// per service; mel_fetch makes them one row. Such a row keeps its copies in
// 'copies' (mel_row_copy_of: the reply order) and the one in 'copy' on top:
// the fields of mel_row_copy_of of the row are those of that copy
// (mel_row_use). A row of one copy has neither key.

// streamData.service.id of the stream of row $r, '' for none.
/**
 * @param MelRow|MelRel $r
 * @return string
 */
function mel_row_svc($r)
{
    return mel_str(mel_arr(mel_arr($r['raw'], 'streamData'), 'service'), 'id');
}

// Name of the service of copy $c (MelCopy): by its svc (mel_service_name).
/**
 * @param MelCopy $c
 * @return string
 */
function mel_copy_service($c)
{
    return mel_service_name($c['svc']);
}

// The copy of the fields of row $r on top: all that its start, the stream
// check and the screens read of it; svc - the service whose name is computed
// (mel_copy_service).
/**
 * @param MelRow|MelRel $r
 * @return MelCopy
 */
function mel_row_copy_of($r)
{
    return array('svc' => mel_row_svc($r), 'url' => $r['url'], 'addon' => $r['addon'],
        'addons' => $r['addons'], 'raw' => $r['raw']);
}

// Index of the copy to play of $copies (the reply order, all cached): the
// first one of service $main (the main Debrid, mel_debrid_main_read), else
// the one first in the reply.
/**
 * @param list<MelCopy> $copies
 * @param string $main
 * @return int
 */
function mel_copy_pick($copies, $main)
{
    foreach ($copies as $i => $c)
    {
        if ($main !== '' && $c['svc'] === $main)
            return $i;
    }
    return 0;
}

// Row $r with the copy of mel_copy_pick($main) on top; a row of one copy as it is.
/**
 * @param MelRow $r
 * @param string $main
 * @return MelRow
 */
function mel_row_pick($r, $main)
{
    return isset($r['copies']) ? mel_row_use($r, mel_copy_pick($r['copies'], $main)) : $r;
}

// Row $r with copy $i of its copies on top: its fields (mel_row_copy_of) but svc,
// its service by the svc of that copy (mel_copy_service).
/**
 * @param MelRow $r
 * @param int $i
 * @return MelRow
 */
function mel_row_use($r, $i)
{
    if (!isset($r['copies'][$i]))
        return $r;
    $c = $r['copies'][$i];
    foreach ($c as $f => $v)
    {
        if ($f !== 'svc')
            $r[$f] = $v;
    }
    $r['service'] = mel_copy_service($c);
    $r['copy'] = $i;
    return $r;
}

// What tells the release of row $r from the others of its list (MEL_REL_RE): its infoHash, else the key of
// mel_nf_key of its stream - of the first copy of a row of copies, whichever is on top (mel_row_use); '' none.
// For "the same release" (the uid, the cursor, the bar, "Continue"); a torrent needs $r['hash'] itself.
/**
 * @param MelRow $r
 * @return string
 */
function mel_row_rel($r)
{
    if ($r['hash'] !== '')
        return $r['hash'];
    return mel_nf_key(isset($r['copies'][0]) ? $r['copies'][0]['raw'] : $r['raw']);
}

// Names of the services of row $r: of the copy on top, then of the others in
// the reply order ('' unknown kept); a row of one copy: its service.
/**
 * @param MelRow $r
 * @return list<string>
 */
function mel_row_services($r)
{
    $out = array($r['service']);
    if (isset($r['copies'], $r['copy']))
    {
        foreach ($r['copies'] as $i => $c)
        {
            if ($i !== $r['copy'])
                $out[] = mel_copy_service($c);
        }
    }
    return $out;
}

// Row $r for the automatic choice of main Debrid $main: a list rebuilt from its rows after another sort or the main
// Debrid of its menu (mel_list_state with $auto: mel_gc_sort, mel_gc_main), and a start from a list or play_action when
// the main one of the page changed since the list (mel_play_pick: mel_play, mel_gc_input). A file of several releases
// (mel_twin_row): its release of mel_twin_best ($main) on top (mel_row_release), then the copy of mel_copy_pick
// (mel_row_pick) as at the parse; a row of one release - its copy as mel_row_pick. The other releases stay in
// 'releases'. Not for a release chosen explicitly or by its hash (TorrServer pack, "Continue" through it).
/**
 * @param MelRow $r
 * @param string $main
 * @return MelRow
 */
function mel_row_pick_auto($r, $main)
{
    if (isset($r['releases'], $r['release']))
    {
        $b = mel_twin_best($r['releases'], $main);
        if ($b !== $r['release'])
            $r = mel_row_release($r, $b);
    }
    return mel_row_pick($r, $main);
}

// Copies of a file in one row at most (mel_merge_find): its merge is quadratic in them.
define('MEL_MERGE_MAX', 8);

// Sizes of one file the add-ons of two services give (mel_merge_size): at
// most this times apart, or GiB told as GB (MediaFusion), within 1 %.
define('MEL_MERGE_SIZE', 1.05);
define('MEL_MERGE_GIB_GB', 1073741824 / 1e9);

// What the merge compares of stream $st of a reply (the raw of a row of
// mel_row; $series: of an episode): the service, infoHash, the file (its
// name, norm - the name in letters and digits, lower case; its index in the
// torrent: -1 unknown), the size, base - the name of mel_merge_base, nk - the key of the index by base and the size
// ('' no name or size), whole - a copy of a movie named after the
// release (no index, a name of no video: the size is of the release, of one
// file mostly); null for a stream never merged: not cached (true), P2P (no
// http URL), no service. Of the stream: a stream past the limit of the list
// is looked at so, before mel_row (mel_fetch); the size of a stream of none of no infoHash: mel_merge_sized.
/**
 * @param array<mixed> $st
 * @param bool $series
 * @return MelMergeKey|null
 */
function mel_merge_key($st, $series)
{
    $sd = mel_arr($st, 'streamData');
    $svc = mel_arr($sd, 'service');
    $id = mel_str($svc, 'id');
    if (!isset($svc['cached']) || $svc['cached'] !== true || $id === '' || !preg_match('~^https?://~', mel_str($st, 'url')))
        return null;
    $tor = mel_arr($sd, 'torrent');
    $idx = isset($tor['fileIdx']) ? $tor['fileIdx'] : (isset($st['fileIdx']) ? $st['fileIdx'] : null);
    $idx = is_int($idx) && $idx >= 0 ? $idx : -1;
    $file = mel_st_file($st);
    $size = mel_num(mel_st_size($st));
    $norm = preg_replace('/[^\p{L}\p{N}]+/u', '', $file);
    $base = mel_merge_base($file);
    return array('svc' => $id, 'hash' => mel_st_hash($st), 'file' => $file,
        'norm' => is_string($norm) ? mb_strtolower($norm, 'UTF-8') : $file, 'idx' => $idx,
        'size' => $size, 'base' => $base, 'nk' => $base !== '' && $size > 0 ? $base . "\x00" . sprintf('%.0f', $size) : '',
        'whole' => !$series && $idx < 0 && $file !== '' && !mel_ts_video($file));
}

// The name of file $file a copy of no infoHash is merged by (mel_merge_same): without the extension of a video
// (MediaFusion names the file of a release with none, the add-ons of other services with it: the owner 06.12.2026), in
// letters and digits, lower case; '' none of them.
/**
 * @param string $file
 * @return string
 */
function mel_merge_base($file)
{
    $b = preg_replace('/[^\p{L}\p{N}]+/u', '', (string) preg_replace('/\.(' . MEL_VIDEO_EXT . ')$/iD', '', $file));
    return is_string($b) ? mb_strtolower($b, 'UTF-8') : '';
}

// Key $k (mel_merge_key) of a stream of no infoHash and no size with the size of the earlier streams of its name
// (mel_merge_base) in $mx (mel_row_merge notes them) when they have one size, its nk with it: MediaFusion gives no size
// to a copy of one service and gives it to that of another (the owner 06.12.2026). Two sizes of the name tell no file:
// $k as it is; so a key of a stream with an infoHash or a size, or null.
/**
 * @param MelMerge $mx
 * @param MelMergeKey|null $k
 * @return MelMergeKey|null
 */
function mel_merge_sized($mx, $k)
{
    if (!$k || $k['hash'] !== '' || $k['size'] > 0 || $k['base'] === '' || !isset($mx['sizes'][$k['base']]) ||
        count($mx['sizes'][$k['base']]) !== 1)
        return $k;
    $k['size'] = $mx['sizes'][$k['base']][0];
    $k['nk'] = $k['base'] . "\x00" . sprintf('%.0f', $k['size']);
    return $k;
}

// Sizes $a, $b (bytes, 0 unknown) are of one file (MEL_MERGE_SIZE).
/**
 * @param float $a
 * @param float $b
 * @return bool
 */
function mel_merge_size($a, $b)
{
    if ($a <= 0 || $b <= 0)
        return false;
    $r = max($a, $b) / min($a, $b);
    return $r <= MEL_MERGE_SIZE || abs($r / MEL_MERGE_GIB_GB - 1) <= 0.01;
}

// Copies $a, $b (mel_merge_key) are of one file: both with an infoHash - the
// same one and the same file (by the index, the name, the size: below), or one
// of them whole of the size of the other (mel_merge_size); else (MediaFusion
// has no infoHash) the same name of the file (mel_merge_base) and the size in bytes.
// -> how: 'hash' the same file index (or the name where an index is unknown),
// 'renum' another index of the same name and size in bytes, 'whole' a copy named
// after the release, 'name' by the name and size, '' not one file.
/**
 * @param MelMergeKey $a
 * @param MelMergeKey $b
 * @return string
 */
function mel_merge_same($a, $b)
{
    if ($a['hash'] !== '' && $b['hash'] !== '')
    {
        if ($a['hash'] !== $b['hash'])
            return '';
        // The index and the name: each compared where both have it, one of them at least.
        $idx = $a['idx'] >= 0 && $b['idx'] >= 0;
        $name = $a['file'] !== '' && $b['file'] !== '';
        // The name in letters and digits; as it is where one has none of them.
        $norm = $a['norm'] !== '' && $b['norm'] !== '';
        $same_name = !$name || ($norm ? $a['norm'] === $b['norm'] : $a['file'] === $b['file']);
        $same_idx = !$idx || $a['idx'] === $b['idx'];
        $bytes = $a['size'] > 0 && $a['size'] == $b['size'];
        // The add-ons of services number the files of a torrent each in its own
        // way: another index of the name and the size in bytes is the file too -
        // not of a file its size tells not (mel_size_blind).
        $renumbered = $name && $bytes && !mel_size_blind($a['file']) && !mel_size_blind($b['file']);
        if (($idx || $name) && $same_name && $same_idx)
            return 'hash';
        if (($idx || $name) && $same_name && $renumbered)
            return 'renum';
        return ($a['whole'] || $b['whole']) && mel_merge_size($a['size'], $b['size']) ? 'whole' : '';
    }
    return $a['base'] !== '' && $a['base'] === $b['base'] && $a['size'] > 0 && $a['size'] == $b['size'] ? 'name' : '';
}

// Copy $k (mel_merge_key) is of the file of every copy of a group, $keys
// (mel_merge_same of each): so an infoHash of it, where it has one, is that of
// each copy with one (a copy of no infoHash joined by the name never takes
// one of another infoHash in). -> 'hash' one of them by the same file index,
// 'renum' by another index of the same name and size in bytes, 'whole' by a copy
// named after the release, 'name' all by the name and size; '' not of that file.
/**
 * @param list<MelMergeKey> $keys
 * @param MelMergeKey $k
 * @return string
 */
function mel_merge_group($keys, $k)
{
    $rank = array('name' => 0, 'whole' => 1, 'renum' => 2, 'hash' => 3);
    $by = 'name';
    foreach ($keys as $g)
    {
        $how = mel_merge_same($g, $k);
        if ($how === '')
            return '';
        if ($rank[$how] > $rank[$by])
            $by = $how;
    }
    return $by;
}

// The state of mel_row_merge over one reply, of an episode: $series; of mel_twin_add too (tw, tw_h, tw_m, tw_v, twin_of).
/**
 * @param bool $series
 * @return MelMerge
 */
function mel_merge_start($series)
{
    return array('g' => array(), 'hash' => array(), 'name' => array(), 'sizes' => array(), 'by_hash' => 0, 'by_renum' => 0,
        'by_whole' => 0, 'by_name' => 0, 'absorbed' => 0, 'untier' => 0, 'series' => $series, 'tw' => array(), 'tw_h' => array(),
        'tw_m' => array(), 'tw_v' => array(), 'twin_of' => array());
}

// The row of $mx (mel_merge_start) copy $k (mel_merge_key) joins: of the file
// of each of its copies (mel_merge_group), none of the service of $k, fewer
// than MEL_MERGE_MAX copies -> array(its index, how: 'hash', 'renum', 'whole' or 'name'); one with a copy of the service of $k,
// that copy of the file by the name (one of the two of no infoHash: another add-on of it, mel_row_merge) -> array(its index,
// 'absorb'); null none.
/**
 * @param MelMerge $mx
 * @param MelMergeKey $k
 * @return array{int, string}|null
 */
function mel_merge_find($mx, $k)
{
    $cand = $k['hash'] !== '' && isset($mx['hash'][$k['hash']]) ? $mx['hash'][$k['hash']] : array();
    if ($k['nk'] !== '' && isset($mx['name'][$k['nk']]))
        $cand = array_merge($cand, $mx['name'][$k['nk']]);
    foreach ($cand as $gi)
    {
        $g = $mx['g'][$gi];
        $by = count($g['keys']) >= MEL_MERGE_MAX ? '' : mel_merge_group($g['keys'], $k);
        $ci = array_search($k['svc'], $g['svcs'], true);
        if ($by !== '' && $ci !== false)
            $by = mel_merge_same($g['keys'][$ci], $k) === 'name' ? 'absorb' : '';
        if ($by !== '')
            return array($gi, $by);
    }
    return null;
}

// Row $r (mel_row, before mel_row_voices) cached on a service, of the file of
// an earlier row of $rows (mel_merge_find; the list mel_fetch makes): a copy
// of it there (the copy first in the reply stays on top, the list picks one:
// mel_list_state; the row without an infoHash gets that of the copy) -> true.
// Else false: $r is the next row of $rows, the caller puts it there; $mx
// (mel_merge_start) notes it. Not merged: not cached, P2P, a copy of the same
// service (but another add-on of it by the name: mel_row_absorb, true), a row of MEL_MERGE_MAX copies. A row of the
// tier with a copy of the main list (either first): of the main list, counted in $mx['untier']; so a row not of the
// film (nm) with a copy of the film. The size of every row looked at, by its name, noted for a copy of none after it
// (mel_merge_sized).
/**
 * @param list<MelRow> $rows
 * @param MelMerge $mx
 * @param MelRow $r
 * @return bool
 */
function mel_row_merge(&$rows, &$mx, $r)
{
    $k = mel_merge_key($r['raw'], $mx['series']);
    $base = $k ? $k['base'] : mel_merge_base(mel_st_file($r['raw']));
    $size = mel_num(mel_st_size($r['raw']));
    if ($base !== '' && $size > 0 && !(isset($mx['sizes'][$base]) && in_array($size, $mx['sizes'][$base])))
        $mx['sizes'][$base][] = $size;
    $k = mel_merge_sized($mx, $k);
    if (!$k)
        return false;
    $f = mel_merge_find($mx, $k);
    if ($f && $f[1] === 'absorb' && isset($rows[$f[0]]))
    {
        mel_row_absorb($rows, $mx, $f[0], $r, $k);
        return true;
    }
    if ($f && isset($rows[$f[0]]))
    {
        list($gi, $by) = $f;
        $row = $rows[$gi];
        if (!isset($row['copies']))
            $row['copies'] = array(mel_row_copy_of($row));
        $row['copies'][] = mel_row_copy_of($r);
        // The languages read of the file ('probed_langs') of either copy: the file is one; so its size, where the row
        // has none (an add-on gave none).
        $row['probed_langs'] = array_values(array_unique(array_merge($row['probed_langs'], $r['probed_langs'])));
        if ($row['size'] <= 0)
            $row['size'] = $r['size'];
        if ($row['hash'] === '' && $k['hash'] !== '')
        {
            $row['hash'] = $k['hash'];
            mel_merge_hashed($mx, $gi, $k['hash'], $r['raw']);
        }
        // A copy of the main list makes the row one of it, as the server tells a file (mel_tier_why).
        if (mel_row_tier($row) && !mel_row_tier($r))
            $mx['untier']++;
        $row = mel_row_keep_marks($row, $r);
        $rows[$gi] = mel_row_use($row, 0);
        $g = $mx['g'][$gi];
        $g['svcs'][] = $k['svc'];
        $g['keys'][] = $k;
        $mx['g'][$gi] = $g;
        // Full: out of the index, never a candidate again (a reply of many copies stays linear).
        if (count($g['keys']) >= MEL_MERGE_MAX)
        {
            if ($row['hash'] !== '' && isset($mx['hash'][$row['hash']]))
                $mx['hash'][$row['hash']] = array_values(array_diff($mx['hash'][$row['hash']], array($gi)));
            $nk = $g['keys'][0]['nk'];
            if ($nk !== '' && isset($mx['name'][$nk]))
                $mx['name'][$nk] = array_values(array_diff($mx['name'][$nk], array($gi)));
        }
        if ($by === 'hash')
            $mx['by_hash']++;
        else if ($by === 'renum')
            $mx['by_renum']++;
        else if ($by === 'whole')
            $mx['by_whole']++;
        else
            $mx['by_name']++;
        return true;
    }
    $gi = count($rows);
    $mx['g'][$gi] = array('keys' => array($k), 'svcs' => array($k['svc']));
    if ($k['hash'] !== '')
        $mx['hash'][$k['hash']][] = $gi;
    if ($k['nk'] !== '')
        $mx['name'][$k['nk']][] = $gi;
    return false;
}

// Row $row of a file with copy $x of it joined (mel_row_merge, mel_row_absorb; a release of it, mel_twin_row): a mark
// stays only if each copy has it - the tier "Не подтверждены" (tier_why, mel_row_tier) and not the film (nm; a copy of no
// nm_known is of none: the row takes the nm of $x of it where it has none). The count of the rows the tier leaves
// (untier) is the caller's.
/**
 * @param MelRow $row
 * @param MelRow $x
 * @return MelRow
 */
function mel_row_keep_marks($row, $x)
{
    if (!mel_row_tier($x))
        $row['tier_why'] = null;
    if (!$row['nm_known'])
    {
        $row['nm'] = $x['nm'];
        $row['nm_known'] = $x['nm_known'];
    }
    elseif ($x['nm_known'] && $x['nm'] === '')
        $row['nm'] = '';
    return $row;
}

// Row $r (mel_row_merge), key $k, of the file of the copy of its service of row $gi of $rows by the name (mel_merge_find:
// 'absorb'): one of them of no infoHash (MediaFusion) - another add-on of that copy, the owner 06.12.2026. The one of an
// infoHash stays: $r of one takes the place of a copy of none (its fields the row's, the other copies kept), else it
// joins the copy; the add-ons of both (mel_addons_join), the languages of the file, its size, the tier and nm as of a
// copy; the key of the stream of no infoHash of the copy that goes in 'nf_rels' (mel_row_nf_rels).
/**
 * @param list<MelRow> $rows
 * @param MelMerge $mx
 * @param int $gi
 * @param MelRow $r
 * @param MelMergeKey $k
 * @return void
 */
function mel_row_absorb(&$rows, &$mx, $gi, $r, $k)
{
    $row = $rows[$gi];
    $g = $mx['g'][$gi];
    $ci = (int) array_search($k['svc'], $g['svcs'], true);
    $copies = isset($row['copies']) ? $row['copies'] : array(mel_row_copy_of($row));
    $mine = mel_row_copy_of($r);
    $was = $row;
    $mx['untier'] += mel_row_tier($row) && !mel_row_tier($r) ? 1 : 0;
    $probed = array_values(array_unique(array_merge($row['probed_langs'], $r['probed_langs'])));
    $size = max($row['size'], $r['size']);
    $keep = $k['hash'] === '' || $g['keys'][$ci]['hash'] !== '';
    $nf = isset($row['nf_rels']) ? $row['nf_rels'] : array();
    $list = array();
    foreach ($copies as $i => $c)
    {
        if ($i === $ci)
        {
            // The stream of the copy that goes: its key for the history of it, of no infoHash (mel_row_nf_rels).
            $gone = $keep ? $r['raw'] : $c['raw'];
            $key = mel_st_hash($gone) === '' ? mel_nf_key($gone) : '';
            if ($key !== '' && !in_array($key, $nf, true))
                $nf[] = $key;
            $top = $keep ? $c : $mine;
            $top['addons'] = mel_addons_join($top, $keep ? $mine : $c);
            $c = $top;
        }
        $list[] = $c;
    }
    if (!$keep)
    {
        if ($row['hash'] === '')
            mel_merge_hashed($mx, $gi, $k['hash'], $r['raw']);
        $g['keys'][$ci] = $k;
        $mx['g'][$gi] = $g;
        $row = $r;
    }
    $row['probed_langs'] = $probed;
    if ($nf)
        $row['nf_rels'] = $nf;
    if ($row['size'] <= 0)
        $row['size'] = $size;
    $row = mel_row_keep_marks(mel_row_keep_marks($row, $was), $r);
    if (count($list) > 1)
    {
        $row['copies'] = $list;
        $row = mel_row_use($row, 0);
    }
    else
        $row['addons'] = $list[0]['addons'];
    $rows[$gi] = $row;
    $mx['absorbed']++;
}

// Row $gi of $mx (mel_merge_start) of no infoHash got infoHash $hash of stream $st, a copy of it (mel_row_merge,
// mel_row_absorb): in the index of the infoHashes, noted for the rows of its file (mel_twin_late).
/**
 * @param MelMerge $mx
 * @param int $gi
 * @param string $hash
 * @param array<mixed> $st
 * @return void
 */
function mel_merge_hashed(&$mx, $gi, $hash, $st)
{
    $mx['hash'][$hash][] = $gi;
    mel_twin_late($mx, $gi, $st);
}

// The add-ons of copies $a, then of $b (MelCopy) not among them (names compared ignoring case), MEL_ADDONS_MAX at most;
// a copy of none (fewer than 2 there, mel_addons) of its own add-on, cached (a merged copy is of a cached stream,
// mel_merge_key). Fewer than 2: array() - the screens show 'addon'.
/**
 * @param MelCopy $a
 * @param MelCopy $b
 * @return list<MelAddon>
 */
function mel_addons_join($a, $b)
{
    $out = array();
    $seen = array();
    foreach (array($a, $b) as $c)
    {
        $own = mel_addon_name($c['addon']);
        foreach ($c['addons'] ? $c['addons'] : ($own !== '' ? array(array('addon' => $own, 'cached' => true)) : array()) as $x)
        {
            $key = mb_strtolower($x['addon'], 'UTF-8');
            if (!isset($seen[$key]) && count($out) < MEL_ADDONS_MAX)
                $out[] = $x;
            $seen[$key] = true;
        }
    }
    return count($out) >= 2 ? $out : array();
}

// --- One row of a file of several releases (the owner 06.12.2026): the rows of one file - its size in bytes and its
// episode, whatever its name (of a rounded size, mel_size_round: its name too), the voices of the names agreeing
// (mel_twin_same) - of other infoHashes, each with a URL
// of Debrid, are one row (mel_twin_fold). The release on top plays (mel_twin_best), the others fill what it lacks (mel_twin_fill). Such a row keeps its releases in 'releases' (MelRel,
// the reply order) and the index of the one on top in 'release': the fields of mel_row_release_of of the row are those
// of that release (mel_row_release), but 'trackers' - of all of them (mel_twin_trackers). The truth is in the flat
// fields of the row; releases[x] is a snapshot of each, for its infoHash, its copies and its trackers, so
// mel_row_release($r, $r['release']) changes nothing. Not P2P (TorrServer: no cache to pick by), not a row of no
// infoHash (mel_row_merge joins those by the name already), not a .vob (VTS_01_1.VOB of each DVD is often of one size,
// as in mel_merge_same). mel_fetch appends every row of a file - another release or another row of an infoHash there
// already, wherever it comes - to the rows as any (mel_row_merge joins its copies on other services to it); the rows
// of a file of two infoHashes or more take no place against MEL_MAX_ROWS (mel_twin_free) and are folded after the
// reply, one row of each infoHash among the releases (mel_twin_row). A file of one infoHash keeps its rows.

// Releases of one file in a row at most; the next ones are rows of their own.
define('MEL_TWIN_MAX', 8);

// File $file is one its size in bytes tells not from others: a .vob (VTS_01_1.VOB of each disc of a DVD is often of one
// size). For "one file by the size" (mel_merge_same, mel_twin_key).
/**
 * @param string $file
 * @return bool
 */
function mel_size_blind($file)
{
    return strtolower(substr($file, -4)) === '.vob';
}

// Size $size in bytes is a rounded one (the owner 06.12.2026): within a byte of a multiple of 0.01 MiB (2^20 / 100
// bytes; 0.01 GiB is 1024 of them) - a size of a page in bytes ("2.18 GB": 2340757176 = 2.18 * 2^30, the Russian
// trackers, JacRed), that of many files - or that multiple as a float32 (Comet, MediaFusion: 5519032832 of 5.14 GiB,
// 13314398208 of 12.4 GiB). The bytes of a file are there once in ~3500. A float (over 2^31 on PHP 5.3), exact to
// 2^53. For "one file by the size" (mel_twin_key).
/**
 * @param float $size
 * @return bool
 */
function mel_size_round($size)
{
    $step = 1048576 / 100;
    $grid = round($size / $step) * $step;
    if ($size <= 0 || abs($size - $grid) < 1)
        return $size > 0;
    $f = unpack('f', pack('f', $grid));
    return is_array($f) && $size == $f[1];
}

// The key of the file of stream $st (mel_twin_same): "<bytes>\0<episode>" - its size and the episode of its
// parsedFile (none: a movie, a name of no number) - of a stream with an infoHash, an http(s) URL, a file name not of
// mel_size_blind, a size and one episode at most; '' else: a pack name of a range of episodes tells no file (the size of the
// pack, of any file of it). The name is not in it: a file of one size and episode is one under other names (another
// group's renaming, "E014" and "S01E14"). A rounded size (mel_size_round) tells no file: "<name>\0<bytes>\0<episode>",
// the file name as it is (the owner 06.12.2026).
/**
 * @param array<mixed> $st
 * @return string
 */
function mel_twin_key($st)
{
    $file = mel_st_file($st);
    $size = mel_num(mel_st_size($st));
    if (mel_st_hash($st) === '' || $file === '' || mel_size_blind($file) || $size <= 0 ||
        !preg_match('~^https?://~', mel_str($st, 'url')))
        return '';
    $eps = array_unique(mel_twin_pf($st, 'episodes'));
    return count($eps) > 1 ? '' : (mel_size_round($size) ? $file . "\x00" : '') . sprintf('%.0f', $size) . "\x00" .
        implode(',', $eps);
}

// The numbers of list $k (episodes, seasons) of the parsedFile of stream $st, sorted; none for none.
/**
 * @param array<mixed> $st
 * @param string $k
 * @return list<int>
 */
function mel_twin_pf($st, $k)
{
    $a = mel_ints(mel_arr(mel_arr(mel_arr($st, 'streamData'), 'parsedFile'), $k));
    sort($a);
    return $a;
}

// Rows $a, $b of a list (mel_row_voices) are of one file, as mel_fetch tells one by the marks of all its rows
// (mel_twin_find): their streams on top of one key (mel_twin_key, not ''), their marks agree (mel_twin_agree) - the
// seasons of those streams (the same or unknown of either: an anime numbered on, "E014", is the "S01E014" of another
// name), the voices of their names (the owner 06.12.2026: one size in bytes of "AlexFilm" and "FoxLife", of "ПМ" and
// "ДБ"), of all the releases of a row (a release of no marks on top of a row of LostFilm is of LostFilm).
/**
 * @param MelRow $a
 * @param MelRow $b
 * @return bool
 */
function mel_twin_same($a, $b)
{
    $k = mel_twin_key($a['raw']);
    return $k !== '' && $k === mel_twin_key($b['raw']) && mel_twin_agree(mel_twin_row_marks($a), mel_twin_row_marks($b));
}

// The marks of row $r (mel_twin_same): of the seasons of its stream on top and its voices (mel_row_voices; a row of
// none, not of a list: of no voices, agreeing with any).
/**
 * @param MelRow $r
 * @return MelTwinMarks
 */
function mel_twin_row_marks($r)
{
    return mel_twin_marks_of(mel_twin_pf($r['raw'], 'seasons'), isset($r['voices']) ? $r['voices'] : mel_voices(array()));
}

// Names parsed by mel_twin_marks at most, then it starts over.
define('MEL_TWIN_NAMES', 256);

// The marks of stream $st (mel_twin_find): of its seasons (mel_twin_pf) and the voices of its names - its folder and
// file, as mel_row_voices reads them for the row. A name parsed once in MEL_TWIN_NAMES names (a reply of the same name
// on many services).
/**
 * @param array<mixed> $st
 * @return MelTwinMarks
 */
function mel_twin_marks($st)
{
    static $memo = array();
    $folder = mel_str(mel_arr($st, 'streamData'), 'folderName');
    $file = mel_st_file($st);
    $id = "$folder\x00$file";
    if (!isset($memo[$id]))
    {
        if (count($memo) >= MEL_TWIN_NAMES)
            $memo = array();
        $p = array();
        foreach (array($folder, $file) as $nm)
        {
            if ($nm !== '' && !isset($p[$nm]))
                $p[$nm] = mel_voices_parse($nm);
        }
        $memo[$id] = mel_twin_marks_of(array(), mel_voices($p));
    }
    $m = $memo[$id];
    $m[0] = mel_twin_pf($st, 'seasons');
    return $m;
}

// What tells a file apart among those of one key (mel_twin_same, mel_twin_find): array(seasons $seasons, the keys of
// the studios of voices $v (mel_voices; mel_voices_same), the types of them), each sorted.
/**
 * @param list<int> $seasons
 * @param MelVoices $v
 * @return MelTwinMarks
 */
function mel_twin_marks_of($seasons, $v)
{
    $s = array_values(array_unique(array_map('mel_voices_same', $v['studios'])));
    $t = $v['types'];
    sort($seasons);
    sort($s);
    sort($t);
    return array($seasons, $s, $t);
}

// Marks $a, $b (mel_twin_marks) agree: each the same or none of either.
/**
 * @param MelTwinMarks $a
 * @param MelTwinMarks $b
 * @return bool
 */
function mel_twin_agree($a, $b)
{
    foreach ($a as $i => $x)
    {
        if ($x && $b[$i] && $x !== $b[$i])
            return false;
    }
    return true;
}

// The first row of the file of stream $st (mel_twin_key; $mx['tw']: the key => the indexes of the first rows of its
// files - the releases of one key whose seasons or voices do not agree are files of their own; $mx['tw_h']: such an
// index => the infoHashes of the file so far, $mx['tw_m']: => the indexes of its other rows, $mx['tw_v']: => the marks
// of its rows, each of the first row of it that has one, mel_twin_marks) -> its index: the first file of the key every
// row of agrees with (mel_twin_same: with those marks). -1: no such file; -2: one, but MEL_TWIN_MAX infoHashes there
// and a new one, or $cut (the rows of the list made, mel_fetch) and an infoHash there already of a file of one infoHash
// so far (it would be a row of its own, past the cut).
/**
 * @param MelMerge $mx
 * @param array<mixed> $st
 * @param bool $cut
 * @return int
 */
function mel_twin_find($mx, $st, $cut = false)
{
    $k = mel_twin_key($st);
    if ($k === '' || !isset($mx['tw'][$k]))
        return -1;
    $m = mel_twin_marks($st);
    foreach ($mx['tw'][$k] as $f)
    {
        if (!mel_twin_agree($m, $mx['tw_v'][$f]))
            continue;
        $hs = $mx['tw_h'][$f];
        $there = in_array(mel_st_hash($st), $hs, true);
        return ($there ? !$cut || count($hs) > 1 : count($hs) < MEL_TWIN_MAX) ? $f : -2;
    }
    return -1;
}

// Row $gi of stream $st appended: a row of the file of row $f (mel_twin_find) noted in $mx['twin_of'], its infoHash
// among those of the file; -1 (no file of its key it agrees with): the first row of a file; -2: none.
/**
 * @param MelMerge $mx
 * @param int $gi
 * @param array<mixed> $st
 * @param int $f
 * @return void
 */
function mel_twin_add(&$mx, $gi, $st, $f)
{
    $k = mel_twin_key($st);
    if ($k === '')
        return;
    $h = mel_st_hash($st);
    $m = mel_twin_marks($st);
    if ($f >= 0 && isset($mx['tw_h'][$f]))
    {
        $mx['twin_of'][$gi] = $f;
        if (!in_array($h, $mx['tw_h'][$f], true))
            $mx['tw_h'][$f][] = $h;
        $mx['tw_m'][$f][] = $gi;
        $v = $mx['tw_v'][$f];
        $mx['tw_v'][$f] = array($v[0] ? $v[0] : $m[0], $v[1] ? $v[1] : $m[1], $v[2] ? $v[2] : $m[2]);
    }
    else if ($f === -1)
    {
        $mx['tw'][$k][] = $gi;
        $mx['tw_h'][$gi] = array($h);
        $mx['tw_v'][$gi] = $m;
    }
}

// Row $gi of no infoHash got that of stream $st (a copy of it, mel_row_merge, mel_row_absorb): noted as mel_twin_add a
// row of $st would be - by the infoHash and the size of $st, not of the stream of the row (it has none, the size maybe
// neither). A row before the first one of its file is the first one then: the file keeps the reply order (mel_twin_fold).
/**
 * @param MelMerge $mx
 * @param int $gi
 * @param array<mixed> $st
 * @return void
 */
function mel_twin_late(&$mx, $gi, $st)
{
    $f = mel_twin_find($mx, $st);
    mel_twin_add($mx, $gi, $st, $f);
    if ($f < 0 || $gi > $f)
        return;
    $k = mel_twin_key($st);
    $fs = array();
    foreach ($mx['tw'][$k] as $x)
        $fs[] = $x === $f ? $gi : $x;
    $mx['tw'][$k] = $fs;
    $mx['tw_h'][$gi] = $mx['tw_h'][$f];
    $mx['tw_v'][$gi] = $mx['tw_v'][$f];
    $mx['tw_m'][$gi] = array_merge(array($f), array_values(array_diff($mx['tw_m'][$f], array($gi))));
    unset($mx['tw_h'][$f], $mx['tw_v'][$f], $mx['tw_m'][$f], $mx['twin_of'][$gi]);
    foreach ($mx['tw_m'][$gi] as $t)
        $mx['twin_of'][$t] = $gi;
}

// Rows noted by mel_twin_add that take no place (those of a file of two infoHashes or more, folded after the reply), of
// the main list only if $main (a copy of the main list makes one of it: mel_row_merge).
/**
 * @param list<MelRow> $rows
 * @param MelMerge $mx
 * @param bool $main
 * @return int
 */
function mel_twin_free($rows, $mx, $main)
{
    $n = 0;
    foreach ($mx['tw_m'] as $f => $gis)
    {
        if (count($mx['tw_h'][$f]) < 2)
            continue;
        foreach ($gis as $gi)
            $n += isset($rows[$gi]) && (!$main || !mel_row_tier($rows[$gi])) ? 1 : 0;
    }
    return $n;
}

// Rows $rows with the other rows of a file of two infoHashes or more ($twin_of: index => the index of the first row of
// the file) folded into the first one (mel_twin_row; $main: the main Debrid), in the order of the first rows; a file of
// one infoHash keeps its rows where they are.
/**
 * @param list<MelRow> $rows
 * @param array<int, int> $twin_of
 * @param string $main
 * @return list<MelRow>
 */
function mel_twin_fold($rows, $twin_of, $main)
{
    $more = array();
    foreach ($twin_of as $gi => $f)
        $more[$f][] = $gi;
    $m = array();
    foreach ($more as $f => $gis)
    {
        // The reply order (mel_twin_late notes a row late).
        sort($gis);
        $g = array($rows[$f]);
        foreach ($gis as $t)
            $g[] = $rows[$t];
        if (count(array_unique(array_map('mel_row_hash', $g))) > 1)
            $m[$f] = $g;
    }
    $out = array();
    foreach ($rows as $gi => $r)
    {
        if (isset($twin_of[$gi]) && isset($m[$twin_of[$gi]]))
            continue;
        $out[] = isset($m[$gi]) ? mel_twin_row($m[$gi], $main) : $r;
    }
    return $out;
}

// The infoHash of row $r (mel_twin_fold).
/**
 * @param MelRow $r
 * @return string
 */
function mel_row_hash($r)
{
    return $r['hash'];
}

// Rows $m of one file (the reply order, two infoHashes or more) -> one row. A release of each infoHash: its first row
// cached, else its first row, what it lacks of the other rows of the infoHash (mel_twin_fill: those not cached, or of
// a service there, mel_row_merge did not join). The row: the release of mel_twin_best ($main: the main Debrid), what it
// lacks of the others in their order (mel_twin_fill), the trackers of all (mel_twin_trackers), the keys of the streams
// of no infoHash of all (mel_row_nf_rels); of the main list if one of the rows is, the film (nm '') too.
/**
 * @param non-empty-list<MelRow> $m
 * @param string $main
 * @return MelRow
 */
function mel_twin_row($m, $main)
{
    $by = array();
    foreach ($m as $x)
    {
        $h = $x['hash'];
        if (!isset($by[$h]))
            $by[$h] = array();
        if ($x['cached'] === true && !($by[$h] && $by[$h][0]['cached'] === true))
            array_unshift($by[$h], $x);
        else
            $by[$h][] = $x;
    }
    $one = array();
    foreach ($by as $xs)
    {
        $rel = $xs[0];
        foreach (array_slice($xs, 1) as $x)
            $rel = mel_twin_fill($rel, $x);
        $one[] = $rel;
    }
    $b = mel_twin_best($one, $main);
    $row = $one[$b];
    $rels = array();
    foreach ($one as $i => $x)
    {
        $rels[] = mel_row_release_of($x);
        if ($i !== $b)
            $row = mel_twin_fill($row, $x);
    }
    $nf = array();
    foreach ($m as $x)
    {
        $row = mel_row_keep_marks($row, $x);
        $nf = array_merge($nf, mel_row_nf_rels($x));
    }
    if ($nf)
        $row['nf_rels'] = array_values(array_unique($nf));
    $row['releases'] = $rels;
    $row['release'] = $b;
    $row['trackers'] = mel_twin_trackers($row);
    return $row;
}

// Index of the release of $m to play (the owner 06.12.2026): cached on the main Debrid $main first, then cached on
// another, then not cached (mel_twin_cache); then the one of more data (mel_twin_score); then the first in the reply.
/**
 * @param non-empty-list<MelRow|MelRel> $m
 * @param string $main
 * @return int
 */
function mel_twin_best($m, $main)
{
    $b = 0;
    $best = -1;
    foreach ($m as $i => $x)
    {
        $v = mel_twin_cache($x, $main) * 100 + mel_twin_score($x);
        if ($v > $best)
        {
            $best = $v;
            $b = $i;
        }
    }
    return $b;
}

// How release $x is cached: 2 - on the main Debrid $main (its copy there, as mel_copy_pick picks it to play), 1 - on
// another service (no main one: on any), 0 - not cached.
/**
 * @param MelRow|MelRel $x
 * @param string $main
 * @return int
 */
function mel_twin_cache($x, $main)
{
    if ($x['cached'] !== true)
        return 0;
    $cs = isset($x['copies']) ? $x['copies'] : array(mel_row_copy_of($x));
    return $main !== '' && $cs[mel_copy_pick($cs, $main)]['svc'] === $main ? 2 : 1;
}

// What row $r tells of its file: audio tracks, the resolution, the source, the picture, the audio badge - one each;
// of a release snapshot (mel_row_release_of): its twin_score kept in the snapshot.
/**
 * @param MelRow|MelRel $r
 * @return int
 */
function mel_twin_score($r)
{
    if (isset($r['twin_score']))
        return $r['twin_score'];
    $b = $r['badges'];
    return ($r['tracks'] ? 1 : 0) + ($b['res'] !== '' ? 1 : 0) + ($b['src'] !== '' ? 1 : 0) + ($b['vis'] !== '' ? 1 : 0) +
        ($b['audio'] ? 1 : 0);
}

// Row $row with what it lacks of row $x of the same file: the resolution, the source (with the quality and the
// platform), the picture, the audio badge, the audio tracks (with their languages), the subtitles, the languages, the
// audio of the card, the release group, the bit rate - each when it has none; the languages read of the file of both;
// the names of both (mel_row_voices reads the voices of all of them: those of a name of no marks on top are of the marks
// of another, they agree, mel_twin_same).
/**
 * @param MelRow $row
 * @param MelRow $x
 * @return MelRow
 */
function mel_twin_fill($row, $x)
{
    $b = $row['badges'];
    $o = $x['badges'];
    if ($b['res'] === '' && $o['res'] !== '')
    {
        $b['res'] = $o['res'];
        $row['resolution'] = $x['resolution'];
    }
    if ($b['src'] === '' && $o['src'] !== '')
    {
        $b['src'] = $o['src'];
        $row['quality'] = $x['quality'];
        if ($row['network'] === '')
            $row['network'] = $x['network'];
    }
    if ($b['vis'] === '')
        $b['vis'] = $o['vis'];
    if (!$b['audio'])
        $b['audio'] = $o['audio'];
    $row['badges'] = $b;
    if (!$row['tracks'] && $x['tracks'])
    {
        $row['tracks'] = $x['tracks'];
        $row['langs'] = mel_track_langs($x['tracks'], $row['langs']);
    }
    foreach (array('subs', 'langs') as $k)
    {
        if (!$row[$k])
            $row[$k] = $x[$k];
    }
    foreach (array('audio_full', 'group') as $k)
    {
        if ($row[$k] === '')
            $row[$k] = $x[$k];
    }
    if ($row['rate'] == 0 && $x['rate'] > 0)
    {
        $row['rate'] = $x['rate'];
        $row['rate_approx'] = $x['rate_approx'];
        $row['rate_src'] = $x['rate_src'];
    }
    $row['probed_langs'] = array_values(array_unique(array_merge($row['probed_langs'], $x['probed_langs'])));
    if (isset($row['names'], $x['names']))
        $row['names'] = array_values(array_unique(array_merge($row['names'], $x['names'])));
    return $row;
}

// The trackers of the releases of row $r (mel_twin_row): of each those of its snapshot (its own; JacRed of none, added
// by mel_fill_tracks); the one on top first, then the others in their order, each once ignoring case.
/**
 * @param MelRow $r
 * @return list<string>
 */
function mel_twin_trackers($r)
{
    $rels = isset($r['releases']) ? $r['releases'] : array();
    $top = isset($r['release']) ? $r['release'] : -1;
    if (isset($rels[$top]))
        $rels = array_merge(array($rels[$top]), array_diff_key($rels, array($top => true)));
    $out = array();
    $seen = array();
    foreach ($rels as $x)
    {
        foreach ($x['trackers'] as $t)
        {
            $key = mb_strtolower($t, 'UTF-8');
            if (!isset($seen[$key]))
            {
                $seen[$key] = true;
                $out[] = $t;
            }
        }
    }
    return $out;
}

// The fields of row $r of its release (mel_twin_row): what the start, the stream check, the history and the screens
// read of it, its services (copies) with them; trackers - its own; twin_score - what tells it from the other releases
// of the file (mel_twin_score) for a choice anew (mel_row_pick_auto).
/**
 * @param MelRow $r
 * @return MelRel
 */
function mel_row_release_of($r)
{
    $out = array('hash' => $r['hash'], 'cached' => $r['cached'], 'seeders' => $r['seeders'], 'age' => $r['age'],
        'url' => $r['url'], 'service' => $r['service'], 'addon' => $r['addon'], 'addons' => $r['addons'],
        'release_url' => $r['release_url'], 'label' => $r['label'], 'pack' => $r['pack'], 'trackers' => $r['trackers'],
        'raw' => $r['raw'], 'twin_score' => mel_twin_score($r));
    if (isset($r['copies'], $r['copy']))
    {
        $out['copies'] = $r['copies'];
        $out['copy'] = $r['copy'];
    }
    return $out;
}

// Row $r with release $i of its releases on top (mel_row_release_of: its fields but the trackers and its twin_score); a
// row of one release, an index of none: $r as it is.
/**
 * @param MelRow $r
 * @param int $i
 * @return MelRow
 */
function mel_row_release($r, $i)
{
    if (!isset($r['releases'][$i]))
        return $r;
    $x = $r['releases'][$i];
    unset($x['trackers'], $x['twin_score']);
    unset($r['copies'], $r['copy']);
    foreach ($x as $f => $v)
        $r[$f] = $v;
    $r['release'] = $i;
    return $r;
}

// Row $r with its release of infoHash $h on top (mel_row_release: the release of a history through TorrServer, whose
// magnet is of the infoHash on top); none of it: $r as it is.
/**
 * @param MelRow $r
 * @param string $h
 * @return MelRow
 */
function mel_row_release_hash($r, $h)
{
    foreach (isset($r['releases']) ? $r['releases'] : array() as $i => $x)
    {
        if ($h !== '' && $x['hash'] === $h)
            return mel_row_release($r, $i);
    }
    return $r;
}

// Row $r with its release of the most seeders on top, the one on top for equal ones (mel_row_release: "Watch via
// TorrServer" of a row of several releases - no cache to pick by there); a row of one release as it is.
/**
 * @param MelRow $r
 * @return MelRow
 */
function mel_row_seeded($r)
{
    if (!isset($r['releases'], $r['release']))
        return $r;
    $b = $r['release'];
    foreach ($r['releases'] as $i => $x)
    {
        if (intval($x['seeders']) > intval($r['releases'][$b]['seeders']))
            $b = $i;
    }
    return mel_row_release($r, $b);
}

// The infoHashes of row $r: its own, then those of its other releases (mel_twin_row), each once; '' none.
/**
 * @param MelRow $r
 * @return list<string>
 */
function mel_row_hashes($r)
{
    $out = $r['hash'] !== '' ? array($r['hash']) : array();
    foreach (isset($r['releases']) ? $r['releases'] : array() as $x)
    {
        if ($x['hash'] !== '' && !in_array($x['hash'], $out, true))
            $out[] = $x['hash'];
    }
    return $out;
}

// The keys of the releases of row $r (MEL_REL_RE) for the history of it - the progress, the cursor, "Continue": that of
// mel_row_rel, then the infoHashes of its other releases (mel_row_hashes), then the keys of its streams of no infoHash
// (mel_row_nf_rels: "Continue" of a row of MediaFusion finds the row it joined); empty for none.
/**
 * @param MelRow $r
 * @return list<string>
 */
function mel_row_rels($r)
{
    $rel = mel_row_rel($r);
    return $rel === '' ? array() :
        array_values(array_unique(array_merge(array($rel), mel_row_hashes($r), mel_row_nf_rels($r))));
}

// The keys (mel_nf_key) of the streams of no infoHash of row $r: of its copies (a row of one: its own, of no 'hash'),
// then 'nf_rels' - those of the streams it dropped (mel_row_absorb), of the rows of its other releases (mel_twin_row);
// each once.
/**
 * @param MelRow $r
 * @return list<string>
 */
function mel_row_nf_rels($r)
{
    $out = array();
    if (!isset($r['copies']))
        $out[] = $r['hash'] === '' ? mel_nf_key($r['raw']) : '';
    foreach (isset($r['copies']) ? $r['copies'] : array() as $c)
        $out[] = mel_st_hash($c['raw']) === '' ? mel_nf_key($c['raw']) : '';
    $out = array_merge($out, isset($r['nf_rels']) ? $r['nf_rels'] : array());
    return array_values(array_unique(array_diff($out, array(''))));
}

// --- Sort of the list by the colour keys (0.48.0).

// Keys of the sort, the stored one too (mel_sort_read): the order of
// AIOStreams, seeders (cached first in a Debrid list), size, date.
/**
 * @return list<string>
 */
function mel_sort_keys()
{
    return array('aio', 'seeds', 'size', 'date');
}

// A Debrid list: some row has a service (cached not null); its green key
// sorts by the cache, not by seeders.
/**
 * @param list<MelRow> $rows
 * @return bool
 */
function mel_rows_debrid($rows)
{
    foreach ($rows as $r)
    {
        if (!is_null($r['cached']))
            return true;
    }
    return false;
}

// The part of the list row $r goes to, in this order: 0 the group "Не подтверждены" (of the tier or not the
// film, nm), 1 the main list. The one rule of the order of the parts: mel_rows_sort, the group of the screen
// (mel_gc_lv), the row of a release (mel_release_row).
/**
 * @param MelRow $r
 * @return int
 */
function mel_row_part($r)
{
    return mel_row_tier($r) || !empty($r['nm']) ? 0 : 1;
}

// Rows in the order of sort $key, by default descending: more seeders (a
// Debrid list: the cached rows, then the rest), bigger, newer (smaller age);
// 'aio' (or an unknown key) the order of the reply (ord). $rev: the other way, the
// value only: fewer seeders (not cached first), smaller, older; 'aio' the
// reply backwards. Stable either way: equal values keep the order of
// AIOStreams (ord); rows without the value (no seeders, size 0, no age) go to
// the end in that order. The rows of the group "Не подтверждены" (mel_row_part: of the tier and those not of the
// film) first by any key, $rev or not, then those of the main list, each part in that order: the screen shows the
// group at the top (view_gcomps.php, mel_gc_lv).
/**
 * @param list<MelRow> $rows
 * @param string $key
 * @param bool $rev
 * @return list<MelRow>
 */
function mel_rows_sort($rows, $key, $rev = false)
{
    $deb = mel_rows_debrid($rows);
    $part = $miss = $val = $ord = $pos = array();
    foreach ($rows as $i => $r)
    {
        $part[] = mel_row_part($r);
        if ($key === 'seeds')
            $v = $deb ? ($r['cached'] === true ? 1 : 0) : $r['seeders'];
        else if ($key === 'size')
            $v = $r['size'] > 0 ? $r['size'] : null;
        else if ($key === 'date')
            $v = is_null($r['age']) ? null : -$r['age'];
        else
            $v = -$r['ord'];
        $miss[] = is_null($v) ? 1 : 0;
        $val[] = is_null($v) ? 0 : $v;
        $ord[] = $r['ord'];
        // Never equal: the rows themselves are not compared.
        $pos[] = $i;
    }
    $dir = $rev ? SORT_ASC : SORT_DESC;
    array_multisort($part, SORT_ASC, $miss, SORT_ASC, $val, $dir, $ord, SORT_ASC, $pos, SORT_ASC, $rows);
    return $rows;
}

// streamData.sources of a patched AIOStreams build (upstream has no such
// field; copies of one infoHash merged by its dedup): [{"addon":
// "MediaFusion", "cached": ["realdebrid"]}, ...]. $own: streamData.addon, the
// row's add-on, always first (added unmarked when the list lacks it). ->
// array(array('addon' => name, 'cached' => whether this add-on itself said
// the release is cached on service $svc, the service of the row)), in the
// order given, at most MEL_ADDONS_MAX; an add-on once (names compared whole,
// ignoring case); items that are not an object with a visible string name are
// left out. Fewer than 2 add-ons: array() - the screens show 'addon' as before.
// The same items of streamData.sources are read by mel_fb_links (fallback.php,
// their url) under the same limit MEL_ADDONS_SCAN.
/**
 * @param array<mixed> $src
 * @param string $svc
 * @param string $own
 * @return list<MelAddon>
 */
function mel_addons($src, $svc, $own)
{
    $out = array();
    $seen = array();
    $own_key = null;
    $own = mel_addon_name($own);
    if ($own !== '')
    {
        $out[] = array('addon' => mel_cut($own, 60), 'cached' => false);
        $own_key = mb_strtolower($own, 'UTF-8');
    }
    $n = 0;
    foreach ($src as $it)
    {
        if (++$n > MEL_ADDONS_SCAN || count($out) >= MEL_ADDONS_MAX)
            break;
        if (!is_array($it) || !isset($it['addon']) || !is_string($it['addon']))
            continue;
        $name = mel_addon_name($it['addon']);
        $key = mb_strtolower($name, 'UTF-8');
        if ($name === '' || isset($seen[$key]))
            continue;
        $seen[$key] = true;
        $cached = false;
        if ($svc !== '' && isset($it['cached']) && is_array($it['cached']))
        {
            foreach (array_slice($it['cached'], 0, MEL_ADDONS_SCAN) as $id)
                $cached = $cached || (is_string($id) && $id === $svc);
        }
        if ($key === $own_key)
            $out[0]['cached'] = $cached;
        else
            $out[] = array('addon' => mel_cut($name, 60), 'cached' => $cached);
    }
    // The write to $out[0] above loses the shape for PHPStan.
    /** @var list<MelAddon> $out */
    return count($out) >= 2 ? $out : array();
}

// An add-on name without white space and invisible characters (NBSP, ZWSP,
// ZWNJ, ZWJ, word joiner, BOM) at its ends: '' for one with nothing visible.
/**
 * @param mixed $s
 * @return string
 */
function mel_addon_name($s)
{
    return strval(preg_replace('/^[\\s\\x{00A0}\\x{200B}-\\x{200D}\\x{2060}\\x{FEFF}]+|' .
        '[\\s\\x{00A0}\\x{200B}-\\x{200D}\\x{2060}\\x{FEFF}]+$/u', '', mel_utf8($s)));
}

// The releaser credited as "от X" / "by X" (the last credit: it follows the
// title), else ''. One token; dots inside stay, trailing ".-_" go. "by" needs
// a space or "_" after it: "Stand.by.Me" is a title, not a credit.
/**
 * @param string $s
 * @return string
 */
function mel_release_by($s)
{
    if (!preg_match_all('/(?:^|[\\s._\\-(\\[])(?:от|by)[\\s_]+([^\\s|\\[\\](),\\/]+)/iu', $s, $m))
        return '';
    return rtrim(end($m[1]), '.-_');
}

// Whole numbers of a JSON list.
/**
 * @param array<mixed> $a
 * @return list<int>
 */
function mel_ints($a)
{
    $res = array();
    foreach ($a as $v)
    {
        if (is_int($v) || (is_string($v) && preg_match('/^[0-9]{1,5}$/', $v)))
            $res[] = intval($v);
    }
    return $res;
}

// Emoji and other pictures, for a character class of a /u regex (the Dune font
// may lack them).
define('MEL_EMOJI', '\\x{2190}-\\x{2BFF}\\x{1F000}-\\x{1FFFF}\\x{FE0F}\\x{200D}');

// "[TB⚡] JacRed 2160p" -> "JacRed 2160p": no bracket tags, no emoji.
/**
 * @param string $name
 * @return string
 */
function mel_plain_name($name)
{
    $name = preg_replace('/\\[[^\\]]*\\]/', ' ', $name);
    $name = preg_replace('/[' . MEL_EMOJI . ']/u', '', $name);
    return trim(preg_replace('/\\s+/u', ' ', strval($name)));
}

// PHP on Dune is 32-bit and json_decode of 5.3 clamps big integers to
// 2147483647 (no JSON_BIGINT_AS_STRING): sizes are quoted before decoding.
// The body is changed in place: one copy of a 10 MB reply less in memory.
/**
 * @param string $body
 * @param-out string|null $body
 * @return mixed
 */
function mel_decode_streams(&$body)
{
    // One bad byte fails json_decode of the whole list: invalid UTF-8 goes
    // first. mbstring of 5.3 lets lead bytes past U+10FFFF through, they go
    // to "?" here (json_decode rejects them).
    if (!preg_match('//u', $body))
        $body = mel_utf8(preg_replace('/[\xF5-\xFF]|\xF4[\x90-\xBF]/', '?', $body));
    // The whole number: "12345678901.5" quoted only up to the dot breaks the JSON.
    $body = preg_replace('/("(?:size|videoSize|folderSize|bitrate|duration)"\\s*:\\s*)' .
        '([0-9]{10,}(?:\\.[0-9]+)?(?:[eE][+-]?[0-9]+)?)/',
        '$1"$2"', $body);
    return json_decode($body, true);
}

// --- Magnet of a release ("Download in app", 0.29.0).

// Trackers of a magnet at most (a long intent URI, a long form field).
define('MEL_MAGNET_TR', 20);

// Trackers of a magnet when the stream names none: common public trackers.
/**
 * @return list<string>
 */
function mel_magnet_trackers()
{
    return array('udp://tracker.opentrackr.org:1337/announce', 'udp://open.stealth.si:80/announce',
        'udp://tracker.torrent.eu.org:451/announce', 'udp://exodus.desync.com:6969/announce');
}

// Row with infoHash -> array(magnet, number of trackers, 'sources' | 'public').
// dn: the folder of the torrent, else its single file; tr: the first
// MEL_MAGNET_TR "tracker:<url>" of sources (of the stream, of
// streamData.torrent), else the public ones. Every
// value is percent-encoded: no quote, space, "#" or ";" for the intent URI.
/**
 * @param MelRow $r
 * @return array{string, int, 'sources'|'public'}
 */
function mel_magnet($r)
{
    $raw = $r['raw'];
    $sd = mel_arr($raw, 'streamData');
    $file = mel_str($sd, 'filename') !== '' ? mel_str($sd, 'filename') :
        mel_str(mel_arr($raw, 'behaviorHints'), 'filename');
    $dn = mel_str($sd, 'folderName') !== '' ? mel_str($sd, 'folderName') : $file;
    $tr = array();
    foreach (array_merge(mel_arr($raw, 'sources'), mel_arr(mel_arr($sd, 'torrent'), 'sources')) as $s)
    {
        if (is_string($s) && preg_match('~^tracker:((?:udp|https?|wss?)://[^\\s]+)$~D', trim($s), $m))
            $tr[$m[1]] = true;
    }
    $src = $tr ? 'sources' : 'public';
    $tr = $tr ? array_slice(array_keys($tr), 0, MEL_MAGNET_TR) : mel_magnet_trackers();
    $mg = 'magnet:?xt=urn:btih:' . $r['hash'] . ($dn !== '' ? '&dn=' . rawurlencode($dn) : '');
    foreach ($tr as $t)
        $mg .= '&tr=' . rawurlencode($t);
    return array($mg, count($tr), $src);
}
