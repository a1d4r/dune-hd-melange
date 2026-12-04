// The blocks of servers (details.srv): blank ones hidden, "Add", "Duplicate", "Check"; the texts by the client.

import type { Api } from "./api";
import { bindCheck } from "./checks";
import { byId, CLS, DATA, ID, type Page, query, SERVER_BLOCK, SERVER_CHECK_FIELD, SERVER_FIELD } from "./dom";
import type { Lock } from "./lock";

type Field = HTMLInputElement | HTMLSelectElement;

export interface Servers {
  // blockNo: 1-based, as in s<n>_<key>.
  has(blockNo: number): boolean;
  // The block shown and opened.
  reveal(blockNo: number): HTMLDetailsElement;
}

// What a field holds: of a checkbox "1" (on) or "0", as PHP posts it (mel_cgi_srv_tick).
function valueOf(field: Field): string {
  return field.type === "checkbox" ? ((field as HTMLInputElement).checked ? "1" : "0") : field.value;
}

// The fields s<n>_<key> of a block by <key>, and its <n>; not the hidden one before a checkbox (its "0" when off).
function serverFields(block: Element): { blockNo: string; byKey: Record<string, Field> } {
  const found: { blockNo: string; byKey: Record<string, Field> } = { blockNo: "", byKey: {} };
  const fields = block.querySelectorAll<Field>("input,select");
  for (let i = 0; i < fields.length; i++) {
    const match = SERVER_FIELD.exec(fields[i]!.name);
    if (match && fields[i]!.type !== "hidden") {
      found.byKey[match[2]!] = fields[i]!;
      found.blockNo = match[1]!;
    }
  }
  return found;
}

// Every field typed into is empty (the choice of the cache and a checkbox are not typed: they have a value always).
// By name, not by type: a secret field may be type=password (secrets.maskSecrets).
function isBlank(block: Element): boolean {
  const byKey = serverFields(block).byKey;
  for (const key in byKey)
    if (byKey[key]!.tagName === "INPUT" && byKey[key]!.type !== "checkbox" && byKey[key]!.value !== "") return false;
  return true;
}

// The labels and placeholders of a block by its client chosen (data-qbt / data-tr / data-syn / data-mt); the tags are
// hidden for Synology Download Station and MeTube (they have none), "For the cache of" for MeTube (no torrents).
function renderClient(block: Element): void {
  const type = serverFields(block).byKey.type;
  const client = type ? type.value : "";
  const attr = client === "syn" ? DATA.syn : client === "tr" ? DATA.tr : client === "mt" ? DATA.mt : DATA.qbt;
  const swapped = block.querySelectorAll<HTMLElement>("[" + DATA.qbt + "]");
  for (let i = 0; i < swapped.length; i++) {
    const el = swapped[i]!,
      text = el.getAttribute(attr) || "";
    if (el.tagName === "INPUT") (el as HTMLInputElement).placeholder = text;
    else el.textContent = text;
  }
  query(block, "." + CLS.serverTags).hidden = client === "syn" || client === "mt";
  query(block, "." + CLS.serverCache).hidden = client === "mt";
}

export function setupServers(page: Page): Servers {
  const { form, texts } = page;
  const blocks = form.querySelectorAll<HTMLDetailsElement>(SERVER_BLOCK);
  const addButton = byId(page.doc, ID.addServer);
  function nextHidden(): HTMLDetailsElement | null {
    for (let i = 0; i < blocks.length; i++) if (blocks[i]!.style.display === "none") return blocks[i]!;
    return null;
  }
  // No hidden block to copy into: disabled, and the title tells why.
  function renderDupButtons(): void {
    const full = !nextHidden();
    form.querySelectorAll<HTMLButtonElement>("." + CLS.serverDup).forEach((button) => {
      button.disabled = full;
      if (full) button.title = texts.serversFull;
      else button.removeAttribute("title");
    });
  }
  function reveal(block: HTMLDetailsElement): void {
    block.style.display = "";
    block.open = true;
    addButton.hidden = !nextHidden();
    renderDupButtons();
  }
  // Into the next hidden block: its name gets " (copy)", cut to 40 without splitting a surrogate pair.
  function duplicate(block: HTMLElement): void {
    const target = nextHidden();
    if (!target || isBlank(block)) return;
    const from = serverFields(block),
      to = serverFields(target),
      suffix = texts.copySuffix;
    for (const key in from.byKey) {
      const field = to.byKey[key];
      if (!field) continue;
      if (field.type === "checkbox") (field as HTMLInputElement).checked = (from.byKey[key] as HTMLInputElement).checked;
      else field.value = from.byKey[key]!.value;
    }
    const name = from.byKey.name!.value;
    let copyName = (name !== "" ? name : texts.server + " " + from.blockNo).slice(0, 40 - suffix.length);
    if (/[\ud800-\udbff]$/.test(copyName)) copyName = copyName.slice(0, -1);
    to.byKey.name!.value = copyName + suffix;
    renderClient(target);
    query(target, "." + CLS.serverResult).textContent = "";
    reveal(target);
    // The fields filled by the script: an input of the form, as typed (the main screen and the bar follow).
    to.byKey.name!.dispatchEvent(new page.doc.defaultView!.Event("input", { bubbles: true }));
    if (target.scrollIntoView) target.scrollIntoView();
    to.byKey.name!.focus();
  }

  for (let i = 0; i < blocks.length; i++) if (isBlank(blocks[i]!)) blocks[i]!.style.display = "none";
  addButton.hidden = !nextHidden();
  addButton.addEventListener("click", () => {
    const block = nextHidden();
    if (!block) return;
    reveal(block);
    const name = serverFields(block).byKey.name;
    if (name) name.focus();
  });
  for (let i = 0; i < blocks.length; i++) {
    const block = blocks[i]!;
    const type = serverFields(block).byKey.type;
    if (type) type.addEventListener("change", () => renderClient(block));
    // A browser may restore the choice on Back or a reload: the texts follow it, not the server's.
    renderClient(block);
    const button = page.doc.createElement("button");
    button.type = "button";
    button.className = CLS.check + " " + CLS.serverDup;
    button.textContent = texts.duplicate;
    block.insertBefore(button, block.querySelector("." + CLS.serverResult));
    button.addEventListener("click", () => duplicate(block));
  }
  renderDupButtons();
  return {
    has: (blockNo: number) => !!blocks[blockNo - 1],
    reveal: (blockNo: number) => {
      const block = blocks[blockNo - 1]!;
      reveal(block);
      return block;
    },
  };
}

// "Check" of a block: posts its type, url, no_verify, user, pass, category, tags as they are on the form.
export function setupServerChecks(page: Page, api: Api, lock: Lock): void {
  const blocks = page.form.querySelectorAll(SERVER_BLOCK);
  for (let i = 0; i < blocks.length; i++) {
    const block = blocks[i]!,
      button = query<HTMLButtonElement>(block, "." + CLS.serverCheck);
    const fields = () => {
      const pairs: string[] = [];
      const inputs = block.querySelectorAll<Field>("input,select");
      for (let k = 0; k < inputs.length; k++) {
        const match = SERVER_CHECK_FIELD.exec(inputs[k]!.name);
        if (match && inputs[k]!.type !== "hidden") pairs.push(match[1] + "=" + encodeURIComponent(valueOf(inputs[k]!)));
      }
      return pairs.join("&");
    };
    bindCheck(
      lock,
      page.texts,
      button,
      () => query(block, "." + CLS.serverResult),
      () => api.srvCheck(fields()),
      (check) => [check.ok ? "ok" : "err", check.lines.length ? check.lines : [check.msg]],
    );
  }
}
