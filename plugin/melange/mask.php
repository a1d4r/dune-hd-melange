<?php
// The mask of the log: the secrets of the settings (mel_mask_secrets), the logins and passwords of URLs (mel_mask_cred),
// the network addresses of a text (mel_mask_net_steps, mel_mask_reply), the URLs of a message cut (mel_short_urls).
// Shared by the plugin and the settings page (cgi/lib/log.php: mel_cgi_mask_shell over it); required by common.php
// (MEL_MASK_SEGMENT). Plain PHP 5.3, as common.php: no firmware API, no mbstring.
// Types in the PHPDoc (MelJacred): phpstan-types.neon of the repository.

// The longest regex of the secrets of mel_mask_pw, bytes of its text.
define('MEL_MASK_RE', 8192);

// A look back over the host $hq just matched (preg_quote, '~'): it stands alone - not after a letter, digit, "." or
// "-", or right after a %XX escape (either case), also encoded twice ("%2F", "%2f", "%252F").
/**
 * @param string $hq
 * @return string
 */
function mel_mask_alone($hq)
{
    return "(?<=(?<![A-Za-z0-9.\\-])$hq|%[0-9A-Fa-f]{2}$hq|%25[0-9A-Fa-f]{2}$hq)";
}

// The host of an address $u of the settings (scheme://host[:port]; the scheme and the port dropped).
/**
 * @param string $u
 * @return string
 */
function mel_addr_host($u)
{
    return (string) preg_replace('~:[0-9]+\z~', '', preg_replace('~^[^:]*://~', '', $u));
}

// The address $aio (scheme://host[:port]) and its host in $s -> $tag; also
// percent-encoded, once or twice ("http%3A%2F%2Fnas%3A3000", "%252F", "%40"). $exact: only the forms with its own port
// (the address, "host:port", "host port N" of curl; none for an address of no port): two servers on one host (a NAS:
// its JacRed and AIOStreams) each by its own port first, mel_mask_secrets.
/**
 * @param string $s
 * @param string $aio
 * @param string $tag
 * @param bool $exact
 * @return string
 */
function mel_mask_host($s, $aio, $tag, $exact = false)
{
    // Only as a whole host: not "aio" of "aio sync", not the start of
    // "aiostreams.example" (a host "aiostreams"). In any case: a host of a link
    // is kept as typed (mel_manifest_url), its key in lower case (mel_aio_own).
    $end = '(?![A-Za-z0-9\\-]|\\.[A-Za-z0-9])';
    $h = mel_addr_host($aio);
    $hq = preg_quote($h, '~');
    // Every regex below takes the host as written, in any case; a host of [A-Za-z0-9.-] is the same in each form of it
    // (JSON-escaped, encoded once or twice): no host in $s, nothing to mask. An IPv6 or another host - the regexes.
    if (preg_match('~^[A-Za-z0-9.\-]++\z~', $h) && stripos($s, $h) === false)
        return $s;
    $port = preg_match('~:([0-9]+)\z~', $aio, $pm) ? $pm[1] : '';
    if ($exact && $port === '')
        return $s;
    // Its own port only as a whole ("nas:30000" keeps ":30000"); the colon also encoded.
    $c = '(?::|%(?:25)?3A)';
    $pp = $port !== '' ? '(?:' . $c . $port . '(?![0-9]))' . ($exact ? '' : '?') : '(?:' . $c . '[0-9]+)?';
    $all = array();
    foreach (array($aio, str_replace('/', '\\/', $aio), rawurlencode($aio), rawurlencode(rawurlencode($aio))) as $a)
        $all[] = preg_quote($a, '~');
    $s = preg_replace('~(?:' . implode('|', $all) . ')' . $end . '~i', $tag, $s);
    // The host in a URL or after a user (also "%2F%2F", "%40", encoded twice); else before a port (":", "%3A"); a
    // dotted one (an IP, a domain) also alone.
    $s = preg_replace('~(?<=//|\\\\/\\\\/|@|%2F%2F|%40|%252F%252F|%2540)' . $hq . $pp . $end . '~i', $tag, $s);
    // Alone: not after a letter or digit, or after an escape ("%2F192.0.2.5", "%252F"); the host first, then the look
    // back over it - a look back before it, tried at every byte of a long line, is many times slower.
    $s = preg_replace('~' . $hq . mel_mask_alone($hq) . (strpos($h, '.') !== false ? '' : '(?=' . $c . '[0-9])') . $pp .
        $end . '~i', $tag, $s);
    // Alone in curl errors: "resolve host: nas", "connect to nas port 3000",
    // "target host name 'nas'".
    return preg_replace('~(?:' . ($exact ? '' : '(?<=host: |host |host name \')' . $hq . '|') . '(?<![A-Za-z0-9.\\-])' . $hq .
        '(?= port ' . ($exact ? $port . '(?![0-9])' : '[0-9]') . '))' . $end . '~i', $tag, $s);
}

