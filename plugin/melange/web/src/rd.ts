// The test of Real-Debrid (#rdspeed) of "Internet speed": Yandex Internetometer first, then the servers of
// Real-Debrid one by one in the order of the page (speed.ts runs them: one test at a time). The answer: the range of
// those loading, the server of the account marked (with the key of the field #rd). The common part is speedtest.ts;
// the entry is speedsrv.ts.

import type { Api, CdnSpeed } from "./api";
import { byId, CLS, ID, make, type Page, SPEED } from "./dom";
import { mbps, plate, type Speed, speedScale } from "./speed";
import { createTest, curMark, doneRow, type Names, netLine, offline, SRV_LOW, typedKey, weakNet } from "./speedtest";

export function setupRealDebrid(page: Page, api: Api, speed: Speed, names: Names): void {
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
        ? speed.askQuiet(api.rdCur(key)).then((data) => {
            if (run === runs && data !== null) cur = data.cur;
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
