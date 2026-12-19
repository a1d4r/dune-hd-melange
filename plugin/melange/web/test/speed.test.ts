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
  test("with fetch: the line on the main screen, the links under the keys, the buttons of the three tests", () => {
    const page = open("filled");
    expect([page.el("rspeed").hidden, page.el(SPEED.rd.link).hidden, page.el(SPEED.tb.link).hidden]).toEqual([false, false, false]);
    expect([button(page).hidden, button(page, "tb").hidden, button(page, "rd").hidden]).toEqual([false, false, false]);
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

  test("no answer of the Dune: why on the screen, red; in short on the line (no connection, not JSON, an answer not of the endpoint)", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    page.replies.push(NET, { text: "oops", status: 500 }, json({ ok: false, bad: "id" }));
    for (const text of [t.noConnection, t.httpError.replace("%d", "500"), t.httpError.replace("%d", "200")]) {
      await page.click(SPEED.ya.button);
      expect([screen(page).plate, row(page)]).toEqual([["state err", text, null], ["dot no", t.speedNoDune]]);
    }
    expect(t.speedNoDune).toBe("Нет связи с Дюной");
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

  test("the time left uses the window from #init.speed.win, not a number of its own", async () => {
    const page = open("filled", {
      before: (doc) => {
        const init = doc.getElementById(ID.init)!,
          data = JSON.parse(init.textContent!);
        data.speed.win = 5;
        init.textContent = JSON.stringify(data);
      },
    });
    const t = page.init.i18n,
      reply = later();
    page.replies.push(reply.reply);
    await page.click(SPEED.ya.button);
    expect(screen(page).left).toBe(t.speedLeft.replace("%d", "5"));
    reply.resolve(ya("ok", 50));
    await flush();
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

  test("a save with no notes during a test: saved at once, the page goes after the test", async () => {
    const page = open("filled");
    const reply = later();
    page.replies.push(reply.reply, json({ ok: true, next: TOKEN + "&saved=1", aio: "", notes: [] }));
    await page.click(SPEED.ya.button);
    page.form.querySelector<HTMLButtonElement>("." + CLS.save)!.click();
    await flush();
    expect(page.replaced).toEqual([]);
    reply.resolve(ya("ok", 50));
    await flush();
    expect(page.replaced).toEqual([TOKEN + "&saved=1"]);
  });
});

describe("the common run (for the services)", () => {
  const made = () => {
    const page = open("filled", { start: false });
    const t = page.init.i18n;
    const lock = createLock({ doc: page.doc, form: page.form, texts: t });
    return {
      page,
      t,
      lock,
      speed: createSpeed({ doc: page.doc, form: page.form, texts: t }, lock, page.init.speed),
    };
  };
  // A body that goes till go() (then: answered).
  const waiting = () => {
    let go = () => {};
    const done = new Promise<void>((resolve) => (go = resolve));
    return { go: () => go(), body: async () => (await done, true) };
  };

  test("progress: i of N from the requests done, the time left; Checking alone before the count; one test at a time", async () => {
    const { page, t, speed } = made();
    const tb = waiting(),
      other: string[] = [];
    const run = speed.run("tb", tb.body);
    await speed.run("ya", async () => {
      other.push("ya");
      return true;
    });
    expect(other).toEqual([]);
    speed.progress("tb", 0, 7, false);
    expect([screen(page, "tb").button, screen(page, "tb").left, row(page, "tb")]).toEqual([[t.speedChecking, true, false], t.speedLeft.replace("%d", "42"), ["dot none", t.speedChecking]]);
    speed.progress("tb", 2, 7, true);
    const text = t.speedCheckingOf.replace("%d", "3").replace("%d", "7");
    expect([screen(page, "tb").button, screen(page, "tb").left, row(page, "tb"), button(page).disabled]).toEqual([[text, true, false], t.speedLeft.replace("%d", "30"), ["dot none", text], true]);
    tb.go();
    await run;
    expect([screen(page, "tb").button, screen(page, "tb").phrase, button(page).disabled]).toEqual([[t.speedAgain, false, true], false, false]);
    await speed.run("ya", async () => {
      other.push("ya");
      return true;
    });
    expect(other).toEqual(["ya"]);
  });

  test("body threw or said no answer: as before the test, the line too; the other tests free again", async () => {
    const { page, speed } = made();
    const label = button(page, "tb").textContent,
      idle = row(page, "tb");
    const run = speed.run("tb", async () => {
      speed.progress("tb", 1, 7, true);
      throw new Error("bug");
    });
    await expect(run).rejects.toThrow("bug");
    expect([screen(page, "tb"), row(page, "tb"), button(page).disabled]).toEqual([{ phrase: true, button: [label, false, false], left: null, plate: null }, idle, false]);
    await speed.run("tb", async () => false);
    expect([screen(page, "tb").button, row(page, "tb")]).toEqual([[label, false, false], idle]);
  });

  test("a phrase of its own while it goes; after it the phrase of the page again", async () => {
    const { page, speed } = made();
    const phrase = () => page.el(SPEED.tb.phrase).textContent;
    const was = phrase();
    let during = "";
    await speed.run("tb", async () => {
      during = phrase()!;
      return true;
    }, "Other servers");
    expect([during, page.el(SPEED.tb.phrase).hidden]).toEqual(["Other servers", true]);
    await speed.run("tb", async () => {
      during = phrase()!;
      return true;
    });
    expect(during).toBe(was!);
    // Not answered: the phrase of the page back, shown.
    await speed.run("tb", async () => false, "Other servers");
    expect([phrase(), page.el(SPEED.tb.phrase).hidden]).toEqual([was, false]);
  });

  test("hold: another button of a test disabled while any test goes, and by the lock (a save, a 403)", async () => {
    const { page, speed } = made();
    const other = page.doc.createElement("button");
    page.el(SPEED.tb.screen).appendChild(other);
    speed.hold(other);
    expect(other.disabled).toBe(false);
    const ya = waiting();
    const run = speed.run("ya", ya.body);
    expect(other.disabled).toBe(true);
    ya.go();
    await run;
    expect(other.disabled).toBe(false);
  });

  test("hold again on a test button adds to the rule of createSpeed, does not replace it", async () => {
    const { page, speed, lock } = made();
    const tb = button(page, "tb");
    lock.hold(tb);
    expect(tb.disabled).toBe(false);
    const ya = waiting();
    const run = speed.run("ya", ya.body);
    expect(tb.disabled).toBe(true);
    ya.go();
    await run;
    expect(tb.disabled).toBe(false);
  });

  test("askQuiet: the data or null, nothing shown (no plate, no line); after a 403 (the lock expired) - null", async () => {
    const { page, speed, lock } = made();
    const row = page.el("vrdspeed").textContent;
    expect(await speed.askQuiet(Promise.resolve({ kind: "data", data: { cur: "cf" } }))).toEqual({ cur: "cf" });
    expect(await speed.askQuiet(Promise.resolve({ kind: "net" }))).toBeNull();
    expect(await speed.askQuiet(Promise.resolve({ kind: "http", status: 500 }))).toBeNull();
    expect([screen(page, "rd").plate, page.el(SPEED.rd.out).textContent, page.el("vrdspeed").textContent]).toEqual([null, "", row]);
    lock.onExpired();
    expect(await speed.askQuiet(Promise.resolve({ kind: "data", data: { cur: "cf" } }))).toBeNull();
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
