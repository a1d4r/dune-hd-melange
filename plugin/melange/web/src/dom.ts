// What the script takes from the page of settings.php: ids, classes, field names, data- attributes.

import type { Texts } from "./i18n";

export const ID = {
  init: "init",
  addServer: "addsrv",
  aioOwnUrl: "ao",
  aioOwnCheck: "aob",
  aioOwnResult: "aor",
  // The template choice (its radios: NAME.template): the one shown (posted as seen), the lines of its tplmarks.
  templateShown: "ats",
  templateTplMarks: "atm",
  // The same two of "Torrents" (0.44.0: a template choice of each mode).
  templateP2pShown: "atps",
  templateP2pTplMarks: "atpm",
  // Debrid: the switch of the service (both keys empty), the box of each key and the link opening the other one.
  debridSwitch: "dseg",
  rdBox: "rdbox",
  tbBox: "tbbox",
  rdAdd: "rdadd",
  tbAdd: "tbadd",
  // "Main Debrid" (0.56.0): shown with both keys; debridMainWas: the choice as the page came (or the last save that
  // stayed on it), as rowsWas; posted back the same, the save keeps the stored one (the dialog on the Dune).
  debridMain: "dmain",
  debridMainWas: "dmw",
  tmdbBox: "tmbox",
  tmdbNote: "tmnote",
  confNone: "anone",
  confHave: "ahave",
  confLink: "alink",
  confLogin: "al",
  confPass: "ap",
  copyPass: "apc",
  copyResult: "apr",
  resetConf: "arb",
  rdKey: "rd",
  rdCheck: "rdb",
  rdResult: "rdr",
  tbKey: "tb",
  tbCheck: "tbb",
  tbResult: "tbr",
  tmdbKey: "tm",
  tmdbCheck: "tmb",
  tmdbResult: "tmr",
  manifest: "m",
  manifestCheck: "mb",
  manifestResult: "mr",
  jacredText: "jrp",
  jacred403: "jr403",
  jacredLan: "jrlan",
  jacredNote: "jrnote",
  jacredOwnUrl: "jou",
  jacredOwnKey: "jok",
  jacredCheck: "jcb",
  jacredResult: "jcr",
  jacredCompare: "jrsb",
  // The errors of "Compare speed" (its results go into the rows).
  jacredSpeed: "jrsr",
  ts: "ts",
  // Login and password of TorrServer (0.45.0).
  tsUser: "tsu",
  tsPass: "tsp",
  tsCheck: "tsb",
  tsResult: "tsr",
  // "Lampac address" (v2: of a source of the kind Lampac, on #src), its check; the token of its provider under it (the
  // check takes it as typed).
  lampacUrl: "lp",
  lampacCheck: "lpb",
  lampacResult: "lpr",
  lampacToken: "lpt",
  // The main screen: the question of the first run (none after it), the state (hidden on the first run).
  first: "first",
  state: "state",
  // The save: the bar under the screens (its results, the button hiding them, the count of the changes).
  bar: "bar",
  dirty: "dirty",
  saveResult: "sr",
  hideResult: "srx",
  message: "msg",
  // The rows of the catalog: the choice as posted, the lines of the list's state, "Try again", the box of the list
  // (hidden till it comes), the switch of its parts (buttons by DATA.key: movie, series); of movies and of series:
  // the part, the rows shown in their order, all rows by groups. rowsWas: the choice as the page came (or the last save
  // that stayed on it); posted back the same, the save keeps the stored one (the dialog of the rows on the Dune).
  rowsValue: "crv",
  rowsWas: "crw",
  // The answer of "Melange tab in the top menu" as the page came (or the last save that stayed on it), as rowsWas; none
  // on a firmware older than r24 (no block).
  topmenuWas: "tpw",
  rowsStatus: "crs",
  rowsRetry: "crr",
  rowsBox: "crb",
  rowsSwitch: "crt",
  rowsMoviePart: "crpm",
  rowsSeriesPart: "crps",
  rowsMovies: "crom",
  rowsMovieGroups: "crgm",
  rowsSeries: "cros",
  rowsSeriesGroups: "crgs",
  // The backup (#bak): "Save to a file" (a link, hidden on the first run), the line instead of it there, the box of
  // "Load from a file" (hidden without the script), its button, the file input (data-max: the longest body of the import),
  // results.
  backupExport: "bkx",
  backupNone: "bkn",
  backupImport: "bki",
  backupButton: "bkb",
  backupFile: "bkf",
  backupResult: "bkr",
  // "Скрытые" of "Фильтр каталога" (#hide, hidden.ts): the list (a row of each title with "Unhide"), its lines.
  hiddenList: "htl",
  hiddenResult: "htr",
  // "Send the log" of #log (sendlog.ts): the box (hidden without the script), "What happened" (no name=: not posted by
  // a save, no change of the bar), the button, its results, "Copy the code" (hidden till a code came).
  logSendBox: "lsb",
  logWhat: "lsw",
  logSend: "lss",
  logSendResult: "lsr",
  logCopy: "lsc",
} as const;

