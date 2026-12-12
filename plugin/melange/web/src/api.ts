// The endpoints of settings.php (all under the action of the form, ?t=<token>) and their answers.
// An answer is checked here: a caller gets typed data or why there is none.

import type { SpeedKey } from "./dom";

// ts_check, aio_check, aio_status, key_check. level: "ok" | "warn" | "err" (not all send it), else "".
export type Check = { ok: boolean; level: string; msg: string };
export type SrvCheck = { ok: boolean; msg: string; lines: string[] };
// count: of releases found (n), as shown; badFormat: the address, key or id is of a wrong form (bad: "format").
export type JrSpeed = { ok: boolean; msg: string; count: string; ms: number; badFormat?: true };
// a=cdn_speed: st - ok (downloaded), cut (a connection, too little data), off (no connection); mbps - whole Mbps, 0 but ok.
export type CdnSpeed = { st: "ok" | "cut" | "off"; mbps: number };
// a=tb_servers: the regions of TorBox in the order of its API, def - of the default set; cur - the server of the account
// ("" none: no key, not read, not of the list); key - none (no key of its format), ok (read), err (not read). No list:
// ok false, st of that request.
export type TbServers =
  | { ok: true; srv: { id: string; def: boolean }[]; cur: string; key: "none" | "ok" | "err" }
  | { ok: false; st: CdnSpeed["st"] };
// a=tb_cdn_set: err - "" (set), an HTTP code, a code of TorBox, "bad_answer", "curl N", "list" (no list of servers);
// bad - "id" (not of the fresh list), "key" (no key of its format), "" none; no request to TorBox then.
export type TbSet = { ok: boolean; err: string; bad: string };
// a=rd_cur: cur - the server of the test of Real-Debrid the mode of the account goes by, by the host of its last link
// ("" none: no key, not read, no link, a host of no server).
export type RdCur = { cur: string };

export type SaveNote = { level: string; msg: string };
// field: the name= of the form field the error is about (s<n>_url: of server block n; of a pair, the first one), null: none.
export type SaveError = { msg: string; field: string | null };
// What the save does to the config of the chosen server next (aio_sync).
export type ConfHow = "create" | "update" | "reset";
// aio: "" - nothing (another value sent is taken as that). rows: the rows of the catalog changed. prof: the source of
// the editor saved (aio_sync goes for it; null - none sent), profiles: the list then. held: the fields (name=) of the
// Debrid keys the save did not write (hold=1 of its body) - aio_sync is to get them, written when the server took them.
export type Save =
  | {
      ok: true;
      next: string;
      aio: ConfHow | "";
      rows: boolean;
      notes: SaveNote[];
      held: string[];
      prof: SavedProfile | null;
      profiles: ProfileList | null;
    }
  | { ok: false; errors: SaveError[] };

// A row of the catalog (a=cat_rows). ok false: no list at all; stale: the last good copy of it.
// tab: its tab of the catalog (mel_cat_row_tab), anime on "series".
export type CatRow = { key: string; name: string; group: string; home: boolean; tab: "movie" | "series" };
// chosen: the field cat_rows as posted, its keys by these rows (mel_cat_rows_moved: a row the server moved); null - none.
export type CatRows = { ok: boolean; stale: boolean; rows: CatRow[]; chosen: string | null };

// The sources (lib/profiles.php, v2): each in order - its id, name, the line under it (kind, host, JacRed), the main
// one, its config made (ready); max - the most there can be.
export type Profile = { id: string; name: string; line: string; main: boolean; ready: boolean };
export type ProfileList = { list: Profile[]; max: number };
// a=profile_main, profile_del: profiles - those of the file (null: none sent, it was not read).
export type ProfileAnswer = { ok: boolean; msg: string; profiles: ProfileList | null };
// The source of the editor a save saved: its id, its name, the main one.
export type SavedProfile = { id: string; name: string; main: boolean };

