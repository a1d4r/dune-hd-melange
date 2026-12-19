// The tests of TorBox and Real-Debrid (speedsrv.ts): the order of the requests, the list while it goes, the answer
// (the fastest, the current one, "Choose this server", the others, "Check all servers"), Real-Debrid and its plate, a
// 403 or no answer of the Dune in the middle, the buttons that reload the page held while a test goes.

import { afterEach, describe, expect, test } from "bun:test";
import { CLS, EDITOR, ID, SPEED } from "../src/dom";
import { cleanup, json, later, NET, open, type Page, setGlobal, TOKEN } from "./harness";

afterEach(cleanup);

const speed = (st: string, mbps: number) => json({ ok: true, st: st, mbps: mbps });
const servers = (cur: string, key = "ok") =>
  json({ ok: true, srv: [{ id: "ceur", def: true }, { id: "nord", def: true }, { id: "wnam", def: false }, { id: "japn", def: false }], cur: cur, key: key });
// a=rd_cur: the server of Real-Debrid of the account ("" none).
const rdCur = (cur: string) => json({ ok: true, cur: cur, key: "ok" });
const calls = (page: Page) => page.calls.map((call) => [call.url.replace(TOKEN + "&a=", "").replace("&ajax=1", ""), call.body]);
// The rows of a box: [dot, title, line, value].
const rows = (box: Element) =>
  Array.from(box.querySelectorAll("." + CLS.row), (row) => [
    row.querySelector("." + CLS.dot)!.className.replace("dot ", ""),
    row.querySelector("." + CLS.cardTitle)!.textContent,
    row.querySelector("." + CLS.value)?.textContent ?? "",
    row.querySelector("." + CLS.rowValue)?.textContent ?? "",
  ]);
const plates = (box: Element) => Array.from(box.querySelectorAll("." + CLS.state), (p) => [p.className, p.querySelector("b")!.textContent]);
const last = <T>(list: T[]): T => list[list.length - 1]!;
const mb = (page: Page, n: number) => page.init.i18n.speedMbps.replace("%d", String(n));
const tick = () => new Promise((r) => setTimeout(r, 0));
// The test of TorBox measured (Yandex 303; ceur 159 the fastest, nord 74, wnam 22 the current one): its answer box.
async function measured(page: Page): Promise<HTMLElement> {
  page.replies.push(servers("wnam"), speed("ok", 303), speed("ok", 159), speed("ok", 74), speed("ok", 22));
  await page.click(SPEED.tb.button);
  await tick();
  return page.el(SPEED.tb.out);
}
// The list while a test goes, the box of the fastest, Check all servers, the list of Real-Debrid, a hint, a result.
const RUN = "." + CLS.list + "." + CLS.runList,
  TOP = "." + CLS.label + " + ." + CLS.list,
  ALL = "button." + CLS.link,
  RD_LIST = "." + CLS.list + "." + CLS.gap,
  HINT = "p." + CLS.hint,
  RES = "." + CLS.result;
// The name of a region of TorBox, of a server of Real-Debrid (#init.speed of the fixture), the title of a screen.
const region = (page: Page, id: string) => (page.init.speed as { tb: Record<string, string> }).tb[id]!;
const rdName = (page: Page, id: string) => (page.init.speed as { rd: [string, string][] }).rd.find(([x]) => x === id)![1];
const title = (page: Page, id: string) => page.el(id).querySelector("h2")!.textContent;

