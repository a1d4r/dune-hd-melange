// "Internet speed" (#speed): the tests of Yandex Internetometer, TorBox and Real-Debrid. The Dune downloads (a=cdn_speed,
// lib/speed.php), the page shows. One test at a time, its requests in turn; it goes on off its screen and through a save
// (the settings are not of it), a 403 stops it. Its answer is on its screen and in its line on #speed till the page
// reloads. Here: the common run, the section, the way back, the test of Yandex; the services are in speedsrv.ts (the
// test of TorBox in tb.ts, of Real-Debrid in rd.ts, over the common speedtest.ts).

import type { Api, Result } from "./api";
import { byId, CLS, make, type Page, query, screenTitle, SPEED, type SpeedKey } from "./dom";
import { failureText, type Texts } from "./i18n";
import type { Lock } from "./lock";

// The seconds a request of a test takes: the window of the measure, #init.speed.win (MEL_SPEED_WINDOW, lib/speed.php).
function speedWindow(raw: unknown): number {
  const win = typeof raw === "object" && raw !== null ? (raw as { win?: unknown }).win : undefined;
  return typeof win === "number" && win > 0 ? win : 0;
}
// The internet speed below it: a warning (Yandex).
export const NET_LOW = 25;

// The dot of a line on #speed: none (before a test, while it goes), ok, warn, no (red: an error).
export type SpeedDot = "none" | "ok" | "warn" | typeof CLS.no;

// "303 Mbps" (a no-break space before the unit).
export const mbps = (texts: Texts, n: number): string => texts.speedMbps.replace("%d", String(n));

// What a speed is enough for: from 100, 25, 10 Mbps, less.
export function speedScale(texts: Texts, n: number): string {
  return n >= 100 ? texts.speedRemux : n >= 25 ? texts.speedWebdl : n >= 10 ? texts.speedHd : texts.speedLow;
}

// A plate of an answer at the end of out: the dot, the title, the line under it if any.
export function plate(out: HTMLElement, cls: "ok" | "warn" | "err", title: string, line?: string): void {
  const doc = out.ownerDocument;
  const box = make(doc, "div", CLS.state + " " + cls),
    text = make(doc, "p", "");
  box.appendChild(make(doc, "span", CLS.dot));
  text.appendChild(make(doc, "b", "", title));
  if (line !== undefined) text.appendChild(make(doc, "span", CLS.value, line));
  box.appendChild(text);
  out.appendChild(box);
}

export interface Speed {
  // The run of test key from its button: nothing if another one goes, a save goes or the link expired. Else its phrase
  // shown (phrase, else the one of the page), its answer cleared, then body: true - it answered ("Check again", the
  // phrase hidden), false or thrown - as before the test (the phrase of the page), its line too; after a 403 the same.
  run(key: SpeedKey, body: () => Promise<boolean>, phrase?: string): Promise<void>;
  // Holds another button that starts a test or a request (the lock: disabled while a save goes, after a 403): disabled
  // while any test or request goes.
  hold(button: HTMLButtonElement): void;
  // A request to the Dune besides the tests ("Choose this server"): while it goes no test starts and the buttons held
  // wait (one request to the Dune at a time).
  request<T>(request: Promise<T>): Promise<T>;
  // How far it goes: done of total requests left; count - the button says "i of N" (i: the one going now), else only
  // "Checking". The same on its line on #speed, the time left under the button (total 0: not known yet, none).
  progress(key: SpeedKey, done: number, total: number, count: boolean): void;
  // The line of the test on #speed.
  line(key: SpeedKey, dot: SpeedDot, text: string): void;
  // A request of test key: its data; null - a 403 (the lock says it) or no answer of the Dune (why on its screen, a red
  // plate; in short on its line, red).
  ask<T>(key: SpeedKey, request: Promise<Result<T>>): Promise<T | null>;
  // A request of a test key along with its turn (the server of the account of Real-Debrid, rd_cur, together with
  // Yandex): its data; null - a 403 or no answer of the Dune (nothing shown: no plate, no line; the test goes on as
  // before).
  askQuiet<T>(request: Promise<Result<T>>): Promise<T | null>;
  // A test or a request goes (a button that reloads the page waits: it would cut it off).
  going(): boolean;
}

const KEYS = Object.keys(SPEED) as SpeedKey[];

