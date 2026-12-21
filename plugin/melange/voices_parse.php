<?php
// Voices of a release for the "Voices" field:
// studios, types, original and subtitles from its names and audio tracks.
// Pure functions, no screens. Needs voices.php (the dictionary), of parse.php: mel_utf8, mel_cut, MEL_TEXT_MAX,
// mel_lang_code, mel_track_langs, of common.php: mel_tr, of lists.php: mel_iso_lang.
// Types in the PHPDoc (MelVoices and others): phpstan-types.neon of the repository.

// Bytes of a release name read for its voices (real names are below 1 KB).
define('MEL_VOICES_BYTES', 4000);
// Audio tracks of a release read for its voices (real releases have up to ~30):
// every redraw of the card parses them.
define('MEL_VOICES_TRACKS', 32);

// A track title without what the codec and channels show, its parts joined
// by " | ": "Original | AC3 5.1 | 640 Kbps" -> "Original", "Dub \| DD 5.1 @
// 640 kbps - RHS" -> "Dub | RHS".
/**
 * @param string $t
 * @return string
 */
function mel_jr_title($t)
{
    $t = preg_replace('/(?<![\p{L}\p{N}])(?:(?:e-?ac-?3|ac-?3|ddp?\+?|dolby\s+digital(?:\s+plus)?|' .
        'dts(?:[:\-]x|-?hd)?(?:\s*(?:ma|master\s+audio|hra|es))?|truehd|atmos|aac|flac|opus|mp3|l?pcm)' .
        '(?:\s*[0-9]\.[0-9])?|[0-9]\.[0-9](?:\.[0-9])?|[0-9]?\s?ch|[0-9]+(?:[.,][0-9]+)?\s*[km]bps|' .
        '[0-9]+(?:[.,][0-9]+)?\s?khz|[0-9]+-?bit|joc|core|stereo|mono|surround)(?![\p{L}\p{N}])/iu', '|', $t);
    // No separators inside brackets at their ends, then no empty brackets:
    // "(LostFilm, DTS 5.1)" -> "(LostFilm)", "Кубик в Кубе [ ]" -> "Кубик в Кубе".
    $t = preg_replace('/([(\[])[\s|@\\\\\-_,;:\/]+/u', '$1', $t);
    $t = preg_replace('/[\s|@\\\\\-_,;:\/]+([)\]])/u', '$1', $t);
    $t = str_replace(array('()', '[]'), '|', $t);
    $out = array();
    foreach (preg_split('/[|@\\\\]/', $t) as $p)
    {
        $p = preg_replace('/^[\s\-_,;:\/.\x{2013}\x{2014}]+|[\s\-_,;:\/.\x{2013}\x{2014}]+$/u', '', $p);
        if ($p !== '')
            $out[] = $p;
    }
    return implode(' | ', $out);
}

// A word of a name -> array(kind, id): 'type' (dub, mvo, dvo, avo), 'orig'
// (orig, jap), 'subs'; null if it tells nothing. $low: lower case, ё -> е.
// Tracker codes ("ДБ, 2 x ПМ, АП (Сербин), СТ") only as written: "по", "ст"
// are words.
/**
 * @param string $low
 * @param string $word
 * @return MelVoicesWord|null
 */
function mel_voices_word($low, $word)
{
    static $words = array('dub' => 'type:dub', 'dubbed' => 'type:dub', 'mvo' => 'type:mvo',
        'dvo' => 'type:dvo', 'avo' => 'type:avo', 'авторский' => 'type:avo', 'original' => 'orig:orig',
        'orig' => 'orig:orig', 'jap' => 'orig:jap', 'jpn' => 'orig:jap', 'japanese' => 'orig:jap',
        'sub' => 'subs:1', 'subs' => 'subs:1', 'subbed' => 'subs:1', 'subtitles' => 'subs:1',
        'softsub' => 'subs:1', 'hardsub' => 'subs:1');
    static $codes = array('ДБ' => 'type:dub', 'ПМ' => 'type:mvo', 'ЛМ' => 'type:mvo', 'ПД' => 'type:dvo',
        'ЛД' => 'type:dvo', 'АП' => 'type:avo', 'ПО' => 'type:avo', 'ЛО' => 'type:avo', 'VO' => 'type:avo',
        'СТ' => 'subs:1');
    // By the stem, the capture group tells which.
    static $stems = array(1 => 'type:dub', 'type:mvo', 'type:dvo', 'type:avo', 'orig:orig', 'orig:jap', 'subs:1');
    if (isset($words[$low]))
        $c = $words[$low];
    else if (isset($codes[$word]))
        $c = $codes[$word];
    // A stem: only words of these first two letters go to the regex.
    else if (strpos(' ду мн ба дв од ор яп су ', ' ' . substr($low, 0, 4) . ' ') !== false &&
        preg_match('/^(?:(дубл(?:$|яж(?!н)|ир|ьов))|(многоголос|багатоголос)|(двухголос|двоголос)|(одноголос)|' .
        '(оригин|оригін)|(японск)|(субтитр))/u', $low, $m))
        $c = $stems[count($m) - 1];
    else
        return null;
    return explode(':', $c);
}

// Voices of one release name: array('types' => ids in the order of the name,
// 'studios' => names shown, 'orig' => '' | 'orig' | 'jap', 'subs' => bool,
// 'name' => the name without JacRed's tails, 'keys' => studio => its key,
// 'ru' => 'int' | 'ext' | '', 'ru_subs', 'ukr', 'ru_lic' => bool of mel_voices_ru_marks,
// 'ru_type' => bool: a type of a Russian voice, 'loose' => studio => true: not
// of the voices (no type, not in "[...]" nor the part of voices at the end),
// 'ru_hint' => bool: a Russian mark - Cyrillic, "RUS(int)", a type, "Rus" not
// of subtitles alone, after the episode or the year). Studios: whole words of the
// dictionary (voices.php), the longest first, no overlaps, none before the
// first year (the title and the director of rutracker: "Белорусский вокзал
// (Андрей Смирнов) [1970, ...]").
/**
 * @param string $s
 * @param bool $tails
 * @return MelVoicesName
 */
