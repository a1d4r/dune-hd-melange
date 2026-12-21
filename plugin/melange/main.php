<?php
// "Melange" item of the "Play..." menu of a Dune movie card:
// play_action -> streams of the owner's AIOStreams -> list -> Dune player,
// linked to the card so that Dune's own watch history works.
// PHP 5.3.6, firmware PHP API only (/firmware_ext/php/).
// Settings: data_dir/settings.json of the settings page (view_setup.php).

// MEL_VERSION and the rules for the addresses: shared with the settings page.
require_once dirname(__FILE__) . '/common.php';
// HTTP clients of TorrServer and Transmission: shared with the settings page.
require_once dirname(__FILE__) . '/net.php';
require_once dirname(__FILE__) . '/http_client.php';
require_once dirname(__FILE__) . '/streams_fetch.php';
// The config of AIOStreams and its API /api/v1/user (the migrations before the
// streams, the quick setup): shared with the settings page; no firmware API.
require_once dirname(__FILE__) . '/cgi/aio_conf.php';
require_once dirname(__FILE__) . '/settings_files.php';
require_once dirname(__FILE__) . '/op_settings.php';
// Parsing of AIOStreams replies (no firmware API).
require_once dirname(__FILE__) . '/parse.php';
// The reasons of error streams of replies (mel_error_streams, mel_errors_labels).
require_once dirname(__FILE__) . '/errors.php';
// Tracks of JacRed.
require_once dirname(__FILE__) . '/jacred.php';
// Dune's watch history.
require_once dirname(__FILE__) . '/history.php';
// The numbering of Cinemeta (the runs and tail files), the ids of the streams and files of an episode and the titles
// and specials of a list of the own card.
require_once dirname(__FILE__) . '/cin.php';
// The tokens of the UI kit (generated): colours, sizes, the font metric; before the screens and gcomps.php.
require_once dirname(__FILE__) . '/kit_tokens.php';
// The state of the history for the badges of the catalog; the pairs card -> IMDb / TMDB.
require_once dirname(__FILE__) . '/progress.php';
require_once dirname(__FILE__) . '/links.php';
require_once dirname(__FILE__) . '/links_bg.php';
require_once dirname(__FILE__) . '/library.php';
// The share of a copy of the library: network_manager on the Dune, ExFS on Android TV.
require_once dirname(__FILE__) . '/library_mount.php';
// Playback, the episodes around it and the lazy ones.
require_once dirname(__FILE__) . '/playback.php';
// Lazy episodes of a playlist under the player.
require_once dirname(__FILE__) . '/playback_lazy.php';
// The fallback links of a Debrid row its add-on gave no video of.
require_once dirname(__FILE__) . '/fallback.php';
// The local https -> http proxy of the player of Realtek boxes.
require_once dirname(__FILE__) . '/proxy.php';
// The start of the files of the media library of the Dune (the own library).
require_once dirname(__FILE__) . '/playback_lib.php';
// Markers of an episode: "Skip intro", "Next episode".
require_once dirname(__FILE__) . '/segments.php';
// "Download to server": qBittorrent WebAPI.
require_once dirname(__FILE__) . '/server.php';
// "Откуда брать": the source profiles.
require_once dirname(__FILE__) . '/sources.php';
// "Watch via TorrServer".
require_once dirname(__FILE__) . '/torrserver.php';
// The client of Lampac ("Онлайн"): no firmware API.
require_once dirname(__FILE__) . '/lampac.php';
// The replies of the balancers and the poll of them ("Онлайн", the client: lampac.php).
require_once dirname(__FILE__) . '/lampac_poll.php';
// The serials of the balancers ("Онлайн", the client: lampac.php).
require_once dirname(__FILE__) . '/lampac_serial.php';
// "Онлайн" on the Dune: the online list.
require_once dirname(__FILE__) . '/view_online.php';
// "Онлайн": the search window "Ищу в <its source>…", its result.
require_once dirname(__FILE__) . '/online_search.php';
// "Источники…" of the online list: which sources, their order.
require_once dirname(__FILE__) . '/online_sources.php';
// "Озвучка" of the online list: the dialog of the filter by voices.
require_once dirname(__FILE__) . '/online_voices.php';
// "Онлайн": the episodes of the voices of the online list, the background.
require_once dirname(__FILE__) . '/online_eps.php';
// "Онлайн": its start, "Continue", play_action of a card with it.
require_once dirname(__FILE__) . '/online_play.php';
// The key map of the player (actions, timer, update_osd, run_default), shared by its features.
require_once dirname(__FILE__) . '/player_keys.php';
// TorrServer in the player: the window of its numbers with INFO.
require_once dirname(__FILE__) . '/ts_info.php';
require_once dirname(__FILE__) . '/dialogs.php';
require_once dirname(__FILE__) . '/play_action.php';
// Rows of a list at most: our own cap, not only the AIOStreams config. Under 1000: the row of an action of a line
// (gc_info, the menu of TorrServer) is of 3 digits at most.
define('MEL_MAX_ROWS', 500);
// A bigger AIOStreams reply (decoded) is cut off while it loads: the tree of
// json_decode takes ~9.5 MB a MB of it, a 6 MB reply peaks at ~78 MB of the
// 128 MB limit (64-bit PHP, play_action -> get_folder_view).
define('MEL_MAX_BYTES', 6291456);
// The lists remembered (MelLists::$lists) with the live one at most, and memory_get_usage() over which the oldest of them go
// sooner (the owner 12.12.2026).
define('MEL_LISTS_MAX', 5);
define('MEL_LISTS_MEM', 64 * 1048576);
define('MEL_PLUGIN', 'melange');
// Names: mel_ / MEL_ / Mel is the prefix of the code of Melange. An "aio" left is
// AIOStreams almost everywhere (aio_server, aio_mode, aio_tpl*, aio_confs,
// aio_own_url, aio_conf_mig*, a=aio_sync|aio_status|aio_check). The exceptions are
// legacy data kept by the users, so they stay "aio": this supplier id and the
// handler_id "aio", the uid "aio:..." of the watch history (the shell finds the
// supplier by the prefix of a uid), the scheme aio_next: and the fields aio_cin,
// aio_titles, aio_own_card, aio_rel_tmdb, aio_specials, aio_tail of movie_str.
define('MEL_SUP_ID', 'aio');
// Id of a Dune card in a regex: of the server (24 hex) or a local one of the shell
// (custom_mdb/user_movie, "m-..."). No ':' or '/': it goes into recent_uid,
// aio_next: and a file name.
define('MEL_DUNE_ID', '(?:[0-9a-f]{24}|m-[A-Za-z0-9_-]{1,64})');
// Runs of the numbering of Cinemeta of a list at most (mel_cin_valid): One Piece has under 40.
define('MEL_CIN_RUNS_MAX', 1000);
// show_dialog_delay of our handle_user_input actions, ms, as the play_action of
// Online movies.
define('MEL_DELAY_INPUT', 10000);

