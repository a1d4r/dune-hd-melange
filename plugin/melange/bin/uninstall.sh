#!/bin/sh
# global_actions/uninstall. The shell removes the plugin's own files, but not
# the supplier copies in /tmp (aicard, aio): without this the menu items stay until reboot.
# A copy written by another plugin with the same id is left alone.
# Local cards custom_mdb/user_movie/m-melange-* stay on purpose: the user's history (catalog_card.php).
# Also removes the shell's files of the dialogs of the catalog rows (config_id melange_rows_<tab>_order
# and melange_rows_<tab>_g_<g>, mel_catv_lcfg_id), of the window of the strip of the catalog (melange_strip,
# view_catalog_strip.php) and those of the sources of the online list and of its voices
# (melange_lp_sources, melange_lp_voices: dialogs of the versions before the side panel), which live outside the
# plugin's dirs, and the
# directory of its files of the tab "TV" (tv_tab.php), named by the plugin: the shell keeps it.
# The item MELANGE of the top menu (topmenu.php) out of $FS_PREFIX/config/rows_menu_config.json: our file (its md5 in
# line 1 of the mark topmenu_own of data_dir) removed; from a file of another writer only our line cut (topmenu.php
# writes every item on a line of its own, ours never first, with its ','), not when no item would be left. Our line
# with an item of another writer put after ours stays (our item without the plugin does not crash the shell). The shell
# reads the firmware menu anew at once; the mark stays (data_dir is the shell's to remove). data_dir: the first of
# persistfs, flashdata, config that has plugins_data/melange, as bin/plugin_env.sh of the SDK finds it. What a write cut
# short left beside the menu file (here: .tmp; mel_write_file of PHP: .<8>.tmp) goes first.

cfg="$FS_PREFIX/config/rows_menu_config.json"
rm -f "$cfg.tmp" "$cfg".*.tmp
if [ -f "$cfg" ]; then
    for d in persistfs flashdata config; do
        data="$FS_PREFIX/$d/plugins_data/melange"
        [ -d "$data" ] && break
    done
    m=$(head -n 1 "$data/topmenu_own" 2>/dev/null)
    sum=$(md5sum <"$cfg" | cut -d' ' -f1)
    ours='^,{"type":"plugin","name":"melange","epf_id":"tv"[^}]*}['$(printf '\r')']*$'
    if [ -n "$m" ] && [ "$m" = "$sum" ]; then
        rm -f "$cfg"
    elif grep -q "$ours" "$cfg"; then
        if grep -v "$ours" "$cfg" >"$cfg.tmp" && ! tr -d ' \t\r\n' <"$cfg.tmp" | grep -q '"rows_menu_items":\[\]'; then
            mv -f "$cfg.tmp" "$cfg"
        else
            rm -f "$cfg.tmp"
        fi
    fi
fi

for id in aicard aio; do
    f=${MELANGE_TMP:-$FS_PREFIX/tmp}/movie_suppliers/$id
    grep -q '"plugin":"melange"' "$f" 2>/dev/null && rm -f "$f"
done
rm -f "$FS_PREFIX"/config/lcfg_melange_rows_*.txt
rm -f "$FS_PREFIX"/config/lcfg_melange_lp_sources.txt
rm -f "$FS_PREFIX"/config/lcfg_melange_lp_voices.txt
rm -f "$FS_PREFIX"/config/lcfg_melange_strip.txt
rm -rf "$FS_PREFIX/flashdata/plugins_epfs/melange"
exit 0
