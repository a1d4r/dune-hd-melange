// §2.2 Servers: "Add server", "Duplicate" (the name cut without splitting a surrogate pair), "Check" of a block.

import { afterEach, describe, expect, mock, test } from "bun:test";
import { CLS, ID } from "../src/dom";
import { cleanup, flush, json, later, lines, open, type Page, shown, TOKEN } from "./harness";

afterEach(cleanup);

const blocks = (page: Page) => Array.from(page.doc.querySelectorAll<HTMLDetailsElement>("details." + CLS.serverBlock));
const dup = (page: Page, blockNo: number) => blocks(page)[blockNo - 1]!.querySelector<HTMLButtonElement>("." + CLS.serverDup)!;
const result = (page: Page, blockNo: number) => blocks(page)[blockNo - 1]!.querySelector<HTMLElement>("." + CLS.serverResult)!;
const value = (page: Page, name: string) => page.field<HTMLInputElement>(name).value;
// "Do not verify the certificate" of a block: its checkbox (not the hidden "0" before it).
const noVerify = (page: Page, blockNo: number) =>
  page.doc.querySelector<HTMLInputElement>('input[type=checkbox][name="s' + blockNo + '_no_verify"]')!;
const tick = (page: Page, blockNo: number, on: boolean) => {
  noVerify(page, blockNo).checked = on;
  noVerify(page, blockNo).dispatchEvent(new page.doc.defaultView!.Event("change", { bubbles: true }));
};
const dirty = (page: Page) => (page.el(ID.bar).hidden ? null : page.el(ID.dirty).textContent);

describe("Add server", () => {
  test("the first hidden block shown, opened, its first field focused; Add gone with the last hidden one", async () => {
    const page = open("filled");
    await page.click(ID.addServer);
    const second = blocks(page)[1]!;
    expect([shown(second), second.open]).toEqual([true, true]);
    expect(page.doc.activeElement).toBe(page.field("s2_name"));
    expect(page.el(ID.addServer).hidden).toBe(false);
    expect(dup(page, 1).disabled).toBe(false);
    for (let i = 0; i < 3; i++) await page.click(ID.addServer);
    expect(blocks(page).map(shown)).toEqual([true, true, true, true, true]);
    expect(page.el(ID.addServer).hidden).toBe(true);
    // No hidden block: every Duplicate disabled, its title tells why.
    expect(blocks(page).map((_block, i) => dup(page, i + 1).disabled)).toEqual([true, true, true, true, true]);
    expect(blocks(page).map((_block, i) => dup(page, i + 1).title)).toEqual(Array(5).fill(page.init.i18n.serversFull));
  });
});

