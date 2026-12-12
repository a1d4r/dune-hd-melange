// The tests of TorBox and Real-Debrid (speedsrv.ts): the order of the requests, the list while it goes, the answer
// (the fastest, the current one, "Choose this server", the others, "Check all servers"), Real-Debrid and its plate, a
// 403 in the middle, the buttons that reload the page held while a test goes.

import { afterEach, describe, expect, test } from "bun:test";
import { readFileSync } from "fs";
import { CLS, EDITOR, ID, SPEED } from "../src/dom";
import type { Texts } from "../src/i18n";
import { cleanup, json, later, open, type Page, setGlobal, TOKEN } from "./harness";

afterEach(cleanup);

const speed = (st: string, mbps: number) => json({ ok: true, st: st, mbps: mbps });
const servers = (cur: string, key = "ok") =>
  json({ ok: true, srv: [{ id: "ceur", def: true }, { id: "nord", def: true }, { id: "wnam", def: false }, { id: "japn", def: false }], cur: cur, key: key });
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
// The name of a region (#init.speed of the fixture), the title of a screen.
const region = (page: Page, id: string) => (page.init.speed as { tb: Record<string, string> }).tb[id]!;
const title = (page: Page, id: string) => page.el(id).querySelector("h2")!.textContent;
// The texts speed* of en as form.php has them (mel_cgi_l: ru, en).
function enTexts(): Texts {
  const php = readFileSync(import.meta.dir + "/../../cgi/lib/form.php", "utf8"),
    str = String.raw`('(?:[^'\\]|\\.)*'|"(?:[^"\\]|\\.)*")`,
    texts: Record<string, string> = {};
  const unquote = (q: string) =>
    q[0] === "'"
      ? q.slice(1, -1).replace(/\\(['\\])/g, "$1")
      : Buffer.from(q.slice(1, -1).replace(/\\x([0-9a-f]{2})/gi, (_, h: string) => String.fromCharCode(parseInt(h, 16))), "latin1").toString("utf8");
  for (const m of php.matchAll(new RegExp("'(speed\\w+)' => mel_cgi_l\\(\\s*" + str + ",\\s*" + str + "\\)", "g"))) texts[m[1]!] = unquote(m[3]!);
  return texts as Texts;
}
// The page in English: lang en, the texts speed* of #init those of en.
function toEnglish(doc: Document, en: Texts): void {
  doc.documentElement.lang = "en";
  const init = doc.getElementById(ID.init)!,
    data = JSON.parse(init.textContent!);
  Object.assign(data.i18n, en);
  init.textContent = JSON.stringify(data);
}

describe("TorBox", () => {
  test("tb_servers with the key of the field, Yandex, the default set and the current one last; the answer", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    const y = later();
    page.replies.push(servers("wnam"), y.reply);
    await page.click(SPEED.tb.button);
    // Yandex going: Checking with no count, (3 + 1) x 6 s, its row.
    expect([page.el(SPEED.tb.button).textContent, page.el(SPEED.tb.left).textContent]).toEqual([t.speedChecking, t.speedLeft.replace("%d", "24")]);
    const list = page.el(SPEED.tb.screen).querySelector<HTMLElement>(".list.run")!;
    expect(rows(list)).toEqual([["none", "Скорость интернета", t.speedChecking, "…"]]);
    const s1 = later();
    page.replies.push(s1.reply);
    y.resolve(speed("ok", 303));
    await new Promise((r) => setTimeout(r, 0));
    expect(page.el(SPEED.tb.button).textContent).toBe(t.speedCheckingOf.replace("%d", "1").replace("%d", "3"));
    page.replies.push(speed("ok", 74), speed("ok", 22));
    s1.resolve(speed("ok", 159));
    await new Promise((r) => setTimeout(r, 0));
    expect(calls(page)).toEqual([
      ["tb_servers", "key=tbtest-0000000000000000001"],
      ["cdn_speed", "s=ya"],
      ["cdn_speed", "s=tb&n=ceur"],
      ["cdn_speed", "s=tb&n=nord"],
      ["cdn_speed", "s=tb&n=wnam"],
    ]);
    const out = page.el(SPEED.tb.out);
    const top = out.querySelector(".lbl + .list")!;
    expect(rows(top)).toEqual([
      ["ok", "Центральная Европа", t.speedRemux, mb(page, 159)],
      ["none", t.speedCurrent.replace("%s", "Запад Северной Америки"), "", mb(page, 22)],
    ]);
    expect(out.querySelector("." + CLS.button)!.textContent).toBe(t.speedChoose);
    expect(out.querySelector("summary")!.textContent).toBe(t.speedOthers.replace("%d", "2"));
    expect(rows(out.querySelector("details")!)[1]).toEqual(["none", "Запад Северной Америки " + t.speedCurMark, t.speedHd, mb(page, 22)]);
    expect(out.querySelector("button.lnk")!.textContent).toBe(t.speedAll);
    expect(out.lastElementChild!.textContent).toBe(t.speedNetOf.replace("%s", mb(page, 303)));
    expect([page.el("dtbspeed").className, page.el("vtbspeed").textContent]).toEqual(["dot ok", "Центральная Европа · " + mb(page, 159)]);
    expect([list.hidden, page.el(SPEED.tb.button).textContent]).toEqual([true, t.speedAgain]);

    // Choose: Saving, then Server changed, the mark on the fastest.
    const set = later();
    page.replies.push(set.reply);
    const pick = out.querySelector<HTMLButtonElement>("." + CLS.button)!;
    pick.click();
    await new Promise((r) => setTimeout(r, 0));
    expect([pick.textContent, pick.disabled]).toEqual([t.speedSaving, true]);
    set.resolve(json({ ok: true, err: "" }));
    await new Promise((r) => setTimeout(r, 0));
    expect(last(calls(page))).toEqual(["tb_cdn_set", "key=tbtest-0000000000000000001&n=ceur"]);
    expect(rows(out.querySelector(".lbl + .list")!)).toEqual([["ok", "Центральная Европа " + t.speedCurMark, t.speedRemux, mb(page, 159)]]);
    expect(out.querySelector(".res .ok")!.textContent).toBe(t.speedChanged);

    // Check all servers: the one left only, no Yandex, its phrase; then no link.
    page.replies.push(speed("cut", 0));
    out.querySelector<HTMLButtonElement>("button.lnk")!.click();
    await new Promise((r) => setTimeout(r, 0));
    expect(last(calls(page))).toEqual(["cdn_speed", "s=tb&n=japn"]);
    expect([out.querySelector("summary")!.textContent, out.querySelector("button.lnk")]).toEqual([t.speedOthers.replace("%d", "3"), null]);
    expect(last(rows(out.querySelector("details")!))).toEqual([CLS.no, "Япония", t.speedCut, ""]);
  });

  test("no key: the hint with the link to #src instead of the button; a region gone (bad id): not loading, the test goes on", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    page.type(ID.tbKey, "");
    page.replies.push(servers("", "none"), speed("ok", 14), json({ ok: false, bad: "id" }), speed("ok", 9));
    await page.click(SPEED.tb.button);
    await new Promise((r) => setTimeout(r, 0));
    const out = page.el(SPEED.tb.out);
    expect(calls(page)[0]).toEqual(["tb_servers", "key="]);
    expect(plates(out)[0]).toEqual(["state warn", t.speedNet.replace("%s", mb(page, 14))]);
    expect(rows(out.querySelector(".lbl + .list")!)).toEqual([["warn", "Скандинавия", t.speedLow, mb(page, 9)]]);
    expect([out.querySelector("." + CLS.button), out.querySelector("p.hint a")!.getAttribute("href")]).toEqual([null, "#src"]);
    expect(rows(out.querySelector("details")!)).toEqual([[CLS.no, "Центральная Европа", t.speedCut, ""]]);
  });

  test("no list, Yandex fine: TorBox not responding with the line of Yandex; all off: no internet connection", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    page.replies.push(json({ ok: false, st: "cut" }), speed("ok", 303));
    await page.click(SPEED.tb.button);
    await new Promise((r) => setTimeout(r, 0));
    const out = page.el(SPEED.tb.out);
    expect([plates(out), out.querySelector("p.hint")!.textContent]).toEqual([[["state err", t.speedTbNoList]], t.speedNetOf.replace("%s", mb(page, 303))]);
    page.replies.push(json({ ok: false, st: "off" }), speed("off", 0));
    await page.click(SPEED.tb.button);
    await new Promise((r) => setTimeout(r, 0));
    expect([plates(out), page.el("vtbspeed").textContent]).toEqual([[["state err", t.speedOffline]], t.speedOffline]);
  });

  test("a 403 in the middle: the servers done stay, the one going gone, the button as before (disabled)", async () => {
    const page = open("filled");
    const label = page.el(SPEED.tb.button).textContent;
    page.replies.push(servers("nord"), speed("ok", 303), speed("ok", 159), { text: "403", status: 403 });
    await page.click(SPEED.tb.button);
    await new Promise((r) => setTimeout(r, 0));
    const list = page.el(SPEED.tb.screen).querySelector<HTMLElement>(".list.run")!;
    expect(rows(list).map((row) => row[1])).toEqual(["Скорость интернета", "Центральная Европа"]);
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
    expect(rows(out.querySelector(".lbl + .list")!)[0]![1]).toBe(region(page, "ceur"));
    expect(out.querySelector("button.lnk")).toBeNull();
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

  test("Choose going: Check all servers and Check again disabled, no new run; the answer then right", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    page.replies.push(servers("wnam"), speed("ok", 303), speed("ok", 159), speed("ok", 74), speed("ok", 22));
    await page.click(SPEED.tb.button);
    await tick();
    const out = page.el(SPEED.tb.out),
      all = out.querySelector<HTMLButtonElement>("button.lnk")!,
      again = page.el<HTMLButtonElement>(SPEED.tb.button);
    const set = later();
    page.replies.push(set.reply);
    out.querySelector<HTMLButtonElement>("." + CLS.button)!.click();
    await tick();
    expect([all.disabled, again.disabled]).toEqual([true, true]);
    const made = page.calls.length;
    all.click();
    again.click();
    await tick();
    expect(page.calls.length).toBe(made);
    set.resolve(json({ ok: true, err: "" }));
    await tick();
    expect(rows(out.querySelector(".lbl + .list")!)).toEqual([["ok", region(page, "ceur") + " " + t.speedCurMark, t.speedRemux, mb(page, 159)]]);
    expect([out.querySelector(".res .ok")!.textContent, out.querySelector("." + CLS.button), again.disabled]).toEqual([t.speedChanged, null, false]);
    expect(out.querySelector<HTMLButtonElement>("button.lnk")!.disabled).toBe(false);
  });

  test("Choose this server disabled while another test goes (Yandex, Real-Debrid)", async () => {
    const page = open("filled");
    page.replies.push(servers("wnam"), speed("ok", 303), speed("ok", 159), speed("ok", 74), speed("ok", 22));
    await page.click(SPEED.tb.button);
    await tick();
    const pick = page.el(SPEED.tb.out).querySelector<HTMLButtonElement>("." + CLS.button)!;
    for (const key of ["ya", "rd"] as const) {
      const y = later();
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
    page.replies.push(servers("wnam"), speed("ok", 303), speed("ok", 159), speed("ok", 74), speed("ok", 22), json({ ok: false, bad: "key" }));
    await page.click(SPEED.tb.button);
    await tick();
    const out = page.el(SPEED.tb.out);
    out.querySelector<HTMLButtonElement>("." + CLS.button)!.click();
    await tick();
    expect(rows(out.querySelector(".lbl + .list")!).map((row) => row[1])).toEqual([region(page, "ceur")]);
    expect(rows(out.querySelector("details")!).map((row) => row[1])).toEqual([region(page, "nord"), region(page, "wnam")]);
    expect([out.querySelector("." + CLS.button), out.querySelector("p.hint a")!.textContent]).toEqual([null, t.speedEnterKey]);
  });

  test("Choose: an error - in brackets only a code (HTTP, of TorBox); none, a region gone, bad_answer - without; list - TorBox not responding", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    page.replies.push(servers("wnam"), speed("ok", 303), speed("ok", 159), speed("ok", 74), speed("ok", 22));
    await page.click(SPEED.tb.button);
    await tick();
    const out = page.el(SPEED.tb.out),
      pick = out.querySelector<HTMLButtonElement>("." + CLS.button)!;
    const seen: string[] = [];
    for (const answer of [{ ok: false }, { ok: false, bad: "id" }, { ok: false, err: "bad_answer" }, { ok: false, err: "401" }, { ok: false, err: "BAD_TOKEN" }, { ok: false, err: "list" }]) {
      page.replies.push(json(answer));
      pick.click();
      await tick();
      seen.push(out.querySelector(".res .err")!.textContent!);
      expect([pick.disabled, pick.textContent]).toEqual([false, t.speedChoose]);
    }
    expect(seen).toEqual([
      t.speedSetFail,
      t.speedSetFail,
      t.speedSetFail,
      t.speedSetErr.replace("%s", "401"),
      t.speedSetErr.replace("%s", "BAD_TOKEN"),
      t.speedTbNoList,
    ]);
  });

  test("the key not read (key err): Choose this server there, no Current, no mark", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    page.replies.push(servers("", "err"), speed("ok", 303), speed("ok", 159), speed("ok", 74));
    await page.click(SPEED.tb.button);
    await tick();
    const out = page.el(SPEED.tb.out);
    expect(rows(out.querySelector(".lbl + .list")!).map((row) => row[1])).toEqual([region(page, "ceur")]);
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
    expect(rows(out.querySelector(".lbl + .list")!)).toEqual([["ok", region(page, "ceur") + " " + t.speedCurMark, t.speedRemux, mb(page, 159)]]);
    expect([out.querySelector("." + CLS.button), out.querySelector(".res")]).toEqual([null, null]);
  });

  test("Yandex not loading: its row red while it goes; the answer with no plate and no line of it", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    const s1 = later();
    page.replies.push(servers("nord"), speed("cut", 0), s1.reply);
    await page.click(SPEED.tb.button);
    await tick();
    const list = page.el(SPEED.tb.screen).querySelector<HTMLElement>(".list.run")!;
    expect(rows(list)[0]).toEqual([CLS.no, title(page, "speed"), t.speedCut, ""]);
    page.replies.push(speed("ok", 74));
    s1.resolve(speed("ok", 159));
    await tick();
    const out = page.el(SPEED.tb.out);
    // The only hint: Check all servers.
    const hints = Array.from(out.querySelectorAll("p.hint"), (p) => p.textContent);
    expect([plates(out), hints, page.el("vtbspeed").textContent]).toEqual([[], [t.speedAll + " " + t.speedAllTime], region(page, "ceur") + " · " + mb(page, 159)]);
  });

  test("no server loading: TorBox servers not loading, with Yandex as in the answer (grey line from 25, yellow plate below)", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    page.replies.push(servers("nord"), speed("ok", 303), speed("cut", 0), speed("off", 0));
    await page.click(SPEED.tb.button);
    await tick();
    const out = page.el(SPEED.tb.out);
    expect([plates(out), out.querySelector("p.hint")!.textContent]).toEqual([[["state err", t.speedTbCut]], t.speedNetOf.replace("%s", mb(page, 303))]);
    page.replies.push(servers("nord"), speed("ok", 14), speed("cut", 0), speed("off", 0));
    await page.click(SPEED.tb.button);
    await tick();
    expect([plates(out), out.querySelector("p.hint")]).toEqual([[["state warn", t.speedNet.replace("%s", mb(page, 14))], ["state err", t.speedTbCut]], null]);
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
    const en = lang === "en" ? enTexts() : null;
    const page = open("filled", { before: (doc) => en && toEnglish(doc, en) });
    const t = en || page.init.i18n;
    const left = Array.from({ length: n }, (_, i) => ({ id: "x" + i, def: false }));
    page.replies.push(json({ ok: true, srv: [{ id: "ceur", def: true }, ...left], cur: "", key: "ok" }), speed("ok", 303), speed("ok", 159));
    await page.click(SPEED.tb.button);
    await tick();
    const going = later();
    page.replies.push(going.reply);
    page.el(SPEED.tb.out).querySelector<HTMLButtonElement>("button.lnk")!.click();
    await tick();
    expect(page.el(SPEED.tb.phrase).textContent).toBe(t[form].replace("%d", String(n)));
  });

  test("English: the answer in the texts of en (the speed, the scale, the others, Check all servers)", async () => {
    const en = enTexts();
    const page = open("filled", { before: (doc) => toEnglish(doc, en) });
    page.replies.push(servers("wnam"), speed("ok", 303), speed("ok", 159), speed("ok", 74), speed("ok", 22));
    await page.click(SPEED.tb.button);
    await tick();
    const out = page.el(SPEED.tb.out),
      mbEn = (n: number) => en.speedMbps.replace("%d", String(n));
    expect(rows(out.querySelector(".lbl + .list")!)).toEqual([
      ["ok", region(page, "ceur"), en.speedRemux, mbEn(159)],
      ["none", en.speedCurrent.replace("%s", region(page, "wnam")), "", mbEn(22)],
    ]);
    expect([out.querySelector(".lbl")!.textContent, out.querySelector("." + CLS.button)!.textContent, out.querySelector("summary")!.textContent]).toEqual([
      en.speedFastest,
      en.speedChoose,
      en.speedOthers.replace("%d", "2"),
    ]);
    expect(rows(out.querySelector("details")!)[1]).toEqual(["none", region(page, "wnam") + " " + en.speedCurMark, en.speedHd, mbEn(22)]);
    expect([out.querySelector("button.lnk")!.textContent, out.lastElementChild!.textContent]).toEqual([en.speedAll, en.speedNetOf.replace("%s", mbEn(303))]);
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
    page.el(SPEED.tb.out).querySelector<HTMLButtonElement>("button.lnk")!.click();
    await tick();
    const list = page.el(SPEED.tb.screen).querySelector<HTMLElement>(".list.run")!;
    expect(rows(list).map((row) => row[1])).toEqual([region(page, "ceur"), region(page, "nord") + " " + t.speedCurMark, region(page, "wnam")]);
    expect([list.hidden, page.el(SPEED.tb.button).textContent, page.el<HTMLButtonElement>(SPEED.tb.button).disabled]).toEqual([false, label, true]);
    expect(page.el(ID.message).textContent).toBe(t.linkExpired);
  });
});