export function createSpeed(page: Page, lock: Lock, raw: unknown): Speed {
  const { doc, texts } = page;
  const el = (key: SpeedKey, part: "phrase" | "out" | "button" | "left") => byId(doc, SPEED[key][part]);
  const button = (key: SpeedKey) => el(key, "button") as HTMLButtonElement;
  const step = speedWindow(raw);
  // As the page came: the label of each button, the value of each line, the phrase of each test.
  const label = {} as Record<SpeedKey, string>,
    idle = {} as Record<SpeedKey, string>,
    sub = {} as Record<SpeedKey, string>;
  let running: SpeedKey | null = null,
    busy = false;
  function line(key: SpeedKey, dot: SpeedDot, text: string): void {
    byId(doc, "d" + SPEED[key].screen).className = CLS.dot + " " + dot;
    byId(doc, "v" + SPEED[key].screen).textContent = text;
  }
  for (const key of KEYS) {
    label[key] = button(key).textContent || "";
    idle[key] = byId(doc, "v" + SPEED[key].screen).textContent || "";
    sub[key] = el(key, "phrase").textContent || "";
    // One test at a time: the others wait.
    lock.hold(button(key), () => busy || (running !== null && running !== key));
  }
  function start(key: SpeedKey, phrase: string): boolean {
    if (running !== null || !lock.free(button(key))) return false;
    running = key;
    el(key, "phrase").textContent = phrase;
    el(key, "phrase").hidden = false;
    el(key, "out").textContent = "";
    button(key).classList.remove(CLS.ghost);
    lock.run(button(key), true);
    return true;
  }
  function end(key: SpeedKey, answered: boolean): void {
    running = null;
    el(key, "left").hidden = true;
    el(key, "phrase").hidden = answered;
    if (!answered) el(key, "phrase").textContent = sub[key];
    button(key).textContent = answered ? texts.speedAgain : label[key];
    button(key).classList.toggle(CLS.ghost, answered);
    if (!answered) line(key, "none", idle[key]);
    lock.run(button(key), false);
  }
  return {
    async run(key: SpeedKey, body: () => Promise<boolean>, phrase?: string): Promise<void> {
      if (!start(key, phrase === undefined ? sub[key] : phrase)) return;
      let answered = false;
      try {
        answered = await body();
      } finally {
        end(key, answered && !lock.expired());
      }
    },
    hold(other: HTMLButtonElement): void {
      lock.hold(other, () => running !== null || busy);
    },
    async request<T>(request: Promise<T>): Promise<T> {
      busy = true;
      lock.render();
      try {
        return await request;
      } finally {
        busy = false;
        lock.render();
      }
    },
    progress(key: SpeedKey, done: number, total: number, count: boolean): void {
      const text = count ? texts.speedCheckingOf.replace("%d", String(done + 1)).replace("%d", String(total)) : texts.speedChecking;
      button(key).textContent = text;
      const left = el(key, "left");
      left.textContent = texts.speedLeft.replace("%d", String((total - done) * step));
      left.hidden = total === 0;
      line(key, "none", text);
    },
    line: line,
    async ask<T>(key: SpeedKey, request: Promise<Result<T>>): Promise<T | null> {
      const result = await request;
      if (lock.expired()) return null;
      if (result.kind === "data") return result.data;
      plate(el(key, "out"), "err", failureText(texts, result));
      line(key, CLS.no, texts.speedNoDune);
      return null;
    },
    async askQuiet<T>(request: Promise<Result<T>>): Promise<T | null> {
      const result = await request;
      if (lock.expired()) return null;
      return result.kind === "data" ? result.data : null;
    },
    going: () => running !== null || busy,
  };
}

// The way back of the tests of the services: from #src (the link under the key) - to it, else to #speed; each by the
// title of its screen. Yandex and a page opened right on a test: #speed, as PHP.
function setupBack(doc: Document): void {
  const hashOf = (url: string) => {
    const at = url.indexOf("#");
    return at < 0 ? "" : url.slice(at + 1);
  };
  doc.defaultView!.addEventListener("hashchange", (event) => {
    const to = doc.location.hash.slice(1),
      from = hashOf((event as HashChangeEvent).oldURL || "");
    for (const key of KEYS) {
      if (!SPEED[key].link || to !== SPEED[key].screen) continue;
      const back = query<HTMLAnchorElement>(byId(doc, to), "." + CLS.back),
        target = from === "src" ? "src" : "speed";
      back.setAttribute("href", "#" + target);
      back.textContent = "‹ " + screenTitle(doc, target);
    }
  });
}

// Yandex Internetometer: one request; the speed (warn below 25 Mbps) and what it is enough for, no connection at all
// (off), no data (cut), no answer of the Dune (why on the screen, in short on its line).
function setupYandex(page: Page, api: Api, speed: Speed): void {
  const { doc, texts } = page;
  const out = byId(doc, SPEED.ya.out);
  byId(doc, SPEED.ya.button).addEventListener("click", () => {
    void speed.run("ya", async () => {
      speed.progress("ya", 0, 1, false);
      const data = await speed.ask("ya", api.cdnSpeed("ya"));
      if (!data) return true;
      if (data.st !== "ok") {
        const text = data.st === "off" ? texts.speedOffline : texts.speedYaCut;
        plate(out, "err", text);
        speed.line("ya", CLS.no, text);
      } else {
        const n = data.mbps,
          cls = n >= NET_LOW ? "ok" : "warn";
        plate(out, cls, texts.speedNet.replace("%s", mbps(texts, n)), speedScale(texts, n));
        speed.line("ya", cls, mbps(texts, n) + " · " + speedScale(texts, n));
      }
      return true;
    });
  });
}

// With fetch only (else no test): the line on the main screen, the links under the keys, the button of Yandex shown.
// The buttons of the services: setupSpeedServices (speedsrv.ts).
export function setupSpeed(page: Page, api: Api, lock: Lock, raw: unknown): Speed {
  const doc = page.doc;
  const speed = createSpeed(page, lock, raw);
  byId(doc, "rspeed").hidden = false;
  for (const key of KEYS) {
    const link = SPEED[key].link;
    if (link) byId(doc, link).hidden = false;
  }
  byId(doc, SPEED.ya.button).hidden = false;
  setupBack(doc);
  setupYandex(page, api, speed);
  return speed;
}
