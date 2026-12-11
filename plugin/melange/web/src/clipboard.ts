// "Copy" of the password of the config; copyText for the others ("Copy the code" of sendlog.ts).

import { byId, CLS, DATA, ID, type Page, query } from "./dom";
import { setMasked } from "./secrets";
import { show } from "./ui";

// Via a hidden textarea, not from the field: its masked text would copy as dots.
function copyByCommand(doc: Document, text: string): boolean {
  const area = doc.createElement("textarea");
  let copied = false;
  area.value = text;
  area.setAttribute("readonly", "");
  area.style.position = "fixed";
  area.style.left = "-9999px";
  area.style.top = "0";
  doc.body.appendChild(area);
  area.focus();
  area.select();
  try {
    area.setSelectionRange(0, area.value.length);
    copied = doc.execCommand("copy");
  } catch (e) {}
  doc.body.removeChild(area);
  return copied;
}

// text copied: by the clipboard API on a secure page (HTTPS, localhost), else by the command; false - not copied.
export function copyText(doc: Document, text: string): Promise<boolean> {
  const byCommand = () => copyByCommand(doc, text);
  if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(text).then(() => true, byCommand);
  return Promise.resolve(byCommand());
}

export function setupClipboard(page: Page): void {
  const { doc, texts } = page;
  byId(doc, ID.copyPass).addEventListener("click", () => {
    const pass = byId<HTMLInputElement>(doc, ID.confPass);
    // Not copied: the password is shown to copy by hand.
    function done(copied: boolean): void {
      if (!copied) {
        setMasked(pass, false);
        query(doc, "." + CLS.eye + "[" + DATA.eyeFor + "=" + ID.confPass + "]").classList.add(CLS.on);
      }
      show(byId(doc, ID.copyResult), copied ? "ok" : "warn", [copied ? texts.passCopied : texts.passNotCopied]);
    }
    copyText(doc, pass.value).then(done);
  });
}