require_once dirname(__FILE__) . '/voices.php';
require_once dirname(__FILE__) . '/voices_parse.php';
require_once dirname(__FILE__) . '/gc_lines.php';
require_once dirname(__FILE__) . '/view_gcomps.php';
// The UI kit over gcomps.php, one class MelKit in four files: its layout core (text, icon, row, stack), its components,
// the builders of the screens and its windows.
require_once dirname(__FILE__) . '/kit_layout.php';
require_once dirname(__FILE__) . '/kit_comp.php';
require_once dirname(__FILE__) . '/kit.php';
require_once dirname(__FILE__) . '/kit_win.php';
// The overlay of a GComps screen (the side panel, a dialog, a wait of our own): its open, close and state.
require_once dirname(__FILE__) . '/kit_ovl.php';
// The side panel on the right of a GComps screen: its keys, state and changes over the builders of kit.php.
require_once dirname(__FILE__) . '/kit_panel.php';
// The own dialog and the wait window over a GComps screen: their keys, state and the ticks of a wait.
require_once dirname(__FILE__) . '/kit_dlg.php';
// The screen of an error and the wait screen of our own (a GComps folder): its view, keys and ticks.
require_once dirname(__FILE__) . '/kit_scr.php';
require_once dirname(__FILE__) . '/view_info.php';
require_once dirname(__FILE__) . '/view_setup.php';
// "Quick setup: torrents" of the settings screen and of the window "No config" of play_action.
require_once dirname(__FILE__) . '/setup_quick.php';
// «Отправить лог»: the send of the log through the CGI of the page, its window, wait and items of POP UP.
require_once dirname(__FILE__) . '/send_log.php';
// The catalog: client, ENTER on a tile, its screens.
require_once dirname(__FILE__) . '/catalog.php';
require_once dirname(__FILE__) . '/catalog_card.php';
require_once dirname(__FILE__) . '/view_catalog.php';
require_once dirname(__FILE__) . '/view_catalog_all.php';
// The window edit_list_config: the helpers of both windows, the strip and the rows.
require_once dirname(__FILE__) . '/view_lcfg.php';
require_once dirname(__FILE__) . '/view_catalog_strip.php';
require_once dirname(__FILE__) . '/view_catalog_info.php';
require_once dirname(__FILE__) . '/view_catalog_rows.php';
require_once dirname(__FILE__) . '/continue.php';
require_once dirname(__FILE__) . '/cp_meta.php';
// "Мой список": its file; its actions on the screens.
require_once dirname(__FILE__) . '/my_list.php';
require_once dirname(__FILE__) . '/view_my_list.php';
// "На TorrServer": the list of TorrServer, its entries and files (no firmware API); its screen; a start from it; the
// screen of files of a pack; the copy of the row of the catalog (no firmware API); the row on a main screen.
require_once dirname(__FILE__) . '/ts_list.php';
require_once dirname(__FILE__) . '/view_ts.php';
require_once dirname(__FILE__) . '/view_ts_play.php';
require_once dirname(__FILE__) . '/view_ts_files.php';
require_once dirname(__FILE__) . '/ts_row.php';
require_once dirname(__FILE__) . '/view_ts_row.php';
// The row "На диске" of the catalog: the titles of the media library, the freshest files first.
require_once dirname(__FILE__) . '/disk_row.php';
// The section "Коллекция": the records of the titles of the media library; the wall of posters; the screen; its panel
// «Подобрать»; the screen of a franchise.
require_once dirname(__FILE__) . '/collection.php';
require_once dirname(__FILE__) . '/view_coll_wall.php';
require_once dirname(__FILE__) . '/view_coll.php';
require_once dirname(__FILE__) . '/view_coll_bar.php';
require_once dirname(__FILE__) . '/view_coll_pick.php';
require_once dirname(__FILE__) . '/view_coll_fr.php';
// The screen "Что посмотреть": its fields, the state of the filter and its file, the blob of the address.
require_once dirname(__FILE__) . '/pick.php';
// Its screen: the title, the buttons and the chips, the wall of the listing.
require_once dirname(__FILE__) . '/view_pick.php';
// Its panels «Подобрать» and «Сортировка».
require_once dirname(__FILE__) . '/view_pick_panel.php';
// "Скрыть" and the age: the file of the hidden titles, the filter of the rows.
require_once dirname(__FILE__) . '/hidden_titles.php';
// The tab "TV" of the main screen.
require_once dirname(__FILE__) . '/tv_tab.php';
// The item MELANGE of the top menu: the menu file.
require_once dirname(__FILE__) . '/topmenu.php';
// Its switch: the key topmenu of the settings against the files, the chain of an answer.
require_once dirname(__FILE__) . '/topmenu_sw.php';
// The own card of a title: its meta, its screen; the page of a person.
require_once dirname(__FILE__) . '/card_meta.php';
require_once dirname(__FILE__) . '/card_more.php';
require_once dirname(__FILE__) . '/card_trailer.php';
require_once dirname(__FILE__) . '/view_card.php';
require_once dirname(__FILE__) . '/view_card_lib.php';
require_once dirname(__FILE__) . '/view_card_libwin.php';
require_once dirname(__FILE__) . '/view_card_trailers.php';
require_once dirname(__FILE__) . '/view_card_files.php';
require_once dirname(__FILE__) . '/view_card_text.php';
require_once dirname(__FILE__) . '/view_card_series.php';
require_once dirname(__FILE__) . '/view_card_rows.php';
require_once dirname(__FILE__) . '/view_card_kit.php';
require_once dirname(__FILE__) . '/view_card_series_kit.php';
require_once dirname(__FILE__) . '/view_card_rows_kit.php';
require_once dirname(__FILE__) . '/view_person.php';
require_once dirname(__FILE__) . '/deep_link.php';
// The colour keys in a row.
require_once dirname(__FILE__) . '/egg.php';
// The lists remembered and the records of the lists: «Обновить» of the window "Список устарел".
require_once dirname(__FILE__) . '/lists.php';

