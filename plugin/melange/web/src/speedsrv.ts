// The tests of TorBox (#tbspeed) and Real-Debrid (#rdspeed) of "Internet speed": Yandex Internetometer first, then the
// servers of the service one by one (speed.ts runs them: one test at a time). While it goes, a list under the button:
// Yandex, the servers done, the one going. Then the answer above the button. TorBox: the fastest server, the one of the
// account, "Choose this server" (with the key of the field #tb), the others, "Check all servers" (those not measured,
// no Yandex again). Real-Debrid: the range of its three servers in the order of the page, the one of the account marked
// (with the key of the field #rd).

import type { Api, CdnSpeed, Result } from "./api";
import { byId, CLS, ID, make, type Page, screenTitle, SPEED, trimmed } from "./dom";
import { failureText, pluralForm, type Texts } from "./i18n";
import type { Lock } from "./lock";
import { mbps, NET_LOW, plate, type Speed, speedScale } from "./speed";
import { show } from "./ui";

// A server measured: its id and the answer of cdn_speed.
type Done = CdnSpeed & { id: string };
type Service = "tb" | "rd";
// The speed of the server below it: a warning (its dot, its scale).
const SRV_LOW = 10;

// #init.speed (mel_cgi_speed_init): rd - [[id, name]...] in the order of the test, tb - region => name; win is the
// window of speed.ts.
interface Names {
  rd: [string, string][];
  tb: Record<string, string>;
}