function mel_voices_parse($s, $tails = true)
{
    // Bytes first: no regex on a huge string; mel_utf8 mends a cut letter.
    $s = trim(mel_voices_nfc(mel_utf8(substr(strval($s), 0, MEL_VOICES_BYTES))));
    // JacRed's " | [A B].rus" ("Кирдин | Stalk" is one name): its voices by
    // substring of this name and of the duplicates it joined.
    $tail = '';
    if ($tails && substr($s, -5) === '].rus' && ($b = strrpos($s, '[')) !== false &&
        substr($head = rtrim(substr($s, 0, $b)), -1) === '|')
    {
        $tail = substr($s, $b + 1, -5);
        $s = rtrim(substr($head, 0, -1));
    }
    $v = array('types' => array(), 'studios' => array(), 'orig' => '', 'subs' => false, 'name' => $s,
        'keys' => array(), 'stype' => array(), 'ru' => '', 'ru_type' => false, 'ru_subs' => false, 'ukr' => false,
        'ru_lic' => false, 'loose' => array(), 'ru_hint' => false);
    // Real names are below 400 characters; a cut one keeps its end.
    $whole = mb_strlen($s, 'UTF-8') <= 1000;
    if (!$whole)
        $s = mb_substr($s, 0, 1000, 'UTF-8');
    // Names JacRed finds inside other words of a duplicate ("Штейн" of
    // "Бернштейн"): only from the voices of the name itself, not its join or tail.
    static $unsafe = array('Штейн' => true);
    list($v['ru'], $v['ru_subs'], $v['ukr'], $v['ru_lic']) = mel_voices_ru_marks($s);

    list($word, $low, $join, $seps, $part, $dep, $lead, $pipe) = mel_voices_tokens($s);
    $n = count($word);
    $p = count($pipe);
    if ($n === 0)
        return $v;
    // The first year: the words before it are of the title and the director
    // (rules of the voices loop below).
    $year = 0;
    while ($year < $n && !(strlen($word[$year]) === 4 && ctype_digit($word[$year]) &&
        ($word[$year][0] . $word[$year][1] === '19' || $word[$year][0] . $word[$year][1] === '20')))
        $year++;
    if ($year === $n)
        $year = 0;

    $cls = mel_voices_classes($word, $low, $join, $seps, $part);
    // Rutor's part "| UKR": its codes are Ukrainian voices.
    $ua = preg_match('/\|\s*ukr\s*(?:\||$)/i', $s) === 1;
    // The words inside "[...]": the group of a release of anime is its voice
    // ("[AniLibria.TV] Show - 01", "Show_[01]_[AniLibria_TV]").
    $sq = array();
    for ($i = 0, $d = $s[0] === '[' ? 1 : 0; $i < $n; $i++)
    {
        $sq[$i] = $d > 0;
        if (isset($seps[$i]) && strpbrk($seps[$i], '[]') !== false)
            $d = max(0, $d + substr_count($seps[$i], '[') - substr_count($seps[$i], ']'));
    }

    // Each part of the name between "|": 1 - voices (numbers too), 0 - only
    // numbers, -1 - something else.
    $ok = array();
    foreach ($cls as $i => $c)
    {
        $q = $part[$i];
        if (!isset($ok[$q]))
            $ok[$q] = 0;
        if (!$c)
            $ok[$q] = -1;
        else if ($c[0] !== 'n' && $ok[$q] === 0)
            $ok[$q] = 1;
    }

    // " | LostFilm | Кубик в Кубе", " | D, P" at the end: JacRed's join of
    // duplicates or the voices of rutor - off the name, if every part is voices.
    $from = 0;
    for ($q = $p; $q > 0 && (!isset($ok[$q]) || $ok[$q] >= 0); $q--)
    {
        if (isset($ok[$q]) && $ok[$q] === 1)
            $from = $q;
    }
    if ($whole && $from > 0)
        $v['name'] = rtrim(substr($s, 0, $pipe[$from]));
    // The words before it, for the rule of JacRed's voices below.
    $head = $from > 0 ? implode(' ', array_slice($low, 0, array_search($from, $part, true))) : '';

    // The type a studio is written with: "DVO (Кубик в Кубе)", "2x AVO (Сербин,
    // Дольский)", "MVO - LostFilm". A type holds for the brackets right after it
    // or the words after it up to ",", "+", "|", ";", "/".
    $stype = array();
    $pt = '';
    $pd = 0;
    $deeper = false;
    for ($i = 0; $i < $n; $i++)
    {
        // $pt is '' at $i = 0: $seps[$i - 1] exists.
        if ($pt !== '' && $dep[$i] <= $pd && ($deeper || strpbrk($seps[$i - 1], ',+|;/') !== false))
            $pt = '';
        $c = isset($cls[$i]) ? $cls[$i] : null;
        if ($c && ($c[0] === 'type' || ($c[0] === 'code' && $ok[$part[$i]] === 1)))
        {
            $pt = $c[1];
            $pd = $dep[$i];
            $deeper = false;
        }
        else if ($pt !== '')
        {
            $deeper = $deeper || $dep[$i] > $pd;
            if ($c && $c[0] === 'studio')
                $stype[$i] = $pt;
        }
    }

    $types = array();
    foreach ($cls as $i => $c)
    {
        if (!$c)
            continue;
        // Tracker codes only in the parts of voices.
        if ($c[0] === 'code' && $ok[$part[$i]] !== 1)
            continue;
        // Before the year only in brackets: not "Original Sin (2009)".
        if ($i < $year && $dep[$i] === 0)
            continue;
        // The Japanese original only in brackets: not "JPN Transfer", "...Tur.Jpn.2160p".
        if ($c[0] === 'orig' && $c[1] === 'jap' && $dep[$i] === 0)
            continue;
        // Before the year only original, subtitles ("[RUS(int), JAP+Sub] [2013") and
        // a studio of the leading group ("[AniLibria] ...").
        if ($i < $year && $c[0] !== 'orig' && $c[0] !== 'subs' && !($c[0] === 'studio' && $lead[$i]))
            continue;
        if ($c[0] === 'studio' && $c[1] !== '' && count($v['studios']) < 20 && !isset($v['keys'][$c[1]]) &&
            ($from === 0 || $part[$i] < $from || (strpos($head, $c[2]) === false && !isset($unsafe[$c[1]]))))
        {
            $v['studios'][] = $c[1];
            $v['keys'][$c[1]] = $c[2];
            if (isset($stype[$i]))
                $v['stype'][$c[1]] = $stype[$i];
            // Not in the voices: no type, not in "[...]" nor the part of voices at the end.
            else if (!$sq[$i] && ($from === 0 || $part[$i] < $from))
                $v['loose'][$c[1]] = true;
        }
        else if ($c[0] === 'type' || $c[0] === 'code')
        {
            $types[$c[1]] = $c[1];
            // A type is a Russian voice ("Дубляж", "ДБ", "MVO", "ПМ"), not the
            // Ukrainian words ("багатоголосий", "дубльований"); "Dub" and "Dubbed"
            // only after "Rus" or in a name with Cyrillic: "English Dubbed" of an
            // anime is not; nor rutor's codes of "| UKR".
            if (!$v['ru_type'] && !preg_match('/^(?:багатоголос|двоголос|дубльов)/u', $low[$i]))
                $v['ru_type'] = $c[0] === 'code' ? !$ua :
                    ($low[$i] !== 'dub' && $low[$i] !== 'dubbed') ||
                    ($i > 0 && $low[$i - 1] === 'rus') || preg_match('/\p{Cyrillic}/u', $s) === 1;
        }
        else if ($c[0] === 'orig' && $v['orig'] !== 'jap')
            $v['orig'] = $c[1];
        else if ($c[0] === 'subs')
            $v['subs'] = true;
    }
    $v['types'] = array_values($types);
    if ($tails)
    {
        foreach (mel_voices_name_extra($s) as $x)
        {
            if (count($v['studios']) < 20 && !isset($v['keys'][$x[0]]))
            {
                $v['studios'][] = $x[0];
                $v['keys'][$x[0]] = mel_voices_key($x[0]);
                if ($x[1] !== '')
                    $v['stype'][$x[0]] = $x[1];
            }
        }
    }

    if ($tail !== '')
    {
        $rt = $v['ru_type'];
        $v = mel_voices_tail($v, implode(' ', $low), $tail, $unsafe);
        // JacRed's "[Дубляж].rus" of rutor's codes of "| UKR".
        if ($ua)
            $v['ru_type'] = $rt;
    }
    // A Russian mark of the name: Cyrillic, "RUS(int)", a type of a Russian
    // voice, "Rus" not of the subtitles alone and after the episode or the
    // year ("Russian.Doll.S01E01", "The.Russian.Job.S01E01" are titles).
    $at = preg_match('/(?<![\p{L}\p{N}])(?:s[0-9]{1,2}(?:e[0-9]{1,3})?|(?:19|20)[0-9]{2})(?![\p{L}\p{N}])/iu', $s, $m,
        PREG_OFFSET_CAPTURE) ? $m[0][1] : 0;
    $v['ru_hint'] = $v['ru'] !== '' || $v['ru_type'] || preg_match('/\p{Cyrillic}/u', $s) === 1 ||
        (!$v['ru_subs'] && preg_match('/(?<![\p{L}\p{N}])rus(?:sian)?(?!\p{L})/iu', $s, $m, 0, $at) === 1);
    return $v;
}

// Russian marks of a name: array(the Russian voice of rutracker: 'int' of
// "RUS(int)" (in the file), 'ext' of "RUS(ext)" (a file of its own), ''
// none; Russian subtitles: "Rus Sub", "Sub (Eng, Rus)", "Sub Rus", "русские
// субтитры", the lists of anime releases "multisubs:eng,…,rus", "[Multiple
// Subtitle] [ENG][POR-BR]…[RUS]"; a Ukrainian mark: "Ukr", "2xUkr", "UKR", "(УКР.)", "украинский"
// - as JacRed marks a release ukr). "JAP+Sub, RUS(ext)" has no Russian subtitles. A Russian license: "Лицензия",
// "(Лиц)", "Лицензионный" (any case, a word; not the Ukrainian "Ліцензія") - the release of a Russian distributor, its
// Russian voice (the owner 06.12.2026) - a mark of the release, not a word of the title: not after a Russian word but
// "Дубляж", "исх." ("Не лицензия"), "Лицензия" not before "на" or a word in lower case ("Лицензия на убийство").
/**
 * @param string $s
 * @return array{string, bool, bool, bool}
 */
function mel_voices_ru_marks($s)
{
    $ukr = (stripos($s, 'ukr') !== false || preg_match('/укр/iu', $s)) &&
        preg_match('/(?<![\p{L}\p{N}])(?:[0-9]+[xх])?(?:ukr|укр)(?!\p{L})|українськ|украинск/iu', $s) === 1;
    $lic = preg_match('/\(лиц\)|(?:^|[^\p{L}\s._]|[a-z]|(?<!\p{L})(?:дубл\p{L}*|исх))[\s._]*(?<![\p{L}\p{N}])' .
        '(?:лицензия(?![\p{L}\p{N}])(?![\s._]+(?:на(?!\p{L})|(?-i:[а-яё])))|лицензионн\p{L}*(?![\p{L}\p{N}]))/iu', $s) === 1;
    if (stripos($s, 'rus') === false && strpos($s, 'усск') === false)
        return array('', false, $ukr, $lic);
    $ru = preg_match('/(?<![\p{L}\p{N}])rus\s?\((int|ext)(?:\/(?:int|ext))?\)/iu', $s, $m) ? strtolower($m[1]) : '';
    $subs = preg_match('/(?<![\p{L}\p{N}])(?:rus[\s.\-+_]?subs?(?![\p{L}\p{N}])|' .
        'sub(?:s|titles)?[\s,:\-|._]*\(?\s*(?:[a-z]{3}\s*[,\/._]\s*)*rus(?![\p{L}\p{N}])(?!\s?\((?:int|ext))|' .
        'multi[\s._-]?subs?[\s:=]*(?:[a-z]{2,3}(?:-[a-z]{2})?\s*[,\/.+]\s*)*rus(?![\p{L}\p{N}])(?!\s?\((?:int|ext))|' .
        '\[\s*multiple[\s._-]subtitles?\s*\]\s*(?:\[\s*[a-z]{2,3}(?:-[a-z]{2})?\s*\]\s*)*\[\s*rus\s*\]|' .
        'русск\p{L}*\s+субтитр|субтитр\p{L}*[\s:]*русск)/iu', $s) === 1;
    return array($ru, $subs, $ukr, $lic);
}

// The subtitle lists of anime releases in names $names ("[Multiple Subtitle] [ENG][POR-BR]…[RUS]", "multisubs:eng,…,rus";
// "RUS(int)" after one is a voice, not of the list) -> array(their languages: codes of mel_iso_lang of the codes of 3
// letters, a region as mel_lang_code has it ("POR-BR" PT-BR, "SPA-LA" LAT, as parsedFile.subtitles), another one
// dropped ("ENG-US" EN), an unknown code none, one of 2 letters none ("[BD]"); the languages of the lists that are no
// voices: those codes and the ones without the region (parsedFile.languages has "POR-BR" as Portuguese), but for
// those the names tell outside the lists too: a word of 3 letters as a code "ENG", a longer one as a name "English").
/**
 * @param list<string> $names
 * @return array{list<string>, list<string>}
 */
