// The common part of the tests of TorBox (tb.ts) and Real-Debrid (rd.ts) of "Internet speed": the names in
// #init.speed, the rows of the list while a test goes and of its answer, the requests of a test one by one (each
// null when it stops: a 403 or no answer of the Dune).

import type { Api, CdnSpeed, Result } from "./api";
import { byId, CLS, make, type Page, screenTitle, SPEED, trimmed } from "./dom";
import type { Texts } from "./i18n";
import { mbps, NET_LOW, plate, type Speed, speedScale } from "./speed";

// A server measured: its id and the answer of cdn_speed.
export type Done = CdnSpeed & { id: string };
export type Service = "tb" | "rd";
// The speed of the server below it: a warning (its dot, its scale).
export const SRV_LOW = 10;

// #init.speed (mel_cgi_speed_init): rd - [[id, name]...] in the order of the test, tb - region => name; win is
// parsed by speedWindow in speed.ts.
export interface Names {
  rd: [string, string][];
  tb: Record<string, string>;
}

export function parseSpeedNames(raw: unknown): Names {
  const names: Names = { rd: [], tb: {} };
  if (typeof raw !== "object" || raw === null) return names;
  const { rd, tb } = raw as { rd?: unknown; tb?: unknown };
  if (Array.isArray(rd))
    for (const x of rd) if (Array.isArray(x) && typeof x[0] === "string" && typeof x[1] === "string") names.rd.push([x[0], x[1]]);
  if (typeof tb === "object" && tb !== null)
    for (const [id, name] of Object.entries(tb)) if (typeof name === "string") names.tb[id] = name;
  return names;
}

// A row of a list: the dot, the title, the line under it (its class), the value on the right (none: "").
export function row(doc: Document, dot: string, title: string, line = "", lineCls = "", value = ""): HTMLElement {
  const el = make(doc, "div", CLS.row),
    text = make(doc, "span", CLS.rowText);
  el.appendChild(make(doc, "span", CLS.dot + " " + dot));
  text.appendChild(make(doc, "span", CLS.cardTitle, title));
  if (line) text.appendChild(make(doc, "span", CLS.value + (lineCls ? " " + lineCls : ""), line));
  el.appendChild(text);
  if (value) el.appendChild(make(doc, "span", CLS.rowValue, value));
  return el;
}

// A server done: not loading, not responding - red; else its speed, with scale the line of what it is enough for
// (yellow with the dot below 10 Mbps; TorBox), without - none (Real-Debrid).
export function doneRow(doc: Document, texts: Texts, name: string, done: CdnSpeed, scale: boolean): HTMLElement {
  if (done.st !== "ok") return row(doc, CLS.no, name, done.st === "cut" ? texts.speedCut : texts.speedOff, CLS.no);
  const low = done.mbps < SRV_LOW;
  if (!scale) return row(doc, "none", name, "", "", mbps(texts, done.mbps));
  return row(doc, low ? "warn" : "none", name, speedScale(texts, done.mbps), low ? CLS.warn : "", mbps(texts, done.mbps));
}

// The key of a field as typed (one that can't be sent: none).
export function typedKey(field: HTMLInputElement): string {
  const typed = trimmed(field.value);
  try {
    encodeURIComponent(typed);
    return typed;
  } catch (e) {
    return "";
  }
}

// The mark of the server of the account after its name (id the one of cur), else "".
export function curMark(texts: Texts, id: string, cur: string): string {
  return id === cur ? " " + texts.speedCurMark : "";
}

// By speed, those not loading last (in the order they came).
export const bySpeed = (list: Done[]): Done[] => list.slice().sort((a, b) => Number(b.st === "ok") - Number(a.st === "ok") || b.mbps - a.mbps);