class Mel
{
    // The live stream list: that of the screen of the last input of a list (mel_list_in). Memory of php_server only:
    // stream URLs carry tokens and never go to a file. After a server restart the list expires.
    /** @var MelState|null */
    public static $state = null;
    // Settings of the operation (mel_settings_load): 'base' - base URL of the
    // manifest (the own config, else the config made on the chosen server), '' when none; 'jrs' - mel_jacred_list(): the chosen JacRed,
    // then MEL_JACRED_DEFAULT (keys of mel_jacred_conf() + 'builtin'); 'jrm' -
    // mel_jacred_own_confs(): the own JacRed, chosen or not, for the mask of the log;
    // 'servers' - mel_server_conf() list of "Download to server", 'pw' - their
    // passwords and the keys of the services. Hidden in the log. 'ts' - the
    // TorrServer to use, http(s)://host:port (mel_ts_base); 'ts_auth' - its
    // "login:password" for Basic auth and the userinfo of the player URL
    // (mel_ts_player_url) ('' none; the password hidden in the log);
    // 'ts_save' - save_to_db of its add (ts_save of the settings). 'markers' -
    // the same of the settings: mel_markers, mel_play. 'markers_exact' - the same:
    // mel_markers. 'no_color_keys' - the same: mel_gc_keys_in_menu. 'no_torrents' -
    // mel_no_torrents(): no P2P rows, nothing sent to TorrServer, an app or a server. 'aio' - the own
    // AIOStreams server ('' none), "<aio>" in the log. 'own' - the own config
    // is chosen (source own). 'hosts' - mel_settings_hosts(), hidden in the log.
    // 'sort', 'sort_rev' - the sort of a new list and its direction (mel_sort_read).
    // 'cat_rows' - the rows of the catalog chosen on the page, the argument of mel_cat_user_rows.
    // 'cat_logo' - the same of the settings, as stored. 'cat_rating' - the same: mel_catv_title_item. 'cat_age' - the
    // same: mel_ht_now; 'cat_imdb_movie', 'cat_imdb_series' too. 'topmenu' - the same: mel_tm_want.
    // 'cat_strip' - the same: mel_catv_strip_layout.
    // 'debrid_main' - the main Debrid service (mel_debrid_main_read): of a file cached on
    // several, the copy of it plays (mel_list_state, mel_play); '' - the first in the reply.
    // 'profiles' - the source profiles (v2) in their order for MENU of a list: the list of mel_sources_state (id, name,
    // kind, main - bool, this one is the main profile; ready...). 'prof', 'lp_prof' - the ids of the pair of profiles of
    // the operation (mel_profile_pair: of releases, of Lampac; '' none): 'base' and the rest are of the first, 'lp' and
    // 'lp_src' of the second. 'main' - the id of the main profile ('' none; not the bool 'main' of a profile in
    // 'profiles'), 'ready' - a profile ready there. 'made' - the config of Melange in use: array('base', 'mode', 'conf' - MelConf),
    // null for none or the own one (the migrations of mel_mig_run). 'lp' - the Lampac of "Онлайн"
    // (mel_lp_base, view_online.php), '' off; its host "<lampac>" in the log ('hosts'). 'lp_src' - lampac_sources
    // of the settings: the sources of the online list found and the choice of them (mel_lpv_srcs_pick). 'lp_auth' - the
    // token, "as Lampa" and uid of that Lampac, MelLp::$auth with it (mel_op_apply).
    /** @var MelOpSettings */
    public static $settings = array('base' => '', 'jrs' => array(), 'jrm' => array(), 'servers' => array(),
        'pw' => array(), 'ts' => MEL_TS_DEFAULT, 'ts_auth' => '', 'ts_save' => false, 'markers' => true, 'markers_exact' => false, 'no_color_keys' => false, 'no_torrents' => false, 'aio' => '', 'own' => false,
        'hosts' => array(), 'sort' => 'aio', 'sort_rev' => false, 'cat_rows' => null, 'cat_logo' => true,
        'cat_rating' => false, 'cat_age' => null, 'cat_imdb_movie' => null, 'cat_imdb_series' => null, 'topmenu' => false,
        'cat_strip' => null,
        'debrid_main' => '', 'profiles' => array(), 'prof' => '', 'lp_prof' => '', 'main' => '', 'ready' => false, 'made' => null, 'lp' => '',
        'lp_src' => array(),
        'lp_auth' => array('token' => '', 'lampa' => false, 'uid' => ''));
    // settings.json as read at the start of the operation (mel_settings_load): another pair of its profiles takes its
    // settings without a second read (mel_op_use). null before the first one.
    /** @var MelSettings|null */
    public static $file = null;
    // Movies of the playlists with lazy episodes, by dune id: array('movie' =>
    // mel_movie, 'lang' => ...). Also in tmp_dir (mel_movie_save): a lazy
    // episode must work after a php_server restart. No stream URLs.
    /** @var array<string, MelLazyMovie> */
    public static $movies = array();
    // The list of an episode that is not in the release, until "Choose a
    // release" of its dialog.
    /** @var MelState|null */
    public static $next = null;
    // The reply of a lazy episode that was no URL for get_vod_stream_url or _info (mel_lazy_url): its playback_url,
    // the time, the action (held already), until its lazy_reply (mel_lazy_replied).
    /** @var MelLazyReply|null */
    public static $lazy_reply = null;
    // What plays: array('from' => rid of the list screen under the player
    // ('' if none), 'st' => list state of the episode playing now, 'sel' =>
    // row of its release). Lazy episodes move it on; back on that screen
    // mel_finish replaces it with the list of the episode played last.
    // What Melange knows of the playlist playing: Mel::$vod.
    /** @var MelPlaying|null */
    public static $playing = null;
    // The playlist built last by mel_play / mel_lpv_ep_play / mel_lib_play (Debrid, TorrServer, Lampac, the disk) as
    // its lazy items (next, lp_next, lib_next) read it (mel_lazy_url, mel_lazy_restart): array('resumed' => why its
    // start resumes, '' it does not (mel_resumed), 'credits' => whether the item of it Melange gave last (its start,
    // the URL of a lazy one) has closing credits (mel_credits)). The shell keeps the position of a resumed start for
    // the playlist and starts from it the item it moves to by the closing credits (Dune 25.11.2026; the end of the
    // file, P+/P- do not: the code of the shell r25), until a new vod_play - so it stays over the URLs of lazy items.
    // null: nothing known - no vod_play since php_server started (a restart under the player). false while
    // mel_lazy_url runs the handler of a lazy item: its vod_play not noted (mel_vod_note) - noted there, only when
    // it goes to the shell (mel_vod_of). Not in Mel::$playing: Lampac and the disk have none, and mel_ts_play notes
    // it before its mel_play.
    /** @var MelVod|false|null */
    public static $vod = null;
    // The dialog of a refused start with "Via <the other one>" or "The same episode
    // from another release" (mel_pre_failed), until its button (mel_pre_via,
    // mel_pre_twin_go) or another start.
    /** @var MelAlt|null */
    public static $alt = null;
    // The service chosen by "Via <service>": the start and the next episodes of
    // this release (lazy, the playlist, the autoplay) take its copy
    // (mel_via_svc); a new start from a list or play_action - the main one again.
    /** @var MelVia|null */
    public static $via = null;
    // The fallback links of a start refused by the add-on of its row (mel_fb_links: the URLs, in memory only) and how
    // far their checks went, until the check that ends them (a link plays; all refused - the dialog), their cancel or
    // another start (mel_start_new).
    /** @var MelFb|null */
    public static $fb = null;
    // The list state of a TorrServer waiting dialog when it is not the list
    // on screen (a lazy episode, mel_next): its timer finds it by rid.
    /** @var MelState|null */
    public static $tswait = null;
    // The columns of the list of releases counted last, with their key (mel_gc_cols_full, mel_gc_cols_key): a full
    // view of a list of the same key takes them. Not in MelState: a key more there and PHPStan generalizes its unions.
    /** @var array{string, MelGcCols}|null */
    public static $gc_cols_memo = null;
    // The row and the map "episode -> file" of the last start through TorrServer:
    // the episodes of the map go without AIOStreams (mel_ts_pack_state). Memory of
    // php_server only: the magnet of a private tracker carries a passkey.
    /** @var MelTsPack|null */
    public static $ts_pack = null;
    // Start of the operation (microtime): set at the start of every
    // call_plugin and never reset (php_server keeps the last one). Its
    // readers - mel_precheck (time left to the stream check), mel_jacred
    // (cutoff), mel_relist_screen (log times), mel_lazy_hold (the soonest
    // vod_play of a lazy episode) - run only inside call_plugin;
    // tests set it themselves. 0: mel_precheck takes its full timeout,
    // mel_jacred skips the request, mel_lazy_hold does not wait.
    public static $t0 = 0;
    // Why settings.json was not read and the file then (mel_settings_read_logged):
    // a reason is logged once, not on every read.
    public static $settings_why_key = '';
    // The same of mig_lost of the settings: the line of the migration once per file.
    public static $settings_lost_key = '';
    // 'ino:uid' of web_token after mel_token_fix tried it: never again for that file.
    public static $token_tried = '';
    // The root of the server that answered 404 on /api/v1/segments (mel_markers):
    // no more reads or requests for it. Memory of php_server only: after an
    // update of the server the route is found without the user.
    public static $seg_no_route = '';
    // The zlib function of MelQrPng (in libphp5 of r24 and r25, not known for
    // older ones): mel_qr_file makes no picture without it. Tests name a missing one.
    public static $zlib = 'gzcompress';
    // The window of the shell built last for this input and what its builder says of it (mel_error, mel_msg, mel_ask;
    // mel_dialog: nothing): shell, the action whole; desc, the message it is (MelDlgSay; with an icon or buttons of
    // its own MelDlgAsk) - over a screen of ours the dialog of ours is shown in its place (mel_dlg_of) - or null: it
    // stays a window of the shell everywhere. Off at the start of every handle_user_input.
    /** @var array{shell: MelAction, desc: MelDlgSay|MelDlgAsk|null}|null */
    public static $dlg = null;
    // The input that opens the title of this input again, of a caller of mel_play_action whose input of play_action is
    // not that of the shell (cat_src: a tile of the own card with no screen): its control and params, p and n of a
    // profile to be added - «Повторить» and «Другой источник» of the window of AIOStreams not answering (mel_aio_down).
    // null: play of the fields of play_action. Off at the start of every handle_user_input.
    /** @var array{string, array<string, string>}|null */
    public static $reopen = null;
}