// The editor of the sources (v2, profiles.ts) on #src: the block at its top (always), the list of the sources and the
// name of the source (posted) - with two sources or more, or on a new one; the box of "Make it the main one" and
// "Delete" at its end, those two, their results - with the list too; else the box of "+ Add source" there (one source
// alone). The source of the save as posted: its id (or "new"), the id of the one a new one is the copy of ("" none).
export const EDITOR = {
  block: "pe",
  list: "pel",
  add: "pea",
  name: "pfn",
  buttons: "peb",
  main: "peu",
  del: "pex",
  result: "per",
  sel: "pfs",
  from: "pff",
} as const;

// The screens with a line on the main screen: #r<id>, its dot #d<id>, its value #v<id>; in the order of the page.
export const ROWS = ["src", "cfg", "voices", "torr", "rows", "look", "hide", "dl", "adv", "bak", "speed", "log", "about"] as const;
export type Row = (typeof ROWS)[number];

// "Internet speed" (#speed, speed.ts): the test of each service - its screen (back to #speed; its line there is
// #r<screen>, its dot #d<screen>, its value #v<screen>), the phrase before it, the box of its answer, its button, the
// time left; the link to it under the key of the service on #src (none: Yandex). In the order of the page.
export const SPEED = {
  ya: { screen: "yaspeed", phrase: "yasp", out: "yaso", button: "yasb", left: "yasl", link: null },
  tb: { screen: "tbspeed", phrase: "tbsp", out: "tbso", button: "tbsb", left: "tbsl", link: "tbsk" },
  rd: { screen: "rdspeed", phrase: "rdsp", out: "rdso", button: "rdsb", left: "rdsl", link: "rdsk" },
} as const;
export type SpeedKey = keyof typeof SPEED;

export const CLS = {
  save: "save",
  eye: "eye",
  secret: "sec",
  on: "on",
  check: "chk",
  // A button of a check in its field; "Unhide" of a hidden title.
  inline: "in",
  serverBlock: "srv",
  serverCheck: "srvchk",
  serverDup: "srvdup",
  serverResult: "srvr",
  // The field of the tags of a server block with its label: hidden for Synology Download Station and MeTube.
  serverTags: "srvtags",
  // The choice "For the cache of" of a server block with its label: hidden for MeTube.
  serverCache: "srvcache",
  jacredBuiltin: "jrb",
  // The time and the releases of a JacRed of "Compare speed" in its card (data-jr: its id or "own").
  jacredSpeed: "ms",
  // The fields of the own one of a choice (the last card): shown by the CSS while it is chosen, or with ownOpen (an
  // error of a save on one of them: PHP or the script).
  ownFields: "ownf",
  ownOpen: "open",
  // The title of a card (label.opt).
  cardTitle: "t",
  // A screen of the page.
  screen: "scr",
  // A field or server block an error of the save is about (made by the script).
  bad: "bad",
  // A mark after a title ("of Melange"; "main", "no config" of a source).
  badge: "badge",
  // A line under a title (of a card, a profile), the warning one (also of a mark).
  value: "v",
  warn: "wn",
  // A row of a list (of the main screen; a source profile, made by the script), its text, its chevron.
  row: "row",
  rowText: "rt",
  chevron: "chev",
  // A box of results (aria-live).
  result: "res",
  // The link back of a screen (its first one), the quiet look of a big button, a plate of a state (#state; the answer of
  // a speed test) and its dot (also of a row), red: of an error (made by the script).
  back: "back",
  ghost: "ghost",
  state: "state",
  dot: "dot",
  no: "no",
  // A big button, a label over a block, a list of rows, a line of a hint, a link-like button.
  button: "btn",
  list: "list",
  label: "lbl",
  hint: "hint",
  link: "lnk",
  // The value on the right of a row (a speed).
  rowValue: "rv",
  // The tests of the services (tb.ts, rd.ts over speedtest.ts, made by the script): the list while one goes, "Other
  // servers" of TorBox (not "srv": that is a server block), the list of Real-Debrid under its plate, the box of the
  // answer of a speed test (made by PHP; the margin of its .state plate).
  runList: "run",
  others: "oth",
  gap: "mt",
  speedOut: "out",
} as const;