function mel_voices_subs_langs($names)
{
    static $regions = array('por-br' => 'Portuguese (Brazil)', 'spa-la' => 'Latino');
    $tok = '[a-z]{2,3}(?:-[a-z]{2})?';
    $re = '/\[\s*multiple[\s._-]subtitles?\s*\]((?:\s*\[\s*' . $tok . '\s*\])+)|(?<![\p{L}\p{N}])multi[\s._-]?subs?' .
        '[\s:=]*((?:' . $tok . '\s*[,\/.+]\s*)*' . $tok . ')(?![\p{L}\p{N}(])/iu';
    $list = array();
    $drop = array();
    $rest = '';
    foreach ($names as $s)
    {
        if (stripos($s, 'sub') === false || !preg_match_all($re, $s, $mm, PREG_SET_ORDER))
            continue;
        foreach ($mm as $m)
        {
            preg_match_all('/(?<![a-z])([a-z]{3})(?:-[a-z]{2})?(?![a-z])/i', implode(' ', array_slice($m, 1)), $t);
            foreach ($t[0] as $i => $x)
            {
                $x = strtolower($x);
                $p = mel_iso_lang($t[1][$i]);
                $c = isset($regions[$x]) ? mel_lang_code($regions[$x]) : $p;
                if ($c === '')
                    continue;
                $list[$c] = $drop[$c] = $drop[$p] = $c;
            }
        }
        $rest .= ' ' . preg_replace($re, ' ', $s);
    }
    if ($list && preg_match_all('/(?<![A-Za-z])[A-Za-z]{3,}(?![A-Za-z])/', $rest, $w))
    {
        foreach ($w[0] as $x)
            unset($drop[strlen($x) === 3 ? mel_iso_lang($x) : mel_lang_code(ucfirst(strtolower($x)))]);
    }
    return array(array_values($list), array_keys($drop));
}

// "й", "ё", "ї" written with a combining mark ("Яроцкии\xCC\x86"): the PHP of the
// plugin has no Normalizer.
/**
 * @param string $s
 * @return string
 */
function mel_voices_nfc($s)
{
    return str_replace(array("\xD0\xB8\xCC\x86", "\xD0\x98\xCC\x86", "\xD0\xB5\xCC\x88", "\xD0\x95\xCC\x88",
        "\xD1\x96\xCC\x88", "\xD0\x86\xCC\x88"), array('й', 'Й', 'ё', 'Ё', 'ї', 'Ї'), $s);
}

// Tokens of a name -> array(word, low, join, seps, part, dep, lead, pipe), by
// word: as written; in lower case, ё -> е; the joint to the next ('' - a group
// ends: ",", "|", brackets; "+"; " "); the separator after it; the part of the
// name after the N-th "|"; the depth in brackets; inside the leading "[...]"
// (the voice studio of anime releases: "[AniLibria] Jujutsu Kaisen (2020)").
// pipe: where each "|" is, from 1. Lower case at once; word by word if that
// changed the words (a letter whose lower case is a letter and a mark).
/**
 * @param string $s
 * @return MelVoicesTokens
 */
function mel_voices_tokens($s)
{
    $re = '/([^\p{L}\p{N}]+)/u';
    $pc = preg_split($re, $s, -1, PREG_SPLIT_DELIM_CAPTURE);
    $lc = preg_split($re, mb_strtolower(str_replace(array('ё', 'Ё'), 'е', $s), 'UTF-8'), -1, PREG_SPLIT_DELIM_CAPTURE);
    $same = count($lc) === count($pc);
    $word = array();
    $low = array();
    $join = array();
    $seps = array();
    $part = array();
    $dep = array();
    $depth = 0;
    $lead_end = substr($s, 0, 1) === '[' ? strpos($s, ']') : false;
    $lead = array();
    $pipe = array();
    $n = 0;
    $p = 0;
    $pos = 0;
    foreach ($pc as $k => $x)
    {
        if ($k & 1)
        {
            for ($q = strpos($x, '|'); $q !== false; $q = strpos($x, '|', $q + 1))
                $pipe[++$p] = $pos + $q;
            if (strpbrk($x, '[]()') !== false)
                $depth = max(0, $depth + substr_count($x, '[') + substr_count($x, '(') - substr_count($x, ']') -
                    substr_count($x, ')'));
            if ($n > 0)
            {
                $seps[$n - 1] = $x;
                $join[$n - 1] = $x === '+' ? '+' : (strpbrk($x, '|/\\,;()[]{}@+') === false ? ' ' : '');
            }
        }
        else if ($x !== '')
        {
            $word[$n] = $x;
            $dep[$n] = $depth;
            $lead[$n] = $lead_end !== false && $pos < $lead_end;
            $low[$n] = $same ? $lc[$k] : mb_strtolower(str_replace(array('ё', 'Ё'), 'е', $x), 'UTF-8');
            $part[$n++] = $p;
        }
        $pos += strlen($x);
    }
    if ($n > 0)
        $join[$n - 1] = '';
    return array($word, $low, $join, $seps, $part, $dep, $lead, $pipe);
}

// What each word of mel_voices_tokens() is: array(kind, id) - 'studio' (id:
// the name shown, then its key), 'type', 'code' (of rutor), 'orig', 'subs';
// 'in' - inside a studio; 'n' - a number or "x" ("2 x ПМ"); null - unknown.
// Studios: whole words of the dictionary (voices.php), the longest first.
/**
 * @param array<int, string> $word
 * @param array<int, string> $low
 * @param array<int, string> $join
 * @param array<int, string> $seps
 * @param array<int, int> $part
 * @return array<int, MelVoicesClass|null>
 */
function mel_voices_classes($word, $low, $join, $seps, $part)
{
    // Kept here: a static array returned by a function is copied on every call.
    static $dict = null;
    static $exact = null;
    // First words of the keys of several words.
    static $first = null;
    if ($first === null)
    {
        $dict = mel_voices_dict();
        $exact = mel_voices_exact();
        $first = array();
        foreach ($dict as $k => $unused)
        {
            $f = strtok($k, ' +');
            if ($f !== $k)
                $first[$f] = true;
        }
    }
    // Rutor codes: only in a part after "|" that is all voices ("| D, P, L2").
    static $rutor = null;
    if ($rutor === null)
        $rutor = mel_voices_codes();
    $n = count($word);
    $cls = array();
    for ($i = 0; $i < $n; )
    {
        $key = $low[$i];
        $hit = isset($dict[$key]) && (!isset($exact[$key]) || isset($exact[$key][$word[$i]])) ? $key : '';
        // "НТВ+" ("+" is no word): its key "нтв плюс".
        if (isset($seps[$i]) && $seps[$i][0] === '+' && isset($dict["$key плюс"]))
            $hit = "$key плюс";
        $len = 1;
        for ($j = $i + 1; isset($first[$low[$i]]) && $j < $n && $j - $i < MEL_VOICES_NGRAM && $join[$j - 1] !== ''; $j++)
        {
            $key .= $join[$j - 1] . $low[$j];
            if (isset($dict[$key]))
            {
                $hit = $key;
                $len = $j - $i + 1;
            }
        }
        if ($hit !== '')
        {
            $cls[$i] = array('studio', $dict[$hit], $hit);
            for ($j = $i + 1; $j < $i + $len; $j++)
                $cls[$j] = array('in', '');
            $i += $len;
            continue;
        }
        $c = mel_voices_word($low[$i], $word[$i]);
        if (!$c && isset($rutor[$word[$i]]))
        {
            // "Dune.Part.Two.2024.D.MVO.AVO.WEB-DL": right after the year, by a dot.
            if ($i > 0 && $seps[$i - 1] === '.' && preg_match('/^(?:19|20)[0-9]{2}$/', $word[$i - 1]))
                $c = array('type', $rutor[$word[$i]]);
            else if ($part[$i] > 0)
                $c = array('code', $rutor[$word[$i]]);
        }
        if (!$c && preg_match('/^(?:[0-9]+|x|х)$/u', $low[$i]))
            $c = array('n', '');
        $cls[$i] = $c;
        $i++;
    }
    return $cls;
}

// Voices of JacRed's tail " | [A B].rus" (the join of duplicates) added to
// $v of the name ($norm: its words in lower case): a studio whose key is in
// the name only inside a longer word (or before the year) is JacRed's
// substring ("Королёв" of "Королева", "Amedia" of "Novamedia"); one not in
// the name at all comes from a duplicate.
/**
 * @param MelVoicesName $v
 * @param string $norm
 * @param string $tail
 * @param array<string, true> $unsafe
 * @return MelVoicesName
 */
function mel_voices_tail($v, $norm, $tail, $unsafe)
{
    $t = mel_voices_parse($tail, false);
    foreach ($t['keys'] as $name => $key)
    {
        // JacRed tells it a Russian voice.
        unset($v['loose'][$name]);
        if (strpos($norm, $key) === false && !isset($v['keys'][$name]) && !isset($unsafe[$name]) &&
            count($v['studios']) < 20)
        {
            $v['studios'][] = $name;
            $v['keys'][$name] = $key;
        }
    }
    $v['types'] = array_merge($v['types'], array_diff($t['types'], $v['types']));
    $v['ru_type'] = $v['ru_type'] || $t['ru_type'];
    return $v;
}

// Voices of a release from its names (folder, file): types and studios in
// order, without repeats; a studio inside a longer one found is dropped
// ("Сербин" with "Ю. Сербин").
/**
 * @param array<MelVoicesName> $names
 * @return MelVoices
 */
function mel_voices($names)
{
    $v = array('types' => array(), 'studios' => array(), 'orig' => '', 'subs' => false, 'stype' => array(),
        'ru' => '', 'ru_type' => false, 'ru_subs' => false, 'ukr' => false, 'ru_lic' => false, 'loose' => array(),
        'ru_hint' => false);
    // Studios some name has in its voices.
    $voiced = array();
    foreach ($names as $p)
    {
        $voiced += array_fill_keys(array_diff($p['studios'], array_keys($p['loose'])), true);
        $v['loose'] += $p['loose'];
        $v['ru_hint'] = $v['ru_hint'] || $p['ru_hint'];
        $v['stype'] += $p['stype'];
        $v['types'] = array_merge($v['types'], array_diff($p['types'], $v['types']));
        $v['studios'] = array_merge($v['studios'], array_diff($p['studios'], $v['studios']));
        $v['orig'] = $v['orig'] === 'jap' || $p['orig'] === '' ? $v['orig'] : $p['orig'];
        $v['subs'] = $v['subs'] || $p['subs'];
        $v['ru'] = $v['ru'] !== '' ? $v['ru'] : $p['ru'];
        $v['ru_type'] = $v['ru_type'] || $p['ru_type'];
        $v['ru_subs'] = $v['ru_subs'] || $p['ru_subs'];
        $v['ukr'] = $v['ukr'] || $p['ukr'];
        $v['ru_lic'] = $v['ru_lic'] || $p['ru_lic'];
    }
    $v['loose'] = array_diff_key($v['loose'], $voiced);
    $keep = array();
    foreach ($v['studios'] as $a)
    {
        $in = false;
        foreach ($v['studios'] as $b)
        {
            if ($a !== $b && preg_match('/(?<![\p{L}\p{N}])' . preg_quote($a, '/') . '(?![\p{L}\p{N}])/iu', $b))
                $in = true;
        }
        if (!$in)
            $keep[] = $a;
    }
    $v['studios'] = $keep;
    return $v;
}