// "Скрытые" (lib/hidden.php): a title - its key (posted back by "Unhide"), name, the line under it; #init.hidden - the
// list and why there is none ("" - there is); a=title_unhide - items: the list of the file now (null: none sent).
export type HiddenItem = { k: string; name: string; line: string };
export type Hidden = { items: HiddenItem[]; msg: string };
export type UnhideAnswer = { ok: boolean; msg: string; items: HiddenItem[] | null };

// a=log_send: the code of the log the server took, else msg - why not (the text of PHP, in the language of the page).
export type LogSent = { ok: true; code: string } | { ok: false; msg: string };

// a=import: next - the page again (its values imported), msg - why nothing was written.
export type Import = { ok: true; next: string } | { ok: false; msg: string };

export type ServerConf = { cfg: string; login: string; pass: string; tpl: string | null };
// mode: of the config (debrid, p2p: a config per mode on a server), null: none sent. profiles: those of the file after it,
// null: none sent. held: the fields of the keys sent with it and not written (the config not changed).
export type Sync = {
  ok: boolean;
  msg: string;
  skip: boolean;
  base: string | null;
  mode: string | null;
  conf: ServerConf | null;
  held: string[];
  field: SaveError["field"];
  profiles: ProfileList | null;
};

// http: no answer of the endpoint (not JSON, not its shape) with this status; timeout (after seconds), net: no answer at all.
export type Failure = { kind: "http"; status: number } | { kind: "timeout"; seconds: number } | { kind: "net" };
export type Result<T> = { kind: "data"; data: T } | Failure;

type Json = { [key: string]: unknown };
type Parse<T> = (json: Json) => T | null;

// Arrays pass too: then their fields are missing.
export function isObject(value: unknown): value is Json {
  return typeof value === "object" && value !== null;
}

function parseCheck(json: Json): Check | null {
  if (typeof json.ok !== "boolean") return null;
  return { ok: json.ok, level: typeof json.level === "string" ? json.level : "", msg: String(json.msg) };
}

function parseSrvCheck(json: Json): SrvCheck | null {
  if (typeof json.ok !== "boolean") return null;
  return { ok: json.ok, msg: String(json.msg), lines: Array.isArray(json.lines) ? json.lines.map((line) => String(line)) : [] };
}

function parseJrSpeed(json: Json): JrSpeed | null {
  if (typeof json.ok !== "boolean") return null;
  const speed: JrSpeed = { ok: json.ok, msg: String(json.msg), count: String(json.n), ms: Number(json.ms) };
  if (json.bad === "format") speed.badFormat = true;
  return speed;
}

// ok false (s or n not of the whitelist: none the page sends) or another shape: no answer.
function parseCdnSpeed(json: Json): CdnSpeed | null {
  if (json.ok !== true || (json.st !== "ok" && json.st !== "cut" && json.st !== "off") || typeof json.mbps !== "number") return null;
  return { st: json.st, mbps: json.st === "ok" ? json.mbps : 0 };
}

// s=tb: bad "id" is also a region gone from the fresh list of TorBox - that server is not loading, the test goes on.
function parseTbSpeed(json: Json): CdnSpeed | null {
  return json.ok === false && json.bad === "id" ? { st: "cut", mbps: 0 } : parseCdnSpeed(json);
}

function parseRdCur(json: Json): RdCur | null {
  if (json.ok !== true) return null;
  return { cur: typeof json.cur === "string" ? json.cur : "" };
}

const isSt = (st: unknown): st is CdnSpeed["st"] => st === "ok" || st === "cut" || st === "off";

function parseTbServers(json: Json): TbServers | null {
  if (json.ok === false) return isSt(json.st) ? { ok: false, st: json.st } : null;
  if (json.ok !== true || !Array.isArray(json.srv)) return null;
  return {
    ok: true,
    srv: parseItems(json.srv, (srv) => ({ id: String(srv.id), def: srv.def === true })),
    cur: typeof json.cur === "string" ? json.cur : "",
    key: json.key === "ok" || json.key === "err" ? json.key : "none",
  };
}

function parseTbSet(json: Json): TbSet | null {
  if (typeof json.ok !== "boolean") return null;
  return { ok: json.ok, err: typeof json.err === "string" ? json.err : "", bad: typeof json.bad === "string" ? json.bad : "" };
}