describe("Duplicate", () => {
  test("every field copied into the next hidden block, name + suffix, result cleared, shown, scrolled, focused", () => {
    const page = open("filled");
    page.field<HTMLSelectElement>("s1_cache").value = "torbox";
    page.type("s1_tags", "a,b");
    result(page, 2).textContent = "old";
    const target = blocks(page)[1]!;
    const scroll = mock(() => {});
    target.scrollIntoView = scroll;
    dup(page, 1).click();
    expect(["url", "user", "pass", "category", "tags", "cache"].map((key) => value(page, "s2_" + key))).toEqual([
      "http://192.168.1.10:8080", "admin", "test-pass", "movies", "a,b", "torbox",
    ]);
    expect(value(page, "s2_name")).toBe("qBittorrent" + page.init.i18n.copySuffix);
    expect(value(page, "s1_name")).toBe("qBittorrent");
    expect(result(page, 2).textContent).toBe("");
    expect([shown(target), target.open]).toEqual([true, true]);
    expect(scroll).toHaveBeenCalledTimes(1);
    expect(page.doc.activeElement).toBe(page.field("s2_name"));
    expect(page.el(ID.addServer).hidden).toBe(false);
    // No event of a field: the line of the main screen and the bar follow anyway.
    expect(page.el("vdl").textContent).toBe("qBittorrent, qBittorrent" + page.init.i18n.copySuffix);
    expect(page.el(ID.bar).hidden).toBe(false);
  });

  test("\"Do not verify the certificate\" copied as it is on the form: on, and off over a block left on", () => {
    const page = open("filled");
    tick(page, 1, true);
    dup(page, 1).click();
    expect([noVerify(page, 1).checked, noVerify(page, 2).checked]).toEqual([true, true]);
    tick(page, 1, false);
    // The third hidden block was on (a browser restored it).
    noVerify(page, 3).checked = true;
    dup(page, 1).click();
    expect([noVerify(page, 1).checked, noVerify(page, 3).checked]).toEqual([false, false]);
  });

  test("into the first hidden block, not the one after", () => {
    const page = open("filled");
    page.el(ID.addServer).click();
    page.el(ID.addServer).click();
    page.type("s3_url", "http://192.168.1.10:8083");
    dup(page, 1).click();
    expect(value(page, "s4_url")).toBe("http://192.168.1.10:8080");
    expect(value(page, "s3_url")).toBe("http://192.168.1.10:8083");
  });

  test("the name cut to 40 with the suffix, a surrogate pair never split", () => {
    const page = open("filled");
    const suffix = page.init.i18n.copySuffix;
    const keep = 40 - suffix.length;
    // The cut falls between the halves of the emoji: it goes whole.
    page.type("s1_name", "a".repeat(keep - 1) + "😀" + "bbb");
    dup(page, 1).click();
    expect(value(page, "s2_name")).toBe("a".repeat(keep - 1) + suffix);
    // A plain name: cut at keep.
    page.type("s1_name", "c".repeat(45));
    dup(page, 1).click();
    expect(value(page, "s3_name")).toBe("c".repeat(keep) + suffix);
    expect(value(page, "s3_name").length).toBe(40);
    // A whole pair before the cut stays.
    page.type("s1_name", "a".repeat(keep - 2) + "😀" + "bbb");
    dup(page, 1).click();
    expect(value(page, "s4_name")).toBe("a".repeat(keep - 2) + "😀" + suffix);
  });

  test("no name: Server <n> + suffix", () => {
    const page = open("filled");
    page.type("s1_name", "");
    dup(page, 1).click();
    expect(value(page, "s2_name")).toBe(page.init.i18n.server + " 1" + page.init.i18n.copySuffix);
  });

  test("a blank block: nothing copied", () => {
    const page = open("filled");
    page.el(ID.addServer).click();
    dup(page, 2).click();
    expect(blocks(page).map(shown)).toEqual([true, true, false, false, false]);
    expect(value(page, "s3_name")).toBe("");
  });
});