describe("TorBox", () => {
  test("tb_servers with the key of the field, Yandex, the default set and the current one last; the answer", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    const y = later();
    page.replies.push(servers("wnam"), y.reply);
    await page.click(SPEED.tb.button);
    // Yandex going: Checking with no count, (3 + 1) x 6 s, its row.
    expect([page.el(SPEED.tb.button).textContent, page.el(SPEED.tb.left).textContent]).toEqual([t.speedChecking, t.speedLeft.replace("%d", "24")]);
    const list = page.el(SPEED.tb.screen).querySelector<HTMLElement>(RUN)!;
    expect(rows(list)).toEqual([["none", title(page, "speed"), t.speedChecking, "…"]]);
    const s1 = later();
    page.replies.push(s1.reply);
    y.resolve(speed("ok", 303));
    await tick();
    expect(page.el(SPEED.tb.button).textContent).toBe(t.speedCheckingOf.replace("%d", "1").replace("%d", "3"));
    page.replies.push(speed("ok", 74), speed("ok", 22));
    s1.resolve(speed("ok", 159));
    await tick();
    expect(calls(page)).toEqual([
      ["tb_servers", "key=tbtest-0000000000000000001"],
      ["cdn_speed", "s=ya"],
      ["cdn_speed", "s=tb&n=ceur"],
      ["cdn_speed", "s=tb&n=nord"],
      ["cdn_speed", "s=tb&n=wnam"],
    ]);
    const out = page.el(SPEED.tb.out);
    const top = out.querySelector(TOP)!;
    expect(rows(top)).toEqual([
      ["ok", region(page, "ceur"), t.speedRemux, mb(page, 159)],
      ["none", t.speedCurrent.replace("%s", region(page, "wnam")), "", mb(page, 22)],
    ]);
    expect(out.querySelector("." + CLS.button)!.textContent).toBe(t.speedChoose);
    expect(out.querySelector("summary")!.textContent).toBe(t.speedOthers.replace("%d", "2"));
    expect(rows(out.querySelector("details")!)[1]).toEqual(["none", region(page, "wnam") + " " + t.speedCurMark, t.speedHd, mb(page, 22)]);
    expect(out.querySelector(ALL)!.textContent).toBe(t.speedAll);
    expect(out.lastElementChild!.textContent).toBe(t.speedNetOf.replace("%s", mb(page, 303)));
    expect([page.el("dtbspeed").className, page.el("vtbspeed").textContent]).toEqual(["dot ok", region(page, "ceur") + " · " + mb(page, 159)]);
    expect([list.hidden, page.el(SPEED.tb.button).textContent]).toEqual([true, t.speedAgain]);

    // Choose: Saving, then Server changed, the mark on the fastest.
    const set = later();
    page.replies.push(set.reply);
    const pick = out.querySelector<HTMLButtonElement>("." + CLS.button)!;
    pick.click();
    await tick();
    expect([pick.textContent, pick.disabled]).toEqual([t.speedSaving, true]);
    set.resolve(json({ ok: true, err: "" }));
    await tick();
    expect(last(calls(page))).toEqual(["tb_cdn_set", "key=tbtest-0000000000000000001&n=ceur"]);
    expect(rows(out.querySelector(TOP)!)).toEqual([["ok", region(page, "ceur") + " " + t.speedCurMark, t.speedRemux, mb(page, 159)]]);
    expect(out.querySelector(RES + " .ok")!.textContent).toBe(t.speedChanged);

    // Check all servers: the one left only, no Yandex, its phrase; then no link.
    page.replies.push(speed("cut", 0));
    out.querySelector<HTMLButtonElement>(ALL)!.click();
    await tick();
    expect(last(calls(page))).toEqual(["cdn_speed", "s=tb&n=japn"]);
    expect([out.querySelector("summary")!.textContent, out.querySelector(ALL)]).toEqual([t.speedOthers.replace("%d", "3"), null]);
    expect(last(rows(out.querySelector("details")!))).toEqual([CLS.no, region(page, "japn"), t.speedCut, ""]);
  });

  test("Check all servers: Yandex of the test stays in the answer (grey line from 25, yellow plate below)", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    page.replies.push(
      json({ ok: true, srv: [{ id: "ceur", def: true }, { id: "wnam", def: false }], cur: "ceur", key: "ok" }),
      speed("ok", 303),
      speed("ok", 159),
    );
    await page.click(SPEED.tb.button);
    await tick();
    const out = page.el(SPEED.tb.out);
    page.replies.push(speed("ok", 74));
    out.querySelector<HTMLButtonElement>(ALL)!.click();
    await tick();
    expect([plates(out), out.lastElementChild!.textContent]).toEqual([[], t.speedNetOf.replace("%s", mb(page, 303))]);
    // Below 25: the yellow plate too.
    page.replies.push(
      json({ ok: true, srv: [{ id: "ceur", def: true }, { id: "wnam", def: false }], cur: "ceur", key: "ok" }),
      speed("ok", 14),
      speed("ok", 159),
    );
    await page.click(SPEED.tb.button);
    await tick();
    page.replies.push(speed("ok", 74));
    out.querySelector<HTMLButtonElement>(ALL)!.click();
    await tick();
    expect(plates(out)).toEqual([["state warn", t.speedNet.replace("%s", mb(page, 14))]]);
  });

  test("no key: the hint with the link to #src instead of the button; a region gone (bad id): not loading, the test goes on", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    page.type(ID.tbKey, "");
    page.replies.push(servers("", "none"), speed("ok", 14), json({ ok: false, bad: "id" }), speed("ok", 9));
    await page.click(SPEED.tb.button);
    await tick();
    const out = page.el(SPEED.tb.out);
    expect(calls(page)[0]).toEqual(["tb_servers", "key="]);
    expect(plates(out)[0]).toEqual(["state warn", t.speedNet.replace("%s", mb(page, 14))]);
    expect(rows(out.querySelector(TOP)!)).toEqual([["warn", region(page, "nord"), t.speedLow, mb(page, 9)]]);
    expect([out.querySelector("." + CLS.button), out.querySelector(HINT + " a")!.getAttribute("href")]).toEqual([null, "#src"]);
    expect(rows(out.querySelector("details")!)).toEqual([[CLS.no, region(page, "ceur"), t.speedCut, ""]]);
  });

  test("no list, Yandex fine: TorBox not responding with the line of Yandex; all off: no internet connection", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    page.replies.push(json({ ok: false, st: "cut" }), speed("ok", 303));
    await page.click(SPEED.tb.button);
    await tick();
    const out = page.el(SPEED.tb.out);
    expect([plates(out), out.querySelector(HINT)!.textContent]).toEqual([[["state err", t.speedTbNoList]], t.speedNetOf.replace("%s", mb(page, 303))]);
    page.replies.push(json({ ok: false, st: "off" }), speed("off", 0));
    await page.click(SPEED.tb.button);
    await tick();
    expect([plates(out), page.el("vtbspeed").textContent]).toEqual([[["state err", t.speedOffline]], t.speedOffline]);
  });

  test("a 403 in the middle: the servers done stay, the one going gone, the button as before (disabled)", async () => {
    const page = open("filled");
    const label = page.el(SPEED.tb.button).textContent;
    page.replies.push(servers("nord"), speed("ok", 303), speed("ok", 159), { text: "403", status: 403 });
    await page.click(SPEED.tb.button);
    await tick();
    const list = page.el(SPEED.tb.screen).querySelector<HTMLElement>(RUN)!;
    expect(rows(list).map((row) => row[1])).toEqual([title(page, "speed"), region(page, "ceur")]);
    expect([list.hidden, page.el(SPEED.tb.button).textContent, page.el<HTMLButtonElement>(SPEED.tb.button).disabled, page.el(SPEED.tb.left).hidden]).toEqual([
      false,
      label,
      true,
      true,
    ]);
  });

  test("no server of the default set in the answer: the whole list measured, the count by it", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    page.replies.push(json({ ok: true, srv: ["ceur", "nord", "wnam"].map((id) => ({ id: id, def: false })), cur: "", key: "ok" }));
    const y = later();
    page.replies.push(y.reply);
    await page.click(SPEED.tb.button);
    expect(page.el(SPEED.tb.left).textContent).toBe(t.speedLeft.replace("%d", "24"));
    const s1 = later();
    page.replies.push(s1.reply);
    y.resolve(speed("ok", 303));
    await tick();
    expect(page.el(SPEED.tb.button).textContent).toBe(t.speedCheckingOf.replace("%d", "1").replace("%d", "3"));
    page.replies.push(speed("ok", 74), speed("ok", 22));
    s1.resolve(speed("ok", 159));
    await tick();
    expect(calls(page).slice(2).map((call) => call[1])).toEqual(["s=tb&n=ceur", "s=tb&n=nord", "s=tb&n=wnam"]);
    const out = page.el(SPEED.tb.out);
    expect(rows(out.querySelector(TOP)!)[0]![1]).toBe(region(page, "ceur"));
    expect(out.querySelector(ALL)).toBeNull();
  });

  test("the line of the test on #speed while it goes: Checking: i of N, no dot", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    const s2 = later();
    page.replies.push(servers("wnam"), speed("ok", 303), speed("ok", 159), s2.reply);
    await page.click(SPEED.tb.button);
    await tick();
    expect([page.el("dtbspeed").className, page.el("vtbspeed").textContent]).toEqual(["dot none", t.speedCheckingOf.replace("%d", "2").replace("%d", "3")]);
  });

  test("Choose going: Check all servers, Check again, Yandex and Real-Debrid disabled, no request of theirs (one request to the Dune at a time); the answer then right", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    const out = await measured(page);
    const buttons = [out.querySelector<HTMLButtonElement>(ALL)!, ...(["tb", "ya", "rd"] as const).map((key) => page.el<HTMLButtonElement>(SPEED[key].button))];
    const set = later();
    page.replies.push(set.reply);
    out.querySelector<HTMLButtonElement>("." + CLS.button)!.click();
    await tick();
    expect(buttons.map((b) => b.disabled)).toEqual([true, true, true, true]);
    const made = page.calls.length;
    for (const b of buttons) b.click();
    await tick();
    expect(page.calls.length).toBe(made);
    set.resolve(json({ ok: true, err: "" }));
    await tick();
    expect(rows(out.querySelector(TOP)!)).toEqual([["ok", region(page, "ceur") + " " + t.speedCurMark, t.speedRemux, mb(page, 159)]]);
    expect([out.querySelector(RES + " .ok")!.textContent, out.querySelector("." + CLS.button)]).toEqual([t.speedChanged, null]);
    expect([out.querySelector<HTMLButtonElement>(ALL)!, ...buttons.slice(1)].map((b) => b.disabled)).toEqual([false, false, false, false]);
  });

  test("Choose this server disabled while another test goes (Yandex, Real-Debrid)", async () => {
    const page = open("filled");
    const pick = (await measured(page)).querySelector<HTMLButtonElement>("." + CLS.button)!;
    for (const key of ["ya", "rd"] as const) {
      const y = later();
      // Real-Debrid with the key of the fixture: rd_cur first, along with Yandex.
      if (key === "rd") page.byAction("rd_cur", rdCur(""));
      page.replies.push(y.reply);
      await page.click(SPEED[key].button);
      expect(pick.disabled).toBe(true);
      const made = page.calls.length;
      pick.click();
      await tick();
      expect(page.calls.length).toBe(made);
      y.resolve(speed("off", 0));
      if (key === "rd") page.replies.push(speed("off", 0), speed("off", 0), speed("off", 0));
      await tick();
      expect(pick.disabled).toBe(false);
    }
  });

  test("Choose: the key gone from the field (bad key) - as with no key, no Current and no mark", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    const out = await measured(page);
    page.replies.push(json({ ok: false, bad: "key" }));
    out.querySelector<HTMLButtonElement>("." + CLS.button)!.click();
    await tick();
    expect(rows(out.querySelector(TOP)!).map((row) => row[1])).toEqual([region(page, "ceur")]);
    expect(rows(out.querySelector("details")!).map((row) => row[1])).toEqual([region(page, "nord"), region(page, "wnam")]);
    expect([out.querySelector("." + CLS.button), out.querySelector(HINT + " a")!.textContent]).toEqual([null, t.speedEnterKey]);
  });

  test("Choose: an error - in brackets only a code (HTTP, of TorBox); none, a region gone, bad_answer - without; list - TorBox not responding; no answer of the Dune - the tests may go again", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    const out = await measured(page),
      pick = out.querySelector<HTMLButtonElement>("." + CLS.button)!;
    const seen: string[] = [];
    for (const answer of [json({ ok: false }), json({ ok: false, bad: "id" }), json({ ok: false, err: "bad_answer" }), json({ ok: false, err: "401" }), json({ ok: false, err: "BAD_TOKEN" }), json({ ok: false, err: "list" }), NET]) {
      page.replies.push(answer);
      pick.click();
      await tick();
      seen.push(out.querySelector(RES + " .err")!.textContent!);
      expect([pick.disabled, pick.textContent]).toEqual([false, t.speedChoose]);
    }
    expect(seen).toEqual([
      t.speedSetFail,
      t.speedSetFail,
      t.speedSetFail,
      t.speedSetErr.replace("%s", "401"),
      t.speedSetErr.replace("%s", "BAD_TOKEN"),
      t.speedTbNoList,
      t.noConnection,
    ]);
    const others = [out.querySelector<HTMLButtonElement>(ALL)!, ...(["tb", "ya", "rd"] as const).map((key) => page.el<HTMLButtonElement>(SPEED[key].button))];
    expect(others.map((b) => b.disabled)).toEqual([false, false, false, false]);
  });

  test("the key not read (key err): Choose this server there, no Current, no mark", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    page.replies.push(servers("", "err"), speed("ok", 303), speed("ok", 159), speed("ok", 74));
    await page.click(SPEED.tb.button);
    await tick();
    const out = page.el(SPEED.tb.out);
    expect(rows(out.querySelector(TOP)!).map((row) => row[1])).toEqual([region(page, "ceur")]);
    expect(out.querySelector("." + CLS.button)!.textContent).toBe(t.speedChoose);
    expect(out.textContent!.includes(t.speedCurMark)).toBe(false);
  });

  test("the fastest is the current one: its mark, no button", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    page.replies.push(servers("ceur"), speed("ok", 303), speed("ok", 159), speed("ok", 74));
    await page.click(SPEED.tb.button);
    await tick();
    const out = page.el(SPEED.tb.out);
    expect(rows(out.querySelector(TOP)!)).toEqual([["ok", region(page, "ceur") + " " + t.speedCurMark, t.speedRemux, mb(page, 159)]]);
    expect([out.querySelector("." + CLS.button), out.querySelector(RES)]).toEqual([null, null]);
  });

  test("Yandex not loading: its row red while it goes; the answer with no plate and no line of it", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    const s1 = later();
    page.replies.push(servers("nord"), speed("cut", 0), s1.reply);
    await page.click(SPEED.tb.button);
    await tick();
    const list = page.el(SPEED.tb.screen).querySelector<HTMLElement>(RUN)!;
    expect(rows(list)[0]).toEqual([CLS.no, title(page, "speed"), t.speedCut, ""]);
    page.replies.push(speed("ok", 74));
    s1.resolve(speed("ok", 159));
    await tick();
    const out = page.el(SPEED.tb.out);
    // The only hint: Check all servers.
    const hints = Array.from(out.querySelectorAll(HINT), (p) => p.textContent);
    expect([plates(out), hints, page.el("vtbspeed").textContent]).toEqual([[], [t.speedAll + " " + t.speedAllTime], region(page, "ceur") + " · " + mb(page, 159)]);
  });

  test("no server loading: TorBox servers not loading, with Yandex as in the answer (grey line from 25, yellow plate below)", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    page.replies.push(servers("nord"), speed("ok", 303), speed("cut", 0), speed("off", 0));
    await page.click(SPEED.tb.button);
    await tick();
    const out = page.el(SPEED.tb.out);
    expect([plates(out), out.querySelector(HINT)!.textContent]).toEqual([[["state err", t.speedTbCut]], t.speedNetOf.replace("%s", mb(page, 303))]);
    page.replies.push(servers("nord"), speed("ok", 14), speed("cut", 0), speed("off", 0));
    await page.click(SPEED.tb.button);
    await tick();
    expect([plates(out), out.querySelector(HINT)]).toEqual([[["state warn", t.speedNet.replace("%s", mb(page, 14))], ["state err", t.speedTbCut]], null]);
    expect([page.el("dtbspeed").className, page.el("vtbspeed").textContent]).toEqual(["dot no", t.speedTbCut]);
  });

  // The phrase of Check all servers: Russian - of 1 (21...) one form, 11 another; English - of 1 only.
  test.each([
    ["ru", 1, "speedTbAllOne"],
    ["ru", 11, "speedTbAll"],
    ["ru", 21, "speedTbAllOne"],
    ["en", 1, "speedTbAllOne"],
    ["en", 21, "speedTbAll"],
  ] as const)("Check all servers, %s, %d left: its phrase", async (lang, n, form) => {
    const page = open(lang === "en" ? "en" : "filled");
    const t = page.init.i18n;
    const left = Array.from({ length: n }, (_, i) => ({ id: "x" + i, def: false }));
    page.replies.push(json({ ok: true, srv: [{ id: "ceur", def: true }, ...left], cur: "", key: "ok" }), speed("ok", 303), speed("ok", 159));
    await page.click(SPEED.tb.button);
    await tick();
    const going = later();
    page.replies.push(going.reply);
    page.el(SPEED.tb.out).querySelector<HTMLButtonElement>(ALL)!.click();
    await tick();
    expect(page.el(SPEED.tb.phrase).textContent).toBe(t[form].replace("%d", String(n)));
  });

  test("English: the answer in the texts of en (the speed, the scale, the others, Check all servers)", async () => {
    const page = open("en");
    const en = page.init.i18n;
    const out = await measured(page),
      mbEn = (n: number) => en.speedMbps.replace("%d", String(n));
    expect(rows(out.querySelector(TOP)!)).toEqual([
      ["ok", region(page, "ceur"), en.speedRemux, mbEn(159)],
      ["none", en.speedCurrent.replace("%s", region(page, "wnam")), "", mbEn(22)],
    ]);
    expect([out.querySelector("." + CLS.label)!.textContent, out.querySelector("." + CLS.button)!.textContent, out.querySelector("summary")!.textContent]).toEqual([
      en.speedFastest,
      en.speedChoose,
      en.speedOthers.replace("%d", "2"),
    ]);
    expect(rows(out.querySelector("details")!)[1]).toEqual(["none", region(page, "wnam") + " " + en.speedCurMark, en.speedHd, mbEn(22)]);
    expect([out.querySelector(ALL)!.textContent, out.lastElementChild!.textContent]).toEqual([en.speedAll, en.speedNetOf.replace("%s", mbEn(303))]);
    expect(page.el(SPEED.tb.button).textContent).toBe(en.speedAgain);
  });

  test("a 403 in Check all servers: the servers done stay, the one going gone, the button as before (disabled), the banner", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    const label = page.el(SPEED.tb.button).textContent;
    page.replies.push(servers("nord"), speed("ok", 303), speed("ok", 159), speed("ok", 74));
    await page.click(SPEED.tb.button);
    await tick();
    page.replies.push(speed("ok", 22), { text: "403", status: 403 });
    page.el(SPEED.tb.out).querySelector<HTMLButtonElement>(ALL)!.click();
    await tick();
    const list = page.el(SPEED.tb.screen).querySelector<HTMLElement>(RUN)!;
    expect(rows(list).map((row) => row[1])).toEqual([region(page, "ceur"), region(page, "nord") + " " + t.speedCurMark, region(page, "wnam")]);
    expect([list.hidden, page.el(SPEED.tb.button).textContent, page.el<HTMLButtonElement>(SPEED.tb.button).disabled]).toEqual([false, label, true]);
    expect(page.el(ID.message).textContent).toBe(t.linkExpired);
  });
  test("no answer of the Dune in the middle: the servers done stay, the one going gone; the red plate above, the line red; Check again starts over", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    page.replies.push(servers("nord"), speed("ok", 303), speed("ok", 159), NET);
    await page.click(SPEED.tb.button);
    await tick();
    const list = page.el(SPEED.tb.screen).querySelector<HTMLElement>(RUN)!,
      out = page.el(SPEED.tb.out),
      button = page.el<HTMLButtonElement>(SPEED.tb.button);
    expect([list.hidden, rows(list).map((row) => row[1])]).toEqual([false, [title(page, "speed"), region(page, "ceur")]]);
    expect([plates(out), Boolean(out.compareDocumentPosition(list) & 4)]).toEqual([[["state err", t.noConnection]], true]);
    expect([page.el("dtbspeed").className, page.el("vtbspeed").textContent]).toEqual(["dot " + CLS.no, t.speedNoDune]);
    expect([button.textContent, button.disabled, page.el(SPEED.tb.left).hidden]).toEqual([t.speedAgain, false, true]);
    // Check again: from the start (tb_servers, the list of the new test only).
    const list2 = later();
    page.replies.push(list2.reply);
    await page.click(SPEED.tb.button);
    expect([plates(out), rows(list), last(calls(page))[0]]).toEqual([[], [["none", title(page, "speed"), t.speedChecking, "…"]], "tb_servers"]);
  });

  test("no answer of the Dune in Check all servers: the servers measured before and after stay, the red plate", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    page.replies.push(servers("nord"), speed("ok", 303), speed("ok", 159), speed("ok", 74));
    await page.click(SPEED.tb.button);
    await tick();
    page.replies.push(speed("ok", 22), NET);
    page.el(SPEED.tb.out).querySelector<HTMLButtonElement>(ALL)!.click();
    await tick();
    const list = page.el(SPEED.tb.screen).querySelector<HTMLElement>(RUN)!;
    expect([list.hidden, rows(list).map((row) => row[1])]).toEqual([false, [region(page, "ceur"), region(page, "nord") + " " + t.speedCurMark, region(page, "wnam")]]);
    expect([plates(page.el(SPEED.tb.out)), page.el("vtbspeed").textContent, page.el(SPEED.tb.button).textContent]).toEqual([
      [["state err", t.noConnection]],
      t.speedNoDune,
      t.speedAgain,
    ]);
  });

  test("no server of the default set, the one of the account in the list: the whole list measured, it marked", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    page.replies.push(
      json({ ok: true, srv: ["ceur", "nord", "wnam"].map((id) => ({ id: id, def: false })), cur: "nord", key: "ok" }),
      speed("ok", 303),
      speed("ok", 159),
      speed("ok", 74),
      speed("ok", 22),
    );
    await page.click(SPEED.tb.button);
    await tick();
    expect(calls(page).slice(2).map((call) => call[1])).toEqual(["s=tb&n=ceur", "s=tb&n=nord", "s=tb&n=wnam"]);
    expect(rows(page.el(SPEED.tb.out).querySelector("details")!).map((row) => row[1])).toEqual([region(page, "nord") + " " + t.speedCurMark, region(page, "wnam")]);
  });
});