// The clock of the budgets of an operation (the opening of the catalog, the ticks, the timer of "TV", the check of the
// history, the reply kept of a lazy episode, the seconds of a wait window): microtime. Tests define their own mel_now():
// a clock of their own, moved by the replies of their HTTP, whatever the load of the machine.
// A budget spent by mel_http_get* asks is on it along the whole chain that takes its rest, never half on microtime.
// A wait of usleep till mel_now() reaches a moment stays on microtime: under a test clock it never ends (only the
// replies move it). Not in code shared with the CGI (lampac.php, loaded by cgi/settings.php with no main.php).
if (!function_exists('mel_now'))
{
    /**
     * @return float
     */
    function mel_now()
    {
        return microtime(true);
    }
}

// --- Log: /tmp/run/melange.log (stdout of php_server).

// The secrets of the settings and of stream URLs hidden, the login and the password of any URL (common.php).
function mel_mask($s)
{
    return mel_mask_secrets(strval($s), Mel::$settings['base'], Mel::$settings['jrm'], Mel::$settings['pw'],
        Mel::$settings['aio'], Mel::$settings['hosts']);
}

function mel_log($msg)
{
    // gmdate: date() of PHP 5.3.6 on Dune is an hour ahead.
    hd_print('melange: ' . gmdate('H:i:s') . ' ' . mel_mask($msg));
}

// The line of a start of the PHP server (main.php loaded): the version of Melange and the box by versions.txt of the
// shell, read as it is (no r kept: mel_fw_r reads it itself) - "start: Melange 0.71.0, fw 240619_0210_r22 (r22),
// tv175u, FS_PREFIX empty"; no file yet: "fw unknown". A log without it: the PHP of the plugin was not started.
/**
 * @return string
 */