function parseSpeedNames(raw: unknown): Names {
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
function row(doc: Document, dot: string, title: string, line = "", lineCls = "", value = ""): HTMLElement {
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
function doneRow(doc: Document, texts: Texts, name: string, done: CdnSpeed, scale: boolean): HTMLElement {
  if (done.st !== "ok") return row(doc, CLS.no, name, done.st === "cut" ? texts.speedCut : texts.speedOff, CLS.no);
  const low = done.mbps < SRV_LOW;
  if (!scale) return row(doc, "none", name, "", "", mbps(texts, done.mbps));
  return row(doc, low ? "warn" : "none", name, speedScale(texts, done.mbps), low ? CLS.warn : "", mbps(texts, done.mbps));
}

// The key of a field as typed (one that can't be sent: none).
function typedKey(field: HTMLInputElement): string {
  const typed = trimmed(field.value);
  try {
    encodeURIComponent(typed);
    return typed;
  } catch (e) {
    return "";
  }
}

// The mark of the server of the account after its name (id the one of cur), else "".
function curMark(texts: Texts, id: string, cur: string): string {
  return id === cur ? " " + texts.speedCurMark : "";
}

// By speed, those not loading last (in the order they came).
const bySpeed = (list: Done[]): Done[] => list.slice().sort((a, b) => Number(b.st === "ok") - Number(a.st === "ok") || b.mbps - a.mbps);

// A test of a service: the list under the button while it goes (Yandex, the servers done, the one going) and its
// requests - each null when the test stops: a 403 or no answer of the Dune (speed.ask); the rows done stay, the one
// going is gone.
function createTest(page: Page, speed: Speed, key: Service, name: (id: string) => string, order: (list: Done[]) => Done[], scale: boolean) {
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
function weakNet(texts: Texts, out: HTMLElement, ya: CdnSpeed | null): void {
  if (ya && ya.st === "ok" && ya.mbps < NET_LOW) plate(out, "warn", texts.speedNet.replace("%s", mbps(texts, ya.mbps)));
}
function netLine(texts: Texts, out: HTMLElement, ya: CdnSpeed | null): void {
  if (ya && ya.st === "ok" && ya.mbps >= NET_LOW) out.appendChild(make(out.ownerDocument, "p", CLS.hint, texts.speedNetOf.replace("%s", mbps(texts, ya.mbps))));
}
// No connection at all: Yandex and every server of the service not responding.
const offline = (ya: CdnSpeed | null, done: { st: string }[]): boolean => !!ya && ya.st === "off" && done.every((x) => x.st === "off");

function setupTorBox(page: Page, api: Api, lock: Lock, speed: Speed, names: Names): void {
  const { doc, texts } = page;
  const out = byId(doc, SPEED.tb.out),
    button = byId<HTMLButtonElement>(doc, SPEED.tb.button),
    field = byId<HTMLInputElement>(doc, ID.tbKey);
  const name = (id: string) => names.tb[id] || id.toUpperCase();
  // Of the last test: the servers of the list, the one of the account, the state of the key, a server chosen; the answer
  // of Yandex is test.state.ya.
  let srv: { id: string; def: boolean }[] = [],
    cur = "",
    keyState: "none" | "ok" | "err" = "none",
    chosen = false;
  const test = createTest(page, speed, "tb", (id) => name(id) + curMark(texts, id, cur), bySpeed, true);
  // Yandex of the last test as answered (null: none; once test.yandex returned, state.ya is not "run").
  const yaNow = (): CdnSpeed | null => (test.state.ya === "run" ? null : test.state.ya);

  // The answer is an error (net: with what Yandex adds).
  function error(text: string, net: boolean): void {
    const ya = yaNow();
    test.clear();
    if (net) weakNet(texts, out, ya);
    plate(out, "err", text);
    if (net) netLine(texts, out, ya);
    speed.line("tb", CLS.no, text);
  }
  // The answer of the servers measured (open: "Other servers" open, as it was).
  function answer(open = false): void {
    const done = test.state.done,
      ok = bySpeed(done).filter((x) => x.st === "ok"),
      ya = yaNow();
    const best = ok[0];
    if (offline(ya, done)) return error(texts.speedOffline, false);
    if (!best) return error(texts.speedTbCut, true);
    test.clear();
    weakNet(texts, out, ya);
    out.appendChild(make(doc, "p", CLS.label, texts.speedFastest));
    const top = out.appendChild(make(doc, "div", CLS.list));
    const dot = best.mbps >= SRV_LOW ? "ok" : "warn";
    top.appendChild(row(doc, dot, name(best.id) + curMark(texts, best.id, cur), speedScale(texts, best.mbps), "", mbps(texts, best.mbps)));
    const now = cur !== best.id ? done.find((x) => x.id === cur) : undefined;
    if (now) top.appendChild(doneRow(doc, texts, texts.speedCurrent.replace("%s", () => name(now.id)), now, false));
    if (chosen) show(out.appendChild(make(doc, "div", CLS.result)), "ok", [texts.speedChanged]);
    else if (keyState === "none") {
      const hint = out.appendChild(make(doc, "p", CLS.hint, texts.speedNoKey + " ")),
        link = hint.appendChild(make(doc, "a", "", texts.speedEnterKey));
      // Not .href = "…": the inline script would read as a link of the page (melange_cgiform_test.sh lists them).
      link.setAttribute("href", "#src");
    } else if (cur !== best.id) choose(best.id);
    const rest = bySpeed(done).filter((x) => x !== best);
    if (rest.length) {
      const more = out.appendChild(make(doc, "details", CLS.others)),
        list = make(doc, "div", CLS.list);
      more.open = open;
      more.appendChild(make(doc, "summary", "", texts.speedOthers.replace("%d", String(rest.length))));
      for (const x of rest) list.appendChild(doneRow(doc, texts, name(x.id) + curMark(texts, x.id, cur), x, true));
      more.appendChild(list);
    }
    const left = srv.filter((s) => !done.some((x) => x.id === s.id)).map((s) => s.id);
    if (left.length) {
      const hint = out.appendChild(make(doc, "p", CLS.hint)),
        all = hint.appendChild(make(doc, "button", CLS.link, texts.speedAll));
      all.type = "button";
      hint.appendChild(doc.createTextNode(" " + texts.speedAllTime));
      speed.hold(all);
      all.addEventListener("click", () => checkAll(left));
    }
    netLine(texts, out, ya);
    speed.line("tb", dot, name(best.id) + " · " + mbps(texts, best.mbps));
  }
  // "Choose this server" (id: the fastest one) and the box of its error under it.
  function choose(id: string): void {
    const pick = out.appendChild(make(doc, "button", CLS.button, texts.speedChoose)),
      result = out.appendChild(make(doc, "div", CLS.result));
    pick.type = "button";
    speed.hold(pick);
    pick.addEventListener("click", () => {
      if (!lock.free(pick)) return;
      lock.run(pick, true);
      pick.textContent = texts.speedSaving;
      result.textContent = "";
      void speed.request(api.tbCdnSet(typedKey(field), id)).then((saved) => {
        lock.run(pick, false);
        pick.textContent = texts.speedChoose;
        if (lock.expired()) return;
        if (saved.kind !== "data") return show(result, "err", [failureText(texts, saved)]);
        const open = !!out.querySelector<HTMLDetailsElement>("details")?.open;
        if (saved.data.ok) {
          cur = id;
          chosen = true;
          return answer(open);
        }
        // The field emptied or changed since the test: as with no key.
        if (saved.data.bad === "key") {
          [keyState, cur] = ["none", ""];
          return answer(open);
        }
        // In brackets only a code to look up: HTTP, of TorBox, curl N; none, a region gone (bad id), bad_answer - without.
        const code = saved.data.err;
        if (code === "list") return show(result, "err", [texts.speedTbNoList]);
        show(result, "err", [code && code !== "bad_answer" ? texts.speedSetErr.replace("%s", () => code) : texts.speedSetFail]);
      });
    });
  }
  // The servers not measured yet, no Yandex again; the answer of all of them.
  function checkAll(left: string[]): void {
    const one = pluralForm(doc.documentElement.lang, left.length) === "one";
    void speed.run("tb", async () => {
      chosen = false;
      test.reset(test.state.done.slice(), false);
      if (!(await test.servers(api, left))) return true;
      answer();
      return true;
    }, (one ? texts.speedTbAllOne : texts.speedTbAll).replace("%d", String(left.length)));
  }

  button.hidden = false;
  button.addEventListener("click", () => {
    void speed.run("tb", async () => {
      chosen = false;
      [srv, cur, keyState] = [[], "", "none"];
      test.reset([], true);
      speed.progress("tb", 0, 0, false);
      const list = await test.ask(api.tbServers(typedKey(field)));
      if (!list) return true;
      // The default set in the order of the list, the one of the account last when not of it; none of the set: the
      // whole list (as "Check all servers"; the one of the account in it).
      let ids = list.ok ? list.srv.filter((s) => s.def).map((s) => s.id) : [];
      if (list.ok && !ids.length) ids = list.srv.map((s) => s.id);
      if (list.ok && list.cur && ids.indexOf(list.cur) < 0) ids.push(list.cur);
      if (list.ok) [srv, cur, keyState] = [list.srv, list.cur, list.key];
      if (!(await test.yandex(api, ids.length + 1))) return true;
      if (!list.ok) {
        if (offline(yaNow(), [list])) error(texts.speedOffline, false);
        else error(texts.speedTbNoList, true);
        return true;
      }
      if (!(await test.servers(api, ids))) return true;
      answer();
      return true;
    });
  });
}

function setupRealDebrid(page: Page, api: Api, speed: Speed, names: Names): void {
  const { doc, texts } = page;
  const out = byId(doc, SPEED.rd.out),
    button = byId<HTMLButtonElement>(doc, SPEED.rd.button),
    field = byId<HTMLInputElement>(doc, ID.rdKey);
  const ids = names.rd.map(([id]) => id),
    name = (id: string) => (names.rd.find(([x]) => x === id) || [id, id])[1];
  // The server of the account (rd_cur of the last test; "" none) and the tests so far: the answer of an old one is dropped.
  let cur = "",
    runs = 0;
  const marked = (id: string) => name(id) + curMark(texts, id, cur);
  const test = createTest(page, speed, "rd", marked, (list) => list, false);

  // The answer: the range of those loading (by the slowest: green from 10 Mbps); some not loading - a yellow plate, none -
  // red; the servers in the order of the page.
  function answer(ya: CdnSpeed): void {
    const done = test.state.done,
      live = done.filter((x) => x.st === "ok").map((x) => x.mbps);
    test.clear();
    if (offline(ya, done)) {
      plate(out, "err", texts.speedOffline);
      return speed.line("rd", CLS.no, texts.speedOffline);
    }
    weakNet(texts, out, ya);
    const lo = Math.min(...live),
      hi = Math.max(...live),
      range = lo === hi ? mbps(texts, lo) : lo + "–" + mbps(texts, hi),
      bad = done.length - live.length;
    let cls: "ok" | "warn" | "err" = lo >= SRV_LOW ? "ok" : "warn",
      text = range;
    if (!live.length) plate(out, (cls = "err"), (text = texts.speedRdCut));
    else if (bad) {
      cls = "warn";
      const part = bad === 1 ? texts.speedRdPartOne : texts.speedRdPart;
      plate(out, cls, part.replace("%d", String(bad)).replace("%d", String(done.length)), texts.speedRange.replace("%s", range));
    } else plate(out, cls, texts.speedRange.replace("%s", range), speedScale(texts, lo));
    const list = out.appendChild(make(doc, "div", CLS.list + " " + CLS.gap));
    for (const x of done) list.appendChild(doneRow(doc, texts, marked(x.id), x, false));
    netLine(texts, out, ya);
    speed.line("rd", cls === "err" ? CLS.no : cls, text);
  }

  button.hidden = false;
  button.addEventListener("click", () => {
    void speed.run("rd", async () => {
      const run = ++runs,
        key = typedKey(field);
      cur = "";
      test.reset([], true);
      // With a key: the server of the account along with Yandex (marked from the next row drawn); an error - no mark.
      const asked = key
        ? api.rdCur(key).then((data) => {
            if (run === runs && data.kind === "data") cur = data.data.cur;
          })
        : null;
      const ya = await test.yandex(api, ids.length + 1);
      if (!ya || !(await test.servers(api, ids))) return true;
      await asked;
      answer(ya);
      return true;
    });
  });
}

// The tests of the services, after setupSpeed (with fetch only); raw: #init.speed.
export function setupSpeedServices(page: Page, api: Api, lock: Lock, speed: Speed, raw: unknown): void {
  const names = parseSpeedNames(raw);
  setupTorBox(page, api, lock, speed, names);
  setupRealDebrid(page, api, speed, names);
}
