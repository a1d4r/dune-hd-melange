// "Internet speed" (speed.ts): the section, its line on the main screen, the way back, the common run (one test at a
// time, a save does not stop it, a 403 does) and the test of Yandex Internetometer.

import { afterEach, describe, expect, test } from "bun:test";
import { CLS, ID, SPEED } from "../src/dom";
import { createLock } from "../src/lock";
import { createSpeed } from "../src/speed";
import { cleanup, flush, json, later, lines, NET, open, type Page, TOKEN } from "./harness";

afterEach(cleanup);

const URL = TOKEN + "&a=cdn_speed&ajax=1";
const ya = (st: string, mbps: number) => json({ ok: true, st: st, mbps: mbps });
const button = (page: Page, key: keyof typeof SPEED = "ya") => page.el<HTMLButtonElement>(SPEED[key].button);
// The screen of a test: phrase shown, the button (label, disabled, ghost), the time left (null: hidden), the plate
// (class, title, line under it).
function screen(page: Page, key: keyof typeof SPEED = "ya") {
  const plate = page.el(SPEED[key].out).querySelector("." + CLS.state);
  const left = page.el(SPEED[key].left);
  return {
    phrase: !page.el(SPEED[key].phrase).hidden,
    button: [button(page, key).textContent, button(page, key).disabled, button(page, key).classList.contains(CLS.ghost)],
    left: left.hidden ? null : left.textContent,
    plate: plate ? [plate.className, plate.querySelector("b")!.textContent, plate.querySelector("." + CLS.value)?.textContent ?? null] : null,
  };
}
const row = (page: Page, key: keyof typeof SPEED = "ya") => [page.el("d" + SPEED[key].screen).className, page.el("v" + SPEED[key].screen).textContent];

describe("shown", () => {
  test("with fetch: the line on the main screen, the links under the keys, the button of Yandex; those of the services wait for their stage", () => {
    const page = open("filled");
    expect([page.el("rspeed").hidden, page.el(SPEED.rd.link).hidden, page.el(SPEED.tb.link).hidden]).toEqual([false, false, false]);
    expect([button(page).hidden, button(page, "tb").hidden, button(page, "rd").hidden]).toEqual([false, true, true]);
  });

  test("no fetch: nothing of it", () => {
    const page = open("filled", { before: () => Reflect.deleteProperty(globalThis, "fetch") });
    expect([page.el("rspeed").hidden, page.el(SPEED.tb.link).hidden, button(page).hidden]).toEqual([true, true, true]);
  });
});

describe("Yandex Internetometer", () => {
  test("one request s=ya; while it goes: Checking, about 6 s left, the line too, the other tests held; then the speed and the scale", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    const idle = row(page);
    expect(idle).toEqual(["dot none", "Около 10 секунд"]);
    const reply = later();
    page.replies.push(reply.reply);
    await page.click(SPEED.ya.button);
    expect(page.calls.map((call) => [call.method, call.url, call.body])).toEqual([["POST", URL, "s=ya"]]);
    expect(screen(page)).toEqual({ phrase: true, button: [t.speedChecking, true, false], left: t.speedLeft.replace("%d", "6"), plate: null });
    expect(row(page)).toEqual(["dot none", t.speedChecking]);
    expect([button(page, "tb").disabled, button(page, "rd").disabled]).toEqual([true, true]);
    await page.click(SPEED.ya.button);
    expect(page.calls.length).toBe(1);
    reply.resolve(ya("ok", 303));
    await flush();
    const speed = t.speedMbps.replace("%d", "303");
    expect(speed).toBe("303 Мбит/с");
    expect(screen(page)).toEqual({ phrase: false, button: [t.speedAgain, false, true], left: null,
      plate: ["state ok", t.speedNet.replace("%s", speed), t.speedRemux] });
    expect(row(page)).toEqual(["dot ok", speed + " · " + t.speedRemux]);
    expect([button(page, "tb").disabled, button(page, "rd").disabled]).toEqual([false, false]);
    // Again: the answer cleared, the phrase back.
    page.replies.push(later().reply);
    await page.click(SPEED.ya.button);
    expect(screen(page)).toEqual({ phrase: true, button: [t.speedChecking, true, false], left: t.speedLeft.replace("%d", "6"), plate: null });
  });

  test.each([
    [100, "ok", "speedRemux"],
    [99, "ok", "speedWebdl"],
    [25, "ok", "speedWebdl"],
    [24, "warn", "speedHd"],
    [10, "warn", "speedHd"],
    [9, "warn", "speedLow"],
    [0, "warn", "speedLow"],
  ] as const)("%d Mbps: plate %s, %s", async (n, cls, scale) => {
    const page = open("filled");
    const t = page.init.i18n;
    page.replies.push(ya("ok", n));
    await page.click(SPEED.ya.button);
    const speed = t.speedMbps.replace("%d", String(n));
    expect([screen(page).plate, row(page)]).toEqual([["state " + cls, t.speedNet.replace("%s", speed), t[scale]], ["dot " + cls, speed + " · " + t[scale]]]);
  });

  test.each([
    ["off", "speedOffline"],
    ["cut", "speedYaCut"],
  ] as const)("st %s: the red plate, the red dot of the line", async (st, text) => {
    const page = open("filled");
    const t = page.init.i18n;
    page.replies.push(ya(st, 0));
    await page.click(SPEED.ya.button);
    expect([screen(page), row(page)]).toEqual([{ phrase: false, button: [t.speedAgain, false, true], left: null, plate: ["state err", t[text], null] }, ["dot no", t[text]]]);
  });

  test("no answer of the Dune: why, red (no connection, not JSON, an answer not of the endpoint)", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    page.replies.push(NET, { text: "oops", status: 500 }, json({ ok: false, bad: "id" }));
    for (const text of [t.noConnection, t.httpError.replace("%d", "500"), t.httpError.replace("%d", "200")]) {
      await page.click(SPEED.ya.button);
      expect([screen(page).plate, row(page)]).toEqual([["state err", text, null], ["dot no", text]]);
    }
  });

  test("a 403: the banner, the screen and its line as before the test, the button disabled", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    const label = button(page).textContent;
    page.replies.push({ text: "403 Forbidden\n", status: 403 });
    await page.click(SPEED.ya.button);
    expect(lines(page.el(ID.message))).toEqual([["err", t.linkExpired]]);
    expect([screen(page), row(page)]).toEqual([{ phrase: true, button: [label, true, false], left: null, plate: null }, ["dot none", "Около 10 секунд"]]);
  });

  test("a save does not stop it; none starts while a save goes", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    const reply = later();
    page.replies.push(reply.reply, json({ ok: true, next: TOKEN + "&saved=1", aio: "", notes: [{ level: "ok", msg: "Fine" }] }));
    await page.click(SPEED.ya.button);
    page.form.querySelector<HTMLButtonElement>("." + CLS.save)!.click();
    await flush();
    reply.resolve(ya("ok", 50));
    await flush();
    expect(screen(page).plate).toEqual(["state ok", t.speedNet.replace("%s", t.speedMbps.replace("%d", "50")), t.speedWebdl]);
    // A save going: the button held.
    page.replies.push(later().reply);
    page.form.querySelector<HTMLButtonElement>("." + CLS.save)!.click();
    await flush();
    await page.click(SPEED.ya.button);
    expect([page.calls.length, button(page).disabled]).toEqual([3, true]);
  });
});