// A test of a service: the list under the button while it goes (Yandex, the servers done, the one going) and its
// requests - each null when the test stops: a 403 or no answer of the Dune (speed.ask); the rows done stay, the one
// going is gone.
export function createTest(page: Page, speed: Speed, key: Service, name: (id: string) => string, order: (list: Done[]) => Done[], scale: boolean) {
  const { doc, texts } = page;
  const out = byId(doc, SPEED[key].out),
    list = make(doc, "div", CLS.list + " " + CLS.runList);
  list.hidden = true;
  byId(doc, SPEED[key].left).after(list);
  // ya: the row of Yandex (null: none, "run": going); done: the servers measured; going: the one going now.
  const state = { ya: null as CdnSpeed | "run" | null, done: [] as Done[], going: "" };
  function draw(): void {
    list.textContent = "";
    // Yandex: "Internet speed" / "Yandex Internetometer" (the titles of their screens) / its speed.
    const ya = state.ya,
      net = screenTitle(doc, "speed");
    if (ya === "run") list.appendChild(row(doc, "none", net, texts.speedChecking, "", "…"));
    else if (ya && ya.st === "ok") list.appendChild(row(doc, "none", net, screenTitle(doc, SPEED.ya.screen), "", mbps(texts, ya.mbps)));
    else if (ya) list.appendChild(doneRow(doc, texts, net, ya, false));
    for (const done of order(state.done)) list.appendChild(doneRow(doc, texts, name(done.id), done, scale));
    if (state.going) list.appendChild(row(doc, "none", name(state.going), texts.speedChecking, "", "…"));
  }
  async function ask<T>(request: Promise<Result<T>>): Promise<T | null> {
    const data = await speed.ask(key, request);
    if (data === null) {
      state.going = "";
      if (state.ya === "run") state.ya = null;
      draw();
    }
    return data;
  }
  return {
    state: state,
    ask: ask,
    // A new test: its list empty and shown.
    reset(done: Done[], ya: boolean): void {
      state.done = done;
      state.ya = ya ? "run" : null;
      state.going = "";
      list.hidden = false;
      draw();
    },
    // Yandex: its answer, null - stopped.
    async yandex(api: Api, total: number): Promise<CdnSpeed | null> {
      speed.progress(key, 0, total, false);
      state.ya = "run";
      draw();
      const ya = await ask(api.cdnSpeed("ya"));
      if (ya) state.ya = ya;
      draw();
      return ya;
    },
    // The servers ids in turn: false - stopped.
    async servers(api: Api, ids: string[]): Promise<boolean> {
      for (let i = 0; i < ids.length; i++) {
        speed.progress(key, i, ids.length, true);
        state.going = ids[i]!;
        draw();
        const done = await ask(api.cdnSpeed(key, ids[i]));
        if (!done) return false;
        state.done.push({ id: ids[i]!, st: done.st, mbps: done.mbps });
        state.going = "";
      }
      draw();
      return true;
    },
    // Before the answer: the list gone, out empty for it.
    clear(): void {
      list.hidden = true;
      out.textContent = "";
    },
  };
}

// What Yandex adds to the answer of a service: below 25 Mbps a yellow plate on top, else a grey line at the end; none if
// it did not load.
export function weakNet(texts: Texts, out: HTMLElement, ya: CdnSpeed | null): void {
  if (ya && ya.st === "ok" && ya.mbps < NET_LOW) plate(out, "warn", texts.speedNet.replace("%s", mbps(texts, ya.mbps)));
}
export function netLine(texts: Texts, out: HTMLElement, ya: CdnSpeed | null): void {
  if (ya && ya.st === "ok" && ya.mbps >= NET_LOW) out.appendChild(make(out.ownerDocument, "p", CLS.hint, texts.speedNetOf.replace("%s", mbps(texts, ya.mbps))));
}
// No connection at all: Yandex and every server of the service not responding.
export const offline = (ya: CdnSpeed | null, done: { st: string }[]): boolean => !!ya && ya.st === "off" && done.every((x) => x.st === "off");