function mel_start_line()
{
    $t = mel_versions_text();
    $fw = mel_versions_field($t, 'firmware_version');
    $product = mel_versions_field($t, 'product');
    return 'start: Melange ' . MEL_VERSION . ', fw ' . ($fw !== '' ? $fw . ' (r' . mel_fw_r_of($fw) . ')' : 'unknown') .
        ($product !== '' ? ", $product" : '') . ', FS_PREFIX ' . ((string) getenv('FS_PREFIX') !== '' ? 'set' : 'empty');
}


// The log line of the error of key $key with detail $detail and the rest $more (mel_error; the dialog of mel_pre_failed).
/**
 * @param string $key
 * @param string $detail
 * @param string $more
 * @return void
 */
function mel_error_log($key, $detail, $more = '')
{
    mel_log("error: $key" . ($detail !== '' ? " ($detail)" : '') . $more);
}







// The keys Fav 2 and Fav 1 of screen $from and the search key (the microphone): the dialog "Поиск" of Melange
// (mel_catv_search_ask), its results over $from, not the voice search of the shell.
/**
 * @param string $from
 * @return array<string, MelAction>
 */
function mel_screen_key_acts($from)
{
    return array(
        MEL_MLV_KEY_LIST => mel_input('cat_fav', array('from' => $from, 'w' => 'list')),
        MEL_MLV_KEY_CONT => mel_input('cat_fav', array('from' => $from, 'w' => 'continue')),
        GUI_EVENT_KEY_SEARCH => mel_input('cat_search', array('from' => $from)));
}

// Folder view $view of screen $media_url (mel_folder_view: every screen of Melange - the catalog, "Show all", a search,
// the own card, a person, the list of streams, the details, the settings, these two) with the keys Fav 2 and Fav 1 and
// the search key in its actions, the actions of the screen kept (the rows of the catalog take the search key from
// these). A file of the tab "TV" is no such view: the keys stay with the shell there, as the colour keys (tv_tab.php).
// A new change_behaviour with actions on a screen of the catalog replaces its actions whole and loses these keys: add
// mel_screen_key_acts to them (as mel_catv_all_again does).
/**
 * @param mixed $view
 * @param string $media_url
 * @return mixed
 */
function mel_screen_keys($view, $media_url)
{
    if (!is_array($view) || !isset($view[PluginFolderView::data]) || !is_array($view[PluginFolderView::data]))
        return $view;
    // "actions" of every kind of view (PluginRowsFolderView, PluginRegularFolderView, PluginGCompsFolderView,
    // PluginControlsFolderView).
    $k = PluginRegularFolderView::actions;
    $acts = isset($view[PluginFolderView::data][$k]) && is_array($view[PluginFolderView::data][$k]) ? $view[PluginFolderView::data][$k] : array();
    $view[PluginFolderView::data][$k] = $acts + mel_screen_key_acts($media_url);
    return $view;
}

function mel_folder_view($media_url, $sel_state)
{
    // One timer lives, of a main screen or of a Fav screen: a view of another stops it (mel_mlv_view_asked: not a main
    // one). Within the window of the invalidate of a tick of a screen of Fav (mel_mlv_inv) a screen it invalidated stops
    // none: the main screen under it keeps its own, its ticks wait for those of that screen (mel_pg_tick).
    mel_pg_view_asked($media_url);
    mel_mlv_view_asked($media_url);
    // The settings screen by its address (mel_setup_params); a first run: the settings in place of the catalog until
    // a source is ready (v2: Lampac alone too).
    $setup = mel_setup_params($media_url);
    if ($setup !== null && (!isset($setup['first']) || !Mel::$settings['ready']))
        return mel_setup_folder_view($media_url, $sel_state);
    if (strpos($media_url, 'info:') === 0)
        return mel_info_folder_view($media_url, $sel_state);
    if (mel_catv_is_screen($media_url))
        return mel_catv_folder_view($media_url, $sel_state);
    if (strpos($media_url, 'card:') === 0)
        return mel_oc_folder_view($media_url, $sel_state);
    if (strpos($media_url, 'person:') === 0)
        return mel_pp_folder_view($media_url, $sel_state);
    if (strpos($media_url, MEL_KS_URL) === 0)
        return mel_ks_folder_view($media_url);
    if (strpos($media_url, MEL_TSF_URL) === 0)
        return mel_tsf_folder_view($media_url, $sel_state);
    if ($media_url === MEL_CV_URL || mel_cv_fr_key($media_url) !== '')
        return mel_cv_folder_view($media_url, $sel_state);
    if ($media_url === MEL_PK_URL)
        return mel_pk_folder_view($media_url, $sel_state);
    $st = Mel::$state;
    if ($st && $media_url === 'streams:' . $st['rid'])
    {
        MelLists::$shown = $st['rid'];
        return !empty($st['lp_on']) && isset($st['lp']) ? mel_lpv_folder_view($st, $sel_state) : mel_gc_folder_view($st, $sel_state);
    }
    mel_log('folder view: list outdated');
    return mel_lines_view(array(mel_expired_item()));
}

// A new id of a screen: a screen with an old one is stale.
function mel_rid()
{
    return substr(md5(uniqid('', true)), 0, 12);
}




// --- The windows of the shell as dialogs of our own over our screens (UI kit; kit_dlg.php).

// The record (MelOvlScreen, kit_ovl.php) of the screen with an overlay whose own input $in of control $control is, its
// reply shown over it: the list of releases or the online list (mel_gc_scr_in), the own card (mel_oc_scr_in), the
// settings screen (mel_setup_scr_in). null: of
// none of them (the rows, the card of the Dune, the player, a window of the shell, a screen with no overlay: a person,
// the files of TorrServer), or its overlay is open (nothing of the screen comes under it).
/**
 * @param stdClass $in
 * @param mixed $control
 * @return MelOvlScreen|null
 */
function mel_scr_of($in, $control)
{
    if (!is_string($control))
        return null;
    if (strpos($control, 'card_') === 0)
        $scr = mel_oc_scr_in($in, $control);
    else
        $scr = strpos($control, 'setup_') === 0 ? mel_setup_scr_in($in, $control) : mel_gc_scr_in($in, $control);
    return $scr && !mel_ovl_open_on($scr['owner']) ? $scr : null;
}