describe("the common run (for the services)", () => {
  test("progress: i of N from the requests done, the time left; Checking alone before the count; one test at a time", () => {
    const page = open("filled", { start: false });
    const t = page.init.i18n;
    const speed = createSpeed({ doc: page.doc, form: page.form, texts: t }, createLock({ doc: page.doc, form: page.form, texts: t }));
    expect(speed.start("tb")).toBe(true);
    expect(speed.start("ya")).toBe(false);
    speed.progress("tb", 0, 7, false);
    expect([screen(page, "tb").button, screen(page, "tb").left, row(page, "tb")]).toEqual([[t.speedChecking, true, false], t.speedLeft.replace("%d", "42"), ["dot none", t.speedChecking]]);
    speed.progress("tb", 2, 7, true);
    const text = t.speedCheckingOf.replace("%d", "3").replace("%d", "7");
    expect([screen(page, "tb").button, screen(page, "tb").left, row(page, "tb"), button(page).disabled]).toEqual([[text, true, false], t.speedLeft.replace("%d", "30"), ["dot none", text], true]);
    speed.end("tb", true);
    expect([screen(page, "tb").button, screen(page, "tb").phrase, button(page).disabled, speed.start("ya")]).toEqual([[t.speedAgain, false, true], false, false, true]);
  });
});

describe("back", () => {
  const go = (page: Page, from: string, to: string) => {
    page.win.location.hash = "#" + to;
    page.win.dispatchEvent(new page.win.HashChangeEvent("hashchange", { oldURL: "http://192.168.1.10/x#" + from, newURL: "http://192.168.1.10/x#" + to }));
  };
  const back = (page: Page, screen: string) => {
    const link = page.el(screen).querySelector("." + CLS.back)!;
    return [link.getAttribute("href"), link.textContent];
  };
  test("TorBox and Real-Debrid: from #src (the link under the key) back to it, else to #speed; Yandex always to #speed", () => {
    const page = open("filled");
    const src = "‹ " + page.el("src").querySelector("h2")!.textContent,
      speed = "‹ " + page.el("speed").querySelector("h2")!.textContent;
    expect(back(page, SPEED.tb.screen)).toEqual(["#speed", speed]);
    for (const key of ["tb", "rd"] as const) {
      go(page, "src", SPEED[key].screen);
      expect(back(page, SPEED[key].screen)).toEqual(["#src", src]);
      go(page, "speed", SPEED[key].screen);
      expect(back(page, SPEED[key].screen)).toEqual(["#speed", speed]);
    }
    go(page, "src", SPEED.ya.screen);
    expect(back(page, SPEED.ya.screen)).toEqual(["#speed", speed]);
  });
});