describe("Real-Debrid", () => {
  test("Yandex, then its servers in the order of the page; the range by the slowest; one not loading: the yellow plate", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    page.byAction("rd_cur", rdCur(""));
    page.replies.push(speed("ok", 303), speed("ok", 122), speed("ok", 160), speed("ok", 263));
    await page.click(SPEED.rd.button);
    await tick();
    expect(calls(page).filter((call) => call[0] === "cdn_speed").map((call) => call[1])).toEqual(["s=ya", "s=rd&n=ams", "s=rd&n=rbx", "s=rd&n=cf"]);
    const out = page.el(SPEED.rd.out);
    const range = "122–" + mb(page, 263);
    expect(plates(out)).toEqual([["state ok", t.speedRange.replace("%s", range)]]);
    expect(rows(out.querySelector(RD_LIST)!)).toEqual([
      ["none", rdName(page, "ams"), "", mb(page, 122)],
      ["none", rdName(page, "rbx"), "", mb(page, 160)],
      ["none", rdName(page, "cf"), "", mb(page, 263)],
    ]);
    expect([page.el("drdspeed").className, page.el("vrdspeed").textContent]).toEqual(["dot ok", range]);
    page.byAction("rd_cur", rdCur(""));
    page.replies.push(speed("ok", 303), speed("cut", 0), speed("ok", 160), speed("ok", 263));
    await page.click(SPEED.rd.button);
    await tick();
    expect(plates(out)).toEqual([["state warn", t.speedRdPartOne.replace("%d", "1").replace("%d", "3")]]);
    expect(rows(out.querySelector(RD_LIST)!)[0]).toEqual([CLS.no, rdName(page, "ams"), t.speedCut, ""]);
    page.byAction("rd_cur", rdCur(""));
    page.replies.push(speed("ok", 303), speed("cut", 0), speed("off", 0), speed("cut", 0));
    await page.click(SPEED.rd.button);
    await tick();
    expect([plates(out), page.el("drdspeed").className]).toEqual([[["state err", t.speedRdCut]], "dot no"]);
  });

  test("Yandex below 25: the yellow plate on top, no grey line; one speed of all: one number, no range", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    page.byAction("rd_cur", rdCur(""));
    page.replies.push(speed("ok", 14), speed("ok", 12), speed("ok", 12), speed("ok", 12));
    await page.click(SPEED.rd.button);
    await tick();
    const out = page.el(SPEED.rd.out);
    expect(plates(out)).toEqual([
      ["state warn", t.speedNet.replace("%s", mb(page, 14))],
      ["state ok", t.speedRange.replace("%s", mb(page, 12))],
    ]);
    expect([out.querySelector(HINT), page.el("vrdspeed").textContent]).toEqual([null, mb(page, 12)]);
  });

  test("no connection (Yandex and every server not responding): No internet connection; some not loading: the line yellow", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    page.byAction("rd_cur", rdCur(""));
    page.replies.push(speed("off", 0), speed("off", 0), speed("off", 0), speed("off", 0));
    await page.click(SPEED.rd.button);
    await tick();
    const out = page.el(SPEED.rd.out);
    expect([plates(out), page.el("drdspeed").className, page.el("vrdspeed").textContent]).toEqual([[["state err", t.speedOffline]], "dot no", t.speedOffline]);
    page.byAction("rd_cur", rdCur(""));
    page.replies.push(speed("ok", 303), speed("ok", 122), speed("cut", 0), speed("ok", 263));
    await page.click(SPEED.rd.button);
    await tick();
    expect([page.el("drdspeed").className, page.el("vrdspeed").textContent]).toEqual(["dot warn", "122–" + mb(page, 263)]);
  });
  test("no answer of the Dune in the middle: the servers done stay, the one going gone; the red plate, the line red", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    page.byAction("rd_cur", rdCur(""));
    page.replies.push(speed("ok", 303), speed("ok", 122), { text: "oops", status: 500 });
    await page.click(SPEED.rd.button);
    await tick();
    const list = page.el(SPEED.rd.screen).querySelector<HTMLElement>(RUN)!;
    expect([list.hidden, rows(list).map((row) => row[1])]).toEqual([false, [title(page, "speed"), rdName(page, "ams")]]);
    expect([plates(page.el(SPEED.rd.out)), page.el("drdspeed").className, page.el("vrdspeed").textContent]).toEqual([
      [["state err", t.httpError.replace("%d", "500")]],
      "dot " + CLS.no,
      t.speedNoDune,
    ]);
    expect([page.el(SPEED.rd.button).textContent, page.el(SPEED.rd.left).hidden]).toEqual([t.speedAgain, true]);
  });

  test("the key of the field: rd_cur with it once, along with Yandex; the server of the account marked while it goes and in the answer", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    const key = page.el<HTMLInputElement>(ID.rdKey).value;
    const cf = later();
    page.byAction("rd_cur", rdCur("cf"));
    page.replies.push(speed("ok", 303), speed("ok", 122), speed("ok", 160), cf.reply);
    await page.click(SPEED.rd.button);
    await tick();
    expect(calls(page).filter((call) => call[0] === "rd_cur")).toEqual([["rd_cur", "key=" + key]]);
    expect(calls(page).filter((call) => call[0] === "cdn_speed").map((call) => call[1])).toEqual([
      "s=ya",
      "s=rd&n=ams",
      "s=rd&n=rbx",
      "s=rd&n=cf",
    ]);
    expect(calls(page).length).toBe(5);
    const marked = rdName(page, "cf") + " " + t.speedCurMark;
    expect(rows(page.el(SPEED.rd.screen).querySelector(RUN)!).map((row) => row[1])).toEqual([title(page, "speed"), rdName(page, "ams"), rdName(page, "rbx"), marked]);
    cf.resolve(speed("ok", 263));
    await tick();
    expect(rows(page.el(SPEED.rd.out).querySelector(RD_LIST)!)).toEqual([
      ["none", rdName(page, "ams"), "", mb(page, 122)],
      ["none", rdName(page, "rbx"), "", mb(page, 160)],
      ["none", marked, "", mb(page, 263)],
    ]);
    expect(page.el("vrdspeed").textContent).toBe("122–" + mb(page, 263));
    // Check again: rd_cur again, its answer now; ams the one of the account.
    const made = page.calls.length;
    page.byAction("rd_cur", rdCur("ams"));
    page.replies.push(speed("ok", 303), speed("ok", 122), speed("ok", 160), speed("ok", 263));
    await page.click(SPEED.rd.button);
    await tick();
    const again = calls(page).slice(made);
    expect(again.filter((call) => call[0] === "rd_cur").map((call) => call[1])).toEqual(["key=" + key]);
    expect(again.filter((call) => call[0] === "cdn_speed").length).toBe(4);
    expect(rows(page.el(SPEED.rd.out).querySelector(RD_LIST)!).map((row) => row[1])).toEqual([
      rdName(page, "ams") + " " + t.speedCurMark,
      rdName(page, "rbx"),
      rdName(page, "cf"),
    ]);
  });

  test("no mark: cur empty, rd_cur failing (the test goes on, no error shown), no key in the field (no rd_cur)", async () => {
    const page = open("filled");
    const names = () => rows(page.el(SPEED.rd.out).querySelector(RD_LIST)!).map((row) => row[1]);
    const plain = [rdName(page, "ams"), rdName(page, "rbx"), rdName(page, "cf")];
    for (const cur of [rdCur(""), { text: "oops", status: 500 }]) {
      page.byAction("rd_cur", cur);
      page.replies.push(speed("ok", 303), speed("ok", 122), speed("ok", 160), speed("ok", 263));
      await page.click(SPEED.rd.button);
      await tick();
      expect([names(), plates(page.el(SPEED.rd.out)).map((p) => p[0]), page.el("drdspeed").className]).toEqual([plain, ["state ok"], "dot ok"]);
    }
    page.el<HTMLInputElement>(ID.rdKey).value = "  ";
    const made = page.calls.length;
    page.replies.push(speed("ok", 303), speed("ok", 122), speed("ok", 160), speed("ok", 263));
    await page.click(SPEED.rd.button);
    await tick();
    expect(calls(page).slice(made).map((call) => call[1])).toEqual(["s=ya", "s=rd&n=ams", "s=rd&n=rbx", "s=rd&n=cf"]);
    expect(names()).toEqual(plain);
  });

  test("rd_cur after the last server: the answer waits for it, then marked", async () => {
    const page = open("filled");
    const cur = later();
    page.byAction("rd_cur", cur.reply);
    page.replies.push(speed("ok", 303), speed("ok", 122), speed("ok", 160), speed("ok", 263));
    await page.click(SPEED.rd.button);
    await tick();
    expect(page.el(SPEED.rd.out).querySelectorAll(RD_LIST).length).toBe(0);
    cur.resolve(rdCur("cf"));
    await tick();
    expect(rows(page.el(SPEED.rd.out).querySelector(RD_LIST)!).map((row) => row[1])).toEqual([
      rdName(page, "ams"),
      rdName(page, "rbx"),
      rdName(page, "cf") + " " + page.init.i18n.speedCurMark,
    ]);
  });

  test("rd_cur of a test cut short answering in the next one: dropped, no mark", async () => {
    const page = open("filled");
    const old = later(),
      ya = later();
    page.byAction("rd_cur", old.reply);
    page.replies.push({ text: "oops", status: 500 });
    await page.click(SPEED.rd.button);
    await tick();
    expect(page.el(SPEED.rd.button).textContent).toBe(page.init.i18n.speedAgain);
    page.byAction("rd_cur", rdCur(""));
    page.replies.push(ya.reply, speed("ok", 122), speed("ok", 160), speed("ok", 263));
    await page.click(SPEED.rd.button);
    await tick();
    old.resolve(rdCur("cf"));
    await tick();
    ya.resolve(speed("ok", 303));
    await tick();
    const plain = [rdName(page, "ams"), rdName(page, "rbx"), rdName(page, "cf")];
    expect(rows(page.el(SPEED.rd.out).querySelector(RD_LIST)!).map((row) => row[1])).toEqual(plain);
  });
});

