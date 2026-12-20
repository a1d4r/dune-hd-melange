<?php
// The share of a copy of the media library of the Dune mounted (library.php): the shell mounts the shares of its
// network folders itself here (HD::with_network_manager of r22-r25: not the APK of Android TV, mel_lib_atv); on
// Android TV the copy plays by the path of ExFS of its file (mel_lib_atv_url). network_manager is asked to mount a
// share (mel_lib_mount, mel_lib_mount_ipc): its command "mount.<pid>-<n>.R.cmd" in MEL_LIB_IPC (mel_lib_mount_cmd),
// its answer polled every MEL_LIB_IPC_US, the mount "mounted" in the mount list (mel_lib_mount_state). No firmware
// API; a log line only through mel_log. Needs library.php (its constants MEL_LIB_IPC, MEL_LIB_IPC_US, MEL_LIB_IPC_N0,
// MEL_LIB_NF, MEL_LIB_MOUNTS, MelLib, mel_lib_read, mel_lib_paths, mel_lib_mounts, mel_lib_mount_for_nf,
// mel_lib_source_nf, mel_lib_copy_tail, mel_lib_err_quiet, mel_lib_xml_elements, mel_lib_attr) and main.php (mel_log).
// PHP 5.3.6. Types in the PHPDoc (MelLibCopy, MelLibNf): phpstan-types.neon.

// --- The share of a copy mounted.

// The shell mounts the shares of its network folders itself here (HD::with_network_manager of r22-r25: not the APK of
// Android TV, mel_lib_atv), and the dir of the commands of network_manager is there (mel_lib_ipc_dir; none - as before,
// the copies of the shares mounted only).
/**
 * @return bool
 */
function mel_lib_can_mount()
{
    return !mel_lib_atv() && mel_lib_ipc_dir() !== '';
}

// The APK of Android TV: HD_APK set and HD_FW_APK not (not HD::with_network_manager of the shell). There the shell takes
// the files of its network folders by a path of ExFS (NFCommon::get_nf_exfs_path of r25), no mount, no network_manager;
// Melange plays them so too (mel_lib_atv_url).
/**
 * @return bool
 */
function mel_lib_atv()
{
    return (bool) getenv('HD_APK') && !(bool) getenv('HD_FW_APK');
}

// The dir of the commands of network_manager (MEL_LIB_IPC, on the tmpfs of /tmp/run: made by the daemon at the boot of
// r25; no share touched), '' none (an old firmware: no copy of a share not mounted, mel_lib_can_mount).
/**
 * @return string
 */
function mel_lib_ipc_dir()
{
    foreach (mel_lib_paths(MEL_LIB_IPC) as $d)
    {
        if (is_dir($d))
            return $d;
    }
    return '';
}

// Copy $copy of a network folder not mounted when its copies were read (url '', mel_lib_files_copies) with its share
// mounted, as the shell before it plays a file of its library (MovieHelper::check_folder_storage_connected ->
// NFCommon::get_mount_path_by_nf with try_mount_if_needed, r25): mounted now (by the shell, by a start before) - at
// once; else network_manager asked to mount it (mel_lib_mount_ipc), waited for $wait s at most (its answer, then the
// mount "mounted" in the mount list) -> the copy with url, mnt and srv of that mount (mel_lib_mount_for_nf); null: not
// mounted (no network folder of it now, no answer, refused, not mounted in time), $late - of no answer or not mounted
// in time (the NAS may sleep), not of an answer of network_manager or a fault here. Only from the operation of a start
// (mel_lib_start); php_server waits polling the files of /tmp/run, no share touched. The log: "library: mount folder
// <id>: mounted in N ms" or why not, no server, share, login or password.
/**
 * @param MelLibCopy $copy
 * @param float|int $wait
 * @param bool $late
 * @return MelLibCopy|null
 */
