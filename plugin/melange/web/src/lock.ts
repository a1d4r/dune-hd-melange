// The lock of the page: which buttons and links may go now.

import type { ApiHooks } from "./api";
import { byId, CLS, ID, type Page, query } from "./dom";
import { setBusy, show } from "./ui";

// A control the lock holds: a button of a request (disabled) or a link that reloads the page or leaves it
// (aria-disabled, its click not followed).
export type Control = HTMLButtonElement | HTMLAnchorElement;

// What may go on the page: no check while a save goes (a save stops "Compare speed" instead: Save is never held up
// by a check), nothing after an answer 403 (the token of the link is not the one of the Dune any more).
export interface Lock extends ApiHooks {
  // Holds a control that may not go while a save goes: a check, a link. Disabled while its request goes (run), while
  // a save goes, after a 403 and while its off() says so (render() after that changed). One taken off the page is let
  // go. A hold of a control held before adds its condition (none is replaced).
  hold(control: Control, off?: () => boolean): void;
  render(): void;
  run(button: HTMLButtonElement, on: boolean): void;
  saving(): boolean;
  // A save goes or the link expired: no check or save starts.
  blocked(): boolean;
  // The count of saves (and aio_sync) started so far: the probes of JacRed stop once it changed since their start.
  saves(): number;
  // An answer 403 came: every next request gets 403 too.
  expired(): boolean;
  // A click on the button may start it: nothing blocked, its request not going.
  free(control: Control): boolean;
  // location.replace(url): now, or once off() says no (a speed test goes: its page would be gone, the Dune would
  // download on for nothing). off() is asked again on every render().
  replace(url: string, off?: () => boolean): void;
}

// The save buttons (Save, Reset to the template) disabled while a save goes; after a 403 every control of the form
// disabled and one banner on top (#msg).
export function createLock(page: Page): Lock {
  const { doc, form, texts } = page;
  const saveButton = query<HTMLButtonElement>(form, "." + CLS.save),
    resetButton = byId<HTMLButtonElement>(doc, ID.resetConf);
  const held = new Map<Control, (() => boolean)[]>(),
    running = new Set<HTMLButtonElement>(),
    waiting: { url: string; off: () => boolean }[] = [];
  let saving = false,
    expired = false,
    saves = 0;
  const isButton = (control: Control): control is HTMLButtonElement => control.tagName === "BUTTON";
  function blockedBy(control: Control, offs?: (() => boolean)[]): boolean {
    return expired || saving || (isButton(control) && running.has(control)) || (!!offs && offs.some((one) => one()));
  }
  function blocked(control: Control): boolean {
    return blockedBy(control, held.get(control));
  }
  function flush(): void {
    while (waiting.length && !waiting[0]!.off()) location.replace(waiting.shift()!.url);
  }
  function render(): void {
    held.forEach((offs, control) => {
      if (!control.isConnected) held.delete(control);
      else {
        const off = blockedBy(control, offs);
        if (isButton(control)) control.disabled = off;
        else if (off) control.setAttribute("aria-disabled", "true");
        else control.removeAttribute("aria-disabled");
      }
    });
    saveButton.disabled = resetButton.disabled = expired || saving;
    setBusy(saveButton, saving);
    flush();
  }
  return {
    hold(control: Control, off?: () => boolean): void {
      const offs = held.get(control);
      if (offs) {
        if (off) offs.push(off);
      } else {
        if (!isButton(control))
          control.addEventListener("click", (event) => {
            if (blocked(control)) event.preventDefault();
          });
        held.set(control, off ? [off] : []);
      }
      render();
    },
    render: render,
    run(button: HTMLButtonElement, on: boolean): void {
      if (on) running.add(button);
      else running.delete(button);
      setBusy(button, on);
      render();
    },
    saving: () => saving,
    blocked: () => saving || expired,
    saves: () => saves,
    expired: () => expired,
    free: (control: Control) => !blocked(control),
    replace(url: string, off?: () => boolean): void {
      waiting.push({ url: url, off: off || ((): boolean => false) });
      flush();
    },
    onSaving(on: boolean): void {
      if (on) saves++;
      saving = on;
      render();
    },
    onExpired(): void {
      if (expired) return;
      expired = true;
      const controls = form.elements;
      for (let i = 0; i < controls.length; i++) (controls[i] as HTMLButtonElement).disabled = true;
      show(byId(doc, ID.message), "err", [texts.linkExpired]);
      render();
    },
  };
}
