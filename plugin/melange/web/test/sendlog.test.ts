// "Send the log" of #log (mel_cgi_log_send_box, sendlog.ts): the box hidden without the script or fetch, shown with
// them; "What happened" not posted by a save and no change of the bar; a=log_send with what and from=phone; while it
// goes - the button held and named so; the code (with "Copy the code") or the line of PHP why; the failures of a
// request; held while a save goes; "Copy the code": Copied, or not - the warning.

import { afterEach, describe, expect, jest, mock, test } from "bun:test";
import { CLS, ID } from "../src/dom";
import { cleanup, FIXTURES, flush, HANG, json, later, lines, NET, open, type Page, setGlobal, TOKEN } from "./harness";

afterEach(cleanup);

const URL = TOKEN + "&a=log_send&ajax=1";
const button = (page: Page) => page.el<HTMLButtonElement>(ID.logSend);
const copy = (page: Page) => page.el<HTMLButtonElement>(ID.logCopy);
const result = (page: Page) => lines(page.el(ID.logSendResult));
const codeLine = (page: Page, code: string) => page.init.i18n.logCode.replace("%s", code);
// The send button as seen: its text, disabled, aria-busy.
const state = (page: Page) => [button(page).textContent, button(page).disabled, button(page).getAttribute("aria-busy")];

describe("the box", () => {
  test.each([...FIXTURES])("%s: hidden as PHP makes it; in #log after Download the log; the field has no name=", (name) => {
    const page = open(name, { start: false });
    const box = page.el(ID.logSendBox);
    expect([box.hidden, box.closest("section")!.id, box.previousElementSibling!.getAttribute("href")]).toEqual([true, "log",
      TOKEN + "&a=log"]);
    const what = page.el<HTMLTextAreaElement>(ID.logWhat);
    expect([what.tagName, what.hasAttribute("name"), what.maxLength, copy(page).hidden, button(page).type]).toEqual(["TEXTAREA", false, 500,
      true, "button"]);
    expect(page.doc.querySelector("label[for=" + ID.logWhat + "]")).not.toBeNull();
  });

  test("with the script: shown; no fetch: stays hidden", () => {
    expect(open("filled").el(ID.logSendBox).hidden).toBe(false);
    cleanup();
    expect(open("filled", { before: () => setGlobal("fetch", undefined) }).el(ID.logSendBox).hidden).toBe(true);
  });

  test("text typed: no change to save (the bar stays hidden)", () => {
    const page = open("filled");
    page.type(ID.logWhat, "Сериал не открывается");
    page.el(ID.logWhat).dispatchEvent(new page.win.Event("input", { bubbles: true }) as unknown as Event);
    expect([page.el(ID.bar).hidden, page.el(ID.dirty).textContent]).toEqual([true, ""]);
  });
});

