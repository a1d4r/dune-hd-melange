<?php
// The class Mel: the settings of an operation (Mel::$settings with their defaults: a new field of the settings has
// its default here) and the state of the modules of the plugin; the fields of one input (t0, dlg, reopen) are set
// anew by MelFw::call_plugin of main.php. Required by main.php after common.php. PHP 5.3.6, no firmware API.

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