// Words of the voices on the screens.
/**
 * @param string $lang
 * @return array{dub: string, dub_mark: string, orig: string, subs: string, ru: string}
 */
function mel_voices_words($lang)
{
    return array('dub' => mel_tr($lang, 'voices_dub'), 'dub_mark' => mel_tr($lang, 'voices_dub_mark'),
        'orig' => mel_tr($lang, 'voices_orig'), 'subs' => mel_tr($lang, 'voices_subs'),
        'ru' => mel_tr($lang, 'voices_ru'));
}

// Lower case, ё -> е, words joined by a space: the key of voices.php.
/**
 * @param string $s
 * @return string
 */
function mel_voices_key($s)
{
    return trim(preg_replace('/[^\p{L}\p{N}+]+/u', ' ', mb_strtolower(str_replace(array('ё', 'Ё'), 'е', $s), 'UTF-8')));
}

// Key of one person or studio, for repeats: the key of its name in voices.php;
// a name not there whose last word is ("Андрей Дольский") - that word's.
/**
 * @param string $name
 * @return string
 */
function mel_voices_same($name)
{
    static $dict = null;
    if ($dict === null)
        $dict = mel_voices_dict();
    $k = mel_voices_key($name);
    $last = substr(strrchr(" $k", ' '), 1);
    if (isset($dict[$k]) && $dict[$k] !== '')
        return mel_voices_key($dict[$k]);
    return $last !== $k && isset($dict[$last]) && $dict[$last] !== '' ? mel_voices_key($dict[$last]) : $k;
}

// The voice of one audio track by its title ("Dub Bravo Records Georgia",
// "MVO | LostFilm | Кубик в Кубе", "AVO Ю.Сербин") and language code:
// array('types' => dub|mvo|dvo|avo in order, 'studios' => names, 'orig' =>
// bool); null for a commentary. Studios are the parts of the title without the
// types, the language, the codec, file names and separators: the names of
// voices.php found in a part by words, else the part as written - only for
// RU, UA and unknown tracks (a foreign one names its studios only by the
// dictionary: "Surround", "Director's Cut" are no studios).
/**
 * @param string $title
 * @param string $lang
 * @return array{types: list<string>, studios: list<string>, orig: bool}|null
 */
function mel_track_voice($title, $lang = '')
{
    static $noise = null;
    static $own = null;
    static $dict = null;
    static $exact = null;
    // Keys without spaces: "PazlVoice" is "Pazl Voice".
    static $glued = array();
    if ($dict === null)
    {
        $noise = mel_voices_noise();
        $own = mel_voices_own();
        $dict = mel_voices_dict();
        $exact = mel_voices_exact();
        foreach ($dict as $k => $name)
            $glued[str_replace(' ', '', $k)] = $name;
    }
    // [b] tags, also with the brackets lost ("bBravo Records GeorgiaB").
    $s = mel_voices_nfc(mel_voices_clean($title));
    $s = preg_replace('~\[/?[a-zA-Z]\]|(?<!\p{L})b(?=\p{Lu}\p{Ll})|(?<=\p{Ll})B(?!\p{L})~u', ' ', $s);
    // File names and track numbers: "X265-SpaceHD13.А.Гаврилов", "Rus.mka", "Track2", "18+".
    $s = preg_replace('/(?<![\p{L}\p{N}])(?:[xh]\.?26[45]|hevc|avc)(?:-[A-Za-z0-9]+)?|' .
        '\.(?:mka|mkv|mp4|m4a|ac3|eac3|dts|aac|flac|thd|wav)(?![\p{L}\p{N}])|' .
        '(?<![\p{L}\p{N}])(?:track|дорожка|audio|аудио)\s*#?\s*[0-9]+|[0-9]+\+(?![0-9])/iu', '|', $s);
    // A channel before its name: "т/к Україна", 'ТК "Україна"' ("Телеканал Че" stays).
    $s = preg_replace('~(?<![\p{L}\p{N}])(?:т\s*/\s*к|тк|телеканал|канал)\s*(?=["\x{00AB}]?\p{L}{3})~iu', '|', $s);
    $s = mel_jr_title($s);
    // Commentaries and audio description are no voices.
    if (preg_match('/comment|коммент|\bcomm\b|descripti|audiodescr|тифло/iu', $s))
        return null;
    $foreign = !in_array($lang, array('', 'RU', 'UA'), true);
    // The cast of a studio is no studio: "AniLibria (HectoR, Sharon)", "[AniLibria]
    // HectoR, Lupin", "Itashi & Kari [AniLibria]" (mel_voices_cast).
    $skip = array();
    if (preg_match('~^(.*?)[(\[]([^()\[\]]*)[)\]](.*)$~su', $s, $m))
    {
        $in = mel_voices_side($m[2]);
        $out = mel_voices_side($m[1] . ' | ' . $m[3]);
        $drop = '';
        // Outside the brackets only a list goes: "Студия Нота [РТР/СТС]" stays.
        if (mel_voices_cast($out, $in) && $out['n'] >= 2)
            $drop = $m[1] . '|' . $m[3];
        else if (mel_voices_cast($in, $out))
            $drop = $m[2];
        foreach (mel_voices_items($drop) as $x)
            $skip[] = ' ' . mel_voices_skip_key($x) . ' ';
    }
    $v = array('types' => array(), 'studios' => array(), 'orig' => false);
    $parts = preg_split('/([\p{L}\p{N}]+)/u', $s, -1, PREG_SPLIT_DELIM_CAPTURE);
    for ($i = 1; $i < count($parts); $i += 2)
    {
        $low = mb_strtolower(str_replace(array('ё', 'Ё'), 'е', $parts[$i]), 'UTF-8');
        // "D" of rutor alone, not a letter of "C.D.V.".
        $d = $parts[$i] === 'D' && substr($parts[$i - 1], -1) !== '.' && substr($parts[$i + 1], 0, 1) !== '.';
        // "Dubbing (Red Head Sound)", but "Movie Dubbing" is a studio; "Origina" is cut.
        if ($d || ($low === 'dubbing' && $i === 1))
            $c = array('type', 'dub');
        else if (strpos($low, 'двуголос') === 0)
            $c = array('type', 'dvo');
        // Types in Latin letters: "Dubliazh", "mnogogolos".
        else if (preg_match('/^(?:(dubl[iy]?a(?:zh|j)(?![nh]))|(mnogogolos)|(dvu[hx]?golos)|(odnogolos))/', $low, $tm))
        {
            if ($tm[1] !== '')
                $c = array('type', 'dub');
            else if ($tm[2] !== '')
                $c = array('type', 'mvo');
            else if ($tm[3] !== '')
                $c = array('type', 'dvo');
            else
                $c = array('type', 'avo');
        }
        else if (strpos($low, 'origin') === 0)
            $c = array('orig', 'orig');
        else
            $c = mel_voices_word($low, $parts[$i]);
        if ($c && $c[0] === 'type' && !in_array($c[1], $v['types'], true))
            $v['types'][] = $c[1];
        else if ($c && $c[0] === 'orig')
            $v['orig'] = true;
        else if (!$c && (!isset($noise[$low]) || isset($exact[$low][$parts[$i]])))
            continue;
        $parts[$i] = '|';
    }
    $list = array();
    $s = preg_replace('/["\x{00AB}\x{00BB}]+/u', ' ', implode('', $parts));
    foreach (preg_split('~\s*[|,;/()\[\]{}]+\s*~u', $s) as $p)
        $list = array_merge($list, mel_voices_names($p));
    foreach ($list as $p)
    {
        // "НТВ+": the "+" is part of the name.
        $plus = '';
        if (preg_match('/^[\s.\-_:\x{2013}\x{2014}]*(\p{L}.*?)\s*\+\s*$/u', $p, $pm) &&
            isset($dict[mel_voices_key($pm[1]) . ' плюс']))
            $plus = $dict[mel_voices_key($pm[1]) . ' плюс'];
        $p = preg_replace('/^[\s.\-_:+&\x{2013}\x{2014}]+|[\s\-_:+&\x{2013}\x{2014}]+$/u', '', $p);
        $p = mel_voices_unwrap($p);
        // The year of a translation: "AVO Goblin 2004".
        $p = trim(preg_replace('/(?<![\p{L}\p{N}])(?:19|20)[0-9]{2}(?![\p{L}\p{N}])/u', '', $p));
        if ($p === '' || count($v['studios']) >= 10)
            continue;
        if ($plus !== '')
        {
            if (!in_array($plus, $v['studios'], true))
                $v['studios'][] = $plus;
            continue;
        }
        $k = mel_voices_key($p);
        // A common word of voices.php ("Inter" of "International") is none.
        // A dropped name, or the part of one left by noise words.
        $sk = ' ' . mel_voices_skip_key($p) . ' ';
        foreach ($sk === '  ' ? array() : $skip as $x)
        {
            if (strpos($x, $sk) !== false)
                continue 2;
        }
        if (isset($dict[$k]) && $dict[$k] === '' && !isset($own[$k]))
            continue;
        $g = str_replace(' ', '', $k);
        $pv = isset($own[$k]) ? array('studios' => array($own[$k])) : mel_voices_parse($p, false);
        // An exact key only as written: "HDR" is no "HDr" of HDRezka.
        if (!$pv['studios'] && isset($glued[$g]) && $glued[$g] !== '' && (!isset($exact[$g]) || isset($exact[$g][$p])))
            $pv['studios'] = array($glued[$g]);
        if ($pv['studios'])
        {
            foreach ($pv['studios'] as $st)
            {
                if (!in_array($st, $v['studios'], true))
                    $v['studios'][] = $st;
            }
            continue;
        }
        // Not in the dictionary: a name as written, unless it is a file name
        // ("Брат.1997.HDTV.1080p", "4ol2bwkl", "128kbs"), two letters ("HE"),
        // letters of two scripts in a word (look-alike Latin "Пepeвog"), or of a
        // foreign track.
        if (!$foreign && mel_voices_as_written($p))
            $v['studios'][] = mel_cut(mel_voices_person($p), 40);
    }
    return $v;
}