// The secrets $pw of 4+ bytes in $s -> "***", each character of them in any of its forms, mixed as they come: as
// written, %XX (the hex in either case), %25XX (encoded twice), JSON-escaped ("\/", "\u043f"), a space also "+" (%2B).
// Encoders keep different characters as written (encodeURIComponent "!", Python quote "/", Go PathEscape "@"): one
// regex takes every mix. A letter or digit only as written, its case kept; a character of UTF-8 by its bytes (by
// bytes all of it when not UTF-8). A longer secret first. A regex that fails -> "".
// The regexes go in parts of MEL_MASK_RE bytes at most: PCRE compiles 64 KB at most (58 sources of Lampac); a secret
// of a longer one (a segment of a link of 1800 "%") alone by its forms as written, JSON-escaped and encoded.
/**
 * @param string $s
 * @param list<string> $pw
 * @return string
 */
function mel_mask_pw($s, $pw)
{
    // The regexes of the last lists: the mask runs on every line of a log.
    static $memo = array();
    $k = implode("\n", $pw);
    if (!isset($memo[$k]))
    {
        $f = array();
        $n = array();
        foreach ($pw as $p)
        {
            if (strlen($p) < 4)
                continue;
            // Not UTF-8: preg_split of 5.3 gives it whole, no false.
            $u = preg_match('//u', $p) ? preg_split('//u', $p, -1, PREG_SPLIT_NO_EMPTY) : false;
            $re = '';
            foreach ($u ? $u : str_split($p) as $c)
            {
                if (preg_match('~^[A-Za-z0-9]\z~', $c))
                {
                    $re .= $c;
                    continue;
                }
                $e = '';
                foreach (str_split($c) as $b)
                    $e .= '%(?:25)?(?i:' . bin2hex($b) . ')';
                $a = array(preg_quote($c, '~'), $e);
                // json_encode of a byte not of UTF-8: null and a warning.
                $j = $u || ord($c) < 0x80 ? substr(json_encode($c), 1, -1) : '';
                if ($j !== '' && $j !== $c)
                    $a[] = '(?i:' . preg_quote($j, '~') . ')';
                if ($c === ' ')
                    $a[] = '\\+|%(?:25)?(?i:2b)';
                $re .= '(?:' . implode('|', $a) . ')';
            }
            $f[$re] = $p;
            $n[$re] = strlen($p);
        }
        arsort($n);
        $steps = array();
        $part = '';
        foreach (array_keys($n) as $re)
        {
            if ($part !== '' && strlen($part) + strlen($re) >= MEL_MASK_RE)
            {
                $steps[] = "~$part~";
                $part = '';
            }
            if (strlen($re) < MEL_MASK_RE)
                $part .= ($part !== '' ? '|' : '') . $re;
            else
            {
                $p = $f[$re];
                $steps[] = array(urlencode($p), rawurlencode($p), preg_match('//u', $p) ? substr(json_encode($p), 1, -1) : $p, $p);
            }
        }
        if ($part !== '')
            $steps[] = "~$part~";
        if (count($memo) >= 8)
            $memo = array();
        $memo[$k] = $steps;
    }
    foreach ($memo[$k] as $st)
        $s = is_array($st) ? str_replace($st, '***', $s) : (string) preg_replace($st, '***', $s);
    return $s;
}