describe("Client of a block", () => {
  const labelOf = (page: Page, name: string) =>
    page.doc.querySelector<HTMLLabelElement>('label[for="' + page.field(name).id + '"]')!.textContent;
  const texts = (page: Page, blockNo: number) => [
    labelOf(page, "s" + blockNo + "_category"),
    labelOf(page, "s" + blockNo + "_tags"),
    page.field("s" + blockNo + "_url").placeholder,
  ];
  const QBT = ["Категория (необязательно)", "Теги через запятую (необязательно)", "http://192.168.1.10:8080"];
  const TR = ["Папка загрузки на сервере (необязательно)", "Метки через запятую (необязательно)", "http://192.168.1.10:9091"];
  // Download Station has no tags: their field is hidden, its label is of no matter.
  const SYN = ["Папка загрузки: общая папка/подпапка", "Метки через запятую (необязательно)", "http://192.168.1.10:5000"];
  // MeTube has no tags either (their label of no matter), nor "For the cache of".
  const MT = ["Подпапка в папке загрузок MeTube (необязательно)", "Метки через запятую (необязательно)", "http://192.168.1.10:8081"];
  const tagsShown = (page: Page, blockNo: number) =>
    shown(blocks(page)[blockNo - 1]!.querySelector<HTMLElement>("." + CLS.serverTags)!);
  const cacheShown = (page: Page, blockNo: number) =>
    shown(blocks(page)[blockNo - 1]!.querySelector<HTMLElement>("." + CLS.serverCache)!);

  test("Transmission chosen: the labels of category and tags, the address placeholder; back to qBittorrent", () => {
    const page = open("filled");
    expect(value(page, "s1_type")).toBe("qbt");
    expect(texts(page, 1)).toEqual(QBT);
    page.type("s1_type", "tr");
    expect(texts(page, 1)).toEqual(TR);
    // The values typed stay: the same keys on the server.
    expect([value(page, "s1_category"), value(page, "s1_url")]).toEqual(["movies", "http://192.168.1.10:8080"]);
    expect(texts(page, 2)).toEqual(QBT);
    page.type("s1_type", "qbt");
    expect(texts(page, 1)).toEqual(QBT);
  });

  test("Synology chosen: the label of the folder, the address placeholder, the tags hidden with their value; back", () => {
    const page = open("filled");
    page.type("s1_tags", "a,b");
    expect(tagsShown(page, 1)).toBe(true);
    page.type("s1_type", "syn");
    expect(texts(page, 1)).toEqual(SYN);
    expect([tagsShown(page, 1), tagsShown(page, 2)]).toEqual([false, true]);
    expect([value(page, "s1_category"), value(page, "s1_tags")]).toEqual(["movies", "a,b"]);
    page.type("s1_type", "tr");
    expect(texts(page, 1)).toEqual(TR);
    expect([tagsShown(page, 1), value(page, "s1_tags")]).toEqual([true, "a,b"]);
    page.type("s1_type", "syn");
    page.type("s1_type", "qbt");
    expect(texts(page, 1)).toEqual(QBT);
    expect([tagsShown(page, 1), value(page, "s1_tags")]).toEqual([true, "a,b"]);
  });

  test("a Synology block of the server (ownconf.html, the fifth): its texts, the tags hidden at load, the stored ones kept", () => {
    const page = open("ownconf");
    expect(value(page, "s5_type")).toBe("syn");
    expect(texts(page, 5)).toEqual(SYN);
    expect([1, 2, 3, 4, 5].map((blockNo) => tagsShown(page, blockNo))).toEqual([true, true, true, false, false]);
    expect(value(page, "s5_tags")).toBe("kept");
    expect(texts(page, 3)).toEqual(QBT);
    page.type("s5_type", "qbt");
    expect([tagsShown(page, 5), value(page, "s5_tags")]).toEqual([true, "kept"]);
  });

  test("MeTube chosen: the label of the subfolder, the address placeholder, the tags and the cache hidden with their values; back", () => {
    const page = open("filled");
    page.type("s1_tags", "a,b");
    page.field<HTMLSelectElement>("s1_cache").value = "torbox";
    expect([tagsShown(page, 1), cacheShown(page, 1)]).toEqual([true, true]);
    page.type("s1_type", "mt");
    expect(texts(page, 1)).toEqual(MT);
    expect([tagsShown(page, 1), cacheShown(page, 1), tagsShown(page, 2), cacheShown(page, 2)]).toEqual([false, false, true, true]);
    expect([value(page, "s1_category"), value(page, "s1_tags"), value(page, "s1_cache")]).toEqual(["movies", "a,b", "torbox"]);
    // Synology: the tags stay hidden, the cache is back.
    page.type("s1_type", "syn");
    expect([tagsShown(page, 1), cacheShown(page, 1)]).toEqual([false, true]);
    page.type("s1_type", "mt");
    page.type("s1_type", "qbt");
    expect(texts(page, 1)).toEqual(QBT);
    expect([tagsShown(page, 1), cacheShown(page, 1), value(page, "s1_cache")]).toEqual([true, true, "torbox"]);
  });

  test("a MeTube block of the server (ownconf.html, the fourth): its texts, the tags and the cache hidden at load, the stored ones kept", () => {
    const page = open("ownconf");
    expect(value(page, "s4_type")).toBe("mt");
    expect(texts(page, 4)).toEqual(MT);
    expect([1, 2, 3, 4, 5].map((blockNo) => cacheShown(page, blockNo))).toEqual([true, true, true, false, true]);
    expect([value(page, "s4_category"), value(page, "s4_tags"), value(page, "s4_cache")]).toEqual(["Melange", "kept", "torbox"]);
    page.type("s4_type", "tr");
    expect([tagsShown(page, 4), cacheShown(page, 4), value(page, "s4_tags")]).toEqual([true, true, "kept"]);
  });

  test("MeTube restored by the browser before the script: its texts, the tags and the cache hidden at load", () => {
    const page = open("filled", {
      before: (doc) => {
        doc.querySelector<HTMLSelectElement>('[name="s1_type"]')!.value = "mt";
      },
    });
    expect(texts(page, 1)).toEqual(MT);
    expect([tagsShown(page, 1), cacheShown(page, 1), cacheShown(page, 2)]).toEqual([false, false, true]);
  });

  test("a client restored by the browser before the script (Back, reload): its texts at load", () => {
    const page = open("filled", {
      before: (doc) => {
        doc.querySelector<HTMLSelectElement>('[name="s1_type"]')!.value = "tr";
      },
    });
    expect(texts(page, 1)).toEqual(TR);
    expect(texts(page, 2)).toEqual(QBT);
  });

  test("Synology restored by the browser before the script: its texts, the tags hidden at load", () => {
    const page = open("filled", {
      before: (doc) => {
        doc.querySelector<HTMLSelectElement>('[name="s1_type"]')!.value = "syn";
      },
    });
    expect(texts(page, 1)).toEqual(SYN);
    expect([tagsShown(page, 1), tagsShown(page, 2)]).toEqual([false, true]);
  });

  test("Duplicate of a Transmission block: the client and its texts in the copy", () => {
    const page = open("filled");
    page.type("s1_type", "tr");
    dup(page, 1).click();
    expect(value(page, "s2_type")).toBe("tr");
    expect(texts(page, 2)).toEqual(TR);
  });

  test("Duplicate of a Synology block: the client, its texts and the hidden tags in the copy", () => {
    const page = open("filled");
    page.type("s1_tags", "a");
    page.type("s1_type", "syn");
    dup(page, 1).click();
    expect(value(page, "s2_type")).toBe("syn");
    expect(texts(page, 2)).toEqual(SYN);
    expect([tagsShown(page, 2), value(page, "s2_tags")]).toEqual([false, "a"]);
    // The next copy is of a qBittorrent block again: its tags are back.
    page.type("s1_type", "qbt");
    dup(page, 1).click();
    expect([value(page, "s3_type"), tagsShown(page, 3)]).toEqual(["qbt", true]);
  });

  test("Duplicate of a MeTube block: the client, its texts, the hidden tags and cache in the copy", () => {
    const page = open("filled");
    page.type("s1_type", "mt");
    dup(page, 1).click();
    expect(value(page, "s2_type")).toBe("mt");
    expect(texts(page, 2)).toEqual(MT);
    expect([tagsShown(page, 2), cacheShown(page, 2)]).toEqual([false, false]);
  });

  test("Check of a MeTube block posts type=mt", async () => {
    const page = open("filled");
    page.type("s1_type", "mt");
    page.replies.push(json({ ok: true, msg: "OK", lines: ["OK: вход принят · версия 2026.11.24"] }));
    blocks(page)[0]!.querySelector<HTMLButtonElement>("." + CLS.serverCheck)!.click();
    await flush();
    expect(page.calls[0]!.body).toBe(
      "type=mt&url=http%3A%2F%2F192.168.1.10%3A8080&no_verify=0&user=admin&pass=test-pass&category=movies&tags=",
    );
    expect(lines(result(page, 1))).toEqual([["ok", "OK: вход принят · версия 2026.11.24"]]);
  });

  test("Check of a Synology block posts type=syn", async () => {
    const page = open("filled");
    page.type("s1_type", "syn");
    const answer = ["OK: вход принят · версия 3.9-4627", "В Download Station не задана папка по умолчанию — закачки будут ждать"];
    page.replies.push(json({ ok: true, msg: answer.join("\n"), lines: answer }));
    blocks(page)[0]!.querySelector<HTMLButtonElement>("." + CLS.serverCheck)!.click();
    await flush();
    expect(page.calls[0]!.body).toBe(
      "type=syn&url=http%3A%2F%2F192.168.1.10%3A8080&no_verify=0&user=admin&pass=test-pass&category=movies&tags=",
    );
    expect(lines(result(page, 1))).toEqual(answer.map((line) => ["ok", line]));
  });

  test("Check of a Transmission block posts type=tr", async () => {
    const page = open("filled");
    page.type("s1_type", "tr");
    page.replies.push(json({ ok: true, msg: "OK", lines: ["OK: вход принят · версия 4.1.3"] }));
    blocks(page)[0]!.querySelector<HTMLButtonElement>("." + CLS.serverCheck)!.click();
    await flush();
    expect(page.calls[0]!.body).toBe(
      "type=tr&url=http%3A%2F%2F192.168.1.10%3A8080&no_verify=0&user=admin&pass=test-pass&category=movies&tags=",
    );
    expect(lines(result(page, 1))).toEqual([["ok", "OK: вход принят · версия 4.1.3"]]);
  });
});

