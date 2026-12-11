// "Internet speed" (#speed): the tests of Yandex Internetometer, TorBox and Real-Debrid. The Dune downloads (a=cdn_speed,
// lib/speed.php), the page shows. One test at a time, its requests in turn; it goes on off its screen and through a save
// (the settings are not of it), a 403 stops it. Its answer is on its screen and in its line on #speed till the page
// reloads. Here: the common run, the section, the way back, the test of Yandex; the services come in speedsrv.ts.

import type { Api } from "./api";
import { byId, CLS, make, type Page, query, SPEED, type SpeedKey } from "./dom";
import { failureText, type Texts } from "./i18n";
import type { Lock } from "./lock";

// The seconds a request of a test takes, as the page says it (the window of the measure, lib/speed.php).
const STEP = 6;
// The internet speed below it: a warning (Yandex).
const NET_LOW = 25;

// The dot of a line on #speed: none (before a test, while it goes), ok, warn, no (red: an error).
export type SpeedDot = "none" | "ok" | "warn" | "no";

// "303 Mbps" (a no-break space before the unit).
export const mbps = (texts: Texts, n: number): string => texts.speedMbps.replace("%d", String(n));

// What a speed is enough for: from 100, 25, 10 Mbps, less.
export function speedScale(texts: Texts, n: number): string {
  return n >= 100 ? texts.speedRemux : n >= 25 ? texts.speedWebdl : n >= 10 ? texts.speedHd : texts.speedLow;
}

// A plate of an answer into out (only it there): the dot, the title, the line under it if any.
export function plate(out: HTMLElement, cls: "ok" | "warn" | "err", title: string, line?: string): void {
  const doc = out.ownerDocument;
  out.textContent = "";
  const box = make(doc, "div", CLS.state + " " + cls),
    text = make(doc, "p", "");
  box.appendChild(make(doc, "span", CLS.dot));
  text.appendChild(make(doc, "b", "", title));
  if (line !== undefined) text.appendChild(make(doc, "span", CLS.value, line));
  box.appendChild(text);
  out.appendChild(box);
}

export interface Speed {
  // The run of test key from its button: false - another one goes, a save goes or the link expired (nothing started).
  // Its phrase shown, its answer cleared.
  start(key: SpeedKey): boolean;
  // How far it goes: done of total requests left; count - the button says "i of N" (i: the one going now), else only
  // "Checking". The same on its line on #speed, the time left under the button.
  progress(key: SpeedKey, done: number, total: number, count: boolean): void;
  // The run over: answered - "Check again" and the phrase hidden (the answer is there), else (a 403) as before the
  // test, its line too.
  end(key: SpeedKey, answered: boolean): void;
  // The line of the test on #speed.
  line(key: SpeedKey, dot: SpeedDot, text: string): void;
}

const KEYS = Object.keys(SPEED) as SpeedKey[];

export function createSpeed(page: Page, lock: Lock): Speed {
  const { doc, texts } = page;
  const el = (key: SpeedKey, part: "phrase" | "out" | "button" | "left") => byId(doc, SPEED[key][part]);
  const button = (key: SpeedKey) => el(key, "button") as HTMLButtonElement;
  // As the page came: the label of each button, the value of each line.
  const label = {} as Record<SpeedKey, string>,
    idle = {} as Record<SpeedKey, string>;
  let running: SpeedKey | null = null;
  function line(key: SpeedKey, dot: SpeedDot, text: string): void {
    byId(doc, "d" + SPEED[key].screen).className = CLS.dot + " " + dot;
    byId(doc, "v" + SPEED[key].screen).textContent = text;
  }
  for (const key of KEYS) {
    label[key] = button(key).textContent || "";
    idle[key] = byId(doc, "v" + SPEED[key].screen).textContent || "";
    // One test at a time: the others wait.
    lock.hold(button(key), () => running !== null && running !== key);
  }
  return {
    start(key: SpeedKey): boolean {
      if (running !== null || !lock.free(button(key))) return false;
      running = key;
      el(key, "phrase").hidden = false;
      el(key, "out").textContent = "";
      button(key).classList.remove(CLS.ghost);
      lock.run(button(key), true);
      return true;
    },
    progress(key: SpeedKey, done: number, total: number, count: boolean): void {
      const text = count ? texts.speedCheckingOf.replace("%d", String(done + 1)).replace("%d", String(total)) : texts.speedChecking;
      button(key).textContent = text;
      const left = el(key, "left");
      left.textContent = texts.speedLeft.replace("%d", String((total - done) * STEP));
      left.hidden = false;
      line(key, "none", text);
    },
    end(key: SpeedKey, answered: boolean): void {
      running = null;
      el(key, "left").hidden = true;
      el(key, "phrase").hidden = answered;
      button(key).textContent = answered ? texts.speedAgain : label[key];
      button(key).classList.toggle(CLS.ghost, answered);
      if (!answered) line(key, "none", idle[key]);
      lock.run(button(key), false);
    },
    line: line,
  };
}

// The way back of the tests of the services: from #src (the link under the key) - to it, else to #speed; each by the
// title of its screen. Yandex and a page opened right on a test: #speed, as PHP.
function setupBack(doc: Document): void {
  const title = (id: string) => "‹ " + (query(byId(doc, id), "h2").textContent || "");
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
      back.textContent = title(target);
    }
  });
}

// Yandex Internetometer: one request; the speed (warn below 25 Mbps) and what it is enough for, no connection at all
// (off), no data (cut), no answer of the Dune.
function setupYandex(page: Page, api: Api, lock: Lock, speed: Speed): void {
  const { doc, texts } = page;
  const out = byId(doc, SPEED.ya.out);
  byId(doc, SPEED.ya.button).addEventListener("click", () => {
    if (!speed.start("ya")) return;
    speed.progress("ya", 0, 1, false);
    api.cdnSpeed("ya").then((result) => {
      if (lock.expired()) return speed.end("ya", false);
      if (result.kind !== "data") {
        const text = failureText(texts, result);
        plate(out, "err", text);
        speed.line("ya", "no", text);
      } else if (result.data.st !== "ok") {
        const text = result.data.st === "off" ? texts.speedOffline : texts.speedYaCut;
        plate(out, "err", text);
        speed.line("ya", "no", text);
      } else {
        const n = result.data.mbps,
          cls = n >= NET_LOW ? "ok" : "warn";
        plate(out, cls, texts.speedNet.replace("%s", mbps(texts, n)), speedScale(texts, n));
        speed.line("ya", cls, mbps(texts, n) + " · " + speedScale(texts, n));
      }
      speed.end("ya", true);
    });
  });
}

// With fetch only (else no test): the line on the main screen, the links under the keys, the button of Yandex shown.
// The buttons of the services stay hidden till speedsrv.ts runs them.
export function setupSpeed(page: Page, api: Api, lock: Lock): Speed {
  const doc = page.doc;
  const speed = createSpeed(page, lock);
  byId(doc, "rspeed").hidden = false;
  for (const key of KEYS) {
    const link = SPEED[key].link;
    if (link) byId(doc, link).hidden = false;
  }
  byId(doc, SPEED.ya.button).hidden = false;
  setupBack(doc);
  setupYandex(page, api, lock, speed);
  return speed;
}