// A side of brackets in a track title: array('studios' => of voices.php and
// common words of a track ("Україна"), 'n' => names, 'other' => whether one is
// not a studio).
/**
 * @param string $s
 * @return MelVoicesSide
 */
function mel_voices_side($s)
{
    static $own = null;
    static $noise = null;
    if ($own === null)
    {
        $own = mel_voices_own();
        $noise = mel_voices_noise();
    }
    $v = array('studios' => array(), 'n' => 0, 'other' => false);
    foreach (mel_voices_items($s) as $x)
    {
        $x = mel_voices_unwrap($x);
        $k = mel_voices_key($x);
        $pv = isset($own[$k]) ? array('types' => array(), 'studios' => array($own[$k])) : mel_voices_parse($x, false);
        // Types ("MVO Russian"), noise words, a file part are no names.
        $named = false;
        foreach (explode(' ', $k) as $w)
            $named = $named || (!isset($noise[$w]) && !mel_voices_word($w, $w));
        if (!$pv['studios'] && (!$named || !mel_voices_as_written($x)))
            continue;
        $v['n']++;
        $v['studios'] = array_merge($v['studios'], $pv['studios']);
        $v['other'] = $v['other'] || !$pv['studios'];
    }
    return $v;
}

// Whether side $a of the brackets is the cast of studio side $b: no studio
// against some, or a list of names (one not a studio: JacRed knows a few nicks)
// against one studio.
/**
 * @param MelVoicesSide $a
 * @param MelVoicesSide $b
 * @return bool
 */
function mel_voices_cast($a, $b)
{
    return ($b['studios'] && !$a['studios']) ||
        (count($b['studios']) === 1 && $b['n'] === 1 && $a['n'] >= 2 && $a['other']);
}

// Names of a list: "A & B, C и D".
/**
 * @param string $s
 * @return list<string>
 */
function mel_voices_items($s)
{
    $out = array();
    foreach (preg_split('~\s*[|,;/]\s*~u', $s) as $x)
    {
        foreach (mel_voices_names($x) as $y)
        {
            if (preg_match('/[\p{L}\p{N}]/u', $y))
                $out[] = $y;
        }
    }
    return $out;
}

// Two names in one part of a title or a name list: by "&" and " + " unless the
// whole part is one name ("kubik&ko"); by "и", "с", "and" only if each side is
// a known name or a person ("Гланц и Королёва", not "Иванов и сыновья").
/**
 * @param string $p
 * @return list<string>
 */
function mel_voices_names($p)
{
    static $dict = null;
    static $own = null;
    if ($dict === null)
    {
        $dict = mel_voices_dict();
        $own = mel_voices_own();
    }
    $k = mel_voices_key($p);
    if (isset($dict[$k]) || isset($own[$k]))
        return array($p);
    $out = array();
    $parts = array();
    foreach (preg_split('~\s*(?:&|\s\+\s)\s*~u', $p) as $x)
    {
        // "J&N union" is one name.
        if (preg_match('/\p{L}/u', $x) && !preg_match('/\p{L}.*\p{L}/su', $x))
            return array($p);
        if (trim($x) !== '')
            $parts[] = $x;
    }
    foreach ($parts as $x)
    {
        $y = preg_split('~\s+(?:и|с|and)\s+~u', trim($x));
        $known = count($y) > 1;
        foreach ($y as $z)
        {
            $kz = mel_voices_key($z);
            $known = $known && ((isset($dict[$kz]) && $dict[$kz] !== '') || isset($own[$kz]) ||
                preg_match('/^\p{Lu}\.\s*\p{Lu}\p{Ll}+$/u', trim($z)) || mel_voices_person($z) !== $z);
        }
        $out = array_merge($out, $known ? $y : array($x));
    }
    return $out;
}

// Key of a name to skip: one-letter words out ("Trina D", the "D" is a type).
/**
 * @param string $s
 * @return string
 */
function mel_voices_skip_key($s)
{
    return trim(preg_replace('/(?:^|\s)\p{L}(?=\s|$)/u', '', mel_voices_key($s)));
}

// First names of people of the voices, lower case, е for ё.
/**
 * @return array<string, int>
 */
function mel_voices_first_names()
{
    static $first = array('александр' => 1, 'алексей' => 1, 'анастасия' => 1, 'андрей' => 1, 'анна' => 1,
        'антон' => 1, 'артем' => 1, 'борис' => 1, 'вадим' => 1, 'валерий' => 1, 'вартан' => 1, 'василий' => 1,
        'виктор' => 1, 'владимир' => 1, 'всеволод' => 1, 'вячеслав' => 1, 'геннадий' => 1, 'григорий' => 1,
        'денис' => 1, 'дмитрий' => 1, 'евгений' => 1, 'евгения' => 1, 'екатерина' => 1, 'елена' => 1, 'иван' => 1,
        'игорь' => 1, 'инна' => 1, 'ирина' => 1, 'кирилл' => 1, 'константин' => 1, 'леонид' => 1, 'максим' => 1,
        'маргарита' => 1, 'марина' => 1, 'мария' => 1, 'михаил' => 1, 'наталья' => 1, 'николай' => 1,
        'олег' => 1, 'ольга' => 1, 'павел' => 1, 'петр' => 1, 'роман' => 1, 'светлана' => 1, 'сергей' => 1,
        'татьяна' => 1, 'юлия' => 1, 'юрий' => 1, 'ярослав' => 1);
    return $first;
}

// "Андрей Федоров" -> "А. Федоров": a person whose surname voices.php knows,
// as the dictionary writes people. Else as it is.
/**
 * @param string $p
 * @return string
 */
function mel_voices_person($p)
{
    static $dict = null;
    static $own = null;
    static $first = null;
    if ($dict === null)
    {
        $dict = mel_voices_dict();
        $own = mel_voices_own();
        $first = mel_voices_first_names();
    }
    if (!preg_match('/^(\p{Lu})(\p{Ll}+)\s+(\p{Lu}\p{Ll}+(?:-\p{Lu}\p{Ll}+)?)$/u', trim($p), $m) ||
        !isset($first[mb_strtolower(str_replace('ё', 'е', $m[1] . $m[2]), 'UTF-8')]))
        return $p;
    $k = mel_voices_key($m[3]);
    return (isset($dict[$k]) && $dict[$k] !== '') || isset($own[$k]) ? "{$m[1]}. {$m[3]}" : $p;
}

// Not studios: languages, words about a translation, a source, a file or an
// edition, typos of them. Words of tracks and of the voice lists of names.
/**
 * @return array<string, int>
 */
function mel_voices_noise()
{
    static $noise = array('russian' => 1, 'english' => 1, 'ukrainian' => 1, 'rus' => 1, 'eng' => 1, 'ukr' => 1,
        'русский' => 1, 'русская' => 1, 'рус' => 1, 'украинский' => 1, 'украинская' => 1, 'укр' => 1,
        'український' => 1, 'українська' => 1, 'английский' => 1, 'англ' => 1, 'закадровый' => 1,
        'закадровая' => 1, 'профессиональный' => 1, 'профессиональная' => 1, 'прфессиональный' => 1,
        'любительский' => 1, 'любительская' => 1, 'перевод' => 1, 'озвучка' => 1, 'озвучивание' => 1,
        'озвучание' => 1, 'лицензия' => 1, 'лицензионный' => 1, 'license' => 1, 'ліцензія' => 1, 'lic' => 1,
        'track' => 1, 'audio' => 1, 'аудио' => 1, 'дорожка' => 1, 'custom' => 1, 'compatibility' => 1,
        'студия' => 1, 'студія' => 1, 'ru' => 1, 'ua' => 1, 'en' => 1, 'hd' => 1, 'bd' => 1, 'cee' => 1, 'blu' => 1,
        'ray' => 1, 'bluray' => 1, 'web' => 1, 'dl' => 1, 'bdremux' => 1, 'remux' => 1, 'bdrip' => 1, 'webrip' => 1,
        'hdrip' => 1, 'источник' => 1, 'online' => 1, 'kb' => 1, 'кбит' => 1, 'кбитс' => 1, 'поздний' => 1,
        'ранний' => 1, 'old' => 1, 'без' => 1, 'цензуры' => 1, 'express' => 1, 'proper' => 1, 'prorer' => 1,
        'repack' => 1, 'uhd' => 1, 'eur' => 1, 'fixed' => 1, 'corrected' => 1, 'cin' => 1, 'aka' => 1, 'surround' => 1,
        'channels' => 1, 'new' => 1, 'mov' => 1, 'ukranian' => 1,
        // Sources, encoders, trackers (release names checked 07.10.2026).
        'itunes' => 1, 'vhs' => 1, 'dvd' => 1, 'dvd9' => 1, 'dvd5' => 1, 'r5' => 1, 'censor' => 1, 'korsars' => 1,
        'rgb' => 1, 'miramax' => 1, 'rusatmos' => 1, 'atmos' => 1, 'atmosphere' => 1, 'dolby' => 1,
        'licence' => 1, 'stream' => 1, 'official' => 1, 'переиздание' => 1, 'lfe' => 1, 'abr' => 1, 'cbr' => 1,
        'qaac' => 1, 'mpeg' => 1, 'avg' => 1, 'fix' => 1, 'russia' => 1, 'ukraine' => 1, 'ver' => 1,
        'delay' => 1, 'kbps' => 1, 'kbs' => 1, 'line' => 1, 'hdr' => 1, 'bdrus' => 1,
        // Codes of languages, audio formats.
        'fra' => 1, 'fre' => 1, 'spa' => 1, 'ger' => 1, 'deu' => 1, 'ita' => 1, 'jpn' => 1, 'kor' => 1, 'chi' => 1,
        'zho' => 1, 'por' => 1, 'pol' => 1, 'tur' => 1, 'heb' => 1, 'ara' => 1, 'hin' => 1, 'swe' => 1,
        'nor' => 1, 'dan' => 1, 'fin' => 1, 'dut' => 1, 'nld' => 1, 'hun' => 1, 'cze' => 1, 'ces' => 1,
        'gre' => 1, 'ell' => 1, 'kaz' => 1, 'uzb' => 1, 'tha' => 1, 'vie' => 1, 'dts' => 1, 'ac3' => 1,
        'eac3' => 1, 'aac' => 1, 'flac' => 1, 'truehd' => 1, 'dd' => 1, 'ddp' => 1, 'mono' => 1, 'stereo' => 1,
        'ch' => 1, 'khz' => 1, 'lpcm' => 1, 'pcm' => 1, 'mp3' => 1, 'opus' => 1,
        // Words of a translation, a type, an edition or no name: "полное
        // дублирование", "Професійний двоголосий", "Неизвестный", "Чистый звук",
        // "Перевод с английского", "MVO с цензурой".
        'полное' => 1, 'полный' => 1, 'полная' => 1, 'старый' => 1, 'кинотеатральный' => 1, 'чистый' => 1,
        'звук' => 1, 'вставки' => 1, 'вставок' => 1, 'вставками' => 1, 'английского' => 1, 'японского' => 1,
        'цензурой' => 1, 'професійний' => 1, 'професійна' => 1, 'закадровий' => 1, 'закадрова' => 1,
        'неизвестный' => 1, 'неизвестная' => 1, 'неизвестно' => 1, 'невідомий' => 1, 'для' => 1, 'заказу' => 1,
        // A first name left of "Дмитрий «Гоблин» Пучков".
        'дмитрий' => 1, 'петр' => 1);
    return $noise;
}

