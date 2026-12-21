// The start of the script: the JSON of #init, then the parts of the page.
// No #init or a broken one: nothing at all, the page stays as without JS.

import { setupAio } from "./aio";
import { createApi, isObject } from "./api";
import { setupBackup } from "./backup";
import { setupBar } from "./bar";
import { setupChecks } from "./checks";
import { setupClipboard } from "./clipboard";
import { createConfs } from "./confs";
import { setupDebrid } from "./debrid";
import { ID, type Page } from "./dom";
import { setupHidden } from "./hidden";
import { setupHome } from "./home";
import type { Texts } from "./i18n";
import { setupJacredNote, setupJacredSpeed } from "./jacred";
import { createLock } from "./lock";
import { setupMarks } from "./marks";
import { type Profiles, setupProfiles } from "./profiles";
import { type OwnRow, setupRows } from "./rows";
import { setupSave } from "./save";
import { bindEyes, maskSecrets } from "./secrets";
import { setupSendLog } from "./sendlog";
import { setupServerChecks, setupServers } from "./servers";
import { setupSpeed } from "./speed";
import { setupSpeedServices } from "./speedsrv";

// Written by mel_cgi_js(). i18n, own and jacredDefault: always written, checked by isInit() (else #init is broken);
// own: the rows of Melange (#rows: names, on by default, titles); confs: {<mode>: {<value of a server option>: {cfg,
// login, pass, tpl, url?}}}, tplNew: the template for a new config;
// both checked by createConfs(); profiles: the sources (parseProfiles); hidden: the hidden titles (parseHidden); speed:
// the names of the servers and the window of the speed tests (rd: [[id, name]...], tb: {region: name}, win: seconds;
// for speed.ts, speedtest.ts and the tests of the services).
export interface Init {
  i18n: Texts;
  own: OwnRow[];
  jacredDefault: string;
  tplNew?: unknown;
  confs?: unknown;
  profiles?: unknown;
  hidden?: unknown;
  speed?: unknown;
}

const isOwnRow = (row: unknown): row is OwnRow =>
  isObject(row) && typeof row.name === "string" && typeof row.on === "boolean" && typeof row.text === "string";

function isInit(json: unknown): json is Init {
  return (
    isObject(json) &&
    isObject(json.i18n) &&
    typeof json.jacredDefault === "string" &&
    Array.isArray(json.own) &&
    json.own.length > 0 &&
    json.own.every(isOwnRow)
  );
}

export function readInit(doc: Document): Init | null {
  const el = doc.getElementById(ID.init);
  if (!el) return null;
  let json: unknown = null;
  try {
    json = JSON.parse(el.textContent || "");
  } catch (e) {
    return null;
  }
  return isInit(json) ? json : null;
}

function setupForm(page: Page, init: Init): void {
  const servers = setupServers(page);
  const lock = createLock(page);
  const aio = setupAio(page, createConfs(init.confs, init.tplNew), lock);
  const debrid = setupDebrid(page);
  setupClipboard(page);
  setupJacredNote(page, init.jacredDefault);
  const home = setupHome(page, aio);
  const bar = setupBar(page, () => aio.creates() || aio.templateUnknown(), lock.saving);
  // The editor of the sources: by the script, with fetch.
  let profiles: Profiles | null = null;
  // The main screen and the bar after any change: the handlers of the form, after those of its fields.
  const changed = () => {
    home.render();
    bar.render();
    if (profiles) profiles.render();
  };
  page.form.addEventListener("input", changed);
  page.form.addEventListener("change", changed);
  // No fetch: the checks are not there, the form posts as without JS.
  if (typeof fetch !== "function") return;
  const api = createApi(page.form.getAttribute("action"), lock);
  setupChecks(page, api, lock);
  setupServerChecks(page, api, lock);
  setupJacredSpeed(page, api, lock);
  const speed = setupSpeed(page, api, lock, init.speed);
  setupSpeedServices(page, api, lock, speed, init.speed);
  // The buttons that reload the page wait while a speed test goes: the Dune would go on downloading for nothing.
  profiles = setupProfiles(page, api, lock, bar, init.profiles, speed.going);
  setupSave(page, api, lock, aio, setupMarks(page, servers, debrid), bar, home, changed, profiles, speed.going);
  setupRows(page, api, changed, init.own);
  setupBackup(page, api, lock, speed.going);
  setupHidden(page, api, lock, init.hidden);
  setupSendLog(page, api, lock);
}

// saved=1 of the address after a save, with rows=1 when the rows changed, imported=1 or 2 after an import (the lines of
// PHP)
// dropped, the rest kept as it is: a reload does not show them again. No history API: nothing.
function dropSaved(): void {
  try {
    const params = location.search.slice(1).split("&");
    const kept = params.filter((param) => param !== "saved=1" && param !== "rows=1" && param !== "imported=1" && param !== "imported=2");
    if (kept.length === params.length || typeof history.replaceState !== "function") return;
    history.replaceState(history.state, "", location.pathname + (kept.length ? "?" + kept.join("&") : "") + location.hash);
  } catch (e) {}
}

// Once per document: a second call on the same one binds every handler twice. No state is kept between documents.
export function start(doc: Document): void {
  const init = readInit(doc);
  if (!init) return;
  dropSaved();
  const form = doc.forms[0];
  if (form) setupForm({ doc: doc, form: form, texts: init.i18n }, init);
  maskSecrets(doc);
  bindEyes(doc);
}