describe("\"Do not verify the certificate\"", () => {
  test("off by default, on as stored (ownconf.html, the fifth); a blank block with it is still hidden", () => {
    const filled = open("filled");
    expect([1, 2, 3, 4, 5].map((blockNo) => noVerify(filled, blockNo).checked)).toEqual([false, false, false, false, false]);
    cleanup();
    const page = open("ownconf");
    expect([1, 2, 3, 4, 5].map((blockNo) => noVerify(page, blockNo).checked)).toEqual([false, false, false, false, true]);
    cleanup();
    const restored = open("filled", { before: (doc) => (doc.querySelector<HTMLInputElement>('input[type=checkbox][name="s2_no_verify"]')!.checked = true) });
    expect(blocks(restored).map(shown)).toEqual([true, false, false, false, false]);
  });

  test("a change the bar counts, back - none; saved as the browser posts it: 0 then 1 when on, 0 alone when off", async () => {
    const page = open("filled");
    expect(dirty(page)).toBeNull();
    tick(page, 1, true);
    expect(dirty(page)).toBe("1 изменение");
    tick(page, 1, false);
    expect(dirty(page)).toBeNull();
    tick(page, 1, true);
    page.replies.push(json({ ok: true, next: "", notes: [{ level: "ok", msg: "note" }], aio: null, rows: false }));
    page.form.dispatchEvent(new page.doc.defaultView!.Event("submit", { bubbles: true, cancelable: true }));
    await flush();
    const body = page.calls[0]!.body!;
    expect(body).toContain("&s1_no_verify=0&s1_no_verify=1&");
    expect(body).toContain("&s2_no_verify=0&s2_user=");
    // Saved: no change any more.
    expect(dirty(page)).toBe("");
  });

  test("Check posts it as it is on the form, not as stored: 1 on, 0 off, of the three clients", async () => {
    const page = open("filled");
    const check = blocks(page)[0]!.querySelector<HTMLButtonElement>("." + CLS.serverCheck)!;
    const bodies: string[] = [];
    for (const [client, on] of [["qbt", true], ["tr", true], ["syn", true], ["syn", false]] as const) {
      page.type("s1_type", client);
      tick(page, 1, on);
      page.replies.push(json({ ok: true, msg: "ok", lines: ["ok"] }));
      check.click();
      await flush();
      bodies.push(page.calls[page.calls.length - 1]!.body!.replace(/&user=.*/, ""));
    }
    const url = "&url=http%3A%2F%2F192.168.1.10%3A8080&no_verify=";
    expect(bodies).toEqual(["type=qbt" + url + "1", "type=tr" + url + "1", "type=syn" + url + "1", "type=syn" + url + "0"]);
  });
});