// Studios of an audio track that are common words in release names: TV
// channels (Інтер of International, a country, "Карусель"), studios named as
// words (Tycoon, Twister), people of a pair ("Гланц и Королёва"), "Гоблина".
/**
 * @return array<string, string>
 */
function mel_voices_own()
{
    static $own = array('інтер' => 'Інтер', 'интер' => 'Інтер', 'україна' => 'Україна', 'украина' => 'Україна',
        'ukraina' => 'Україна', 'карусель' => 'Карусель', 'домашний' => 'Домашний', 'tycoon' => 'Tycoon',
        'twister' => 'Twister', 'octopus' => 'Octopus', 'мосфильм' => 'Мосфильм',
        'союзмультфильм' => 'Союзмультфильм', 'пятница' => 'Пятница', 'тв 3' => 'ТВ-3', 'тв3' => 'ТВ-3',
        'tv3' => 'ТВ-3', 'tb 3' => 'ТВ-3', 'tb3' => 'ТВ-3', 'че' => 'Че!', 'телеканал че' => 'Че!',
        'королева' => 'И. Королёва', 'i koroleva' => 'И. Королёва', 'казакова' => 'Т. Казакова',
        'т казакова' => 'Т. Казакова', 't kazakova' => 'Т. Казакова', 'гоблина' => 'Д. Пучков');
    return $own;
}

// A part without the words around a name: a customer ("для ТВ3", "по заказу
// РТР"), "по переводу Гоблина", a channel ("т/к", "телеканал").
/**
 * @param string $p
 * @return string
 */
function mel_voices_unwrap($p)
{
    return preg_replace('~^(?:(?:для|по\s+заказу|по\s+переводу|т\s*/\s*к|тк|телеканал|канал)\s+)+|\s+по$~iu', '',
        $p);
}

// Text where names are shown as written, without HTML ("<b>LostFilm</b>",
// "&amp;") and pictographs ("MVO 🎬 Кубик"), as mel_plain_name.
/**
 * @param string $s
 * @return string
 */
function mel_voices_clean($s)
{
    $s = preg_replace('/&#?[A-Za-z0-9]+;/', ' ', html_entity_decode($s, ENT_QUOTES, 'UTF-8'));
    $s = preg_replace('~</?(?:a|b|i|u|s|em|strong|span|font|br|p|div|small|big|sup|sub)(?![\p{L}\p{N}])[^<>]*>~iu',
        ' ', $s);
    // "№" stays: "Божья искра №1".
    return preg_replace('/(?:(?!\x{2116})[\p{So}\x{1F000}-\x{1FFFF}\x{FE0F}\x{200D}])+/u', ' ', $s);
}

// A part not in voices.php may be shown as written: three letters at least, no
// file name, year, resolution, bit rate, letters of two scripts in a word, no
// patronymic ("Юрий Владимирович" of "Сербин, Юрий Владимирович"), no common
// phrase of voices.php inside ("USA Paramount Pictures", "Александр Котов и Марина Тарасова").
/**
 * @param string $p
 * @return bool
 */
function mel_voices_as_written($p)
{
    static $first = null;
    static $dict = null;
    if ($first === null)
    {
        $first = mel_voices_first_names();
        $dict = mel_voices_dict();
    }
    $w = explode(' ', mel_voices_key($p));
    $n = count($w);
    for ($i = 0; $i < $n; $i++)
    {
        $k = $w[$i];
        for ($j = $i + 1; $j < $n && $j - $i < MEL_VOICES_NGRAM; $j++)
        {
            $k .= ' ' . $w[$j];
            if (isset($dict[$k]) && $dict[$k] === '')
                return false;
        }
    }
    if (preg_match('/^(?:(\p{Lu}\p{Ll}+)\s+)?\p{Lu}\p{Ll}+(?:ович|евич|ьич|овна|евна|ична)$/u', trim($p), $m) &&
        (!isset($m[1]) || isset($first[mb_strtolower(str_replace('ё', 'е', $m[1]), 'UTF-8')])))
        return false;
    return preg_match('/\p{L}.*\p{L}.*\p{L}/su', $p) && !preg_match('/^\p{Ll}\.?\s/u', $p) &&
        !preg_match('/(?:19|20)[0-9]{2}|[0-9]{3,4}p|\..*\..*\.|[0-9]+\s*kb/i', $p) &&
        !preg_match('/^(?=.*[0-9][a-z])[a-z0-9]{8}$/', $p) &&
        !preg_match('/\p{Cyrillic}[A-Za-z]|[A-Za-z]\p{Cyrillic}/u', $p);
}

// Codes of rutor: type ids.
/**
 * @return array<string, string>
 */
function mel_voices_codes()
{
    static $codes = array('D' => 'dub', 'P' => 'mvo', 'L' => 'mvo', 'P2' => 'dvo', 'L2' => 'dvo', 'P1' => 'avo',
        'L1' => 'avo', 'A' => 'avo');
    return $codes;
}

// Studios not in voices.php in the voice lists of a release name, after its
// first year: in brackets right after a type ("ЛД (AlisaDirilis)", "ПМ (Нота)",
// "MVO (TVShows, WinMedia)") and in the part after rutor's codes ("| L2 |
// AEROChannelEkat & Риша"). -> list of array(name, type id or '').
/**
 * @param string $s
 * @return list<array{string, string}>
 */