describe("Send the log", () => {
  test("posts what and from=phone; while it goes - Sending…, held, a 2nd click nothing; the code and Copy the code", async () => {
    const page = open("filled");
    const t = page.init.i18n;
    const sendText = button(page).textContent;
    page.type(ID.logWhat, "Сериал & «Матрица»\nне открывается");
    const reply = later();
    page.replies.push(reply.reply);
    await page.click(ID.logSend);
    expect(page.calls.map((call) => [call.method, call.url, call.body, call.contentType])).toEqual([["POST", URL,
      "what=" + encodeURIComponent("Сериал & «Матрица»\nне открывается") + "&from=phone", "application/x-www-form-urlencoded"]]);
    expect([state(page), result(page)]).toEqual([[t.logSending, true, "true"], []]);
    await page.click(ID.logSend);
    expect(page.calls.length).toBe(1);
    reply.resolve(json({ ok: true, code: "7K3Q-M2", days: 30 }));
    await flush();
    expect([state(page), result(page), copy(page).hidden]).toEqual([[sendText, false, null], [["ok", codeLine(page, "7K3Q-M2")]],
      false]);
  });

  test("nothing typed: what empty", async () => {
    const page = open("filled");
    page.replies.push(json({ ok: true, code: "7K3Q-M2", days: 30 }));
    await page.click(ID.logSend);
    expect(page.calls.map((call) => call.body)).toEqual(["what=&from=phone"]);
  });

  test("refused: the line of PHP, no Copy the code; a code shown before is gone", async () => {
    const page = open("filled");
    page.replies.push(json({ ok: true, code: "7K3Q-M2", days: 30 }));
    await page.click(ID.logSend);
    page.replies.push(json({ ok: false, err: "limit", status: 429, msg: "Лог недавно уже отправляли. Попробуйте через 10 минут." }));
    await page.click(ID.logSend);
    expect([result(page), copy(page).hidden, button(page).disabled]).toEqual([
      [["err", "Лог недавно уже отправляли. Попробуйте через 10 минут."]], true, false]);
  });

  test("a code as text, never as markup", async () => {
    const page = open("filled");
    page.replies.push(json({ ok: true, code: "<b>X</b>", days: 30 }));
    await page.click(ID.logSend);
    expect(page.el(ID.logSendResult).querySelector("b")).toBeNull();
    expect(result(page)).toEqual([["ok", codeLine(page, "<b>X</b>")]]);
  });

  test("an answer not of its shape: the HTTP error of its status", async () => {
    const page = open("filled");
    const http200 = page.init.i18n.httpError.replace("%d", "200");
    for (const body of [{ ok: true }, { ok: false }, { ok: "true", code: "7K3Q-M2" }]) {
      page.replies.push(json(body));
      await page.click(ID.logSend);
      expect(result(page)).toEqual([["err", http200]]);
    }
  });

  test("no connection; 403: the link expired, the button and the field held", async () => {
    const page = open("filled");
    page.replies.push(NET);
    await page.click(ID.logSend);
    expect(result(page)).toEqual([["err", page.init.i18n.noConnection]]);
    page.replies.push({ text: "403 Forbidden", status: 403 });
    await page.click(ID.logSend);
    expect([result(page), button(page).disabled, page.el<HTMLTextAreaElement>(ID.logWhat).disabled]).toEqual([
      [["err", page.init.i18n.linkExpired]], true, true]);
  });

  test("no answer in 150 s (not the 40 s of a check): aborted, the Dune did not answer", async () => {
    jest.useFakeTimers();
    const page = open("filled");
    page.replies.push(HANG);
    await page.click(ID.logSend);
    jest.advanceTimersByTime(149999);
    await flush();
    expect(state(page)).toEqual([page.init.i18n.logSending, true, "true"]);
    jest.advanceTimersByTime(1);
    await flush();
    expect(result(page)).toEqual([["err", "Дюна не ответила за 150 с — повторите"]]);
    expect(button(page).disabled).toBe(false);
  });

  test("a lone surrogate in the field: nothing sent or locked, the broken character said", async () => {
    const page = open("filled");
    page.type(ID.logWhat, "x\ud800y");
    await page.click(ID.logSend);
    expect([page.calls, result(page), state(page)[1]]).toEqual([[], [["err", page.init.i18n.badChars]], false]);
  });

  test("held while a save goes: disabled, a click starts nothing", async () => {
    const page = open("filled");
    const answer = later();
    page.replies.push(answer.reply);
    page.form.querySelector<HTMLButtonElement>("." + CLS.save)!.click();
    await flush();
    expect(button(page).disabled).toBe(true);
    button(page).click();
    await flush();
    expect(page.calls.length).toBe(1);
    answer.resolve(json({ ok: false, errors: [{ msg: "Bad", field: null }] }));
    await flush();
    expect(button(page).disabled).toBe(false);
  });
});

describe("Copy the code", () => {
  async function sent(page: Page): Promise<void> {
    page.replies.push(json({ ok: true, code: "7K3Q-M2", days: 30 }));
    await page.click(ID.logSend);
  }

  test("clipboard API in a secure context: the code copied, Copied; a new send - Copy the code again", async () => {
    const page = open("filled");
    const label = copy(page).textContent;
    const writeText = mock((_text: string) => Promise.resolve());
    setGlobal("navigator", { clipboard: { writeText: writeText } });
    setGlobal("window", { isSecureContext: true });
    await sent(page);
    await page.click(ID.logCopy);
    expect([writeText.mock.calls, copy(page).textContent]).toEqual([[["7K3Q-M2"]], page.init.i18n.logCopied]);
    const reply = later();
    page.replies.push(reply.reply);
    await page.click(ID.logSend);
    expect(copy(page).hidden).toBe(true);
    reply.resolve(json({ ok: true, code: "ABCD-EF", days: 30 }));
    await flush();
    expect([copy(page).hidden, copy(page).textContent]).toEqual([false, label]);
    await page.click(ID.logCopy);
    expect(writeText.mock.calls[1]).toEqual(["ABCD-EF"]);
  });

  test("over http, execCommand copies: Copied, the line of the code alone", async () => {
    const page = open("filled");
    (page.doc as unknown as { execCommand: () => boolean }).execCommand = () => true;
    await sent(page);
    await page.click(ID.logCopy);
    expect([copy(page).textContent, result(page)]).toEqual([page.init.i18n.logCopied, [["ok", codeLine(page, "7K3Q-M2")]]]);
  });

  test("not copied: the button as it was, the code stays in the line, the warning under it once", async () => {
    const page = open("filled");
    const label = copy(page).textContent;
    (page.doc as unknown as { execCommand: () => boolean }).execCommand = () => false;
    await sent(page);
    const expected: (string | [string, string][])[] = [label, [["ok", codeLine(page, "7K3Q-M2")], ["warn", page.init.i18n.logNotCopied]]];
    await page.click(ID.logCopy);
    expect([copy(page).textContent, result(page)]).toEqual(expected);
    await page.click(ID.logCopy);
    expect([copy(page).textContent, result(page)]).toEqual(expected);
  });
});