// The items of a list that are objects, each through parse (others skipped).
const parseItems = <T>(list: unknown, parse: (item: Json) => T): T[] => (Array.isArray(list) ? list.filter(isObject).map(parse) : []);
const parseNames = (list: unknown): string[] => (Array.isArray(list) ? list.filter((name): name is string => typeof name === "string") : []);
const parseNote = (note: Json): SaveNote => ({ level: typeof note.level === "string" ? note.level : "", msg: String(note.msg) });
const parseSaveError = (error: Json): SaveError => ({ msg: String(error.msg), field: typeof error.field === "string" ? error.field : null });

const isConfHow = (aio: unknown): aio is ConfHow => aio === "create" || aio === "update" || aio === "reset";

function parseSave(json: Json): Save | null {
  if (json.ok === true && typeof json.next === "string")
    return {
      ok: true,
      next: json.next,
      aio: isConfHow(json.aio) ? json.aio : "",
      rows: json.rows === true,
      notes: parseItems(json.notes, parseNote),
      held: parseNames(json.held),
      prof: parseSaved(json.prof),
      profiles: parseProfiles(json.profiles),
    };
  const errors = parseItems(json.errors, parseSaveError);
  return errors.length ? { ok: false, errors: errors } : null;
}

// The body of a=import: as the page posts it, its length checked against data-max of the file input.
export const importBody = (text: string): string => "settings=" + encodeURIComponent(text);

function parseLogSent(json: Json): LogSent | null {
  if (json.ok === true && typeof json.code === "string") return { ok: true, code: json.code };
  return json.ok === false && typeof json.msg === "string" ? { ok: false, msg: json.msg } : null;
}

function parseImport(json: Json): Import | null {
  if (json.ok === true && typeof json.next === "string") return { ok: true, next: json.next };
  return json.ok === false ? { ok: false, msg: String(json.msg) } : null;
}

// #init.profiles and "profiles" of an answer; another shape: null.
export function parseProfiles(value: unknown): ProfileList | null {
  if (!isObject(value) || !Array.isArray(value.list) || typeof value.max !== "number") return null;
  const parseProfile = (item: Json): Profile => ({
    id: String(item.id),
    name: String(item.name),
    line: String(item.line),
    main: item.main === true,
    ready: item.ready === true,
  });
  return { list: parseItems(value.list, parseProfile), max: value.max };
}

function parseSaved(value: unknown): SavedProfile | null {
  if (!isObject(value) || typeof value.id !== "string" || typeof value.name !== "string") return null;
  return { id: value.id, name: value.name, main: value.main === true };
}

function parseProfileAnswer(json: Json): ProfileAnswer | null {
  if (typeof json.ok !== "boolean") return null;
  return { ok: json.ok, msg: typeof json.msg === "string" ? json.msg : "", profiles: parseProfiles(json.profiles) };
}

const parseHiddenItem = (item: Json): HiddenItem => ({ k: String(item.k), name: String(item.name), line: String(item.line) });

// #init.hidden; another shape: an empty list.
export function parseHidden(value: unknown): Hidden {
  if (!isObject(value)) return { items: [], msg: "" };
  return { items: parseItems(value.items, parseHiddenItem), msg: typeof value.msg === "string" ? value.msg : "" };
}

function parseUnhide(json: Json): UnhideAnswer | null {
  if (typeof json.ok !== "boolean") return null;
  return { ok: json.ok, msg: typeof json.msg === "string" ? json.msg : "", items: Array.isArray(json.items) ? parseItems(json.items, parseHiddenItem) : null };
}

function parseCatRows(json: Json): CatRows | null {
  if (typeof json.ok !== "boolean") return null;
  const parseRow = (row: Json): CatRow => ({
    key: String(row.key),
    name: String(row.name),
    group: String(row.group),
    home: row.home === true,
    tab: row.tab === "movie" ? "movie" : "series",
  });
  return { ok: json.ok, stale: json.stale === true, rows: parseItems(json.rows, parseRow), chosen: typeof json.chosen === "string" ? json.chosen : null };
}