function mel_voices_name_extra($s)
{
    // Words of an edition or a release after rutor's codes ("| Open Matte").
    static $stop = array('open' => 1, 'matte' => 1, 'imax' => 1, 'cut' => 1, 'remastered' => 1, 'remaster' => 1,
        'version' => 1, 'extended' => 1, 'upscale' => 1, 'hdr10' => 1, 'sdr' => 1, 'vision' => 1, 'fps' => 1,
        'hybrid' => 1, 'theatrical' => 1, 'special' => 1, 'ultimate' => 1, 'collection' => 1, 'criterion' => 1,
        'director' => 1, 'directors' => 1, 'despecialized' => 1, 'uncut' => 1, 'unrated' => 1, 'edition' => 1,
        'anniversary' => 1, 'redux' => 1, 'restoration' => 1, 'restored' => 1, 'rip' => 1, 'от' => 1, 'by' => 1,
        'sub' => 1, 'subs' => 1, 'original' => 1, '4k' => 1, 'bit' => 1, 'версия' => 1, 'издание' => 1,
        'режиссерская' => 1, 'расширенная' => 1, 'театральная' => 1, 'fullscreen' => 1, 'full' => 1,
        'frame' => 1, 'transfer' => 1, 'сжатый' => 1, 'локализованный' => 1, 'видеоряд' => 1);
    // Kept here: a static array returned by a function is copied on every call.
    static $noise = null;
    static $own = null;
    static $dict = null;
    static $codes = null;
    if ($dict === null)
    {
        $noise = mel_voices_noise();
        $own = mel_voices_own();
        $dict = mel_voices_dict();
        $codes = mel_voices_codes();
    }
    $out = array();
    if (strpbrk($s, '(|') === false ||
        !preg_match('/(?<![0-9])(?:19|20)[0-9]{2}(?![0-9])/', $s, $m, PREG_OFFSET_CAPTURE))
        return $out;
    $s = mel_voices_clean(substr($s, $m[0][1] + 4));
    $lists = array();
    if (preg_match_all('/(?<![\p{L}\p{N}])(ДБ|ПМ|ЛМ|ПД|ЛД|АП|ЛО|ПО|Dub|DUB|MVO|DVO|AVO|VO)\s*\(([^()]{1,300})\)/u', $s,
        $mm, PREG_SET_ORDER))
    {
        foreach ($mm as $x)
        {
            $c = mel_voices_word(mb_strtolower($x[1], 'UTF-8'), $x[1]);
            $lists[] = array($x[2], $c && $c[0] === 'type' ? $c[1] : '');
        }
    }
    // Rutor's codes, Cyrillic "А", "Р" too: one code types the names after it.
    if (preg_match('/\|\s*((?:[DPLAАР][12]?\s*,\s*)*[DPLAАР][12]?)\s*\|([^|]*)/u', $s, $x))
    {
        $cs = preg_split('/\s*,\s*/', str_replace(array('А', 'Р'), array('A', 'P'), $x[1]));
        $lists[] = array($x[2], count($cs) === 1 && isset($codes[$cs[0]]) ? $codes[$cs[0]] : '');
    }
    foreach ($lists as $l)
    {
        $items = array();
        // "т/к Нота": the "/" is no list.
        foreach (preg_split('~\s*[|,;/]\s*~u', preg_replace('~(?<!\p{L})т\s*/\s*к\s+~iu', '', $l[0])) as $x)
        {
            // "Black & Chrome Edition" is an edition as a whole.
            foreach (explode(' ', mel_voices_key($x)) as $w)
            {
                if (isset($stop[$w]))
                    continue 2;
            }
            $items = array_merge($items, mel_voices_names($x));
        }
        foreach ($items as $p)
        {
            $p = mel_voices_unwrap(preg_replace('/^[\s"\'\x{00AB}\x{00BB}.\-]+|[\s"\'\x{00AB}\x{00BB}.\-]+$/u', '',
                $p));
            $k = mel_voices_key($p);
            // A common word of voices.php ("Ultradox", "Tycoon") is none.
            if ($k === '' || (isset($dict[$k]) && $dict[$k] === '' && !isset($own[$k])))
                continue;
            if (isset($own[$k]))
            {
                $out[] = array($own[$k], $l[1]);
                continue;
            }
            // A name of voices.php is the parse's already.
            if (isset($dict[$k]))
                continue;
            $pv = mel_voices_parse($p, false);
            if ($pv['studios'] || $pv['types'] || $pv['orig'] !== '' || $pv['subs'] || !mel_voices_as_written($p) ||
                mb_strlen($p, 'UTF-8') > 40)
                continue;
            // "JAP", "японская": the original is no studio (the parse above keeps
            // the Japanese one only in brackets).
            foreach (explode(' ', $k) as $w)
            {
                $c = mel_voices_word($w, $w);
                if (isset($noise[$w]) || isset($stop[$w]) || preg_match('/^[0-9]+$/', $w) || ($c && $c[0] === 'orig'))
                    continue 2;
            }
            $out[] = array(mel_voices_person($p), $l[1]);
        }
    }
    return $out;
}

// The voices of a row, in order (mel_voices_struct_text makes the text):
// array('groups' => type => studios (dub, mvo, dvo, avo; of the tracks, and
// of the name by the type it gives them: "2x Dub (Пифагор, Кравец)"),
// 'types' => types without studios, 'studios' => studios without a type,
// 'orig' => '' | 'orig' | 'jap', 'subs' => bool of the name, 'ru' =>
// "RUS(int)", "RUS(ext)" of the name: 'int' | 'ext' | ''). A studio of a
// foreign track with its language, " (UA)"; a Ukrainian one of the name too.
/**
 * @param MelRow $r
 * @return MelVoicesStruct
 */
function mel_row_voices_struct($r)
{
    $groups = array();
    $seen = array();
    $types = array();
    $orig = '';
    $nv = $r['voices'];
    // Types the name gives its studios: "DVO (Кубик в Кубе)".
    $nst = array();
    foreach ($nv['stype'] as $st => $type)
        $nst[mel_voices_same($st)] = $type;
    foreach (array_slice($r['tracks'], 0, MEL_VOICES_TRACKS) as $t)
    {
        $v = mel_track_voice($t['title'], $t['lang']);
        if (!$v)
            continue;
        // A track without a type: the type the name gives one of its studios
        // ("Kubik3 / el brujo" of "DVO (Кубик в Кубе)" -> "ПД: Кубик в Кубе, el brujo").
        foreach ($v['types'] ? array() : $v['studios'] as $st)
        {
            if (!$v['types'] && isset($nst[mel_voices_same($st)]))
                $v['types'] = array($nst[mel_voices_same($st)]);
        }
        $foreign = $t['lang'] !== '' && $t['lang'] !== 'RU';
        // Original: by the title, or a foreign track (not UA) that names no studio.
        if ($v['orig'] || (!$v['studios'] && !in_array($t['lang'], array('', 'RU', 'UA'), true)))
        {
            $orig = $orig === 'jap' || $t['lang'] === 'JA' ? 'jap' : 'orig';
            continue;
        }
        // A UA track tells only its studios: its "MVO" is not ours.
        if ($foreign && !$v['studios'])
            continue;
        foreach ($v['types'] ? $v['types'] : array('') as $type)
        {
            $types[$type] = true;
            foreach ($v['studios'] as $st)
            {
                $k = mel_voices_same($st) . ($foreign ? ":{$t['lang']}" : '');
                if (!isset($groups[$type][$k]))
                    $groups[$type][$k] = $st . ($foreign ? " ({$t['lang']})" : '');
                $seen[$k] = true;
            }
        }
    }
    unset($types['']);
    // A studio of the name at the end of a longer word of another studio is
    // JacRed's substring ("Amedia" of "Novamedia", "AniMedia" of "Reanimedia");
    // "Че!" in "Печенька" is not.
    $all = array();
    foreach ($groups as $list)
    {
        foreach ($list as $st)
            $all[] = mel_voices_key($st);
    }
    foreach ($nv['studios'] as $st)
        $all[] = mel_voices_key($st);
    $keep = array();
    foreach ($nv['studios'] as $st)
    {
        $k = mel_voices_key($st);
        $in = false;
        foreach ($all as $o)
            $in = $in || ($o !== $k && preg_match('/\p{L}' . preg_quote($k, '/') . '(?![\p{L}\p{N}])/u', $o));
        if (!$in)
            $keep[] = $st;
    }
    $nv['studios'] = $keep;
    $orig = $orig !== '' ? $orig : $nv['orig'];
    $ru = isset($nv['ru']) ? $nv['ru'] : '';
    // Without a type: no studio of a type, nor one of the name in the tracks.
    $bare = array();
    foreach (isset($groups['']) ? $groups[''] : array() as $k => $st)
    {
        $typed = false;
        foreach ($groups as $type => $list)
            $typed = $typed || ($type !== '' && isset($list[$k]));
        if (!$typed)
            $bare[$k] = $st;
    }
    // The studios of the name not in the tracks: by the type the name gives
    // them, else without one. A Ukrainian one is marked as of a UA track
    // ("UATeam (UA)") and is that one, also of a track without a language.
    $lang = mel_voices_lang();
    foreach ($nv['studios'] as $st)
    {
        $k = mel_voices_same($st);
        $ua = isset($lang[$st]) && $lang[$st] === 'UA' ? ':UA' : '';
        if (isset($seen[$k]) || isset($bare[$k]) || isset($seen[$k . $ua]))
            continue;
        $name = $st . ($ua !== '' ? ' (UA)' : '');
        if (isset($nst[$k]))
            $groups[$nst[$k]][$k . $ua] = $name;
        else
            $bare[$k . $ua] = $name;
        $seen[$k . $ua] = true;
    }
    $out = array();
    foreach (array('dub', 'mvo', 'dvo', 'avo') as $type)
    {
        if (!empty($groups[$type]))
            $out[$type] = array_values($groups[$type]);
    }
    // Types of the name and the tracks without a group of studios.
    $rest = array();
    foreach (array_merge($nv['types'], array_keys($types)) as $type)
    {
        if (!isset($out[$type]))
            $rest[$type] = $type;
    }
    return mel_voices_by_tracker(array('groups' => $out, 'types' => array_values($rest),
        'studios' => array_values($bare), 'orig' => $orig, 'subs' => $nv['subs'], 'ru' => $ru), $r);
}

// A release of a tracker of one voice studio, anywhere in streamData.indexer of
// AIOStreams ("kinozal, rudub"), whose names and tracks name no studio: that
// studio. BaibaKo's "(УКР.)" is its Ukrainian voice.
/**
 * @param MelVoicesStruct $v
 * @param MelRow $r
 * @return MelVoicesStruct
 */
function mel_voices_by_tracker($v, $r)
{
    static $studio = array('lostfilm' => 'LostFilm', 'baibako' => 'BaibaKo', 'leproduction' => 'LE-Production',
        'anidub' => 'AniDUB', 'aniliberty' => 'AniLiberty', 'anistar' => 'AniStar', 'rudub' => 'RuDub');
    if ($v['groups'] || $v['studios'] || !isset($r['trackers']))
        return $v;
    foreach ($r['trackers'] as $t)
    {
        // "LE-Production" -> "leproduction".
        $t = preg_replace('/[^a-z]/', '', strtolower($t));
        if (isset($studio[$t]))
        {
            $ua = $t === 'baibako' && !empty($r['voices']['ua']);
            $v['studios'][] = $studio[$t] . ($ua ? ' (UA)' : '');
            break;
        }
    }
    return $v;
}

// mel_row_voices_struct() for the screens: of the types only the dub, "Дубляж:
// Red Head Sound · LostFilm, HDRezka, Ю. Сербин · оригинал JAP · субтитры"
// ("Дубляж" alone without its studios and no others; beside others a mark
// after them: "LostFilm · дубляж · оригинал"); the other studios in one list,
// groups in order, then those without a type, no repeats ("русская" of
// "RUS(int)", "RUS(ext)" in place of none); bare types (ПМ, АП) not shown. ''
// if empty.
// Past $max characters cut with "..." (the card); 0: whole (INFO, the bottom
// of its column cuts).
/**
 * @param MelVoicesStruct $v
 * @param string $lang
 * @param bool $subs
 * @param int $max
 * @return string
 */