// The data- attributes the page has for the script.
export const DATA = {
  // The texts of #jrp by the answer: a config made by melange or own one.
  made: "data-made",
  own: "data-own",
  // A radio of the server choice: "1" - TMDB of its own; the id of the JacRed that answers it 403;
  // "1" - in P2P the server asks JacRed itself (Torznab), not Magnetio.
  tmdb: "data-tmdb",
  jr403: "data-jr403",
  p2pTorznab: "data-p2ptz",
  // An eye: the id of its field.
  eyeFor: "data-for",
  // A built-in JacRed: its id.
  jacredId: "data-id",
  // The card of a JacRed in "Compare speed": its id, "own".
  jacredOf: "data-jr",
  // A radio of the template choice or a line of its mark, of the age: its name on the main screen.
  short: "data-short",
  // A line of a tplmark of the template choice (the template of the config not a template to choose): its value.
  tplMark: "data-tplmark",
  // A button of #dseg: rd, tb; of #crt: movie, series.
  key: "data-k",
  // The file input of the backup: the longest body of the import (post_max_size of the page).
  max: "data-max",
  // The state of #state and its lines: key, conf, man, lp, ok.
  state: "data-st",
  // The value of the line of the source on the main screen fixed by PHP ("Debrid and 2 more": two sources or more).
  fixed: "data-fixed",
  // Of a field of a server block by its client (s<n>_type: qbt, tr, syn, mt): of a label - its text, of an input - its
  // placeholder.
  qbt: "data-qbt",
  tr: "data-tr",
  syn: "data-syn",
  mt: "data-mt",
} as const;

export const NAME = {
  // "Where to get films": VALUE.debrid, VALUE.p2p (the configs melange makes, by their mode), VALUE.own or VALUE.lampac.
  watch: "watch",
  // The own server of AIOStreams (its address), the link of the own config.
  aioOwnUrl: "aio_own_url",
  manifest: "manifest",
  // The AIOStreams server: a URL of the list or VALUE.own (own one, its address in #ao).
  aioServer: "aio_server",
  jacred: "jacred",
  // The template of the configs of each mode (no radio checked: a mark shown, nothing posted).
  template: "aio_tpl",
  templateP2p: "aio_tpl_p2p",
  // "Film logo in place of the title" (0.55.0): VALUE.on, VALUE.off.
  catLogo: "cat_logo",
  // "IMDb rating on posters": VALUE.on, VALUE.off.
  catRating: "cat_rating",
  // "Present as the Lampa app" (under the token of the Lampac provider): VALUE.on, VALUE.off.
  lampacAsLampa: "lampac_as_lampa",
  // The age of "Фильтр каталога" (0.65.0; a list since 0.70.0): all, 16, 12, 6, 0; each option with its line on the main
  // screen (DATA.short).
  catAge: "cat_age",
  // "Running torrents" (0.49.0): VALUE.deny - "No torrents" (the radios right in the form, the CSS hides by them).
  noTorrents: "no_torrents",
  // The lowest IMDb ratings of movies and series there (0.70.0): lists (select), all (any), 50 ... 80 (tenths); each
  // option with its part of that line (DATA.short; empty for all).
  catImdbMovie: "cat_imdb_movie",
  catImdbSeries: "cat_imdb_series",
} as const;