// The userinfo of every URL of $s -> "***:***@" (a login alone too), also JSON-escaped (":\/\/"). smb:// and nfs://
// (with "/$" or not): <anything up to the last "@" before another URL or the end of the line (CR, LF)>@. The shell
// encodes no login or password of a share (a path of ExFS on Android TV, mel_lib_atv_url): they may hold "@", ":",
// "/", "://", spaces and tabs. Another URL: a "://" after a scheme after a space, a tab, a quote, a bracket, "=", ",",
// ";" or "|". An "@" after such a URL of none on the line ("smb://nas/a@b.mkv") takes its host and path to it too:
// more hidden, none shown. Other schemes: the userinfo only before the first "/", "?", "#", "\", space or quote after
// "://" (RFC 3986: none in it), else the URL as it is: an "@" in a path of TorrServer or a field of JSON after a URL
// kept. No regex over the userinfo: one pass by strcspn and strrpos, a long line of no separator costs nothing. Run
// last in mel_mask_secrets: a secret of the settings with "@" in it ("apikey=K@y…") hidden whole first. No ctype (the
// PHP of Android TV may have none).
/**
 * @param string $s
 * @return string
 */
function mel_mask_cred($s)
{
    if (strpos($s, '@') === false)
        return $s;
    $parts = preg_split('~(:(?:\\\\?/){2})~', $s, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (!is_array($parts))
        return $s;
    // $parts: text, separator, text, ...; the text after a separator is the URL up to the next one.
    $cnt = count($parts);
    for ($i = 2; $i < $cnt; $i += 2)
    {
        $before = $parts[$i - 2];
        if (!preg_match('~^[A-Za-z0-9+.\-]$~', (string) substr($before, -1)))
            continue;
        $seg = $parts[$i];
        $sch = strtolower((string) substr($before, -3));
        $k = strlen($before);
        $share = ($sch === 'smb' || $sch === 'nfs') && ($k < 4 || !preg_match('~^[A-Za-z0-9+.\-]$~', $before[$k - 4]));
        // A share: the next texts joined to it ($j: the last one) while no line ends and no scheme of another URL ends
        // the text before a separator. Each text looked at once.
        $p = $seg;
        $j = $i;
        while ($share && $j + 2 < $cnt && strpbrk($p, "\r\n") === false)
        {
            $t = rtrim($p, 'A..Za..z0..9+.-');
            if ($t !== $p && $t !== '' && strpos(" \t\"'<>([{=,;|", substr($t, -1)) !== false &&
                preg_match('~^[A-Za-z]~', (string) substr($p, strlen($t))))
                break;
            $p = $parts[$j + 2];
            $seg .= $parts[$j + 1] . $p;
            $parts[$j] = $parts[$j + 1] = '';
            $j += 2;
        }
        // A share at "host:port" with no "@" after it up to a space or a quote ("smb://nas:445/share"): no userinfo,
        // the URL left to the rules of the addresses. Up to 5 digits, a "/" and an "@" after it: a password with a "/"
        // ("smb://john:1234/x@nas"), or a port and an "@" in a name ("smb://nas:445/a@2020.mkv") - not told apart,
        // hidden as a password.
        $end = $share && preg_match('~^[^:@/\\\\\r\n]*+:[0-9]{1,5}(?=[\s"\']|\z|\\\\?/(?![^\s"\'\r\n]{0,255}?@))~',
            $seg) ? 0 :
            strcspn($seg, $share ? "\r\n" : "/?#\\ \t\"'\r\n");
        $at = strrpos(substr($seg, 0, $end), '@');
        $parts[$j] = $at !== false ? '***:***@' . substr($seg, $at + 1) : $seg;
        $i = $j;
    }
    return implode('', $parts);
}

// A log line with the secrets hidden: the manifest base ($base, '' when not
// set) and each of its long path segments, the key of the own JacRed (in the
// forms of mel_mask_pw) and its address as
// "<jacred>" ($jrs: mel_jacred_own_confs() or confs of mel_jacred_conf();
// built-in ones are public and skipped),
// playback tokens, StremThru and Comet configs (base64 JSON), UUIDs, the
// secrets $pw of 4+ bytes (server passwords, keys of the services; a
// shorter one would garble the log and never goes there anyway; mel_mask_pw).
// JSON-escaped slashes ("\/") are covered too, percent-encoded addresses as of mel_mask_host. $aio: the own AIOStreams
// server (mel_aio_own(), '' for none; a LAN or NAS address) -> "<aio>";
// $hosts: more such addresses, as mel_settings_hosts(). Then the login and the password of any URL (mel_mask_cred).
/**
 * @param string $s
 * @param string $base
 * @param list<MelJacred> $jrs
 * @param list<string> $pw
 * @param string $aio
 * @param array<string, string> $hosts
 * @return string
 */
function mel_mask_secrets($s, $base, $jrs, $pw = array(), $aio = '', $hosts = array())
{
    if ($base !== '')
    {
        $s = str_replace(array($base, str_replace('/', '\\/', $base)), '<manifest>/', $s);
        foreach (explode('/', preg_replace('~^[^:]*://[^/]*~', '', $base)) as $seg)
        {
            if (strlen($seg) >= MEL_MASK_SEGMENT)
                $s = str_replace($seg, '***', $s);
        }
    }
    $own = array();
    $names = array();
    foreach ($jrs as $jr)
    {
        if (!empty($jr['builtin']))
            continue;
        if ($jr['key'] !== '')
            $s = mel_mask_pw($s, array($jr['key']));
        if ($jr['host'] !== '')
        {
            $own[] = $jr;
            $names[] = $jr['host'];
        }
    }
    foreach (array_merge($aio !== '' ? array($aio) : array(), array_keys($hosts)) as $u)
        $names[] = mel_addr_host($u);
    // A password with a host in it ("Pw_192.0.2.5_x") before the hosts: whole, not cut by "<aio>". The rest after them
    // and after the manifest base (a password inside the host or the base must not break its mask).
    $first = array();
    foreach ($pw as $p)
    {
        foreach ($names as $h)
        {
            if ($h !== '' && stripos($p, $h) !== false)
            {
                $first[] = $p;
                break;
            }
        }
    }
    if ($first)
        $s = mel_mask_pw($s, $first);
    // The addresses by mel_mask_host, the own JacRed too, in this order. Those on one host (a NAS with its JacRed and
    // AIOStreams) each by its own port first: "connect to <host> port <its port>" of the one that did not answer goes
    // by its own tag; then by the host with any port or none.
    $addrs = array();
    foreach ($own as $jr)
        $addrs[] = array($jr['base'], '<jacred>');
    if ($aio !== '')
        $addrs[] = array($aio, '<aio>');
    foreach ($hosts as $u => $tag)
        $addrs[] = array($u, $tag);
    $on = array();
    foreach ($addrs as $a)
        $on[] = strtolower(mel_addr_host($a[0]));
    $n = array_count_values($on);
    foreach ($addrs as $i => $a)
    {
        if ($n[$on[$i]] > 1)
            $s = mel_mask_host($s, $a[0], $a[1], true);
    }
    foreach ($addrs as $a)
        $s = mel_mask_host($s, $a[0], $a[1]);
    $s = preg_replace('~(\\\\?/(?:playback|torz)\\\\?/)[^/\\\\\\s"?#&]+~', '$1***', $s);
    // A key in the query of any URL (apikey=, token=…: an addon in a reply of a server), auth= of a picture of dunemdb
    // (the Favorites of the Dune, "Мой список": <the outside IP>-<a hash>).
    $s = preg_replace_callback('~([?&](?:auth|api[_-]?key|key|token|access_token|secret|pass(?:word|wd)?|pwd)=)' .
        '([^&\\s"\\\\]+)~i', 'mel_mask_query', $s);
    // Base64 of JSON: it starts with the encoding of '{"'.
    $s = preg_replace('~ey[J][A-Za-z0-9_\\-+=%]+~', '***', $s);
    $s = preg_replace('~[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}~i',
        '***', $s);
    return mel_mask_cred((string) mel_mask_pw($s, $pw));
}

// A key of the query of mel_mask_secrets: its value -> "***"; the punctuation that ends it (")", "]", ">", ",", ".",
// ";", ":") is of the text around the URL and stays, as in mel_url_short.
/**
 * @param array<int, string> $m
 * @return string
 */
function mel_mask_query($m)
{
    return $m[1] . '***' . substr($m[2], strlen(rtrim($m[2], ')]>,.;:')));
}

// A network URL of mel_mask_net_steps cut: scheme://host[:port], the user
// dropped, the path and query -> "/…"; the punctuation that ends them (")",
// "]", ">", ",", ".", ";", ":") is of the text around the URL and stays.
/**
 * @param array<int, string> $m
 * @return string
 */
function mel_url_short($m)
{
    $p = isset($m[4]) ? $m[4] : '';
    return $m[1] . '://' . $m[2] . (isset($m[3]) ? $m[3] : '') .
        ($p !== '' ? '/…' . substr($p, strlen(rtrim($p, ')]>,.;:'))) : '');
}

// mel_url_short for a log: a LAN name as host (no dot, or .lan, .local,
// .home, .localdomain, .internal, .home.arpa) -> "<host>". IPs and the tags
// of mel_mask_secrets ("<aio>", "<ts>"...) are left to their rules.
/**
 * @param array<int, string> $m
 * @return string
 */
function mel_mask_url($m)
{
    $h = $m[2];
    if ($h !== '' && $h[0] !== '<' && $h[0] !== '[' && !preg_match('~^[0-9.]+$~', $h) && strtolower($h) !== 'localhost' &&
        (strpos($h, '.') === false || preg_match('~\.(?:lan|local|home|localdomain|internal|home\.arpa)\.?$~i', $h)))
        $m[2] = '<host>';
    return mel_url_short($m);
}

// The regex of a network URL in a text (also JSON-escaped, ":\/\/"): the groups - the scheme, the host, the port, the
// rest (mel_mask_url, mel_url_short).
/**
 * @return string
 */
function mel_url_re()
{
    return '~(?<![A-Za-z0-9+.\-])(https?|stremio|smb|nfs|s?ftps?|rtsps?|rtmp[a-z]*|rtp|udp|mms[a-z]*|(?:web)?davs?|wss?)' .
        ':(?:\\\\?/){2}(?:[^\s/\\\\?#@\'"]*+@)?(\[[0-9A-Fa-f:.]*\]|<[a-z]+>|[A-Za-z0-9.\-_\~%]*)(:[0-9]*)?' .
        '((?:\\\\?/|[?#])[^\s\'"]*)?~i';
}

// The rules of the network addresses of a text, each array(regex, replacement or
// 'mel_mask_url' - a callback): network URLs, an address of mel_mask_secrets as a URL ("<aio>/path" -> "<aio>/…";
// "<manifest>/" keeps its path, no secret left), IPv6 but ::1, IPv4 but 127.0.0.1.
// One copy for the reply of a server (mel_mask_reply) and the shell logs of the
// log download (mel_cgi_mask_shell).
/**
 * @return list<array{string, string}>
 */
function mel_mask_net_steps()
{
    $h = '[0-9A-Fa-f]{1,4}';
    return array(
        array(mel_url_re(), 'mel_mask_url'),
        // The path also encoded ("<aio>%2Fstremio%2F…", "%3F", twice "%252F"), the port too ("%3A3001").
        array('~(<(?:aio|ts|server|jacred|lampac)>(?:(?::|%(?:25)?3[Aa])[0-9]+)?)(?:\\\\?/|[?#]|%(?:25)?(?:2[Ff]|3[Ff]|23))' .
            '[^\s\'"]*~', '$1/…'),
        // IPs. Not a time ("16:04:43"): 8 groups or "::"; IPv4-mapped too. A digit in
        // it: not a C++ name of hex letters ("DB::add", "Face::Bad"). At most 7
        // groups by "::": an unbounded group repeat overflows the PCRE stack.
        array("~(?<![0-9A-Za-z:.])(?!::1(?![0-9A-Za-z:]))(?=[A-Fa-f:]*+[0-9])(?:(?:$h:){7}$h|$h(?::$h){0,6}::(?:$h(?::$h){0,6})?|::$h(?::$h){0,6})" .
            '(?::(?:[0-9]{1,3}\.){3}[0-9]{1,3})?(?![0-9A-Za-z:]|\.[0-9])~', '<ip>'),
        array('~(?<![0-9.])(?!127\.0\.0\.1(?![0-9]|\.[0-9]))(?:[0-9]{1,3}\.){3}[0-9]{1,3}(?![0-9]|\.[0-9])~', '<ip>'),
    );
}

// The message $msg of a server (mel_conf_err) for a log: its URLs cut to
// scheme://host[:port]/… (the manifest of an addon has its key in the path), LAN
// names -> "<host>", IPs -> "<ip>". The caller then hides the secrets of the
// settings (mel_mask_secrets; mel_log of the plugin, main.php, does; mel_log of
// the page is mel_cgi_log, no mask: its caller masks) and only then cuts it to 300
// characters: a cut secret would not match the mask. The only way the text of a
// server gets to a log. A regex that fails -> "(reply hidden)".
/**
 * @param string $msg
 * @return string
 */
function mel_mask_reply($msg)
{
    foreach (mel_mask_net_steps() as $st)
    {
        $msg = $st[1] === 'mel_mask_url' ? preg_replace_callback($st[0], $st[1], $msg) : preg_replace($st[0], $st[1], $msg);
        if (!is_string($msg))
            return '(reply hidden)';
    }
    return $msg;
}

// The message $msg of a server (mel_conf_err) for a log, the one rule of every caller: $mask (the secrets of the caller;
// null: none), then mel_mask_reply, then cut to 300 characters, $dots after a cut one. $mask first: a password with an
// IP in it ("Pw_192.0.2.5_x") would be cut by "<ip>" and no longer match; mel_mask_reply only cuts and replaces, no
// secret comes of it. Masked before the cut: a cut secret would not match the mask. By preg (no mbstring on the page);
// a regex that fails -> "(reply hidden)".
/**
 * @param string $msg
 * @param callable|null $mask
 * @param string $dots
 * @return string
 */
function mel_reply_for_log($msg, $mask, $dots = '')
{
    $t = mel_mask_reply($mask !== null ? (string) call_user_func($mask, $msg) : $msg);
    if (!preg_match('/^.{0,300}/su', $t, $m))
        return '(reply hidden)';
    return $m[0] . (strlen($m[0]) < strlen($t) ? $dots : '');
}

// The message $msg of a server for a window of the Dune: its URLs cut to
// scheme://host[:port]/… (mel_url_short; the manifest of an addon is ~250
// characters and hides the reason after it), nothing else of it masked. A
// regex that fails -> as it came.
/**
 * @param string $msg
 * @return string
 */
function mel_short_urls($msg)
{
    $r = preg_replace_callback(mel_url_re(), 'mel_url_short', $msg);
    return is_string($r) ? $r : $msg;
}