function mel_voices_struct_text($v, $lang, $subs = true, $max = MEL_TEXT_MAX)
{
    $w = mel_voices_words($lang);
    $p = array();
    // The struct has one name a studio already: repeats by the name shown.
    $seen = array();
    if (!empty($v['groups']['dub']))
    {
        $p[] = $w['dub'] . ': ' . implode(', ', $v['groups']['dub']);
        foreach ($v['groups']['dub'] as $st)
            $seen[$st] = true;
    }
    $bare = empty($v['groups']['dub']) && in_array('dub', $v['types'], true);
    $rest = array();
    foreach ($v['groups'] as $list)
    {
        foreach ($list as $st)
            $rest[] = $st;
    }
    $list = array();
    foreach (array_merge($rest, $v['studios']) as $st)
    {
        if (!isset($seen[$st]))
            $list[] = $st;
        $seen[$st] = true;
    }
    if ($bare && !$list)
        $p[] = $w['dub'];
    // "RUS(int)", "RUS(ext)" with no dub nor studio to show: "русская".
    if (!$p && !$list && $v['ru'] !== '')
        $list[] = $w['ru'];
    $p[] = implode(', ', $list);
    if ($bare && $list)
        $p[] = $w['dub_mark'];
    if ($v['orig'] !== '')
        $p[] = $w['orig'] . ($v['orig'] === 'jap' ? ' JAP' : '');
    if ($v['subs'] && $subs)
        $p[] = $w['subs'];
    $s = implode(' · ', array_filter($p, 'strlen'));
    return $max > 0 ? mel_cut($s, $max) : $s;
}

// The text of $v (mel_voices_struct_text) starts with the dub: "Дубляж: …"
// or "Дубляж" alone, with no other studio (mel_gc_wrap_voices puts it on lines
// of its own).
/**
 * @param MelVoicesStruct $v
 * @return bool
 */
function mel_voices_dub_first($v)
{
    return !empty($v['groups']['dub']) || (in_array('dub', $v['types'], true) && !$v['groups'] && !$v['studios']);
}

// Voices of the names of a row, the languages of their subtitle lists
// (mel_voices_subs_langs) and the name shown without JacRed's tails, of its
// releases too; only for the rows listed (two parses a row).
/**
 * @param MelRow $r
 * @return MelRow
 */
function mel_row_voices($r)
{
    $names = isset($r['names']) ? $r['names'] : array();
    $p = array();
    foreach ($names as $nm)
    {
        if ($nm !== '' && !isset($p[$nm]))
            $p[$nm] = mel_voices_parse($nm);
    }
    $r['voices'] = mel_voices($p);
    // The languages of the subtitle lists of its names are subtitles; without languages of tracks they leave its
    // languages, but those the names tell elsewhere too (the owner 06.12.2026).
    list($ls, $drop) = mel_voices_subs_langs($names);
    if ($ls)
    {
        $r['subs'] = array_slice(array_values(array_unique(array_merge($r['subs'], $ls))), 0, 30);
        if (!mel_track_langs($r['tracks'], array()))
            $r['langs'] = array_values(array_diff($r['langs'], $drop));
    }
    // BaibaKo's Ukrainian voice: "(УКР.)" in the folder or the file name.
    if (preg_match('/\(УКР\.?\)/u', implode(' ', $names)))
        $r['voices']['ua'] = true;
    if (isset($p[$r['label']]) && $p[$r['label']]['name'] !== '')
        $r['label'] = $p[$r['label']]['name'];
    // The label of each release too (mel_row_release puts it on top: the window of TorrServer, INFO of the player).
    if (isset($r['releases']))
    {
        $rels = array();
        foreach ($r['releases'] as $x)
        {
            if (isset($p[$x['label']]) && $p[$x['label']]['name'] !== '')
                $x['label'] = $p[$x['label']]['name'];
            $rels[] = $x;
        }
        $r['releases'] = $rels;
    }
    unset($r['names']);
    return $r;
}

// Languages of the voices of row $r (variant B of the list, 19.11.2026):
// array('ok' => confirmed codes, Russian first, then as they came; 'q' => the
// other languages of 'langs', guessed). Confirmed: the languages of its audio
// tracks (nothing is guessed then; Russian of "RUS(ext)" too, its track is a
// file of its own); without tracks Russian of "RUS(int)", "RUS(ext)", a Russian license (ru_lic: "Лицензия"), the
// language of a studio of the dictionary or the tracker (mel_voices_lang;
// "... (UA)": Ukrainian), and $orig, the original language of the title (a
// code of mel_lang_code, '' unknown), only when 'langs' has it; and the
// languages of 'probed_langs' (the server read them of the file itself), also not
// among 'langs'. A type of a
// Russian voice ("Дубляж", "ДБ", "MVO", "ПМ") confirms Russian, also next to
// "Ukr". A Russian studio of the names, but not of their voices (no type, not
// in "[...]" nor the part of voices at the end: "The.Simpsons...FOX",
// "x264-Amber"), and a studio of no known language confirm Russian only with
// a Russian mark of the names (ru_hint: Cyrillic, "Rus", "RUS(int)", a type)
// or RU in 'langs'; the latter not with a Ukrainian mark ("Ukr(TET)/Eng"). Guessed (parsedFile.languages: the Cyrillic title of
// JacRed, the flags of Torrentio, "rus" anywhere): the rest, but Russian of
// a row with Russian subtitles in its names ("Original + Rus Sub"). Service
// codes (MULTI, DUAL, DUB, ORIG) are neither.
/**
 * @param MelRow $r
 * @param string $orig
 * @return MelRowLangs
 */
function mel_row_langs($r, $orig)
{
    $service = mel_lang_service();
    $v = isset($r['voices']) ? $r['voices'] : null;
    $ok = array();
    $tracks = mel_track_langs($r['tracks'], array());
    if ($tracks)
    {
        foreach ($tracks as $c)
            $ok[$c] = true;
        if ($v && !empty($v['ru']))
            $ok['RU'] = true;
    }
    else if ($v)
    {
        if (!empty($v['ru']) || !empty($v['ru_type']) || !empty($v['ru_lic']))
            $ok['RU'] = true;
        $vs = mel_row_voices_struct($r);
        $known = mel_voices_lang();
        // Russian among the languages of the row is a mark too (a flag, a guess).
        $hint = !empty($v['ru_hint']) || in_array('RU', $r['langs'], true);
        $loose = $hint || !isset($v['loose']) ? array() : $v['loose'];
        $no = !$hint || !empty($v['ukr']);
        // Studios => loose; of a type too, as tracks without a language give them ("MVO LostFilm").
        $all = array();
        foreach ($vs['groups'] as $list)
            $all += array_fill_keys($list, false);
        foreach ($vs['studios'] as $st)
            $all += array($st => isset($loose[$st]));
        // The studio of the tracker, also when the names have loose ones ("...FOX..." of LostFilm).
        $tv = mel_voices_by_tracker(array_merge($vs, array('groups' => array(), 'studios' => array())), $r);
        $all += array_fill_keys($tv['studios'], false);
        foreach ($all as $st => $lo)
        {
            $l = substr($st, -5) === ' (UA)' ? 'UA' : (isset($known[$st]) ? $known[$st] : ($no ? '' : 'RU'));
            if (!($l === 'RU' && $lo))
                $ok[$l] = true;
        }
    }
    // The languages the server read of the file itself; one it did not name is not denied.
    if (!$tracks)
    {
        foreach ($r['probed_langs'] as $c)
            $ok[$c] = true;
    }
    if (!$tracks && $orig !== '' && in_array($orig, $r['langs'], true))
        $ok[$orig] = true;
    unset($ok['']);
    $ok = array_diff_key($ok, $service);
    // Russian first, then in the order of 'langs', then those it has not.
    $out = isset($ok['RU']) ? array('RU') : array();
    foreach (array_merge($tracks ? $tracks : $r['langs'], array_keys($ok)) as $c)
    {
        if (isset($ok[$c]) && !in_array($c, $out, true))
            $out[] = $c;
    }
    $q = array();
    foreach ($tracks ? array() : $r['langs'] as $c)
    {
        if ($c !== '' && !isset($ok[$c]) && !isset($service[$c]) && !($c === 'RU' && $v && !empty($v['ru_subs'])))
            $q[] = $c;
    }
    return array('ok' => $out, 'q' => $q);
}

// mel_row_langs of row $r kept in it ('voice_langs': mel_list_state,
// mel_fill_tracks), else without the original language of the title (a row
// of no list).
/**
 * @param MelRow $r
 * @return MelRowLangs
 */
function mel_row_voice_langs($r)
{
    return isset($r['voice_langs']) ? $r['voice_langs'] : mel_row_langs($r, '');
}

// The language of the subtitles mark of a row (mel_row_subs_mark): Russian
// only. A setting of it needs more: the marks of the names ('ru_subs'), the
// rules of mel_row_langs and the one picture (k_badge_subs-ru) are Russian.
/**
 * @return string
 */
function mel_subs_mark_lang()
{
    return 'RU';
}

// The subtitles mark of row $r: mel_subs_mark_lang() when it has subtitles of
// that language for sure - in 'subs' (the subtitle tracks, parsedFile.subtitles
// of an add-on or of Torznab "subs" of JacRed) or by a mark of its names ("Rus
// Sub", "Sub (Rus, Eng)"); else ''. "JAP+Sub" names no language: no mark.
/**
 * @param MelRow $r
 * @return string
 */
function mel_row_subs_mark($r)
{
    $l = mel_subs_mark_lang();
    if (in_array($l, $r['subs'], true) || ($l === 'RU' && !empty($r['voices']['ru_subs'])))
        return $l;
    return '';
}

// Subtitle languages of row $r for the "Subtitles" of the card and INFO and
// the "+N" of its mark in the list: the language of its mark
// (mel_row_subs_mark; of 'subs', or of the names alone: "Original + Rus Sub")
// first, then 'subs' as they came (the owner 06.12.2026).
/**
 * @param MelRow $r
 * @return list<string>
 */
function mel_row_subs($r)
{
    $m = mel_row_subs_mark($r);
    return $m !== '' ? array_merge(array($m), array_values(array_diff($r['subs'], array($m)))) : $r['subs'];
}