describe("Check of a block", () => {
  test("POST srv_check with type, url, no_verify, user, pass, category, tags of its block; disabled and Checking… while it goes", async () => {
    const page = open("filled");
    const button = blocks(page)[0]!.querySelector<HTMLButtonElement>("." + CLS.serverCheck)!;
    const answer = later();
    page.replies.push(answer.reply);
    page.type("s1_tags", "x y&z");
    button.click();
    await flush();
    expect(page.calls).toEqual([
      {
        method: "POST",
        url: TOKEN + "&a=srv_check&ajax=1",
        body: "type=qbt&url=http%3A%2F%2F192.168.1.10%3A8080&no_verify=0&user=admin&pass=test-pass&category=movies&tags=x%20y%26z",
        contentType: "application/x-www-form-urlencoded",
      },
    ]);
    expect(button.disabled).toBe(true);
    expect(lines(result(page, 1))).toEqual([["hint", page.init.i18n.checking]]);
    answer.resolve(json({ ok: true, msg: "ok", lines: ["Connected", "qBittorrent v5"] }));
    await flush();
    expect(button.disabled).toBe(false);
    expect(lines(result(page, 1))).toEqual([["ok", "Connected"], ["ok", "qBittorrent v5"]]);
  });

  test("a lone surrogate in a field of the block: nothing sent, the button stays enabled", async () => {
    const page = open("filled");
    const button = blocks(page)[0]!.querySelector<HTMLButtonElement>("." + CLS.serverCheck)!;
    page.type("s1_pass", "\udc00pass");
    button.click();
    await flush();
    expect(page.calls).toEqual([]);
    expect(lines(result(page, 1))).toEqual([["err", page.init.i18n.badChars]]);
    expect(button.disabled).toBe(false);
  });

  test("no lines: msg; ok false: err; 403: the link is out of date", async () => {
    const page = open("filled");
    const button = blocks(page)[0]!.querySelector<HTMLButtonElement>("." + CLS.serverCheck)!;
    page.replies.push(json({ ok: false, msg: "Wrong password", lines: [] }), { text: "403 Forbidden\n", status: 403 });
    button.click();
    await flush();
    expect(lines(result(page, 1))).toEqual([["err", "Wrong password"]]);
    button.click();
    await flush();
    expect(lines(result(page, 1))).toEqual([["err", page.init.i18n.linkExpired]]);
    expect(lines(result(page, 2))).toEqual([]);
  });
});