// Own input $in of control $control of a screen (mel_gc_own, mel_oc_own) with the wait window of that screen open: not
// done, logged. The keys of its map the gate has already (mel_ovl_under); the others - the action of an item of its
// panel, of a button of its window - come after the close only, and the wait holds what is going on (a second
// "Источник" under the wait of the first: a new search, the run of the first left with no end).
/**
 * @param stdClass $in
 * @param mixed $control
 * @return bool
 */
function mel_scr_under($in, $control)
{
    if (!is_string($control))
        return false;
    if (strpos($control, 'card_') === 0)
        $o = in_array($control, mel_oc_own(), true) ? mel_catv_in($in, 'c') : '';
    else
        $o = in_array($control, mel_gc_own(), true) ? mel_in_rid($in) : '';
    if ($o === '' || !mel_ovl_open_on($o, 'wt'))
        return false;
    mel_log("kit overlay: $control of the screen under its wait, none");
    return true;
}

// Message $w a builder of a window of the shell said of it (Mel::$dlg, desc) as the simple dialog of ours
// (mel_dlg_error_desc): the title - of a key, in the language of the shell as its %tr% gives it -, the text, the
// button, the tone; a window described whole (mel_ask: MelDlgAsk) - as it is. The dispatcher (mel_dlg_of) and a tick
// of a wait of ours that ends by a message (mel_wait_end).
/**
 * @param MelDlgSay|MelDlgAsk $w
 * @return array<string, mixed>
 */
function mel_dlg_said($w)
{
    if (isset($w['buttons']))
        return $w;
    $d = mel_dlg_error_desc($w['ok'], $w['key'] !== '' ? mel_tr(mel_catv_lang(), $w['key']) : $w['title'], $w['text'],
        $w['act'], $w['tone']);
    if (isset($w['tip']))
        $d['tip'] = $w['tip'];
    return $d;
}

// The end of a wait by action $a, for its host (MelWaitTick, kit_dlg.php: the window of ours, or the dialog of the
// shell of the same step): a message its builder said (Mel::$dlg: mel_error, mel_msg, mel_ts_fail) - dialog, its
// description for the window of ours, and shell, the same message as the window of the shell; else post - the player,
// a dialog over the player of a lazy episode, a list.
/**
 * @param MelAction $a
 * @return array{post: MelAction}|array{dialog: array<string, mixed>, shell: MelAction}
 */
function mel_wait_end($a)
{
    $m = Mel::$dlg;
    if ($m && $m['desc'] && $a === $m['shell'])
        return array('dialog' => mel_dlg_said($m['desc']), 'shell' => $a);
    return array('post' => $a);
}

// Reply $a to input $in of control $control: the window of the shell its builder said a message of (Mel::$dlg: this
// very action, built for this input - a window built and another returned is not it), to an own input of a screen with
// an overlay (mel_scr_of) - the simple dialog of ours over that screen (mel_dlg_said); else $a as it is.
/**
 * @param stdClass $in
 * @param mixed $control
 * @param MelAction|null $a
 * @return MelAction|null
 */
function mel_dlg_of($in, $control, $a)
{
    $m = Mel::$dlg;
    if ($a === null || !$m || !$m['desc'] || $a !== $m['shell'])
        return $a;
    $scr = mel_scr_of($in, $control);
    if (!$scr)
        return $a;
    $d = mel_dlg_open($scr, mel_dlg_said($m['desc']));
    return $d ? $d : $a;
}

// --- Uninstall.

// global_actions/uninstall of the manifest (control uninstall): the shell runs it and waits for it before it removes the
// files of the plugin (nav_plugin_delete_plugin of libduneshell.so r24 and r25). What the shell keeps goes, each step
// whatever the others did: our item of the top menu (mel_tm_remove; the leftovers .tmp of the menu file first), the
// supplier copies aicard and aio in $FS_PREFIX/tmp/movie_suppliers (the shell copies them there at each boot, "Play..."
// keeps them till a reboot; a copy of another plugin with the same id stays), the files of all our windows
// edit_list_config (lcfg_melange_*.txt: the config_id of each starts with "melange_", those of the versions before
// too), the directory of the files of the tab "TV" (mel_tv_dirs flash). Local cards custom_mdb/user_movie/m-melange-*
// stay on purpose: the user's history (catalog_card.php). data_dir is the shell's to remove. The answer null: after the
// removal shell_ext (plugins_changed delete) has the shell read the menu anew.
/**
 * @return null
 */
function mel_uninstall()
{
    mel_tm_tmp_clean();
    $tm = mel_tm_remove();
    $fs = rtrim(strval(getenv('FS_PREFIX')), '/');
    $gone = array();
    foreach (array('aicard', 'aio') as $id)
    {
        $f = "$fs/tmp/movie_suppliers/$id";
        if (is_file($f) && strpos((string) file_get_contents($f), '"plugin":"melange"') !== false && unlink($f))
            $gone[] = $id;
    }
    foreach (glob(mel_catv_lcfg_path('melange_*')) ?: array() as $f)
    {
        if (is_file($f) && unlink($f))
            $gone[] = basename($f);
    }
    $dirs = mel_tv_dirs();
    if (mel_rm_tree($dirs['flash']))
        $gone[] = 'plugins_epfs/' . MEL_PLUGIN;
    mel_log("uninstall: topmenu $tm, removed: " . ($gone ? implode(', ', $gone) : 'nothing else'));
    return null;
}

// The file or directory $path with all in it removed (rm -rf, a link not followed); false if there was none or not all
// of it went.
/**
 * @param string $path
 * @return bool
 */
function mel_rm_tree($path)
{
    if (is_link($path) || is_file($path))
        return unlink($path);
    if (!is_dir($path))
        return false;
    foreach (scandir($path) ?: array() as $f)
    {
        if ($f !== '.' && $f !== '..')
            mel_rm_tree("$path/$f");
    }
    return rmdir($path);
}

// --- Dispatcher.