function mel_lib_mount($copy, $wait, &$late)
{
    $late = false;
    $t = microtime(true);
    $id = $copy['folder'];
    $folder = isset(MelLib::$folders[$id]) ? MelLib::$folders[$id] : null;
    $nf = $folder ? mel_lib_source_nf($folder, MelLib::$nfs) : null;
    if (!$folder || !$nf)
    {
        mel_log("library: mount folder $id: no network folder of it");
        return null;
    }
    $err = '';
    $m = mel_lib_mount_for_nf($nf, mel_lib_mounts($err));
    $why = '';
    if ($m[0] === '')
    {
        $mid = mel_lib_mount_ipc($nf, $t + $wait, $why);
        while ($mid > 0)
        {
            $st = mel_lib_mount_state($mid);
            if ($st === 'mounted')
            {
                $m = mel_lib_mount_for_nf($nf, mel_lib_mounts($err));
                $why = $m[0] === '' ? 'mounted, not of the folder' : '';
                break;
            }
            if ($st !== 'mounting')
            {
                $why = 'failed (' . ($st === '' ? 'no mount' : $st) . ')';
                break;
            }
            if (microtime(true) - $t >= $wait)
            {
                $why = 'not mounted in time';
                break;
            }
            usleep(MEL_LIB_IPC_US);
        }
        $late = $why === 'no answer' || $why === 'not mounted in time';
        mel_log("library: mount folder $id: " . ($why === '' ? 'mounted' : $why) . ' in ' .
            round((microtime(true) - $t) * 1000) . ' ms');
    }
    else
        mel_log("library: mount folder $id: mounted already");
    if ($m[0] === '')
        return null;
    $copy['url'] = $m[0] . mel_lib_copy_tail($copy, $folder);
    $copy['mnt'] = $m[0];
    $copy['srv'] = $m[1];
    return $copy;
}

// network_manager asked to mount the share of network folder $nf (Ipc::network_mount of the shell, r25): its command
// "mount.<pid>-<n>.R.cmd" in MEL_LIB_IPC (mel_lib_mount_cmd), its answer "<the same>.res" polled every MEL_LIB_IPC_US
// until microtime $until, removed then -> the id of the mount (status ok), 0: none, $why - why (no dir of the commands,
// not written, no answer, refused). An SMB share: its server and the share alone (the first part of its dir, as
// NFCommon::get_mount_path_by_nf of r25; the folder may be a subdir of it), NFS: its dir. Not answered in time: the
// command removed (its password with it) if network_manager has not taken it, its answer by the next command.
/**
 * @param MelLibNf $nf
 * @param float $until
 * @param string $why
 * @return int
 */
function mel_lib_mount_ipc($nf, $until, &$why)
{
    $why = '';
    $late = array();
    foreach (MelLib::$ipc_late as $old)
    {
        if (is_file($old))
            unlink($old);
        else
            $late[] = $old;
    }
    MelLib::$ipc_late = array_slice($late, -8);
    $dir = mel_lib_ipc_dir();
    if ($dir === '')
    {
        $why = 'no dir of the commands';
        return 0;
    }
    MelLib::$ipc_n = max(MelLib::$ipc_n + 1, MEL_LIB_IPC_N0);
    $base = "$dir/mount." . getmypid() . '-' . MelLib::$ipc_n . '.R';
    $p = $nf['type'] === 'smb' ? strpos($nf['dir'], '/') : false;
    if (!mel_lib_mount_cmd("$base.cmd", $nf, $p ? substr($nf['dir'], 0, $p) : $nf['dir']))
    {
        $why = 'its command not written';
        return 0;
    }
    do
    {
        usleep(MEL_LIB_IPC_US);
        clearstatcache();
        if (!is_file("$base.res"))
            continue;
        $res = array();
        foreach (explode("\n", strval(file_get_contents("$base.res"))) as $line)
        {
            if (preg_match('/^\s*([a-zA-Z_][A-Za-z0-9_\-:.]*) *= *(.*)$/', trim($line), $m))
                $res[$m[1]] = $m[2];
        }
        unlink("$base.res");
        $st = isset($res['status']) ? $res['status'] : 'err';
        $mid = isset($res['id']) ? intval($res['id']) : 0;
        if ($st === 'ok' && $mid > 0)
            return $mid;
        $why = $st !== 'ok' ? 'refused (' . (preg_match('/^[a-z_]{1,16}$/D', $st) ? $st : '?') . ')' :
            'no id of the mount';
        return 0;
    }
    while (microtime(true) < $until);
    if (is_file("$base.cmd"))
        unlink("$base.cmd");
    MelLib::$ipc_late[] = "$base.res";
    $why = 'no answer';
    return 0;
}

// The login, the password and the protocol (udp, tcp: 1; udp by default) of network folder $id, read now from
// network_folders.properties (do_reload_network_folders of the shell: trimmed), by its id -> array(user, password,
// proto); null - no such folder. Only for a start (mel_lib_mount_cmd, mel_lib_atv_url): kept by no one, never logged.
/**
 * @param string $id
 * @return array{user: string, password: string, proto: string}|null
 */
