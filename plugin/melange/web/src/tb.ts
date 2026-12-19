// The test of TorBox (#tbspeed) of "Internet speed": Yandex Internetometer first, then the servers of TorBox one by
// one (speed.ts runs them: one test at a time). The answer above the button: the fastest server, the one of the
// account, "Choose this server" (with the key of the field #tb), the others, "Check all servers" (those not measured,
// no Yandex again). The common part is speedtest.ts; the entry is speedsrv.ts.

import type { Api, CdnSpeed } from "./api";
import { byId, CLS, ID, make, type Page, SPEED } from "./dom";
import { pluralForm, failureText } from "./i18n";
import type { Lock } from "./lock";
import { mbps, plate, type Speed, speedScale } from "./speed";
import { bySpeed, createTest, curMark, doneRow, type Names, netLine, offline, row, SRV_LOW, typedKey, weakNet } from "./speedtest";
import { show } from "./ui";

export function setupTorBox(page: Page, api: Api, lock: Lock, speed: Speed, names: Names): void {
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
      const ya = yaNow();
      test.reset(test.state.done.slice(), false);
      if (!(await test.servers(api, left))) return true;
      // Yandex of the test before: not asked again here, its answer stays.
      test.state.ya = ya;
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