function mel_handle_user_input($in)
{
    $handler = isset($in->handler_id) ? $in->handler_id : null;
    $control = isset($in->control_id) ? $in->control_id : null;
    if ($handler !== 'aio')
        return null;
    // Before the gate of the screens: the plugin goes away whatever is open.
    if ($control === 'uninstall')
        return mel_uninstall();
    MelLib::$wol = mel_lib_wol_in($in);
    // A key or the tick of a screen under its open overlay: not done, before any work on it (the gate, kit_ovl.php);
    // nor an own input the map does not have under its wait window (mel_scr_under).
    if (mel_ovl_under($in) || mel_scr_under($in, $control))
        return null;
    mel_mlv_input($control);
    // The colour keys of every screen, before the screen's own work (egg.php): a run of them plays the video and
    // puts back the sort of new lists from before the run; else (RuTube failed too) the key goes on, in a list it sorts.
    $egg = mel_egg_input($in);
    if ($egg !== null)
        return $egg;
    if ($control === 'egg')
        return null;
    if ($control === 'play')
        return isset($in->p) ? mel_play_src($in) : mel_play_action($in);
    // "Melange" of "Play..." of the card of the Dune (the supplier aicard): the own card (deep_link.php).
    if ($control === 'card')
        return mel_sup_card($in);
    if ($control === 'tv_update')
        return mel_tv_update($in);
    if ($control === 'tv_timer')
        return mel_tv_timer($in);
    if ($control === 'topmenu_done')
        return mel_tm_mig_done($in);
    if (is_string($control) && strpos($control, 'card_') === 0)
        return mel_oc_input($in, $control);
    if (is_string($control) && strpos($control, 'person_') === 0)
        return mel_pp_input($in, $control);
    if (is_string($control) && strpos($control, 'coll_') === 0)
        return mel_cv_input($in, $control);
    if (is_string($control) && strpos($control, 'pick_') === 0)
        return mel_pk_input($in, $control);
    if ($control === 'open')
        return mel_dl_open($in);
    if ($control === 'gc_move' || $control === 'gc_pick' || $control === 'gc_info')
        return mel_gc_input($in);
    if ($control === 'kp_key')
        return mel_kp_input($in);
    if ($control === 'lw_key')
        return mel_lib_win_input($in);
    if ($control === 'tw_key')
        return mel_oc_text_input($in);
    if ($control === 'ct_key')
        return mel_ct_win_input($in);
    if ($control === 'cf_key')
        return mel_cf_win_input($in);
    if ($control === 'dlg_key' || $control === 'wt_key' || $control === 'wt_tick')
        return mel_dlg_input($in, $control);
    if ($control === 'ks_key' || $control === 'ks_tick')
        return mel_ks_input($in, $control);
    if ($control === 'slog_ask' || $control === 'slog_go')
        return mel_slog_input($in, $control);
    if ($control === 'info_page')
        return mel_info_input($in);
    if ($control === 'next')
        return mel_next($in);
    if ($control === 'next_pick')
        return mel_next_pick($in);
    if ($control === 'next_files')
        return mel_next_files($in);
    if ($control === 'lazy_reply')
        return mel_lazy_replied($in);
    if ($control === 'lib_next')
        return mel_lib_next($in);
    if ($control === 'lib_next_pick')
        return mel_lib_next_pick($in);
    if ($control === 'pre_via' || $control === 'gc_via')
        return mel_pre_via($in);
    if ($control === 'pre_twin' || $control === 'gc_twin')
        return mel_pre_twin_go($in);
    if ($control === 'finish')
        return mel_finish($in);
    if ($control === 'gc_flip')
        return mel_flip($in);
    if ($control === 'gc_refresh')
        return mel_refresh($in);
    if ($control === 'gc_reopen')
        return mel_list_reopen($in);
    if ($control === 'gc_sort')
        return mel_gc_sort($in);
    if ($control === 'gc_main')
        return mel_gc_main($in);
    if (is_string($control) && strpos($control, 'lp_') === 0)
        return mel_lpv_input($in, $control);
    if ($control === 'gc_src')
        return mel_gc_src($in);
    if ($control === 'gc_src_errs')
        return mel_gc_errs($in);
    if ($control === 'gc_src_menu')
        return mel_gc_src_menu($in);
    if ($control === 'gc_choose')
        return mel_choose($in);
    if ($control === 'gc_chosen')
        return mel_chosen($in);
    if ($control === 'gc_menu')
        return mel_gc_menu($in);
    if ($control === 'gc_dl')
        return mel_download($in);
    if ($control === 'gc_push')
        return mel_srv_push($in);
    if ($control === 'gc_ts')
        return mel_ts_menu($in);
    if ($control === 'gc_tsf')
        return mel_ts_files_menu($in);
    if ($control === 'ts_tick')
        return mel_ts_tick($in);
    if ($control === 'fb_tick')
        return mel_fb_tick($in);
    if ($control === 'fb_cancel')
        return mel_fb_cancel($in);
    if ($control === 'tsl_recent')
        return mel_tsl_recent($in);
    if ($control === 'tsl_tick')
        return mel_tsl_tick($in);
    if ($control === 'tsf_move' || $control === 'tsf_pick' || $control === 'tsf_fold' || $control === 'tsf_finish')
        return mel_tsf_input($in, $control);
    if (in_array($control, array('tsi_open', 'tsi_tick', 'tsi_close', 'tsi_state'), true))
        return mel_tsi_input($in, $control);
    if ($control === 'ts_cancel')
    {
        mel_log('ts: waiting cancelled');
        return mel_close_and(null);
    }
    if (is_string($control) && strpos($control, 'setup') === 0)
        return mel_setup_input($in, $control);
    if (is_string($control) && strpos($control, 'cat_') === 0)
        return mel_catv_input($in, $control);
    if ($control === 'next_stop')
        return mel_stop_and(null);
    return null;
}

