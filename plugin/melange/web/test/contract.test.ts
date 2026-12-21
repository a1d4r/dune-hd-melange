// The contract PHP <-> script: what dom.ts and i18n.ts name is on every page PHP makes (test/fixtures).

import { afterEach, describe, expect, test } from "bun:test";
import { readdirSync, readFileSync } from "fs";
import { AIO_SERVER_RADIOS, CLS, DATA, EDITOR, ID, JACRED_RADIOS, NAME, RADIO_GROUP, ROWS, SERVER_BLOCK, SERVER_CHECK_FIELD, SERVER_FIELD, SPEED, VALUE } from "../src/dom";
import { TEXT_KEYS, type Texts } from "../src/i18n";
import { cleanup, FIXTURES, open } from "./harness";

afterEach(cleanup);

// The selectors of the rule of settings.css with this one, to ask the page itself what the CSS does.
const CSS_TEXT = readFileSync(import.meta.dir + "/../../cgi/settings.css", "utf8");
const CSS = CSS_TEXT.split("\n");
const cssRule = (selector: string): string[] => CSS.find((line) => line.includes(selector))!.replace(/\{.*/, "").split(",");
const HIDES = cssRule("#ntdeny:checked~* .xa");
const HOME_LIST = CSS.find((line) => line.startsWith("#home .list{"))!;
const HOME_ROW = CSS.find((line) => line.startsWith("#home .row{"))!;
const HOME_ROW_SEL = cssRule("#home .row");
// settings.css parsed into rules: selectors and declarations (one rule a line; the dark theme line has a nested rule too).
const CSS_RULES: { selectors: string[]; declarations: Record<string, string> }[] = [];
{
  const rule = /([^{}]+)\{([^{}]*)\}/g;
  let match: RegExpExecArray | null;
  while ((match = rule.exec(CSS_TEXT))) {
    const declarations: Record<string, string> = {};
    for (const part of match[2]!.split(";")) {
      const at = part.indexOf(":");
      if (at > 0) declarations[part.slice(0, at).trim()] = part.slice(at + 1).trim();
    }
    CSS_RULES.push({ selectors: match[1]!.split(",").map((selector) => selector.trim()), declarations });
  }
}
// The last value of declaration $property of the rule with selector $selector; undefined - none.
const cssValue = (selector: string, property: string): string | undefined => {
  let value: string | undefined;
  for (const rule of CSS_RULES)
    if (rule.selectors.includes(selector) && property in rule.declarations) value = rule.declarations[property];
  return value;
};

// The line of the first row of #home is a box-shadow above it, clipped by the list: .list (or #home .list) must hide the overflow.
test("the CSS: the list clips the line above the first row (.list has overflow:hidden)", () => {
  expect(cssValue("#home .list", "overflow") ?? cssValue(".list", "overflow")).toBe("hidden");
});

test("the CSS: a link held by the lock is gray (.row[aria-disabled=true] opacity .5)", () => {
  expect(cssValue(".row[aria-disabled=true]", "opacity")).toBe(".5");
});

test("the CSS: the plate of a speed test answer has its margin by the answer box (.out .state)", () => {
  expect(cssValue(".out .state", "margin")).toBe("16px 0 0");
  expect(CSS_TEXT.includes("#yaspeed .state,#tbspeed .state,#rdspeed .state")).toBe(false);
});

// The texts with placeholders, as the script replaces them in order; the others have none.
const PLACEHOLDERS: Partial<Record<keyof Texts, string[]>> = {
  httpError: ["%d"],
  timeout: ["%d"],
  resetConfirm: ["%s", "%s"],
  changeOne: ["%d"],
  changeFew: ["%d"],
  changeMany: ["%d"],
  profileDeleteConfirm: ["%s"],
  profileDeleteMain: ["%s"],
  logCode: ["%s"],
  speedCheckingOf: ["%d", "%d"],
  speedLeft: ["%d"],
  speedMbps: ["%d"],
  speedNet: ["%s"],
  speedNetOf: ["%s"],
  speedCurrent: ["%s"],
  speedSetErr: ["%s"],
  speedOthers: ["%d"],
  speedTbAll: ["%d"],
  speedTbAllOne: ["%d"],
  speedRange: ["%s"],
  speedRdPartOne: ["%d", "%d"],
  speedRdPart: ["%d", "%d"],
};

// Made by the script, not by PHP: "Duplicate", the "on" state of an eye, the mark of an error, the red of an error (speed).
const SCRIPT_CLASSES: string[] = [CLS.serverDup, CLS.on, CLS.bad, CLS.no, CLS.runList, CLS.others, CLS.gap];
// Made by PHP only on a page with errors of a save (#msg): the own fields with one shown.
const ERROR_CLASSES: string[] = [CLS.ownOpen];

// The key of Debrid held by the save: what the script posts and reads is what PHP reads and sends.
describe("a Debrid key held: hold=1, held (cgi/settings.php, lib/aio_sync.php)", () => {
  const php = (file: string) => readFileSync(import.meta.dir + "/../../cgi/" + file, "utf8");
  const SRC = import.meta.dir + "/../src/";
  const src = (file: string) => readFileSync(SRC + file, "utf8");
  // mel_cgi_key_fields(): the fields of the keys, in the order of "held".
  const keyFields = (/function mel_cgi_key_fields\(\)\s*\{\s*return array\(([^)]*)\)/.exec(php("lib/aio_sync.php")) || ["", ""])[1]!
    .split(",").map((pair) => (/'([^']+)'\s*=>/.exec(pair) || ["", ""])[1]!);

  test("the script posts hold=1 with the save; held: the names of the fields of the keys", () => {
    expect(src("api.ts")).toContain('form + "&hold=1"');
    expect(keyFields).toEqual(["rd_key", "tb_key"]);
  });

  test.each([...FIXTURES])("%s: each field of a key is one field of the form (posted, so sent on with aio_sync)", (name) => {
    const { form } = open(name, { start: false });
    for (const field of keyFields) expect(form.querySelectorAll('input[name="' + field + '"]').length).toBe(1);
  });

  test("a key is kept nowhere and logged nowhere: no storage, no console in web/src", () => {
    for (const file of readdirSync(SRC)) expect([file, /localStorage|sessionStorage|console\./.test(src(file))]).toEqual([file, false]);
  });
});

describe.each([...FIXTURES])("%s", (name) => {
  test("#init: readInit, i18n has the keys of Texts and only them, none empty", () => {
    const page = open(name, { start: false });
    expect(Object.keys(page.init.i18n).sort()).toEqual([...TEXT_KEYS].sort());
    for (const key of TEXT_KEYS) expect(typeof page.init.i18n[key] === "string" && page.init.i18n[key] !== "").toBe(true);
    expect(page.init.jacredDefault).toBe("jacred.kompotik.com");
    // The rows of Melange (#init.own): a non-empty list of {name: string, on: boolean, text: string}.
    expect(Array.isArray(page.init.own) && page.init.own.length > 0).toBe(true);
    for (const row of page.init.own) {
      expect(Object.keys(row).sort()).toEqual(["name", "on", "text"]);
      expect([typeof row.name, typeof row.on, typeof row.text]).toEqual(["string", "boolean", "string"]);
    }
    // The template for a new config of each mode.
    const tplNew = page.init.tplNew as Record<string, unknown>;
    expect([Object.keys(tplNew), typeof tplNew[VALUE.debrid], typeof tplNew[VALUE.p2p]]).toEqual([[VALUE.debrid, VALUE.p2p], "string", "string"]);
    expect(typeof page.init.confs === "object" && page.init.confs !== null && !Array.isArray(page.init.confs)).toBe(true);
  });

  test("i18n placeholders: those the script replaces (i18n.ts, aio.ts), no others", () => {
    const { init } = open(name, { start: false });
    for (const key of TEXT_KEYS) expect([key, [...(init.i18n[key].match(/%[a-z]/g) || [])]]).toEqual([key, PLACEHOLDERS[key] || []]);
  });

  test("the editor of the sources: its block and the fields of the save on every page, in #src; the list, the name, the buttons on those of three sources (prof*), else the box of + Add source", () => {
    const { doc, form } = open(name, { start: false });
    const listed = name.startsWith("prof");
    const once: string[] = [EDITOR.block, EDITOR.sel, EDITOR.from];
    const alone: string[] = [EDITOR.add];
    for (const id of Object.values(EDITOR))
      expect([id, doc.querySelectorAll("#" + id).length]).toEqual([id, once.includes(id) ? 1 : alone.includes(id) === !listed ? 1 : 0]);
    for (const id of Object.values(EDITOR)) if (doc.getElementById(id)) expect([id, doc.getElementById(id)!.closest("section")!.id]).toEqual([id, "src"]);
    for (const id of listed ? [EDITOR.name, EDITOR.sel, EDITOR.from] : [EDITOR.sel, EDITOR.from])
      expect((doc.getElementById(id) as HTMLInputElement).form).toBe(form);
  });

  test("every id of ID, once (#first: on the first run only, #state hidden there); the line of each screen of ROWS", () => {
    const { doc } = open(name, { start: false });
    const first = doc.querySelectorAll("#" + ID.first).length === 1;
    for (const id of Object.values(ID))
      expect([id, doc.querySelectorAll("#" + id).length]).toEqual([id, id === ID.first && !first ? 0 : 1]);
    expect(doc.getElementById(ID.state)!.hidden).toBe(first);
    for (const row of ROWS) {
      expect([row, doc.querySelectorAll("section#" + row + "." + CLS.screen).length]).toEqual([row, 1]);
      expect(doc.querySelectorAll("#home a#r" + row + "[href='#" + row + "'] #d" + row + ".dot").length).toBe(1);
      expect(doc.querySelectorAll("#r" + row + " #v" + row).length).toBe(1);
    }
    // The state: a line of each state, one shown.
    const state = doc.getElementById(ID.state)!;
    const lines = Array.from(state.querySelectorAll<HTMLElement>("p[" + DATA.state + "]"));
    expect(lines.map((line) => line.getAttribute(DATA.state))).toEqual(["key", "conf", "man", "lp", "ok"]);
    expect(lines.filter((line) => !line.hidden).map((line) => line.getAttribute(DATA.state))).toEqual([state.getAttribute(DATA.state)]);
  });

  test("the classes of CLS (but those the script makes), names of NAME, data- of DATA", () => {
    const { doc, form } = open(name, { start: false });
    const errors = doc.querySelectorAll("#" + ID.message + " .err").length > 0;
    for (const cls of Object.values(CLS))
      expect([cls, doc.querySelectorAll("." + cls).length > 0]).toEqual([cls, ERROR_CLASSES.includes(cls) ? errors : !SCRIPT_CLASSES.includes(cls)]);
    expect(doc.querySelectorAll("." + CLS.ownOpen + ":not(." + CLS.ownFields + ")").length).toBe(0);
    expect(form.querySelectorAll("." + CLS.save + "[type=submit]").length).toBe(1);
    // The answers: the values the script compares with, each with its card in a group of #src.
    const watches = Array.from(form.querySelectorAll<HTMLInputElement>("input[type=radio][name=" + NAME.watch + "]"));
    expect(watches.map((radio) => radio.value)).toEqual([VALUE.debrid, VALUE.p2p, VALUE.own, VALUE.lampac]);
    for (const radio of watches)
      expect(doc.querySelector("label[for=" + radio.id + "]")!.closest(RADIO_GROUP)!.closest("section")!.id).toBe("src");
    // Every JacRed radio: its card in a group.
    form.querySelectorAll<HTMLInputElement>(JACRED_RADIOS).forEach((radio) =>
      expect(doc.querySelector("label[for=" + radio.id + "]")!.closest(RADIO_GROUP)).not.toBeNull(),
    );
    // The switch of Debrid: a button of each key.
    expect(Array.from(doc.querySelectorAll("#" + ID.debridSwitch + " button")).map((button) => button.getAttribute(DATA.key))).toEqual([
      "rd",
      "tb",
    ]);
    // The TorrServer field, once, on #torr (0.44.0: in every answer).
    expect(form.querySelectorAll("input[name=ts]").length).toBe(1);
    expect(doc.getElementById(ID.ts)!.closest("section")!.id).toBe("torr");
    // Play or Add & Play (ts_save, 0.45.0): two radios "play", "add" with their cards in a group of #torr.
    const saves = Array.from(form.querySelectorAll<HTMLInputElement>("input[name=ts_save]"));
    expect(saves.map((radio) => [radio.type, radio.value])).toEqual([["radio", "play"], ["radio", "add"]]);
    for (const radio of saves)
      expect(doc.querySelector("label[for=" + radio.id + "]")!.closest(RADIO_GROUP)!.closest("section")!.id).toBe("torr");
    // No torrents (0.49.0): two radios right in the form, before the screens (the CSS hides by them), their cards on
    // #adv, all hidden with "Торренты".
    const offs = Array.from(form.querySelectorAll<HTMLInputElement>("input[name=no_torrents]"));
    expect(offs.map((radio) => [radio.type, radio.id, radio.value, radio.parentElement === form])).toEqual([
      ["radio", "ntallow", "allow", true],
      ["radio", "ntdeny", "deny", true],
    ]);
    for (const radio of offs) {
      const card = doc.querySelector("label[for=" + radio.id + "]")!;
      expect([card.closest("section")!.id, !!card.closest(".xt")]).toEqual(["adv", true]);
    }
    // Skip intro and credits (markers, 0.49.1): three radios "on", "exact", "off" with their cards on #adv.
    const marks = Array.from(form.querySelectorAll<HTMLInputElement>("input[name=markers]"));
    expect(marks.map((radio) => [radio.type, radio.value])).toEqual([["radio", "on"], ["radio", "exact"], ["radio", "off"]]);
    for (const radio of marks)
      expect(doc.querySelector("label[for=" + radio.id + "]")!.closest(RADIO_GROUP)!.closest("section")!.id).toBe("adv");
    // Film logo in place of the title (cat_logo, 0.55.0): two radios "on", "off" with their cards on #look.
    const logos = Array.from(form.querySelectorAll<HTMLInputElement>("input[name=" + NAME.catLogo + "]"));
    expect(logos.map((radio) => [radio.type, radio.value, radio.checked])).toEqual([["radio", "on", true], ["radio", "off", false]]);
    for (const radio of logos)
      expect(doc.querySelector("label[for=" + radio.id + "]")!.closest(RADIO_GROUP)!.closest("section")!.id).toBe("look");
    // IMDb rating on posters (cat_rating): two radios "off" (by default), "on" with their cards on #look.
    const ratings = Array.from(form.querySelectorAll<HTMLInputElement>("input[name=" + NAME.catRating + "]"));
    expect(ratings.map((radio) => [radio.type, radio.value, radio.checked])).toEqual([["radio", "off", true], ["radio", "on", false]]);
    for (const radio of ratings)
      expect(doc.querySelector("label[for=" + radio.id + "]")!.closest(RADIO_GROUP)!.closest("section")!.id).toBe("look");
    // Melange tab in the top menu (topmenu; the fixtures are of r25, the block is of r24 or newer): two radios "off" (by
    // default), "on" with their cards last on #look, then topmenu_was (hidden: the answer as the page came); the script
    // needs no name of the radios.
    const tabs = Array.from(form.querySelectorAll<HTMLInputElement>("input[name=topmenu]"));
    expect(tabs.map((radio) => [radio.type, radio.value, radio.checked])).toEqual([["radio", "off", true], ["radio", "on", false]]);
    for (const radio of tabs)
      expect(doc.querySelector("label[for=" + radio.id + "]")!.closest(RADIO_GROUP)!.closest("section")!.id).toBe("look");
    const tabWas = doc.getElementById(ID.topmenuWas) as HTMLInputElement;
    expect([tabWas.type, tabWas.name, tabWas.value]).toEqual(["hidden", "topmenu_was", "off"]);
    expect([doc.querySelector("#look")!.lastElementChild === tabWas,
      tabWas.previousElementSibling === doc.querySelector("label[for=" + tabs[1]!.id + "]")!.closest(RADIO_GROUP)]).toEqual([true, true]);
    // Own card (cat_card, 0.59.0-0.69.1): gone in 0.70.0, the own card is always on; no field of it, none of its "was".
    expect(form.querySelectorAll("input[name=cat_card], input[name=cat_card_was]").length).toBe(0);
    // The age, the IMDb ratings of movies and series of What not to show (cat_age 0.65.0, the ratings 0.70.0): a list each
    // (select) under its label, "all" by default (filled: age "12", movies "65"), a part of the line of the main screen
    // each but that of any rating (the age: all ages of all), on #hide.
    const filled = name === "filled" || name === "en";
    for (const [listName, selected, values] of [
      [NAME.catAge, filled ? "12" : VALUE.all, [VALUE.all, "16", "12", "6", "0"]],
      [NAME.catImdbMovie, filled ? "65" : VALUE.all, [VALUE.all, "50", "55", "60", "65", "70", "75", "80"]],
      [NAME.catImdbSeries, VALUE.all, [VALUE.all, "50", "55", "60", "65", "70", "75", "80"]],
    ] as const) {
      const lists = Array.from(form.querySelectorAll<HTMLSelectElement>("[name=" + listName + "]"));
      expect(lists.map((list) => [list.tagName, list.closest("section")!.id])).toEqual([["SELECT", "hide"]]);
      const list = lists[0]!;
      expect(Array.from(list.options).map((option) => [option.value, !!option.getAttribute(DATA.short)])).toEqual(
        values.map((value) => [value, listName === NAME.catAge || value !== VALUE.all]));
      expect(list.value).toBe(selected);
      expect(list.previousElementSibling!.matches("label[for=" + list.id + "]")).toBe(true);
    }
    // The rows of the catalog: one field on #rows, not of type hidden (the bar counts only others), nothing to read by eye.
    const rowsField = form.querySelectorAll<HTMLInputElement>("input[name=cat_rows]");
    expect(Array.from(rowsField).map((field) => [field.id, field.type, field.hidden, field.closest("section")!.id])).toEqual([[ID.rowsValue, "text", true, "rows"]]);
    // The bar of the save under the screens: its results, "Hide" of them (a button, not a submit), its button the save.
    expect(doc.querySelector("#" + ID.bar + " #" + ID.saveResult + "+ button#" + ID.hideResult + "[type=button][hidden] + * #" + ID.dirty + "+ button." + CLS.save)).not.toBeNull();
    expect(form.querySelectorAll(JACRED_RADIOS + "[type=radio]").length).toBe(form.querySelectorAll("input[name=" + NAME.jacred + "]").length);
    // Every built-in JacRed is a radio of the choice with its id.
    const builtins = form.querySelectorAll<HTMLInputElement>("input." + CLS.jacredBuiltin);
    expect(builtins.length).toBeGreaterThan(1);
    builtins.forEach((radio) => expect([radio.name, radio.getAttribute(DATA.jacredId)]).toEqual([NAME.jacred, radio.value]));
    // The templates of each mode: radios with their cards in a group (0.44.0), each with its short name; the lines of
    // the marks too, in the box of its marks before the cards.
    for (const [templateName, marks] of [[NAME.template, ID.templateTplMarks], [NAME.templateP2p, ID.templateP2pTplMarks]] as const) {
      const radios = form.querySelectorAll<HTMLInputElement>("input[type=radio][name=" + templateName + "]");
      expect(radios.length).toBe(2);
      radios.forEach((radio) =>
        expect([radio.getAttribute(DATA.short) || "", !!form.querySelector('label[for="' + radio.id + '"]')!.closest(RADIO_GROUP)]).toEqual([
          expect.stringMatching(/./),
          true,
        ]),
      );
      const lines = doc.querySelectorAll("#" + marks + " [" + DATA.tplMark + "]");
      expect(Array.from(lines, (line) => [line.getAttribute(DATA.tplMark), !!line.getAttribute(DATA.short)])).toEqual([["custom", true], [VALUE.none, true]]);
    }
    const jrp = doc.getElementById(ID.jacredText)!;
    expect([jrp.hasAttribute(DATA.made), jrp.hasAttribute(DATA.own)]).toEqual([true, true]);
    // A card of "Compare speed" for every JacRed (data-jr: the value of its radio).
    expect(Array.from(doc.querySelectorAll("." + CLS.jacredSpeed)).map((card) => card.getAttribute(DATA.jacredOf))).toEqual(
      Array.from(form.querySelectorAll<HTMLInputElement>(JACRED_RADIOS)).map((radio) => radio.value),
    );
    // The AIOStreams servers (0.44.0): radios with their cards in a group of #cfg, each with data-tmdb; no select.
    const servers = form.querySelectorAll<HTMLInputElement>(AIO_SERVER_RADIOS);
    expect([servers.length > 1, form.querySelectorAll("select[name=" + NAME.aioServer + "]").length]).toEqual([true, 0]);
    servers.forEach((radio) => {
      expect([radio.type, radio.getAttribute(DATA.tmdb)]).toEqual(["radio", expect.stringMatching(/^[01]$/)]);
      expect(doc.querySelector("label[for=" + radio.id + "]")!.closest(RADIO_GROUP)!.closest("section")!.id).toBe("cfg");
    });
    // A server JacRed answers 403: the id of that JacRed, a radio of the choice.
    const refused = form.querySelectorAll<HTMLInputElement>(AIO_SERVER_RADIOS + "[" + DATA.jr403 + "]");
    expect(refused.length).toBeGreaterThan(0);
    refused.forEach((radio) =>
      expect(form.querySelectorAll(JACRED_RADIOS + "[value='" + radio.getAttribute(DATA.jr403) + "']").length).toBe(1),
    );
    // A server asking JacRed itself in P2P (Torznab): "1"; the own one never.
    const torznab = form.querySelectorAll<HTMLInputElement>(AIO_SERVER_RADIOS + "[" + DATA.p2pTorznab + "]");
    expect(Array.from(torznab).map((radio) => [radio.value, radio.getAttribute(DATA.p2pTorznab)])).toEqual([
      ["https://aiostreams.kompotik.com", "1"],
    ]);

    // Every eye: a button for a field there, masked.
    const eyes = doc.querySelectorAll("." + CLS.eye);
    expect(eyes.length).toBeGreaterThan(0);
    eyes.forEach((eye) => {
      const field = doc.getElementById(eye.getAttribute(DATA.eyeFor) || "");
      expect([eye.tagName, field ? field.classList.contains(CLS.secret) : null]).toEqual(["BUTTON", true]);
    });
    expect(doc.querySelectorAll("." + CLS.eye + "[" + DATA.eyeFor + "=" + ID.confPass + "]").length).toBe(1);
  });

  test("speed: the line of each test on #speed, the parts of each test on its screen; the line on the main screen, the buttons and the links under the keys (in the box of the key) hidden without the script; #init.speed - the names of the servers and the window", () => {
    const { doc, init } = open(name, { start: false });
    expect(doc.getElementById("rspeed")!.hidden).toBe(true);
    for (const test of Object.values(SPEED)) {
      expect(doc.querySelectorAll("section#speed a.row#r" + test.screen + "[href='#" + test.screen + "'] #d" + test.screen + ".dot.none").length).toBe(1);
      expect(doc.querySelectorAll("#r" + test.screen + " #v" + test.screen).length).toBe(1);
      for (const id of [test.phrase, test.out, test.button, test.left])
        expect([id, doc.querySelectorAll("#" + id).length, doc.getElementById(id)!.closest("section")!.id]).toEqual([id, 1, test.screen]);
      expect([doc.getElementById(test.button)!.tagName, doc.getElementById(test.button)!.hidden, doc.getElementById(test.left)!.hidden]).toEqual(["BUTTON", true, true]);
      if (test.link) {
        const link = doc.getElementById(test.link)!;
        expect([link.hidden, link.parentElement!.id, link.querySelector("a")!.getAttribute("href")]).toEqual([true, test.link === SPEED.rd.link ? ID.rdBox : ID.tbBox, "#" + test.screen]);
      }
    }
    const speed = init.speed as { win: unknown; rd: [string, string][]; tb: Record<string, string> };
    expect(speed.win).toBe(6);
    expect(speed.rd.map(([id]) => id)).toEqual(["ams", "rbx", "cf"]);
    expect(Object.keys(speed.tb).length).toBe(17);
    expect([...speed.rd.map(([, n]) => n), ...Object.values(speed.tb)].every((n) => typeof n === "string" && n !== "")).toBe(true);
  });

  test("the values of VALUE: own of the answer, the server and JacRed; none a mark of the template", () => {
    const { doc, form } = open(name, { start: false });
    expect([
      form.querySelectorAll("input[type=radio][name=" + NAME.watch + "][value=" + VALUE.own + "]").length,
      form.querySelectorAll(AIO_SERVER_RADIOS + "[type=radio][value=" + VALUE.own + "]").length,
      form.querySelectorAll(JACRED_RADIOS + "[type=radio][value=" + VALUE.own + "]").length,
      doc.querySelectorAll("#" + ID.templateTplMarks + " [" + DATA.tplMark + "=" + VALUE.none + "]").length,
      doc.querySelectorAll("#" + ID.templateP2pTplMarks + " [" + DATA.tplMark + "=" + VALUE.none + "]").length,
    ]).toEqual([1, 1, 1, 1, 1]);
  });

  test("every box the script writes a result or a message into: aria-live polite (a screen reader says it)", () => {
    const { doc } = open(name, { start: false });
    const ids = [ID.tsResult, ID.manifestResult, ID.aioOwnResult, ID.rdResult, ID.tbResult, ID.tmdbResult, ID.copyResult,
      ID.jacredResult, ID.jacredSpeed, ID.saveResult, ID.message, ...Object.values(SPEED).map((test) => test.out)];
    const boxes = [...ids.map((id) => doc.getElementById(id)!), ...Array.from(doc.querySelectorAll("." + CLS.serverResult))];
    expect(boxes.length).toBe(ids.length + 5);
    for (const box of boxes) expect([box.id || box.className, box.getAttribute("aria-live")]).toEqual([box.id || box.className, "polite"]);
  });

  test("server blocks: each of s<n>_<key> for its n, a check and a result", () => {
    const { form } = open(name, { start: false });
    const blocks = form.querySelectorAll(SERVER_BLOCK);
    expect(blocks.length).toBe(5);
    blocks.forEach((block, i) => {
      const keys: string[] = [];
      block.querySelectorAll<HTMLInputElement>("input,select").forEach((field) => {
        const match = SERVER_FIELD.exec(field.name);
        // The hidden "0" of a checkbox (below) is not a field of its own.
        if (match && field.type !== "hidden") {
          expect(match[1]).toBe(String(i + 1));
          keys.push(match[2]!);
        }
      });
      expect(keys.sort()).toEqual(["cache", "category", "name", "no_verify", "pass", "tags", "type", "url", "user"]);
      const checked = keys.filter((key) => SERVER_CHECK_FIELD.test("s" + (i + 1) + "_" + key));
      expect(checked.sort()).toEqual(["category", "no_verify", "pass", "tags", "type", "url", "user"]);
      // "Do not verify the certificate": right under the address, a checkbox posting "1" in a label with its text,
      // the hidden "0" of its name before it (off is posted too: none is a form of a version before).
      const address = block.querySelector<HTMLInputElement>('[name="s' + (i + 1) + '_url"]')!;
      const off = address.parentElement!.nextElementSibling as HTMLInputElement;
      const label = off.nextElementSibling!;
      const box = label.querySelector<HTMLInputElement>("input")!;
      expect([off.tagName, off.type, off.name, off.value]).toEqual(["INPUT", "hidden", "s" + (i + 1) + "_no_verify", "0"]);
      expect([label.tagName, label.className, box.type, box.name, box.value]).toEqual(["LABEL", "cr", "checkbox", off.name, "1"]);
      expect(label.textContent).not.toBe("");
      expect(block.querySelectorAll("button." + CLS.serverCheck).length).toBe(1);
      expect(block.querySelectorAll("." + CLS.serverResult).length).toBe(1);
      expect(block.querySelector("input[type=text]")!.getAttribute("name")).toBe("s" + (i + 1) + "_name");
    });
  });

  // The CSS, no script (0.49.0): #adv stays in every mode (else no way to turn "Без торрентов" off).
  test.each([
    ["wd", "ntallow"],
    ["wd", "ntdeny"],
    ["wo", "ntallow"],
    ["wo", "ntdeny"],
    ["wl", "ntallow"],
    ["wl", "ntdeny"],
    ["wp", "ntallow"],
    ["wp", "ntdeny"],
  ])("the lines of the main screen with %s and %s", (watch, answer) => {
    const { doc } = open(name, { start: false });
    doc.querySelector<HTMLInputElement>("#" + watch)!.checked = true;
    doc.querySelector<HTMLInputElement>("#" + answer)!.checked = true;
    const hidden = (el: Element) => HIDES.some((selector) => el.matches(selector));
    const shown = (id: string) => !hidden(doc.getElementById(id)!);
    const off = answer === "ntdeny" && watch !== "wp";
    expect([shown("radv"), shown("rtorr"), shown("rdl")]).toEqual([true, !off, !off]);
    // One line between neighbours, none on top of a list, whichever lines are left: #home lays the rows out as a grid
    // with a 1px gap (hidden rows take no cell), each row draws its line into the gap above it; the first one is
    // clipped by the list.
    expect(HOME_LIST).toBe("#home .list{display:grid;gap:1px}");
    expect(HOME_ROW).toBe("#home .row{border-top:0;box-shadow:0 -1px 0 var(--line)}");
    doc.querySelectorAll("#home .list").forEach((list) => {
      const rows = Array.from(list.children).filter((row) => !hidden(row));
      expect(rows.length).toBeGreaterThan(0);
      expect(rows.map((row) => HOME_ROW_SEL.some((selector) => row.matches(selector)))).toEqual(rows.map(() => true));
    });
    expect(CSS.some((line) => line.includes("#radv"))).toBe(false);
    // The value of the line: only with "Без торрентов" in effect.
    const value = doc.querySelector("#vadv span")!;
    const advOff = doc.documentElement.lang === "en" ? "Torrents are off" : "Торренты выключены";
    expect([doc.querySelectorAll("#vadv span").length, value.textContent, hidden(value)]).toEqual([1, advOff, !off]);
    // "Запуск торрентов" on the screen: not with "Торренты".
    expect(hidden(doc.querySelector("#adv p.lbl")!)).toBe(watch === "wp");
    // Skip intro and credits: whatever is chosen.
    expect(hidden(doc.getElementById("mrk1")!.nextElementSibling!.closest(".choice")!)).toBe(false);
  });

  test("the screens: each a section with a link back to #home (the speed tests, right after #speed: to it), #home last, the bar after it", () => {
    const { doc, form } = open(name, { start: false });
    const screens = Array.from(form.querySelectorAll("section." + CLS.screen));
    const tests: string[] = Object.values(SPEED).map((test) => test.screen);
    expect(screens.map((screen) => screen.id)).toEqual([...ROWS.flatMap((row) => (row === "speed" ? [row, ...tests] : [row])), "home"]);
    for (const screen of screens.slice(0, -1))
      expect([screen.id, screen.querySelectorAll(":scope > a.back[href='#" + (tests.includes(screen.id) ? "speed" : "home") + "']").length]).toEqual([screen.id, 1]);
    expect(screens[screens.length - 1]!.nextElementSibling!.id).toBe(ID.bar);
    // The message of PHP above the form.
    expect(doc.getElementById(ID.message)!.nextElementSibling).toBe(form);
  });

  test("the form: action settings?t=<token>, the reset is a submit of aio_reset; one form", () => {
    const { form, doc } = open(name, { start: false });
    expect(form.getAttribute("action")).toMatch(/^settings\?t=[0-9a-f]{32}$/);
    expect(doc.forms.length).toBe(1);
    const reset = doc.getElementById(ID.resetConf)!;
    expect([reset.getAttribute("type"), reset.getAttribute("name")]).toEqual(["submit", "aio_reset"]);
  });
});