function parseSync(json: Json): Sync | null {
  if (typeof json.ok !== "boolean") return null;
  const conf = json.conf;
  return {
    ok: json.ok,
    msg: String(json.msg),
    skip: !!json.skip,
    base: typeof json.base === "string" ? json.base : null,
    mode: typeof json.mode === "string" ? json.mode : null,
    conf: isObject(conf)
      ? {
          cfg: String(conf.cfg),
          login: String(conf.login),
          pass: String(conf.pass),
          tpl: conf.tpl ? String(conf.tpl) : null,
        }
      : null,
    held: parseNames(json.held),
    field: typeof json.field === "string" ? json.field : null,
    profiles: parseProfiles(json.profiles),
  };
}

// One request, the body is a form (null: none). No AbortController: no timeout.
function request<T>(method: string, url: string, body: string | null, parse: Parse<T>, timeoutMs = 40000): Promise<Result<T>> {
  const ctl = typeof AbortController === "function" ? new AbortController() : null;
  const timer = ctl ? setTimeout(() => ctl.abort(), timeoutMs) : 0;
  const init: RequestInit = { method: method, body: body };
  if (body !== null) init.headers = { "Content-Type": "application/x-www-form-urlencoded" };
  if (ctl) init.signal = ctl.signal;
  return fetch(url, init)
    .then((res) =>
      res.text().then((text): Result<T> => {
        let json: unknown = null;
        try {
          json = JSON.parse(text);
        } catch (e) {}
        const data = isObject(json) ? parse(json) : null;
        return data !== null ? { kind: "data", data: data } : { kind: "http", status: res.status };
      }),
    )
    .then(
      (result) => {
        clearTimeout(timer);
        return result;
      },
      (): Result<T> => {
        clearTimeout(timer);
        return ctl && ctl.signal.aborted ? { kind: "timeout", seconds: timeoutMs / 1000 } : { kind: "net" };
      },
    );
}

// What the page is told of the requests.
export interface ApiHooks {
  // true: a save or aio_sync went out (none was in flight), false: the last one came back.
  onSaving(on: boolean): void;
  // An answer 403: the link is of an old token, every next request gets 403 too.
  onExpired(): void;
}