class MelFw extends DunePluginFw
{
    public function call_plugin($call_ctx_json)
    {
        $ctx = json_decode($call_ctx_json);
        $type = null;
        $data = null;
        $error_action = null;
        $in = is_object($ctx) && isset($ctx->input_data) && is_object($ctx->input_data) ?
            $ctx->input_data : null;
        mel_net_call_start($ctx);
        // An opening of a screen (the entry of the plugin: "catalog" of the manifest), its first line, before anything
        // that may fail: "open: catalog, r22". No such line after a press: the shell did not ask the PHP. Only
        // get_folder_view: a screen opened or invalidated, not every key or tick (handle_user_input).
        // Masked before the cut: a secret cut in two at 120 bytes is not masked by mel_log any more.
        // One line: a CR or LF of the media_url is a space.
        if (is_object($ctx) && isset($ctx->op_type_code) && $ctx->op_type_code === PLUGIN_OP_GET_FOLDER_VIEW)
            mel_log('open: ' . ($in && isset($in->media_url) && is_string($in->media_url) ?
                substr(mel_mask(str_replace(array("\r", "\n"), ' ', $in->media_url)), 0, 120) : '-') . ', r' . mel_fw_r());
        if ($in && isset($ctx->op_type_code))
        {
            Mel::$t0 = microtime(true);
            // The wake of a network folder is of an input of this operation only (mel_handle_user_input sets it).
            MelLib::$wol = null;
            // The list of the screen of the input live first: back on a list opened before another one.
            mel_list_in($ctx->op_type_code, $in);
            // Every focus move on the rows: memory only.
            if (!isset($in->control_id) || $in->control_id !== 'cat_info')
            {
                mel_settings_load();
                mel_op_of_screen($in);
                mel_tv_settings_seen($in);
                // The move out of "TV": decided once (no mark), then nothing.
                mel_tm_mig_seen();
                mel_catv_filter_seen($in);
            }
            $op = $ctx->op_type_code;
            if ($op === PLUGIN_OP_GET_FOLDER_VIEW)
            {
                $type = PLUGIN_OUT_DATA_PLUGIN_FOLDER_VIEW;
                $url = isset($in->media_url) && is_string($in->media_url) ? $in->media_url : '';
                // Every screen of Melange: the keys Fav 2 and Fav 1 to "Мой список" and "Продолжить", the search key to
                // the search of Melange (mel_screen_keys). The results of a search are "results:<id>" to their actions.
                $from = strpos($url, 'cat_search:') === 0 ? mel_catv_results_from(substr($url, strlen('cat_search:'))) : $url;
                $data = mel_screen_keys(mel_folder_view($url, isset($in->sel_state) ? $in->sel_state : null), $from);
            }
            else if ($op === PLUGIN_OP_HANDLE_USER_INPUT)
            {
                $type = PLUGIN_OUT_DATA_GUI_ACTION;
                Mel::$dlg = null;
                Mel::$reopen = null;
                $data = mel_handle_user_input($in);
                // An error or a message with Close over a screen of ours: its own dialog (mel_dlg_of).
                $data = mel_dlg_of($in, isset($in->control_id) ? $in->control_id : null, $data);
                $data = mel_lists_arm($in, $data);
                // "next", "lp_next" and "lib_next", a lazy episode under the player (mel_lazy_action): its vod_play
                // not sooner than MEL_NEXT_MIN (mel_lazy_hold; "lazy_reply" is held already: its reply kept by
                // mel_lazy_url, anew by mel_lazy_replied; a start of "fb_tick" under the player by mel_fb_step); no
                // pf_check of them - the player is on, pf_check passed with its first start in this session,
                // run_builtin from there not seen on the device. Others: the first one after a save, the chain of the item
                // MELANGE of the top menu before the answer when the switch wants an action (mel_tm_input).
                $c = isset($in->control_id) ? $in->control_id : '';
                if (in_array($c, array('next', 'lp_next', 'lib_next'), true))
                    $data = mel_lazy_hold($data);
                else if ($c !== 'lazy_reply')
                    $data = mel_pf_reply(mel_tm_input($in, $data));
            }
            else if ($op === PLUGIN_OP_GET_REGULAR_FOLDER_ITEMS)
            {
                $type = PLUGIN_OUT_DATA_PLUGIN_REGULAR_FOLDER_RANGE;
                $data = mel_catv_range_op(isset($in->media_url) && is_string($in->media_url) ? $in->media_url : '',
                    max(0, mel_int($in, 'from_ndx', 0)));
            }
            // r25 only; the type a literal, the r24 API has no such constant.
            else if (defined('PLUGIN_OP_GET_FOLDER_ROWS') && $op === PLUGIN_OP_GET_FOLDER_ROWS)
            {
                $type = 'plugin_folder_rows';
                $data = mel_catv_rows_op($in);
            }
            // Lazy episodes: media_url comes to get_vod_stream_url, the whole
            // input (playback_url) to get_vod_stream_info. The feature vod_get_stream_info of the manifest has the
            // shell ask get_vod_stream_info (r25 seen; r22 has neither): it carries the markers of the episode. From
            // MEL_FW_NEXT_URL_R the episode itself (mel_lazy_url): the URL for get_vod_stream_url, plugin_stream_info
            // {url, markers if any} for get_vod_stream_info - its literals, none in the r22 API; else error_action.
            else if ($op === PLUGIN_OP_GET_VOD_STREAM_URL || $op === 'get_vod_stream_info')
            {
                $a = $op === PLUGIN_OP_GET_VOD_STREAM_URL ? 'media_url' : 'playback_url';
                $b = $op === PLUGIN_OP_GET_VOD_STREAM_URL ? 'playback_url' : 'media_url';
                $r = mel_lazy_action(isset($in->$a) ? $in->$a : (isset($in->$b) ? $in->$b : null), $op);
                if (isset($r['url']) && $op === PLUGIN_OP_GET_VOD_STREAM_URL)
                {
                    $type = PLUGIN_OUT_DATA_URL;
                    $data = $r['url'];
                }
                else if (isset($r['url']))
                {
                    $type = 'plugin_stream_info';
                    $data = $r;
                }
                else
                    $error_action = $r;
            }
        }
        mel_net_call_end();
        mel_lists_flush();

        $out = array(
            PluginOutputData::has_data => !is_null($data),
            PluginOutputData::plugin_cookies =>
                isset($ctx->plugin_cookies) ? $ctx->plugin_cookies : null,
            PluginOutputData::is_error => !is_null($error_action),
            PluginOutputData::error_action => $error_action);
        if (!is_null($data))
        {
            $out[PluginOutputData::data_type] = $type;
            $out[PluginOutputData::data] = $data;
        }
        return json_encode($out);
    }
}

// Once per PHP server: main.php is loaded as it starts.
mel_tmp_clean();
mel_log(mel_start_line());
mel_px_env_log();

DunePluginFw::$instance = new MelFw();