// The values of the page the script compares with.
export const VALUE = {
  // The own one of a choice: the answer (a config of its own), the AIOStreams server, JacRed.
  own: "own",
  // The mark of the template choice: the template of the config not known yet.
  none: "none",
  // The modes (the keys of #init.confs and #init.tplNew).
  debrid: "debrid",
  p2p: "p2p",
  // The answer "Lampac" of "Where to get films" (v2).
  lampac: "lampac",
  // The answers of the radios on and off.
  on: "on",
  off: "off",
  // The answer of no_torrents "No torrents" (the settings bool true).
  deny: "deny",
  // The answer "all" of the age, "any" of the IMDb ratings of What not to show.
  all: "all",
} as const;

// The radios of the choice of JacRed.
export const JACRED_RADIOS = "input[name=" + NAME.jacred + "]";
// The radios of the choice of the AIOStreams server (screen #cfg).
export const AIO_SERVER_RADIOS = "input[name=" + NAME.aioServer + "]";

// The cards of a group of radios (label.opt[for] of each): an error of their name= marks it.
export const RADIO_GROUP = ".choice";

// A block of a server (qBittorrent WebAPI, Transmission or Synology Download Station).
export const SERVER_BLOCK = "details." + CLS.serverBlock;
// s<n>_<key>: a field of server block n.
export const SERVER_FIELD = /^s([1-9])_([a-z_]+)$/;
// The fields of a block posted by its "Check".
export const SERVER_CHECK_FIELD = /^s[1-9]_(type|url|no_verify|user|pass|category|tags)$/;

// The page of the script: its document, the form and the texts.
export interface Page {
  doc: Document;
  form: HTMLFormElement;
  texts: Texts;
}

export function byId<E extends HTMLElement = HTMLElement>(doc: Document, id: string): E {
  const el = doc.getElementById(id);
  if (!el) throw new Error("settings: no #" + id);
  return el as E;
}

// A new element of document doc: its classes (none for ""), its text if given (textContent).
export function make<K extends keyof HTMLElementTagNameMap>(
  doc: Document,
  tag: K,
  cls: string,
  text?: string,
): HTMLElementTagNameMap[K] {
  const made = doc.createElement(tag);
  if (cls) made.className = cls;
  if (text !== undefined) made.textContent = text;
  return made;
}

export function query<E extends Element = HTMLElement>(root: ParentNode, selector: string): E {
  const el = root.querySelector<E>(selector);
  if (!el) throw new Error("settings: no " + selector);
  return el;
}

// The title of the screen id: its h2 (the link back to it).
export function screenTitle(doc: Document, id: string): string {
  return query(byId(doc, id), "h2").textContent || "";
}

export function checkedRadio(form: HTMLFormElement, name: string): HTMLInputElement | null {
  return form.querySelector<HTMLInputElement>("input[name=" + name + "]:checked");
}

export function checkedValue(form: HTMLFormElement, name: string): string | null {
  const el = checkedRadio(form, name);
  return el ? el.value : null;
}

// The answer of "Where to get films" (none checked: Debrid, as PHP shows it).
export function watchOf(form: HTMLFormElement): string {
  return checkedValue(form, NAME.watch) || VALUE.debrid;
}

// A value without the spaces around it, as PHP trims it (MEL_TRIM).
export const trimmed = (value: string): string => value.replace(/^[ \t\r\n\x0B]+|[ \t\r\n\x0B]+$/g, "");

// An address typed as [http(s)://]login:password@host[:port] -> [the address without them, login, password] as typed
// (no ":" - an empty password); no "@", no login before it or a "/", "?", "#" there -> [s, null, null] (a bad
// address). As mel_ts_userinfo (common.php): the last "@" ends the password.
export function tsUserinfo(s: string): [string, string | null, string | null] {
  const at = s.lastIndexOf("@"),
    pre = /^https?:\/\//i.exec(s)?.[0].length ?? 0;
  const ui = s.slice(pre, at);
  const c = ui.indexOf(":"),
    user = c < 0 ? ui : ui.slice(0, c);
  if (at <= pre || /[\/?#]/.test(ui) || trimmed(user) === "") return [s, null, null];
  return [s.slice(0, pre) + s.slice(at + 1), user, c < 0 ? "" : ui.slice(c + 1)];
}

// The host of an address as parse_url() of PHP finds it ("" - none).
export function hostOf(url: string): string {
  const found = /^[a-z][a-z0-9+.-]*:\/\/(?:[^\/?#@]*@)?(\[[^\]\/]*\]|[^\/:?#]*)/i.exec(url);
  return found ? found[1]! : "";
}
