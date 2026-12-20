// The save without leaving the page: the form by fetch, then the config of the server (aio_sync).

import type { Aio } from "./aio";
import type { Api, ConfHow, Save, SaveError } from "./api";
import type { Bar, Values } from "./bar";
import { byId, checkedValue, CLS, ID, type Page, query, trimmed, tsUserinfo } from "./dom";
import type { Home } from "./home";
import { failureText, type Texts } from "./i18n";
import type { Lock } from "./lock";
import type { Marks } from "./marks";
import type { Profiles } from "./profiles";
import { addLine, encodedOr, setLine, show } from "./ui";

type Control = HTMLInputElement | HTMLSelectElement | HTMLButtonElement;

// The fields as the browser posts them. A lone surrogate in a field: URIError.
function serialize(form: HTMLFormElement): string[] {
  const pairs: string[] = [],
    controls = form.elements;
  for (let i = 0; i < controls.length; i++) {
    const control = controls[i] as Control;
    if (!control.name || control.disabled || control.tagName === "BUTTON") continue;
    if ((control.type === "checkbox" || control.type === "radio") && !(control as HTMLInputElement).checked) continue;
    pairs.push(encodeURIComponent(control.name) + "=" + encodeURIComponent(control.value));
  }
  return pairs;
}

// The texts of the config after the save, by the aio of its answer: on the button while it goes, and when it got
// no answer (saved already: the text tells which button to press again).
const CONF_TEXTS: Record<ConfHow, readonly [keyof Texts, keyof Texts]> = {
  create: ["creating", "notCreated"],
  update: ["updating", "notUpdated"],
  reset: ["resetting", "notReset"],
};