describe("Real-Debrid", () => {
  test("Yandex, then its servers in the order of the page; the range by the slowest; one not loading: the yellow plate", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    page.replies.push(speed("ok", 303), speed("ok", 122), speed("ok", 160), speed("ok", 263));
    await page.click(SPEED.rd.button);
    await new Promise((r) => setTimeout(r, 0));
    expect(calls(page).map((call) => call[1])).toEqual(["s=ya", "s=rd&n=ams", "s=rd&n=rbx", "s=rd&n=cf"]);
    const out = page.el(SPEED.rd.out);
    const range = "122–" + mb(page, 263);
    expect(plates(out)).toEqual([["state ok", t.speedRange.replace("%s", range)]]);
    expect(rows(out.querySelector(".list.mt")!)).toEqual([
      ["none", "Амстердам", "", mb(page, 122)],
      ["none", "OVH, Франция", "", mb(page, 160)],
      ["none", "Cloudflare", "", mb(page, 263)],
    ]);
    expect([page.el("drdspeed").className, page.el("vrdspeed").textContent]).toEqual(["dot ok", range]);
    page.replies.push(speed("ok", 303), speed("cut", 0), speed("ok", 160), speed("ok", 263));
    await page.click(SPEED.rd.button);
    await new Promise((r) => setTimeout(r, 0));
    expect(plates(out)).toEqual([["state warn", t.speedRdPartOne.replace("%d", "1").replace("%d", "3")]]);
    expect(rows(out.querySelector(".list.mt")!)[0]).toEqual([CLS.no, "Амстердам", t.speedCut, ""]);
    page.replies.push(speed("ok", 303), speed("cut", 0), speed("off", 0), speed("cut", 0));
    await page.click(SPEED.rd.button);
    await new Promise((r) => setTimeout(r, 0));
    expect([plates(out), page.el("drdspeed").className]).toEqual([[["state err", t.speedRdCut]], "dot no"]);
  });

  test("Yandex below 25: the yellow plate on top, no grey line; one speed of all: one number, no range", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    page.replies.push(speed("ok", 14), speed("ok", 12), speed("ok", 12), speed("ok", 12));
    await page.click(SPEED.rd.button);
    await tick();
    const out = page.el(SPEED.rd.out);
    expect(plates(out)).toEqual([
      ["state warn", t.speedNet.replace("%s", mb(page, 14))],
      ["state ok", t.speedRange.replace("%s", mb(page, 12))],
    ]);
    expect([out.querySelector("p.hint"), page.el("vrdspeed").textContent]).toEqual([null, mb(page, 12)]);
  });

  test("no connection (Yandex and every server not responding): No internet connection; some not loading: the line yellow", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    page.replies.push(speed("off", 0), speed("off", 0), speed("off", 0), speed("off", 0));
    await page.click(SPEED.rd.button);
    await tick();
    const out = page.el(SPEED.rd.out);
    expect([plates(out), page.el("drdspeed").className, page.el("vrdspeed").textContent]).toEqual([[["state err", t.speedOffline]], "dot no", t.speedOffline]);
    page.replies.push(speed("ok", 303), speed("ok", 122), speed("cut", 0), speed("ok", 263));
    await page.click(SPEED.rd.button);
    await tick();
    expect([page.el("drdspeed").className, page.el("vrdspeed").textContent]).toEqual(["dot warn", "122–" + mb(page, 263)]);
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
    await new Promise((r) => setTimeout(r, 0));
    expect(buttons.map((b) => b.disabled)).toEqual([false, false, false]);
  });
});