describe("the buttons that reload the page", () => {
  test("Make it the main one, Delete and Load from a file: disabled while a test goes", async () => {
    const page = open("prof", { before: () => setGlobal("FileReader", class {}) });
    const y = later();
    page.replies.push(y.reply);
    await page.click(SPEED.ya.button);
    const buttons = [EDITOR.main, EDITOR.del, ID.backupButton].map((id) => page.el<HTMLButtonElement>(id));
    expect(buttons.map((b) => b.disabled)).toEqual([true, true, true]);
    y.resolve(speed("ok", 50));
    await tick();
    expect(buttons.map((b) => b.disabled)).toEqual([false, false, false]);
  });

  test("Make it the main one, Delete and Load from a file: disabled while Choose this server goes", async () => {
    const page = open("prof", { before: () => setGlobal("FileReader", class {}) });
    const out = await measured(page);
    const buttons = [EDITOR.main, EDITOR.del, ID.backupButton].map((id) => page.el<HTMLButtonElement>(id));
    expect(buttons.map((b) => b.disabled)).toEqual([false, false, false]);
    const set = later();
    page.replies.push(set.reply);
    out.querySelector<HTMLButtonElement>("." + CLS.button)!.click();
    await tick();
    expect(buttons.map((b) => b.disabled)).toEqual([true, true, true]);
    set.resolve(json({ ok: true, err: "" }));
    await tick();
    expect(buttons.map((b) => b.disabled)).toEqual([false, false, false]);
  });
});
