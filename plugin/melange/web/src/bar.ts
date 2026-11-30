// The bar of the save (#bar): shown while there is something to save - the changes since the page came (or since
// the last save that stayed on it), their count in #dirty - or a save wanted with none (a config to create), or
// results of a save in #sr (until "Hide", #srx).

import { byId, ID, type Page } from "./dom";
import { plural } from "./i18n";

export interface Bar {
  // After a change of the form.
  render(): void;
  // The values of the form now: what a save posts.
  snapshot(): Values;
  // After a save: the values posted (snapshot) are the ones saved. held: its fields not written yet - a change each,
  // whatever its value (the one of the page may not be the one stored), until rebaseField of it or the next save.
  rebase(saved: Values, held?: string[]): void;
  // A field set by the script (the template found by aio_sync): its value now is no change. value: the one saved
  // (a key held, written by aio_sync), not the one in the field now. Held no more.
  rebaseField(name: string, value?: string): void;
  // Something to save: a change, or a save wanted with none.
  pending(): boolean;
}

export type Values = Record<string, string>;

type Control = HTMLInputElement | HTMLSelectElement | HTMLButtonElement;

// The values of the controls posted, by name (a radio group: the value checked, none - "", as a mark of the template);
// not the hidden ones (the script's or PHP's own, as aio_tpl_seen), not the buttons.
function values(form: HTMLFormElement): Values {
  const out: Values = {};
  const controls = form.elements;
  for (let i = 0; i < controls.length; i++) {
    const control = controls[i] as Control;
    if (!control.name || control.tagName === "BUTTON" || control.type === "hidden") continue;
    if (control.type === "radio" || control.type === "checkbox") {
      if (!(control.name in out)) out[control.name] = "";
      if ((control as HTMLInputElement).checked) out[control.name] = control.value;
      continue;
    }
    out[control.name] = control.value;
  }
  return out;
}

// wanted: a save is wanted with no change (Aio), saving: a save goes (Lock).
export function setupBar(page: Page, wanted: () => boolean, saving: () => boolean): Bar {
  const { doc, form, texts } = page;
  const bar = byId(doc, ID.bar),
    dirty = byId(doc, ID.dirty),
    results = byId(doc, ID.saveResult),
    hide = byId(doc, ID.hideResult),
    lang = doc.documentElement.lang;
  let base = values(form);
  let heldNow: string[] = [];

  function changes(): number {
    const now = values(form);
    let count = 0;
    for (const name in now) if (now[name] !== base[name] || heldNow.indexOf(name) >= 0) count++;
    return count;
  }
  function render(): void {
    const count = changes();
    dirty.textContent = count ? plural(texts, lang, count) : "";
    hide.hidden = !results.firstChild || saving();
    bar.hidden = !count && !wanted() && !saving() && !results.firstChild;
  }
  hide.addEventListener("click", () => {
    results.textContent = "";
    render();
  });
  render();
  return {
    render: render,
    snapshot: () => values(form),
    rebase(saved: Values, held: string[] = []): void {
      base = { ...saved };
      heldNow = held;
      render();
    },
    rebaseField(name: string, value?: string): void {
      base[name] = value !== undefined ? value : values(form)[name]!;
      heldNow = heldNow.filter((held) => held !== name);
      render();
    },
    pending: () => changes() > 0 || wanted(),
  };
}