// base: the action of the form, settings?t=<token>.
export function createApi(base: string | null, hooks: ApiHooks) {
  // Saves and aio_sync in flight now.
  let inFlight = 0;
  function call<T>(method: string, query: string, body: string | null, parse: Parse<T>, timeoutMs?: number): Promise<Result<T>> {
    return request(method, base + query, body, parse, timeoutMs).then((result) => {
      if (result.kind === "http" && result.status === 403) hooks.onExpired();
      return result;
    });
  }
  const post = <T>(query: string, body: string, parse: Parse<T>) => call("POST", query, body, parse);
  function save<T>(query: string, body: string, parse: Parse<T>, timeoutMs?: number): Promise<Result<T>> {
    if (!inFlight++) hooks.onSaving(true);
    return call("POST", query, body, parse, timeoutMs).then((result) => {
      if (!--inFlight) hooks.onSaving(false);
      return result;
    });
  }
  return {
    // By POST: the password is not in the URL.
    tsCheck: (ts: string, user: string, pass: string) =>
      post("&a=ts_check&ajax=1", "ts=" + encodeURIComponent(ts) + "&ts_user=" + encodeURIComponent(user) +
        "&ts_pass=" + encodeURIComponent(pass), parseCheck),
    // The token of the provider and "Present as the Lampa app" as typed (lampa: the answer checked, "" none).
    lampacCheck: (url: string, token: string, lampa: string) =>
      post("&a=lp_check&ajax=1", "lampac_url=" + encodeURIComponent(url) + "&lampac_token=" + encodeURIComponent(token) +
        "&lampac_as_lampa=" + encodeURIComponent(lampa), parseCheck),
    aioCheck: (manifest: string) => post("&a=aio_check&ajax=1", "manifest=" + encodeURIComponent(manifest), parseCheck),
    aioStatus: (url: string) => post("&a=aio_status&ajax=1", "url=" + encodeURIComponent(url), parseCheck),
    keyCheck: (what: "rd" | "tb" | "tmdb", key: string) =>
      post("&a=key_check&ajax=1", "what=" + what + "&key=" + encodeURIComponent(key), parseCheck),
    // fields: url=…&user=…&… of a server block.
    srvCheck: (fields: string) => post("&a=srv_check&ajax=1", fields, parseSrvCheck),
    // target: b=<id> or b=&url=…&key=…; probe: 0..2.
    jrSpeed: (target: string, probe: number) => post("&a=jr_speed&ajax=1", target + "&q=" + probe, parseJrSpeed),
    // A test file of the service s (ya, rd, tb) downloaded by the Dune for some seconds; n: the server of rd and tb.
    cdnSpeed: (s: SpeedKey, n = "") =>
      post("&a=cdn_speed&ajax=1", "s=" + s + (n !== "" ? "&n=" + encodeURIComponent(n) : ""), s === "tb" ? parseTbSpeed : parseCdnSpeed),
    // The servers of TorBox and, with the key (the field as typed, only in the body), the server of the account.
    tbServers: (key: string) => post("&a=tb_servers&ajax=1", "key=" + encodeURIComponent(key), parseTbServers),
    // The server n made the one of the account of key.
    tbCdnSet: (key: string, n: string) =>
      post("&a=tb_cdn_set&ajax=1", "key=" + encodeURIComponent(key) + "&n=" + encodeURIComponent(n), parseTbSet),
    // The server of Real-Debrid of the account of key (the field as typed, only in the body).
    rdCur: (key: string) => post("&a=rd_cur&ajax=1", "key=" + encodeURIComponent(key), parseRdCur),
    // chosen: the field cat_rows, the answer gives it back by the rows of the server (chosen).
    catRows: (chosen: string) => post("&a=cat_rows&ajax=1", "cat_rows=" + encodeURIComponent(chosen), parseCatRows),
    // hold=1: a changed Debrid key of a source with a config is not written by it ("held" of the answer).
    save: (form: string) => save("&ajax=1", form + "&hold=1", parseSave),
    // prof: the source of the config (its id; null - the main one). keys: the fields the save held, as posted (a key
    // removed: empty) - in the body only. 90 s: up to three requests to the server of 20 s each (the own one: /status,
    // GET, PUT; lib/aio_sync.php), a pause of 5 s and a GET of 10 s after a PUT with no reply (mel_cgi_aio_took) -
    // 75 s, and room.
    aioSync: (reset: boolean, prof: string | null = null, keys: Record<string, string> = {}) =>
      save("&a=aio_sync&ajax=1", [reset ? "reset=1" : "", prof !== null ? "prof=" + encodeURIComponent(prof) : ""].filter((x) => x)
        .concat(Object.keys(keys).map((name) => encodeURIComponent(name) + "=" + encodeURIComponent(keys[name]!))).join("&"),
        parseSync, 90000),
    // body: importBody() of the file as read; a write as a save is (no other save meanwhile).
    importSettings: (body: string) => save("&a=import&ajax=1", body, parseImport),
    // The sources (id: of the one on the page): the main one, one deleted - each a write as a save is.
    profileMain: (id: string) => save("&a=profile_main&ajax=1", "i=" + encodeURIComponent(id), parseProfileAnswer),
    profileDel: (id: string) => save("&a=profile_del&ajax=1", "i=" + encodeURIComponent(id), parseProfileAnswer),
    // "Unhide" of a hidden title (k: its key): a write as a save is.
    titleUnhide: (k: string) => save("&a=title_unhide&ajax=1", "k=" + encodeURIComponent(k), parseUnhide),
    // "Send the log" (what: "What happened" as typed, "" - none): no write. 150 s: the log built (up to ~5 MB masked
    // line by line), gzipped and sent with a limit of 60 s (lib/log_send.php), and room.
    logSend: (what: string) =>
      call("POST", "&a=log_send&ajax=1", "what=" + encodeURIComponent(what) + "&from=phone", parseLogSent, 150000),
  };
}

export type Api = ReturnType<typeof createApi>;