// changed: the main screen and the bar follow (a config made, the values saved); profiles: the editor of the sources
// (null: none on the page) - a save of its source stays on the page with it.
export function setupSave(page: Page, api: Api, lock: Lock, aio: Aio, marks: Marks, bar: Bar, home: Home, changed: () => void,
  profiles: Profiles | null, testing: () => boolean): void {
  const { doc, form, texts } = page;
  const button = query<HTMLButtonElement>(form, "." + CLS.save);
  const results = () => byId(doc, ID.saveResult);
  const templates = aio.templateNames();

  // The config of the chosen server after the save (of the source of the editor saved: prof, its id): its result
  // replaces the "creating" line; failed, the line "Saved" (savedLine) says only the settings on the Dune are (and not
  // the keys held, if any is not written).
  // heldKeys: the keys of Debrid the save did not write, as posted - sent with it; those not in "held" of its answer
  // (whatever its ok and skip) are written (saved as posted), the others and all of them with no answer stay a
  // change: "Save" posts them again.
  function syncConf(how: ConfHow, savedLine: HTMLElement, prof: string | null, heldKeys: Values): void {
    const [going, failed] = CONF_TEXTS[how];
    button.textContent = texts[going];
    const line = addLine(results(), "hint", button.textContent);
    api.aioSync(how === "reset", prof, heldKeys).then((result) => {
      if (result.kind === "data") {
        const sync = result.data;
        for (const name in heldKeys) if (sync.held.indexOf(name) < 0) bar.rebaseField(name, heldKeys[name]);
        aio.applySync(sync, how === "reset");
        // Hidden by "Hide" meanwhile: gone already.
        if (sync.skip && line.parentNode) line.parentNode.removeChild(line);
        else setLine(line, sync.ok ? "ok" : "err", sync.msg);
        // Its field marked as of a save error (no Debrid key, the own server).
        if (!sync.ok) marks.show([{ msg: sync.msg, field: sync.field }]);
        // The sources after it: a config made or forgotten (ready).
        if (sync.profiles && profiles) profiles.update(sync.profiles);
      } else if (result.kind !== "http") setLine(line, "err", texts[failed]);
      else setLine(line, "err", failureText(texts, result));
      // The keys not written: those in "held" of its answer (whatever ok is), all of them with no answer. The line on
      // the Dune says so; the line of the server follows its ok.
      const notWritten = result.kind === "data" ? result.data.held : Object.keys(heldKeys);
      const kept = Object.keys(heldKeys).filter((name) => notWritten.indexOf(name) >= 0).length;
      if (result.kind !== "data" || !result.data.ok || kept)
        savedLine.textContent = kept > 1 ? texts.savedOnDuneKeys : kept ? texts.savedOnDuneKey : texts.savedOnDune;
      const before = templates.map((name) => checkedValue(form, name));
      aio.render();
      // The template of the config found (a mark "none" no more) is no change either; the rest typed meanwhile is.
      templates.forEach((name, i) => {
        if (checkedValue(form, name) !== before[i]) bar.rebaseField(name);
      });
      changed();
    });
  }
  // The list under the button stays; the fields of the errors marked.
  function showErrors(errors: SaveError[]): void {
    show(results(), "err", errors.map((error) => error.msg));
    marks.show(errors);
  }
  // A login and password typed in the address are saved in their fields (mel_cgi_ts_parse): so on the page too, or
  // a next save takes them from the address again, not the fields. posted -> the values saved.
  function moveTsUserinfo(posted: Values): Values {
    const [addr, typedUser, pass] = tsUserinfo(trimmed(posted.ts ?? ""));
    if (typedUser === null || pass === null) return posted;
    // The login stored trimmed (mel_ts_login).
    const saved: Values = { ...posted, ts: addr, ts_user: trimmed(typedUser), ts_pass: pass };
    // A field typed in meanwhile stays (a change).
    for (const [id, name] of [[ID.ts, "ts"], [ID.tsUser, "ts_user"], [ID.tsPass, "ts_pass"]] as const) {
      const field = byId<HTMLInputElement>(doc, id);
      if (field.value === posted[name]) field.value = saved[name]!;
    }
    return saved;
  }
  // posted: the values of the form as the save posted them.
  function saved(answer: Extract<Save, { ok: true }>, posted: Values): void {
    aio.rememberTemplate();
    // The keys of Debrid held (not written until the server takes the config), as posted.
    const heldKeys: Values = {};
    for (const name of answer.held) if (typeof posted[name] === "string") heldKeys[name] = posted[name];
    const held = Object.keys(heldKeys);
    if (!answer.notes.length && !answer.aio && !answer.prof && !held.length) {
      // The page again after a speed test that goes (the Dune would download on for nothing).
      lock.replace(answer.next, testing);
      return;
    }
    results().textContent = "";
    home.saved();
    // Staying on the page: what is saved is not a change any more; typed while it went still is, the keys held too.
    bar.rebase(moveTsUserinfo(posted), held);
    // The rows, the top menu and "Main Debrid" posted are now those the page came with: posted back unchanged, the
    // next save keeps the stored ones.
    const was: [string, string | undefined][] = [
      [ID.rowsWas, posted.cat_rows ?? ""],
      [ID.topmenuWas, posted.topmenu],
      [ID.debridMainWas, posted.debrid_main],
    ];
    for (const [id, value] of was) {
      const field = doc.getElementById(id) as HTMLInputElement | null;
      if (field && value !== undefined) field.value = value;
    }
    const savedLine = addLine(results(), "ok", texts.saved);
    if (answer.rows) addLine(results(), "ok", texts.rowsLater);
    for (const note of answer.notes) addLine(results(), note.level === "ok" ? "ok" : "warn", note.msg);
    // The source of the editor saved: the page stays of it (a new one has its id now).
    if (answer.prof && profiles) profiles.saved(answer.prof, answer.profiles);
    // A key held with no aio (none PHP sends): aio_sync goes all the same, or the key is never written.
    if (answer.aio || held.length) syncConf(answer.aio || "update", savedLine, answer.prof ? answer.prof.id : null, heldKeys);
  }
  function save(reset: boolean): void {
    const pairs = encodedOr(results(), texts.badChars, () => serialize(form));
    if (!pairs) return;
    const posted = bar.snapshot();
    if (reset) pairs.push("aio_reset=1");
    button.textContent = texts.saving;
    byId(doc, ID.message).textContent = "";
    results().textContent = "";
    marks.clear();
    api.save(pairs.join("&")).then((result) => {
      aio.render();
      if (result.kind !== "data") showErrors([{ msg: failureText(texts, result), field: null }]);
      else if (result.data.ok) saved(result.data, posted);
      else showErrors(result.data.errors);
      changed();
    });
  }

  form.addEventListener("submit", (event) => {
    event.preventDefault();
    if (lock.blocked()) return;
    // Another template with a config there: the save resets it, only asked.
    if (aio.resetPending()) {
      if (aio.confirmReset()) save(true);
      return;
    }
    save(false);
  });
  byId(doc, ID.resetConf).addEventListener("click", (event) => {
    event.preventDefault();
    if (lock.blocked() || !aio.confirmReset()) return;
    save(true);
  });
}