function mel_lib_nf_auth($id)
{
    list($doc) = mel_lib_read(MEL_LIB_NF);
    $p = array();
    foreach (explode("\n", is_string($doc) ? $doc : '') as $line)
    {
        if (preg_match('/^\s*((?:id|user|password|protocol)\.[0-9]+) *= *(.*)$/', $line, $m))
            $p[$m[1]] = trim($m[2]);
    }
    unset($doc);
    $n = 0;
    while (isset($p["id.$n"]) && $p["id.$n"] !== $id)
        $n++;
    if (!isset($p["id.$n"]))
        return null;
    return array('user' => isset($p["user.$n"]) ? $p["user.$n"] : '',
        'password' => isset($p["password.$n"]) ? $p["password.$n"] : '',
        'proto' => isset($p["protocol.$n"]) && intval($p["protocol.$n"]) === 1 ? 'tcp' : 'udp');
}

// The path of ExFS of copy $copy of a network folder not mounted (url '') on Android TV (mel_lib_atv), as the shell
// there plays the files of its network folders (NFCommon::get_nf_exfs_path of r25, nf_common.php; no mount):
// /$smb://[user[:password]@]server/dir, /$nfs://server<dir> (dir "/": none), then the path of the file under the root
// of its source (mel_lib_copy_tail). The server and the share of SMB in lower case (mel_lib_network_folders, as the
// shell reads them), the login and the password as they are, not encoded (as the shell), read now (mel_lib_nf_auth):
// only in the copy a start gives to vod_play (mel_lib_start -> mel_lib_play), not kept, not logged (mel_mask_cred hides
// them in a line of the log anyway). -> the copy with that url, as mel_lib_mount; a disc folder (shell_url, its
// launch_media_url) as it is; null: no network folder of it now.
/**
 * @param MelLibCopy $copy
 * @return MelLibCopy|null
 */
function mel_lib_atv_url($copy)
{
    if (isset($copy['shell_url']))
        return $copy;
    $folder = isset(MelLib::$folders[$copy['folder']]) ? MelLib::$folders[$copy['folder']] : null;
    $nf = $folder ? mel_lib_source_nf($folder, MelLib::$nfs) : null;
    $a = $nf ? mel_lib_nf_auth($nf['id']) : null;
    if (!$folder || !$nf || !$a)
        return null;
    $tail = mel_lib_copy_tail($copy, $folder);
    if ($nf['type'] === 'nfs')
        return array('url' => '/$nfs://' . $nf['server'] . ($nf['dir'] === '/' ? '' : $nf['dir']) . $tail) + $copy;
    $auth = $a['user'] === '' ? '' : ($a['password'] === '' ? "{$a['user']}@" : "{$a['user']}:{$a['password']}@");
    return array('url' => '/$smb://' . $auth . $nf['server'] . '/' . $nf['dir'] . $tail) + $copy;
}

// The command "mount" of network folder $nf, the dir $dir of it, to file $path, as AbstractIpc::write_request of the
// shell (r25): "key = value" lines - type, server, dir, user_name, password, proto (udp, tcp: protocol of the folder,
// udp by default), with_response 1 - to "$path.tmp", renamed to $path whole. The login, the password and the protocol
// of the folder read here (mel_lib_nf_auth), and kept nowhere else: not returned, not logged. -> written.
/**
 * @param string $path
 * @param MelLibNf $nf
 * @param string $dir
 * @return bool
 */
function mel_lib_mount_cmd($path, $nf, $dir)
{
    $a = mel_lib_nf_auth($nf['id']);
    if (!$a)
        return false;
    $lines = array('type' => $nf['type'], 'server' => $nf['server'], 'dir' => $dir, 'user_name' => $a['user'],
        'password' => $a['password'], 'proto' => $a['proto'], 'with_response' => '1');
    $s = '';
    foreach ($lines as $k => $v)
        $s .= "$k = $v\n";
    unset($a, $lines);
    set_error_handler('mel_lib_err_quiet');
    $ok = file_put_contents("$path.tmp", $s) === strlen($s) && rename("$path.tmp", $path);
    restore_error_handler();
    unset($s);
    if (!$ok && is_file("$path.tmp"))
        unlink("$path.tmp");
    return $ok;
}

// The status of mount $id in the mount list now ("mounted", "mounting", ...; '' - no such mount, no list), as
// Ipc::network_mount of the shell polls it (DataModel::get_network_mount_by_id). Only the id and the status read.
/**
 * @param int $id
 * @return string
 */
function mel_lib_mount_state($id)
{
    list($doc) = mel_lib_read(MEL_LIB_MOUNTS);
    $list = is_string($doc) && strpos($doc, '<network_mounts') !== false ?
        mel_lib_xml_elements($doc, 'mount', array('id', 'status')) : false;
    foreach (is_array($list) ? $list : array() as $m)
    {
        if (mel_lib_attr($m, 'id') === strval($id))
        {
            $st = mel_lib_attr($m, 'status');
            return preg_match('/^[a-z_]{1,16}$/D', $st) ? $st : '?';
        }
    }
    return '';
}
